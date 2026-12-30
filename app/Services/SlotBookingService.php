<?php


namespace App\Services;

use App\Casts\BookingStatus;
use App\Models\AccountSetting;
use App\Services\interfaces;
use Carbon\Carbon;
use App\Models\User;
use App\Models\SlotBooking;
use App\Models\UserSubjectSlot;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\GoogleMeetService;
use App\Services\BookingNotificationService;
use Illuminate\Support\Facades\Log;

use Illuminate\Support\Collection;
class SlotBookingService implements interfaces\ISlotBookingService
{

    public function getSlotBookingByUserId(): \Illuminate\Database\Eloquent\Builder
    {
        $user = Auth::user();
        if ($user->hasRole('student')) {
            return SlotBooking::where('student_id', $user->id)
                ->orderBy('start_time', 'desc');
        } else {
            return SlotBooking::where('tutor_id', $user->id)
                ->orderBy('start_time', 'desc');
        }
    }

   

public function getSlotBookingsTutor(): Collection
{
    $user = Auth::user();

    if (!$user || !$user->hasRole('tutor')) {
        return collect();
    }

    return SlotBooking::query()
        ->where('tutor_id', $user->id)
        ->whereIn('status', BookingStatus::BUSY_STATUSES)
        ->where('end_time', '>=', now())
        ->with([
            'subject',
            'attachments',
        ])
        ->orderBy('start_time', 'asc')
        ->get();
}
    public function bookSlot($slotId, $userId, $additionalData = [])
    {
        // Implementación de la lógica para reservar un slot
    }

    public function tiempoLibreTutor($tutorId)
    {
        return UserSubjectSlot::where('user_id', $tutorId)->get();
    }

    public function crearReserva($studentId, $tutorId, $subjectId, $fecha, $session_fee)
    {

        $startTime = \Carbon\Carbon::parse($fecha);
        $endTime = $startTime->copy()->addMinutes(20);
        // Crear la reserva
        $booking = new SlotBooking();
        //$booking->user_subject_slot_id = $slotId;
        $booking->student_id = $studentId;
        $booking->tutor_id = $tutorId;
        $booking->subject_id = $subjectId;
        $booking->session_fee = $session_fee;
        $booking->start_time = $fecha; // Asignar la fecha completa
        $booking->end_time = $endTime->format('Y-m-d H:i:s');     // Convertir de vuelta a string para la BD
        $booking->booked_at = now();
        $booking->user_subject_slot_id = null; // Asignar el ID del slot creado
        $booking->status = 1; // Estado inicial
        $booking->meta_data = ['channel' => 'web'];

        $link = $this->generarlink($booking);
        $booking->meeting_link = $link;
        $booking->save();

        // --- ENVIAR NOTIFICACIÓN ---
        $notificationService = app(BookingNotificationService::class);
        $notificationService->handleStatusChangeNotification($booking, '', $booking->status);


        // if ($session_fee == 0) {
        //     $this->aceptartutoria($booking);
        // }
        return $booking;
    }

    public function crearReservaContinua($studentId, $tutorId, $subjectId, array $fechas, $session_fee, $materialProcesado, $description)
    {
        Log::info('DEBUG crearReservaContinua - entrada', [
            'student_id' => $studentId,
            'tutor_id' => $tutorId,
            'subject_id' => $subjectId,
            'session_fee' => $session_fee,
            'fechas' => $fechas,
            'count' => count($fechas),
        ]);

        if (empty($fechas)) {
            throw new \Exception('No se recibieron fechas para crear la reserva.');
        }

        $fechas = array_values(array_unique($fechas));
        sort($fechas);

        Log::info('DEBUG crearReservaContinua - fechas ordenadas', [
            'fechas_ordenadas' => $fechas,
            'count' => count($fechas),
        ]);

        if (count($fechas) > 1) {
            for ($i = 1; $i < count($fechas); $i++) {
                $anterior = \Carbon\Carbon::parse($fechas[$i - 1]);
                $actual = \Carbon\Carbon::parse($fechas[$i]);

                $diff = (int) $anterior->diffInMinutes($actual);

                Log::info('DEBUG crearReservaContinua - validando continuidad', [
                    'anterior' => $anterior->format('Y-m-d H:i:s'),
                    'actual' => $actual->format('Y-m-d H:i:s'),
                    'diff' => $diff,
                ]);

                if ($diff !== 20) {
                    throw new \Exception('Las fechas seleccionadas no forman un bloque continuo de 20 minutos.');
                }
            }
        }

        $startTime = \Carbon\Carbon::parse($fechas[0]);
        $endTime = $startTime->copy()->addMinutes(count($fechas) * 20);

        Log::info('DEBUG crearReservaContinua - rango final', [
            'start_time' => $startTime->format('Y-m-d H:i:s'),
            'end_time' => $endTime->format('Y-m-d H:i:s'),
            'bloques' => count($fechas),
        ]);
        // dd($materialProcesado, $materialProcesado["originName"], ["explode"=> explode(".", $materialProcesado["originName"] )[0] ]);
        // $materialProcesado["originName"]= explode(".", $materialProcesado["originName"] )[0];
        $booking = new SlotBooking();
        $booking->student_id = $studentId;
        $booking->tutor_id = $tutorId;
        $booking->subject_id = $subjectId;
        $booking->session_fee = $session_fee;
        $booking->start_time = $startTime->format('Y-m-d H:i:s');
        $booking->end_time = $endTime->format('Y-m-d H:i:s');
        $booking->booked_at = now();
        $booking->user_subject_slot_id = null;
        $booking->status = 1;
        $booking->meta_data = ['channel' => 'web'];

    

        Log::info('DEBUG crearReservaContinua - antes de generar link', [
            'start_time' => $booking->start_time,
            'end_time' => $booking->end_time,
        ]);

        $link = $this->generarlink($booking);
        $booking->meeting_link = $link;

        Log::info('DEBUG crearReservaContinua - link generado', [
            'meeting_link' => $link,
        ]);

        $booking->save();

        Log::info('DEBUG crearReservaContinua - booking guardado', [
            'booking_id' => $booking->id,
            'start_time' => $booking->start_time,
            'end_time' => $booking->end_time,
        ]);

        $notificationService = app(BookingNotificationService::class);
        $notificationService->handleStatusChangeNotification($booking, '', $booking->status);

        Log::info('DEBUG crearReservaContinua - notificacion enviada', [
            'booking_id' => $booking->id,
            'status' => $booking->status,
        ]);

        return $booking;
    }

    public function crearReservasMultiples($studentId, $tutorId, $subjectId, array $fechas, $session_fee)
    {
        $bookings = [];

        foreach ($fechas as $fechaString) {
            $startTime = \Carbon\Carbon::parse($fechaString);
            $endTime = $startTime->copy()->addMinutes(20);

            $booking = new SlotBooking();
            $booking->student_id = $studentId;
            $booking->tutor_id = $tutorId;
            $booking->subject_id = $subjectId;

            // El fee se lo pasamos tal cual (el total sumado que viene del controller)
            // pero solo a la primera reserva para no duplicar ingresos en reportes, 
            // o lo divides entre count($fechas). Aquí lo pondremos en la primera:
            $booking->session_fee = (empty($bookings)) ? $session_fee : 0;

            $booking->start_time = $fechaString;
            $booking->end_time = $endTime->format('Y-m-d H:i:s');
            $booking->booked_at = now();
            $booking->status = 1;
            $booking->meta_data = ['channel' => 'web'];

            $link = $this->generarlink($booking);
            $booking->meeting_link = $link;
            $booking->save();

            // Notificación
            $notificationService = app(BookingNotificationService::class);
            $notificationService->handleStatusChangeNotification($booking, '', $booking->status);

            $bookings[] = $booking;
        }

        return $bookings;
    }



    // public function aceptartutoria($tutoria)
    // {
    //     $tutoria->status = 1; // Cambiar el estado a 'aceptado'
    //     $link = $this->generarlink($tutoria);
    //     $tutoria->meeting_link = $link;
    //     $tutoria->save();
    // }
    public function aceptartutoria($tutoria)
    {
        $tutoria->status = 1; // Cambiar el estado a 'aceptado'
        $link = $this->generarlink($tutoria);
        $tutoria->meeting_link = $link;
        $tutoria->save();
    }



    public function generarlink($tutoria)
    {
        $googlemeetservice = app(GoogleMeetService::class);
        $startTimeCarbon = Carbon::parse($tutoria->start_time, 'America/La_Paz');

        $durationInMinutes = 20;
        if (!empty($tutoria->end_time)) {
            $endTimeCarbon = Carbon::parse($tutoria->end_time, 'America/La_Paz');
            $diffMinutes = (int) $startTimeCarbon->diffInMinutes($endTimeCarbon, false);
            if ($diffMinutes >= 20) {
                $durationInMinutes = $diffMinutes;
            }
        }

        $meetingData = [
            'title' => 'Tutoría ClassGo',
            'topic' => 'Tutoría',
            'agenda' => 'Sesión de tutoría',
            'description' => 'Sesión de tutoría programada a través de ClassGo.',
            'start_time' => $startTimeCarbon->toIso8601String(),
            'end_time' => $startTimeCarbon->copy()->addMinutes($durationInMinutes)->toIso8601String(),
            'timezone' => 'America/La_Paz',
            'duration' => $durationInMinutes,
        ];

        $user = !empty($tutoria->tutor_id) ? User::find($tutoria->tutor_id) : null;
        $student = !empty($tutoria->student_id) ? User::find($tutoria->student_id) : null;

        if ($user) {
            try {
                // En el calendario del tutor: el tutor es anfitrión y el estudiante va como attendee (auto-ingreso)
                $tutorMeetingData = $meetingData;
                if (!empty($student?->email)) {
                    $tutorMeetingData['attendees'] = [$student->email];
                }

                $link = $googlemeetservice->createMeetingPorTutord($tutorMeetingData, $user);
                if (!empty($link)) {
                    return $link;
                }
            } catch (\Throwable $e) {
                Log::warning('SlotBookingService::generarlink fallo con calendario del tutor, intentando fallback corporativo único', [
                    'tutor_id' => $tutoria->tutor_id,
                    'duration_minutes' => $durationInMinutes,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Regla D3: Fallback con enlace Meet único por evento (NUNCA una sala fija compartida)
        // Incluye a ambos (tutor + estudiante) como attendees para que ninguno quede bloqueado afuera
        try {
            $fallbackMeetingData = $meetingData;
            $fallbackMeetingData['attendees'] = array_values(array_filter([
                $user?->email,
                $student?->email,
            ]));

            $fallbackLink = $googlemeetservice->createMeetingConCredencialesApi($fallbackMeetingData);
            if (!empty($fallbackLink)) {
                Log::info('SlotBookingService::generarlink creado con cuenta corporativa de respaldo', [
                    'tutor_id' => $tutoria->tutor_id,
                    'duration_minutes' => $durationInMinutes,
                ]);
                return $fallbackLink;
            }
        } catch (\Throwable $e) {
            Log::error('SlotBookingService::generarlink fallo también en fallback corporativo', [
                'tutor_id' => $tutoria->tutor_id,
                'duration_minutes' => $durationInMinutes,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * Regla financiera única del Core: calcula bloques de 20 min, precio base y precio final con descuento.
     *
     * @return array{duration_minutes: int, blocks: int, base_price: float, final_price: float, is_free: bool}
     */
    public static function calculatePriceForRange(
        float $unitPrice20Min,
        Carbon $startAt,
        Carbon $endAt,
        float $discountPct = 0.0
    ): array {
        $durationMinutes = max(20, (int) $startAt->diffInMinutes($endAt, false));
        $blocks = max(1, (int) ceil($durationMinutes / 20));
        $discountPct = max(0.0, min(100.0, $discountPct));

        $basePrice = round(max(0.0, $unitPrice20Min) * $blocks, 2);
        $finalPrice = round(max(0.0, $basePrice * (1 - ($discountPct / 100))), 2);

        return [
            'duration_minutes' => $durationMinutes,
            'blocks' => $blocks,
            'base_price' => $basePrice,
            'final_price' => $finalPrice,
            'is_free' => $finalPrice <= 0.0001,
        ];
    }

    /**
     * Regla D1 centralizada: detecta solapamientos en BUSY_STATUSES ([1, 2, 6]) para estudiante y tutor.
     * Los estados 3 (No completado), 4 (Rechazado) y 5 (Completado) nunca bloquean.
     *
     * @return array{party: string, booking_id: int, start_time: string, end_time: string, busy_until: string, message: string}|null
     */
    public static function findScheduleConflict(
        int $tutorId,
        int $studentId,
        Carbon $startAt,
        Carbon $endAt,
        ?int $excludeBookingId = null,
        bool $lockForUpdate = false
    ): ?array {
        $startStr = $startAt->toDateTimeString();
        $endStr = $endAt->toDateTimeString();

        // 1) Conflicto del estudiante (prioritario para mostrar mensaje claro "Ya tienes clase hasta HH:MM")
        $studentQuery = DB::table('slot_bookings')
            ->where('student_id', $studentId)
            ->whereIn('status', BookingStatus::BUSY_STATUSES)
            ->where('start_time', '<', $endStr)
            ->where('end_time', '>', $startStr);

        if ($excludeBookingId !== null) {
            $studentQuery->where('id', '!=', $excludeBookingId);
        }
        if ($lockForUpdate) {
            $studentQuery->lockForUpdate();
        }

        $studentConflict = $studentQuery->orderByDesc('end_time')->first(['id', 'start_time', 'end_time']);
        if ($studentConflict) {
            $busyUntil = Carbon::parse($studentConflict->end_time)->format('H:i');

            return [
                'party' => 'student',
                'booking_id' => (int) $studentConflict->id,
                'start_time' => (string) $studentConflict->start_time,
                'end_time' => (string) $studentConflict->end_time,
                'busy_until' => $busyUntil,
                'message' => "Ya tienes una tutoría reservada en ese horario (ocupado hasta las {$busyUntil}).",
            ];
        }

        // 2) Conflicto del tutor
        $tutorQuery = DB::table('slot_bookings')
            ->where('tutor_id', $tutorId)
            ->whereIn('status', BookingStatus::BUSY_STATUSES)
            ->where('start_time', '<', $endStr)
            ->where('end_time', '>', $startStr);

        if ($excludeBookingId !== null) {
            $tutorQuery->where('id', '!=', $excludeBookingId);
        }
        if ($lockForUpdate) {
            $tutorQuery->lockForUpdate();
        }

        $tutorConflict = $tutorQuery->orderByDesc('end_time')->first(['id', 'start_time', 'end_time']);
        if ($tutorConflict) {
            $busyUntil = Carbon::parse($tutorConflict->end_time)->format('H:i');

            return [
                'party' => 'tutor',
                'booking_id' => (int) $tutorConflict->id,
                'start_time' => (string) $tutorConflict->start_time,
                'end_time' => (string) $tutorConflict->end_time,
                'busy_until' => $busyUntil,
                'message' => 'Este horario ya ha sido reservado por otro estudiante.',
            ];
        }

        return null;
    }

    /**
     * Regla D3 centralizada: estado de conexión de Google Calendar del tutor ('ok' | 'missing' | 'needs_reconnect').
     */
    public static function getTutorGoogleCalendarStatus(int $tutorId): string
    {
        $settings = AccountSetting::where('user_id', $tutorId)
            ->whereIn('meta_key', ['google_access_token', 'google_calendar_needs_reconnect'])
            ->pluck('meta_value', 'meta_key');

        $needsReconnectRaw = $settings['google_calendar_needs_reconnect'] ?? null;
        if (is_string($needsReconnectRaw)) {
            $needsReconnectRaw = json_decode($needsReconnectRaw, true);
        }
        if (is_array($needsReconnectRaw) && !empty($needsReconnectRaw['needs_reconnect'])) {
            return 'needs_reconnect';
        }

        $tokenRaw = $settings['google_access_token'] ?? null;
        if (is_string($tokenRaw)) {
            $tokenRaw = json_decode($tokenRaw, true);
        }
        $tokenData = (is_array($tokenRaw) && isset($tokenRaw['data'])) ? $tokenRaw['data'] : $tokenRaw;

        if (!is_array($tokenData) || empty($tokenData['refresh_token'])) {
            return 'missing';
        }

        return 'ok';
    }

    /**
     *  Para extraer las proximas tutorías del estudiante
     */

    public function getStudentUpcomingTutorias(): Collection
{
    $user = Auth::user();

    if (!$user || !$user->hasRole('student')) {
        return collect();
    }

    return SlotBooking::query()
        ->where('student_id', $user->id)
        ->whereIn('status', BookingStatus::BUSY_STATUSES)
        ->where('end_time', '>=', now())
        ->with([
            'subject',
            'attachments',
        ])
        ->orderBy('start_time', 'asc')
        ->get();
}
    // public function getStudentUpcomingTutorias()
    // {
    //     $user = Auth::user();

    //     if (!$user || !$user->hasRole('student')) {
    //         return collect();
    //     }

    //     return SlotBooking::with(["attachments"])->where('student_id', $user->id)
    //         ->where('status', '!=', 3)
    //         ->where(function ($query) {
    //             $query->where('start_time', '>=', now())
    //                 ->orWhere(function ($q) {
    //                     $q->where('start_time', '<=', now())
    //                         ->where('end_time', '>=', now());
    //                 });
    //         })
    //         ->orderBy('start_time', 'asc')
    //         ->limit(5)
    //         ->get();
    // }

    public function getTotalCommission()
    {
        $total = SlotBooking::where('status', '!=', 1)
            ->where('status', '!=', 2)
            ->where('status', '!=', 3)
            ->sum('session_fee');

        return $total * 0.20; //20% de comision
    }

    /**
     * Opciones estándar de duración (bloques de 20 min) para solicitudes directas.
     *
     * @return array<string, int>
     */
    public static function directRequestDurationOptions(): array
    {
        return [
            '20 min'  => 20,
            '40 min'  => 40,
            '1 hora'  => 60,
            '1h 20m'  => 80,
            '1h 40m'  => 100,
            '2 horas' => 120,
        ];
    }

    /**
     * Convierte cualquier etiqueta de duración (web o móvil) a minutos.
     */
    public static function parseDurationToMinutes(?string $duration): ?int
    {
        $dur = strtolower(trim((string) $duration));
        if ($dur === '') {
            return null;
        }

        // Formatos explícitos con minutos primero (ej: "40 min", "60 minutos (1h)", "80 minutos (1h 20m)")
        if (preg_match('/^(\d+)\s*(?:min|minutos?)\b/i', $dur, $m)) {
            $mins = (int) $m[1];
            return $mins > 0 ? $mins : null;
        }

        // Formatos con horas y minutos opcionales (ej: "1 hora", "1h 20m", "2 horas", "1h 40 min")
        if (str_contains($dur, 'h') || str_contains($dur, 'hora')) {
            $hours = 0;
            $mins = 0;
            if (preg_match('/(\d+)\s*(?:horas?|h)\b/i', $dur, $hm)) {
                $hours = (int) $hm[1];
            }
            if (preg_match('/(\d+)\s*(?:minutos?|min|m)\b/i', $dur, $mm)) {
                $mins = (int) $mm[1];
            }
            $total = ($hours * 60) + $mins;
            return $total > 0 ? $total : null;
        }

        if (preg_match('/(\d+)/', $dur, $nm)) {
            $mins = (int) $nm[1];
            return $mins > 0 ? $mins : null;
        }

        return null;
    }

    /**
     * Devuelve la etiqueta canónica de duración compatible con Web y Flutter.
     */
    public static function formatDurationLabel(int $minutes): string
    {
        if ($minutes <= 0) {
            return '20 min';
        }

        $known = array_flip(self::directRequestDurationOptions());
        if (isset($known[$minutes])) {
            return $known[$minutes];
        }

        if ($minutes < 60) {
            return "{$minutes} min";
        }

        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;

        if ($rem === 0) {
            return $hours === 1 ? '1 hora' : "{$hours} horas";
        }

        return "{$hours}h {$rem}m";
    }

    /**
     * Parsea una hora en formato 12h ("02:30 PM") o 24h ("14:30" / "14:30:00") a minutos desde 00:00.
     */
    public static function parseTimePartToMinutes(?string $timePart): ?int
    {
        $str = trim((string) $timePart);
        if ($str === '') {
            return null;
        }

        if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)?$/i', $str, $m)) {
            return null;
        }

        $hours = (int) $m[1];
        $minutes = (int) $m[2];
        $ampm = isset($m[3]) && $m[3] !== '' ? strtoupper($m[3]) : null;

        if ($minutes < 0 || $minutes > 59) {
            return null;
        }

        if ($ampm !== null) {
            if ($hours < 1 || $hours > 12) {
                return null;
            }
            if ($ampm === 'PM' && $hours !== 12) {
                $hours += 12;
            } elseif ($ampm === 'AM' && $hours === 12) {
                $hours = 0;
            }
        } elseif ($hours < 0 || $hours > 23) {
            return null;
        }

        return ($hours * 60) + $minutes;
    }

    /**
     * Normaliza fecha, hora (12h, 24h o rango) y duración de una tutor_request
     * a un formato canónico único para Backend, Web y Flutter.
     *
     * @return array{
     *     start_time_24h: string,
     *     formatted_time: string,
     *     duration_minutes: int,
     *     duration_label: string,
     *     start_at: ?Carbon,
     *     end_at: ?Carbon
     * }
     */
    public static function normalizeTutorRequestSchedule(?string $date, ?string $time, ?string $duration = null): array
    {
        $rawTime = trim((string) $time);
        $startMins = null;
        $endMins = null;

        if ($rawTime !== '') {
            $parts = preg_split('/\s*-\s*/', $rawTime, 2);
            $startMins = self::parseTimePartToMinutes($parts[0] ?? '');
            if (isset($parts[1])) {
                $endMins = self::parseTimePartToMinutes($parts[1]);
            }
        }

        $durationMinutes = self::parseDurationToMinutes($duration);
        if ($durationMinutes === null && $startMins !== null && $endMins !== null) {
            $diff = $endMins - $startMins;
            if ($diff < 0) {
                $diff += 24 * 60;
            }
            if ($diff > 0) {
                $durationMinutes = $diff;
            }
        }
        $durationMinutes = $durationMinutes ?? 20;
        $durationLabel = self::formatDurationLabel($durationMinutes);

        $startTime24h = '';
        $formattedTime = $rawTime;
        $startAt = null;
        $endAt = null;

        if ($startMins !== null) {
            $hours = intdiv($startMins, 60);
            $mins = $startMins % 60;
            $startTime24h = sprintf('%02d:%02d', $hours, $mins);

            try {
                $baseDate = !empty($date) ? Carbon::parse($date) : Carbon::today();
                $startCarbon = $baseDate->copy()->setTime($hours, $mins, 0);
                $endCarbon = $startCarbon->copy()->addMinutes($durationMinutes);
                $formattedTime = $startCarbon->format('h:i A') . ' - ' . $endCarbon->format('h:i A');

                if (!empty($date)) {
                    $startAt = $startCarbon;
                    $endAt = $endCarbon;
                }
            } catch (\Throwable $e) {
                // Si la fecha no se puede parsear, igual formatear el rango horario con fecha de hoy
                $startCarbon = Carbon::today()->setTime($hours, $mins, 0);
                $endCarbon = $startCarbon->copy()->addMinutes($durationMinutes);
                $formattedTime = $startCarbon->format('h:i A') . ' - ' . $endCarbon->format('h:i A');
            }
        }

        return [
            'start_time_24h'   => $startTime24h,
            'formatted_time'   => $formattedTime,
            'duration_minutes' => $durationMinutes,
            'duration_label'   => $durationLabel,
            'start_at'         => $startAt,
            'end_at'           => $endAt,
        ];
    }
}
