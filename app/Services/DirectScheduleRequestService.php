<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modalidad 2: Solicitud de horario personalizado 1-a-1 (tabla `tutor_requests`).
 *
 * Centraliza validaciones de estado, listado por rol (tutor/estudiante) y resolución
 * del horario acordado para converger hacia el Core único (`SlotBooking`).
 */
class DirectScheduleRequestService
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_COUNTERED_BY_TUTOR = 'countered_by_tutor';
    public const STATUS_COUNTERED_BY_STUDENT = 'countered_by_student';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_PAID = 'paid';
    public const STATUS_REJECTED = 'rejected';

    /** Estados abiertos sujetos a caducidad automática cuando su fecha/hora ya pasó. */
    public const EXPIRABLE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_COUNTERED_BY_TUTOR,
        self::STATUS_COUNTERED_BY_STUDENT,
        self::STATUS_ACCEPTED,
    ];

    /** Estados cerrados donde no se permite aceptar, rechazar ni contraofertar. */
    public const NON_MUTABLE_STATUSES = [
        self::STATUS_REJECTED,
        self::STATUS_ACCEPTED,
        self::STATUS_PAID,
    ];

    /** Estados habilitados para que el estudiante proceda al pago y cree la reserva. */
    public const PAYABLE_STATUSES = [
        self::STATUS_ACCEPTED,
        self::STATUS_COUNTERED_BY_TUTOR,
    ];

    public const TUTOR_ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_COUNTERED_BY_STUDENT,
        self::STATUS_COUNTERED_BY_TUTOR,
        self::STATUS_ACCEPTED,
    ];

    public const STUDENT_VISIBLE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_COUNTERED_BY_TUTOR,
        self::STATUS_COUNTERED_BY_STUDENT,
        self::STATUS_ACCEPTED,
        self::STATUS_PAID,
        self::STATUS_REJECTED,
    ];

    public static function canMutateStatus(?string $status): bool
    {
        if ($status === null || $status === '') {
            return false;
        }

        return !in_array($status, self::NON_MUTABLE_STATUSES, true);
    }

    public static function canPayStatus(?string $status): bool
    {
        if ($status === null || $status === '') {
            return false;
        }

        return in_array($status, self::PAYABLE_STATUSES, true);
    }

    /**
     * Busca una solicitud por tutor_token o student_token y adjunta el rol dueño del token.
     */
    public function findByToken(string $token): ?object
    {
        $row = DB::table('tutor_requests')
            ->where('tutor_token', $token)
            ->orWhere('student_token', $token)
            ->first();

        if (!$row) {
            return null;
        }

        $row->role = ($row->tutor_token === $token) ? 'tutor' : 'student';

        return $row;
    }

    /**
     * Determina si una solicitud flexible abierta ya pasó de fecha/hora acordada.
     * Nunca caduca solicitudes ya pagadas (`paid`) ni ya rechazadas (`rejected`).
     */
    public static function isRowExpired(object $row, ?Carbon $now = null, int $graceMinutes = 15): bool
    {
        $status = (string) ($row->status ?? '');
        if (!in_array($status, self::EXPIRABLE_STATUSES, true)) {
            return false;
        }

        $tz = 'America/La_Paz';
        $referenceNow = $now ? $now->copy()->setTimezone($tz) : Carbon::now($tz);

        $schedule = SlotBookingService::normalizeTutorRequestSchedule(
            $row->current_date ?? null,
            $row->current_time ?? null,
            $row->current_duration ?? null
        );

        if ($schedule['start_at'] instanceof Carbon) {
            $startAt = Carbon::parse($schedule['start_at']->format('Y-m-d H:i:s'), $tz);
            return $referenceNow->greaterThan($startAt->copy()->addMinutes($graceMinutes));
        }

        if (!empty($row->current_date)) {
            try {
                return Carbon::parse((string) $row->current_date, $tz)->endOfDay()->lt($referenceNow);
            } catch (\Throwable $e) {
                return false;
            }
        }

        return false;
    }

    /**
     * Marca automáticamente como `rejected` (estado cerrado existente, 100% compatible con apps previas)
     * todas las solicitudes abiertas cuya fecha/hora ya quedó en el pasado.
     */
    public function expireOutdatedRequests(?int $userId = null, ?Carbon $now = null, int $graceMinutes = 15): int
    {
        if (!Schema::hasTable('tutor_requests')) {
            return 0;
        }

        $query = DB::table('tutor_requests')
            ->whereIn('status', self::EXPIRABLE_STATUSES);

        if ($userId !== null) {
            $query->where(function ($q) use ($userId) {
                $q->where('tutor_id', $userId)
                    ->orWhere('student_id', $userId);
            });
        }

        $rows = $query->get(['id', 'status', 'current_date', 'current_time', 'current_duration']);
        $expiredIds = [];

        foreach ($rows as $row) {
            if (self::isRowExpired($row, $now, $graceMinutes)) {
                $expiredIds[] = (int) $row->id;
            }
        }

        if (empty($expiredIds)) {
            return 0;
        }

        return DB::table('tutor_requests')
            ->whereIn('id', $expiredIds)
            ->whereIn('status', self::EXPIRABLE_STATUSES)
            ->update([
                'status' => self::STATUS_REJECTED,
                'updated_at' => now(),
            ]);
    }

    /**
     * Valida una fila individual: si ya venció por fecha/hora, la cierra en BD y actualiza el objeto en memoria.
     */
    public function expireIfOutdated(object $row, ?Carbon $now = null, int $graceMinutes = 15): object
    {
        if (!self::isRowExpired($row, $now, $graceMinutes)) {
            return $row;
        }

        if (!empty($row->id)) {
            DB::table('tutor_requests')
                ->where('id', $row->id)
                ->whereIn('status', self::EXPIRABLE_STATUSES)
                ->update([
                    'status' => self::STATUS_REJECTED,
                    'updated_at' => now(),
                ]);
        }

        $row->status = self::STATUS_REJECTED;

        return $row;
    }

    /**
     * Lista solicitudes directas desde BD para Web y App Móvil (elimina dependencia de SharedPreferences).
     *
     * Nunca expone el token privado de la contraparte.
     */
    public function listForUser(User $user, ?string $role = null, bool $onlyActionable = false): Collection
    {
        // Caducar primero cualquier solicitud vencida del usuario para mantener la BD y las bandejas limpias
        $this->expireOutdatedRequests((int) $user->id);

        $resolvedRole = $role;
        if ($resolvedRole === null) {
            $resolvedRole = $user->hasRole('tutor') ? 'tutor' : 'student';
        }

        $query = DB::table('tutor_requests as tr')
            ->leftJoin('subjects as sub', 'sub.id', '=', 'tr.subject_id')
            ->leftJoin('profiles as sp', 'sp.user_id', '=', 'tr.student_id')
            ->leftJoin('profiles as tp', 'tp.user_id', '=', 'tr.tutor_id')
            ->orderByDesc('tr.updated_at')
            ->orderByDesc('tr.id');

        if ($resolvedRole === 'tutor') {
            $statuses = $onlyActionable
                ? [self::STATUS_PENDING, self::STATUS_COUNTERED_BY_STUDENT]
                : self::TUTOR_ACTIVE_STATUSES;

            $query->where('tr.tutor_id', $user->id)
                ->whereIn('tr.status', $statuses);
        } else {
            $statuses = $onlyActionable
                ? self::PAYABLE_STATUSES
                : self::STUDENT_VISIBLE_STATUSES;

            $query->where('tr.student_id', $user->id)
                ->whereIn('tr.status', $statuses);
        }

        $hasPriceColumn = Schema::hasColumn('profiles', 'price');
        $columns = [
            'tr.id',
            'tr.student_id',
            'tr.tutor_id',
            'tr.subject_id',
            'tr.status',
            'tr.current_date',
            'tr.current_time',
            'tr.current_duration',
            'tr.note',
            'tr.tutor_token',
            'tr.student_token',
            'tr.created_at',
            'tr.updated_at',
            'sub.name as subject_name',
            'sp.first_name as student_first_name',
            'sp.last_name as student_last_name',
            'sp.image as student_image',
            'tp.first_name as tutor_first_name',
            'tp.last_name as tutor_last_name',
            'tp.image as tutor_image',
        ];
        if ($hasPriceColumn) {
            $columns[] = 'tp.price as tutor_unit_price';
        }

        $rows = $query->get($columns);

        return $rows->map(function ($req) use ($resolvedRole) {
            $schedule = SlotBookingService::normalizeTutorRequestSchedule(
                $req->current_date,
                $req->current_time,
                $req->current_duration
            );

            $unitPrice = (float) ($req->tutor_unit_price ?? 0);
            $startAt = $schedule['start_at'] ?? Carbon::today();
            $endAt = $schedule['end_at'] ?? $startAt->copy()->addMinutes($schedule['duration_minutes']);
            $pricing = SlotBookingService::calculatePriceForRange($unitPrice, $startAt, $endAt, 0.0);

            $studentName = trim(($req->student_first_name ?? '') . ' ' . ($req->student_last_name ?? ''));
            $tutorName = trim(($req->tutor_first_name ?? '') . ' ' . ($req->tutor_last_name ?? ''));

            $ownToken = $resolvedRole === 'tutor' ? $req->tutor_token : $req->student_token;
            $canAct = $resolvedRole === 'tutor'
                ? in_array($req->status, [self::STATUS_PENDING, self::STATUS_COUNTERED_BY_STUDENT], true)
                : in_array($req->status, [self::STATUS_COUNTERED_BY_TUTOR], true);
            $canPay = $resolvedRole === 'student' && self::canPayStatus($req->status);

            $item = (object) [
                'id' => (int) $req->id,
                'role' => $resolvedRole,
                'student_id' => (int) $req->student_id,
                'tutor_id' => (int) $req->tutor_id,
                'subject_id' => (int) $req->subject_id,
                'subject_name' => $req->subject_name ?? 'Materia',
                'status' => $req->status,
                'current_date' => $req->current_date,
                'current_time' => $req->current_time,
                'current_duration' => $req->current_duration,
                'note' => $req->note,
                'token' => $ownToken,
                'start_time_24h' => $schedule['start_time_24h'],
                'display_time' => $schedule['formatted_time'] ?: $req->current_time,
                'duration_minutes' => $schedule['duration_minutes'],
                'duration_label' => $schedule['duration_label'],
                'blocks' => $pricing['blocks'],
                'unit_price' => $unitPrice,
                'estimated_price' => $pricing['final_price'],
                'can_act' => $canAct,
                'can_pay' => $canPay,
                'student_first_name' => $req->student_first_name,
                'student_last_name' => $req->student_last_name,
                'student_name' => $studentName !== '' ? $studentName : 'Estudiante',
                'student_image' => $req->student_image,
                'tutor_first_name' => $req->tutor_first_name,
                'tutor_last_name' => $req->tutor_last_name,
                'tutor_name' => $tutorName !== '' ? $tutorName : 'Tutor',
                'tutor_image' => $req->tutor_image,
                'counterpart_name' => $resolvedRole === 'tutor'
                    ? ($studentName !== '' ? $studentName : 'Estudiante')
                    : ($tutorName !== '' ? $tutorName : 'Tutor'),
                'counterpart_image' => $resolvedRole === 'tutor' ? $req->student_image : $req->tutor_image,
                'created_at' => $req->created_at,
                'updated_at' => $req->updated_at,
            ];

            // Compatibilidad con vistas/clientes existentes sin filtrar el token de la otra parte
            if ($resolvedRole === 'tutor') {
                $item->tutor_token = $req->tutor_token;
            } else {
                $item->student_token = $req->student_token;
            }

            return $item;
        });
    }

    /**
     * Resuelve y valida el horario acordado desde `student_token` para crear una reserva
     * directamente en el Core (`slot_bookings`) sin requerir que el estudiante cree slots del tutor.
     *
     * @return array{
     *   ok: bool,
     *   http_status: int,
     *   code: string,
     *   message: string,
     *   request?: object,
     *   tutor_id?: int,
     *   student_id?: int,
     *   subject_id?: int,
     *   start_at?: Carbon,
     *   end_at?: Carbon,
     *   duration_minutes?: int,
     *   duration_label?: string,
     *   formatted_time?: string
     * }
     */
    public function resolveBookingScheduleFromToken(string $studentToken, int $studentId): array
    {
        $row = DB::table('tutor_requests')
            ->where('student_token', $studentToken)
            ->first();

        if (!$row) {
            return [
                'ok' => false,
                'http_status' => 404,
                'code' => 'request_not_found',
                'message' => 'La solicitud directa no existe.',
            ];
        }

        $row = $this->expireIfOutdated($row);

        if ((int) $row->student_id !== $studentId) {
            return [
                'ok' => false,
                'http_status' => 403,
                'code' => 'request_forbidden',
                'message' => 'No tienes permiso para pagar esta solicitud directa.',
            ];
        }

        if ($row->status === self::STATUS_PAID) {
            return [
                'ok' => false,
                'http_status' => 409,
                'code' => 'request_already_paid',
                'message' => 'Esta solicitud directa ya fue pagada y reservada.',
            ];
        }

        if (!self::canPayStatus($row->status)) {
            return [
                'ok' => false,
                'http_status' => 422,
                'code' => 'request_not_payable',
                'message' => 'La solicitud aún no ha sido aceptada por el tutor o fue rechazada.',
            ];
        }

        $schedule = SlotBookingService::normalizeTutorRequestSchedule(
            $row->current_date,
            $row->current_time,
            $row->current_duration
        );

        $startAt = $schedule['start_at'];
        $endAt = $schedule['end_at'];

        if (!$startAt || !$endAt || !$endAt->gt($startAt)) {
            return [
                'ok' => false,
                'http_status' => 422,
                'code' => 'invalid_schedule',
                'message' => 'No se pudo interpretar el horario acordado de la solicitud.',
            ];
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'code' => 'ok',
            'message' => 'OK',
            'request' => $row,
            'tutor_id' => (int) $row->tutor_id,
            'student_id' => (int) $row->student_id,
            'subject_id' => (int) $row->subject_id,
            'start_at' => $startAt,
            'end_at' => $endAt,
            'duration_minutes' => $schedule['duration_minutes'],
            'duration_label' => $schedule['duration_label'],
            'formatted_time' => $schedule['formatted_time'],
        ];
    }
}
