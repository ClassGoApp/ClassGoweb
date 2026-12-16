<?php

namespace App\Services;

use App\Casts\BookingStatus;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Modalidad 3: Motor compartido de Tutoría Instantánea con separación explícita de destino:
 * - MODE_BROADCAST: envía oleadas a todos los tutores disponibles de la materia.
 * - MODE_DIRECT: envía directamente a un tutor específico seleccionado desde su perfil.
 *
 * Ambos modos convergen al Core único (`SlotBooking` + `BookingStatus::BUSY_STATUSES`).
 */
class InstantTutoringService
{
    public const MODE_BROADCAST = 'broadcast';
    public const MODE_DIRECT = 'direct';

    public const DEFAULT_PAYMENT_TTL_MINUTES = 5;
    public const BROADCAST_BATCH_SIZE = 30;
    public const DIRECT_BATCH_SIZE = 1;

    public static function resolveMode(?int $targetTutorId): string
    {
        return ($targetTutorId !== null && $targetTutorId > 0)
            ? self::MODE_DIRECT
            : self::MODE_BROADCAST;
    }

    public static function isDirectMode(?int $targetTutorId): bool
    {
        return self::resolveMode($targetTutorId) === self::MODE_DIRECT;
    }

    /**
     * Aplica sobre una query de `slot_bookings` la condición canónica de "ocupado ahora" (Regla D1):
     * - Aceptado (1) o Cursando (6) activos ahora.
     * - Pendiente (2) solo si está dentro del TTL de pago o ya tiene comprobante subido.
     * - NUNCA bloquea por No completado (3), Rechazado (4) ni Completado (5).
     */
    public function applyBusyNowCondition(
        Builder $query,
        string $alias = 'sb',
        ?Carbon $now = null,
        int $paymentTtlMinutes = self::DEFAULT_PAYMENT_TTL_MINUTES,
        int $lookAheadMinutes = 5
    ): Builder {
        $now = $now ? $now->copy() : now();
        $freshCutoff = $now->copy()->subMinutes($paymentTtlMinutes)->toDateTimeString();
        $lookAheadStr = $now->copy()->addMinutes($lookAheadMinutes)->toDateTimeString();
        $nowStr = $now->toDateTimeString();

        return $query
            ->where(function ($w) use ($alias, $freshCutoff) {
                $w->whereIn("{$alias}.status", BookingStatus::COMPLETABLE_STATUSES)
                    ->orWhere(function ($w2) use ($alias, $freshCutoff) {
                        $w2->where("{$alias}.status", BookingStatus::PENDING)
                            ->where(function ($w3) use ($alias, $freshCutoff) {
                                $w3->where("{$alias}.booked_at", '>', $freshCutoff)
                                    ->orWhereExists(function ($sub) use ($alias) {
                                        $sub->select(DB::raw(1))
                                            ->from('payment_slot_bookings as psb')
                                            ->whereColumn('psb.slot_booking_id', "{$alias}.id");
                                    });
                            });
                    });
            })
            ->where("{$alias}.start_time", '<=', $lookAheadStr)
            ->where("{$alias}.end_time", '>', $nowStr);
    }

    /**
     * Indica si el tutor tiene una tutoría activa o un pago vigente ahora mismo.
     */
    public function isTutorBusyNow(
        int $tutorId,
        ?Carbon $now = null,
        int $paymentTtlMinutes = self::DEFAULT_PAYMENT_TTL_MINUTES
    ): bool {
        $query = DB::table('slot_bookings as sb')
            ->where('sb.tutor_id', $tutorId);

        $this->applyBusyNowCondition($query, 'sb', $now, $paymentTtlMinutes, 5);

        return $query->exists();
    }

    /**
     * Regla D1: busca si el estudiante tiene una tutoría en curso (1 o 6) o un pago vigente (2 dentro del TTL).
     * Ignora 3 (No completado), 4 (Rechazado) y 5 (Completado).
     */
    public function findOngoingStudentClass(
        int $studentId,
        ?Carbon $now = null,
        int $paymentTtlMinutes = self::DEFAULT_PAYMENT_TTL_MINUTES
    ): ?object {
        $query = DB::table('slot_bookings as sb')
            ->where('sb.student_id', $studentId);

        $this->applyBusyNowCondition($query, 'sb', $now, $paymentTtlMinutes, 2);

        return $query->orderByDesc('sb.end_time')->first();
    }

    /**
     * Valida elegibilidad de un tutor específico en Modo Directo (rol tutor, términos, materia, no ocupado).
     *
     * @return array{ok: bool, http_status: int, code: string, message: string}
     */
    public function validateDirectTutorCandidate(
        int $tutorId,
        int $subjectId,
        ?Carbon $now = null,
        int $paymentTtlMinutes = self::DEFAULT_PAYMENT_TTL_MINUTES
    ): array {
        $tutor = DB::table('users as u')
            ->join('model_has_roles as mhr', function ($join) {
                $join->on('u.id', '=', 'mhr.model_id')
                    ->where('mhr.model_type', '=', User::class);
            })
            ->join('roles as r', 'r.id', '=', 'mhr.role_id')
            ->where('u.id', $tutorId)
            ->where('r.name', 'tutor')
            ->whereNotNull('u.terms_accepted_at')
            ->first(['u.id', 'u.email']);

        if (!$tutor) {
            return [
                'ok' => false,
                'http_status' => 422,
                'code' => 'tutor_invalid',
                'message' => 'Tutor no válido o no cumple con los requisitos.',
            ];
        }

        $hasSubject = DB::table('user_subject')
            ->where('user_id', $tutorId)
            ->where('subject_id', $subjectId)
            ->exists();

        if (!$hasSubject) {
            return [
                'ok' => false,
                'http_status' => 422,
                'code' => 'tutor_subject_mismatch',
                'message' => 'El tutor no tiene asignada esta materia.',
            ];
        }

        if ($this->isTutorBusyNow($tutorId, $now, $paymentTtlMinutes)) {
            return [
                'ok' => false,
                'http_status' => 409,
                'code' => 'tutor_busy',
                'message' => 'Este tutor no está disponible ahora para una tutoría al instante.',
            ];
        }

        return [
            'ok' => true,
            'http_status' => 200,
            'code' => 'ok',
            'message' => 'OK',
        ];
    }

    /**
     * Resuelve candidatos de destino separando limpiamente la estrategia Directa vs Broadcast.
     *
     * @param callable(int): iterable<int|object>|null $broadcastResolver
     * @return array{
     *   mode: string,
     *   ok: bool,
     *   http_status: int,
     *   code: string,
     *   message: string,
     *   tutor_ids: int[],
     *   batch_size: int
     * }
     */
    public function resolveCandidateTutorIds(
        int $subjectId,
        ?int $targetTutorId = null,
        ?callable $broadcastResolver = null,
        ?Carbon $now = null,
        int $paymentTtlMinutes = self::DEFAULT_PAYMENT_TTL_MINUTES
    ): array {
        $mode = self::resolveMode($targetTutorId);

        if ($mode === self::MODE_DIRECT) {
            $check = $this->validateDirectTutorCandidate((int) $targetTutorId, $subjectId, $now, $paymentTtlMinutes);

            return [
                'mode' => self::MODE_DIRECT,
                'ok' => $check['ok'],
                'http_status' => $check['http_status'],
                'code' => $check['code'],
                'message' => $check['message'],
                'tutor_ids' => $check['ok'] ? [(int) $targetTutorId] : [],
                'batch_size' => self::DIRECT_BATCH_SIZE,
            ];
        }

        if ($broadcastResolver !== null) {
            $rawCandidates = $broadcastResolver($subjectId);
        } else {
            $busySub = DB::table('slot_bookings as sb')
                ->select(DB::raw(1))
                ->whereColumn('sb.tutor_id', 'us.user_id');

            $this->applyBusyNowCondition($busySub, 'sb', $now, $paymentTtlMinutes, 5);

            $rawCandidates = DB::table('user_subject as us')
                ->join('users as u', 'u.id', '=', 'us.user_id')
                ->where('us.subject_id', $subjectId)
                ->whereNotNull('u.email')
                ->whereNotExists($busySub)
                ->pluck('us.user_id');
        }

        $seen = [];
        $tutorIds = [];
        foreach ($rawCandidates as $candidate) {
            $uid = is_object($candidate) ? (int) ($candidate->user_id ?? $candidate->id ?? 0) : (int) $candidate;
            if ($uid > 0 && !isset($seen[$uid])) {
                $seen[$uid] = true;
                $tutorIds[] = $uid;
            }
        }

        return [
            'mode' => self::MODE_BROADCAST,
            'ok' => true,
            'http_status' => 200,
            'code' => 'ok',
            'message' => 'OK',
            'tutor_ids' => $tutorIds,
            'batch_size' => self::BROADCAST_BATCH_SIZE,
        ];
    }
}
