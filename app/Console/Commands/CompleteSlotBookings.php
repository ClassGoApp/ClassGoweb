<?php

namespace App\Console\Commands;

use App\Casts\BookingStatus;
use App\Models\SlotBooking;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CompleteSlotBookings extends Command
{
    protected $signature = 'app:complete-slot-bookings';

    protected $description = 'Completa las reservas Aceptadas (1) o Cursando (6) cuyo horario ya terminó';

    public function handle(): int
    {
        $cutoff = Carbon::now()->subMinutes(3);

        $bookings = SlotBooking::completable()
            ->whereNotNull('end_time')
            ->where('end_time', '<', $cutoff)
            ->get();

        $completedCount = 0;
        $adminEmail = config('mail.from.admin');

        foreach ($bookings as $booking) {
            $booking->status = BookingStatus::COMPLETED;
            $booking->save();
            $completedCount++;

            if (empty($adminEmail)) {
                continue;
            }

            $tutor = User::with('profile')->find($booking->tutor_id);
            $firstName = $tutor?->profile?->first_name ?? 'Tutor';
            $lastName = $tutor?->profile?->last_name ?? ('#' . $booking->tutor_id);
            $tutorEmail = $tutor?->email ?? 'sin-correo';

            $contenido = "Tutoría #{$booking->id} completada para el tutor {$firstName} {$lastName} ({$tutorEmail}) de fecha {$booking->end_time}";

            try {
                Mail::raw($contenido, function ($message) use ($adminEmail) {
                    $message->to($adminEmail)
                        ->subject('Tutoria Completada, Pago Pendiente');
                });
            } catch (\Throwable $e) {
                Log::error("CompleteSlotBookings: error al enviar correo para reserva {$booking->id}: " . $e->getMessage());
            }
        }

        $this->info("Proceso de completar reservas finalizado ({$completedCount} completadas)");

        return self::SUCCESS;
    }
}
