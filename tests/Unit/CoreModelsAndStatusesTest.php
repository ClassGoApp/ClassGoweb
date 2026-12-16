<?php

namespace Tests\Unit;

use App\Casts\BookingStatus;
use App\Models\FcmToken;
use App\Models\SlotBooking;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CoreModelsAndStatusesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $schema = Schema::connection('sqlite');
        $schema->create('slot_bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('tutor_id');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamp('start_time')->nullable();
            $table->timestamp('end_time')->nullable();
            $table->tinyInteger('status')->default(BookingStatus::ACCEPTED);
            $table->longText('meta_data')->nullable();
        });

        $schema->create('fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('token')->unique();
            $table->string('platform', 20)->nullable();
            $table->string('app_version', 30)->nullable();
            $table->timestamp('last_refreshed_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_busy_and_completable_status_constants_are_canonical(): void
    {
        $this->assertSame([1, 2, 6], BookingStatus::BUSY_STATUSES);
        $this->assertSame([1, 6], BookingStatus::COMPLETABLE_STATUSES);

        // Regla D1: No completado (3), Rechazado (4) y Completado (5) NUNCA bloquean
        $this->assertFalse(BookingStatus::isBusy(BookingStatus::NOT_COMPLETED));
        $this->assertFalse(BookingStatus::isBusy(BookingStatus::REJECTED));
        $this->assertFalse(BookingStatus::isBusy(BookingStatus::COMPLETED));

        $this->assertTrue(BookingStatus::isBusy(BookingStatus::ACCEPTED));
        $this->assertTrue(BookingStatus::isBusy(BookingStatus::PENDING));
        $this->assertTrue(BookingStatus::isBusy(BookingStatus::IN_PROGRESS));
    }

    public function test_booking_status_normalize_and_label_handle_all_formats(): void
    {
        $this->assertSame(1, BookingStatus::normalize(1));
        $this->assertSame(1, BookingStatus::normalize('1'));
        $this->assertSame(1, BookingStatus::normalize('Aceptado'));
        $this->assertSame(1, BookingStatus::normalize('aceptado'));
        $this->assertSame(2, BookingStatus::normalize('pendiente'));
        $this->assertSame(3, BookingStatus::normalize('no_completado'));
        $this->assertSame(3, BookingStatus::normalize('No completado'));
        $this->assertSame(4, BookingStatus::normalize('rechazado'));
        $this->assertSame(5, BookingStatus::normalize('completado'));
        $this->assertSame(6, BookingStatus::normalize('cursando'));
        $this->assertNull(BookingStatus::normalize(0));
        $this->assertNull(BookingStatus::normalize('estado_inexistente'));

        $this->assertSame('Aceptado', BookingStatus::label('aceptado'));
        $this->assertSame('Cursando', BookingStatus::label(6));
        $this->assertSame('No completado', BookingStatus::label('no_completado'));
    }

    public function test_slot_booking_cast_normalizes_lowercase_status_on_save(): void
    {
        $booking = SlotBooking::create([
            'student_id' => 10,
            'tutor_id' => 20,
            'start_time' => '2026-12-20 14:00:00',
            'end_time' => '2026-12-20 14:20:00',
            'status' => 'aceptado',
        ]);

        $this->assertSame(1, (int) DB::table('slot_bookings')->where('id', $booking->id)->value('status'));
        $this->assertSame('Aceptado', $booking->fresh()->status);
    }

    public function test_slot_booking_busy_and_overlapping_scopes_respect_rule_d1(): void
    {
        // Tutor 20, Estudiante 10: reserva No completada (3) de 14:00 a 14:20 -> NO debe bloquear
        SlotBooking::create([
            'student_id' => 10,
            'tutor_id' => 20,
            'start_time' => '2026-12-20 14:00:00',
            'end_time' => '2026-12-20 14:20:00',
            'status' => BookingStatus::NOT_COMPLETED,
        ]);

        // Tutor 20, Estudiante 10: reserva Rechazada (4) de 14:00 a 14:20 -> NO debe bloquear
        SlotBooking::create([
            'student_id' => 10,
            'tutor_id' => 20,
            'start_time' => '2026-12-20 14:00:00',
            'end_time' => '2026-12-20 14:20:00',
            'status' => BookingStatus::REJECTED,
        ]);

        $this->assertFalse(
            SlotBooking::forTutor(20)->busy()->overlapping('2026-12-20 14:00:00', '2026-12-20 14:20:00')->exists()
        );
        $this->assertFalse(
            SlotBooking::forStudent(10)->busy()->overlapping('2026-12-20 14:00:00', '2026-12-20 14:20:00')->exists()
        );

        // Ahora agregamos una reserva Cursando (6) de 14:00 a 14:40 -> SÍ bloquea tutor y estudiante
        SlotBooking::create([
            'student_id' => 10,
            'tutor_id' => 20,
            'start_time' => '2026-12-20 14:00:00',
            'end_time' => '2026-12-20 14:40:00',
            'status' => BookingStatus::IN_PROGRESS,
        ]);

        // Solapamiento parcial (14:20-14:40) SÍ choca
        $this->assertTrue(
            SlotBooking::forTutor(20)->busy()->overlapping('2026-12-20 14:20:00', '2026-12-20 14:40:00')->exists()
        );
        $this->assertTrue(
            SlotBooking::forStudent(10)->busy()->overlapping('2026-12-20 14:20:00', '2026-12-20 14:40:00')->exists()
        );

        // Bloque contiguo exacto (14:40-15:00) NO choca
        $this->assertFalse(
            SlotBooking::forStudent(10)->busy()->overlapping('2026-12-20 14:40:00', '2026-12-20 15:00:00')->exists()
        );

        // activeForDisplay excluye 3 y 4 y muestra solo la sesión Cursando (6)
        $this->assertSame(1, SlotBooking::forStudent(10)->activeForDisplay()->count());
    }

    public function test_fcm_token_stale_scope_identifies_expired_tokens(): void
    {
        FcmToken::create([
            'user_id' => 10,
            'token' => 'fresh_token_123',
            'platform' => 'android',
            'app_version' => '2.0.31+96',
            'last_refreshed_at' => Carbon::now()->subDays(5),
        ]);

        FcmToken::create([
            'user_id' => 10,
            'token' => 'stale_token_456',
            'platform' => 'android',
            'app_version' => '2.0.10+50',
            'last_refreshed_at' => Carbon::now()->subDays(75),
        ]);

        $staleTokens = FcmToken::stale(60)->pluck('token')->all();
        $this->assertSame(['stale_token_456'], $staleTokens);
    }
}
