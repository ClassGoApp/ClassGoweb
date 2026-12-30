<?php

namespace Tests\Unit;

use App\Casts\BookingStatus;
use App\Models\AccountSetting;
use App\Models\FcmToken;
use App\Models\SlotBooking;
use App\Models\User;
use App\Services\BookingNotificationService;
use App\Services\DirectScheduleRequestService;
use App\Services\FcmService;
use App\Services\GoogleMeetService;
use App\Services\InstantTutoringService;
use App\Services\SlotBookingService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CoreServicesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'mail.from.admin' => 'admin@classgo.test',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $schema = Schema::connection('sqlite');

        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password')->default('secret');
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamps();
        });

        $schema->create('profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('image')->nullable();
            $table->decimal('price', 10, 2)->default(15.00);
            $table->softDeletes();
            $table->timestamps();
        });

        $schema->create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        $schema->create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        $schema->create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        $schema->create('user_subject', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('subject_id');
        });

        $schema->create('slot_bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('tutor_id');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('user_subject_slot_id')->nullable();
            $table->decimal('session_fee', 10, 2)->default(0);
            $table->timestamp('start_time')->nullable();
            $table->timestamp('end_time')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->string('meeting_link')->nullable();
            $table->tinyInteger('status')->default(BookingStatus::ACCEPTED);
            $table->longText('meta_data')->nullable();
        });

        $schema->create('payment_slot_bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('slot_booking_id');
            $table->string('image_url')->nullable();
            $table->timestamps();
        });

        $schema->create('account_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('meta_key');
            $table->longText('meta_value')->nullable();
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

        $schema->create('tutor_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('tutor_id');
            $table->unsignedBigInteger('subject_id');
            $table->string('status', 30)->default('pending');
            $table->date('current_date');
            $table->string('current_time', 50);
            $table->string('current_duration', 50);
            $table->text('note')->nullable();
            $table->string('student_token', 64)->unique();
            $table->string('tutor_token', 64)->unique();
            $table->timestamps();
        });
    }

    public function test_calculate_price_for_range_scales_by_20_min_blocks_and_coupons(): void
    {
        $start = Carbon::parse('2026-12-20 14:00:00');

        $b20 = SlotBookingService::calculatePriceForRange(15.0, $start, $start->copy()->addMinutes(20));
        $this->assertSame(1, $b20['blocks']);
        $this->assertSame(15.0, $b20['base_price']);
        $this->assertSame(15.0, $b20['final_price']);
        $this->assertFalse($b20['is_free']);

        $b60 = SlotBookingService::calculatePriceForRange(15.0, $start, $start->copy()->addMinutes(60));
        $this->assertSame(3, $b60['blocks']);
        $this->assertSame(45.0, $b60['base_price']);
        $this->assertSame(45.0, $b60['final_price']);

        $bHalfOff = SlotBookingService::calculatePriceForRange(20.0, $start, $start->copy()->addMinutes(40), 50.0);
        $this->assertSame(2, $bHalfOff['blocks']);
        $this->assertSame(40.0, $bHalfOff['base_price']);
        $this->assertSame(20.0, $bHalfOff['final_price']);
        $this->assertFalse($bHalfOff['is_free']);

        $bFree = SlotBookingService::calculatePriceForRange(20.0, $start, $start->copy()->addMinutes(60), 100.0);
        $this->assertSame(0.0, $bFree['final_price']);
        $this->assertTrue($bFree['is_free']);
    }

    public function test_find_schedule_conflict_enforces_rule_d1_for_student_and_tutor(): void
    {
        $start = Carbon::parse('2026-12-20 15:00:00');
        $end = Carbon::parse('2026-12-20 15:40:00');

        // Estados no bloqueantes (3 = No completado, 4 = Rechazado, 5 = Completado) NUNCA bloquean
        foreach ([BookingStatus::NOT_COMPLETED, BookingStatus::REJECTED, BookingStatus::COMPLETED] as $status) {
            DB::table('slot_bookings')->insert([
                'student_id' => 10,
                'tutor_id' => 20,
                'start_time' => '2026-12-20 15:00:00',
                'end_time' => '2026-12-20 15:20:00',
                'status' => $status,
            ]);
        }

        $this->assertNull(SlotBookingService::findScheduleConflict(20, 10, $start, $end));

        // Tutor ocupado en estado Cursando (6)
        $tutorBookingId = DB::table('slot_bookings')->insertGetId([
            'student_id' => 99,
            'tutor_id' => 20,
            'start_time' => '2026-12-20 15:20:00',
            'end_time' => '2026-12-20 16:00:00',
            'status' => BookingStatus::IN_PROGRESS,
        ]);

        $tutorConflict = SlotBookingService::findScheduleConflict(20, 10, $start, $end);
        $this->assertNotNull($tutorConflict);
        $this->assertSame('tutor', $tutorConflict['party']);
        $this->assertSame($tutorBookingId, $tutorConflict['booking_id']);
        $this->assertSame('16:00', $tutorConflict['busy_until']);

        // Estudiante ocupado en estado Pendiente (2) tiene prioridad de mensaje sobre tutor
        $studentBookingId = DB::table('slot_bookings')->insertGetId([
            'student_id' => 10,
            'tutor_id' => 30,
            'start_time' => '2026-12-20 14:40:00',
            'end_time' => '2026-12-20 15:30:00',
            'status' => BookingStatus::PENDING,
        ]);

        $studentConflict = SlotBookingService::findScheduleConflict(20, 10, $start, $end);
        $this->assertNotNull($studentConflict);
        $this->assertSame('student', $studentConflict['party']);
        $this->assertSame($studentBookingId, $studentConflict['booking_id']);
        $this->assertSame('15:30', $studentConflict['busy_until']);
        $this->assertStringContainsString('15:30', $studentConflict['message']);

        // Excluir el mismo booking permite actualizar sin autocolisión
        $withoutStudentBooking = SlotBookingService::findScheduleConflict(30, 10, $start, $end, $studentBookingId);
        $this->assertNull($withoutStudentBooking);
    }

    public function test_generarlink_uses_real_duration_and_unique_corporate_fallback(): void
    {
        $tutor = User::create(['email' => 'tutor_meet@classgo.test']);

        $booking = new SlotBooking([
            'student_id' => 1,
            'tutor_id' => $tutor->id,
            'start_time' => '2026-12-20 14:00:00',
            'end_time' => '2026-12-20 15:00:00', // 60 min reales
            'status' => BookingStatus::ACCEPTED,
        ]);

        // Caso 1: Calendario del tutor responde OK con duración de 60 minutos
        $meetMock = Mockery::mock(GoogleMeetService::class);
        $meetMock->shouldReceive('createMeetingPorTutord')
            ->once()
            ->withArgs(function (array $data, User $u) use ($tutor) {
                return $u->id === $tutor->id && ($data['duration'] ?? null) === 60;
            })
            ->andReturn('https://meet.google.com/abc-defg-hij');
        $this->app->instance(GoogleMeetService::class, $meetMock);

        $service = new SlotBookingService();
        $this->assertSame('https://meet.google.com/abc-defg-hij', $service->generarlink($booking));

        // Caso 2: Calendario del tutor falla (invalid_grant) -> fallback corporativo único (NO upy-mxim-nrm)
        $meetFallbackMock = Mockery::mock(GoogleMeetService::class);
        $meetFallbackMock->shouldReceive('createMeetingPorTutord')
            ->once()
            ->andThrow(new \RuntimeException('invalid_grant'));
        $meetFallbackMock->shouldReceive('createMeetingConCredencialesApi')
            ->once()
            ->withArgs(fn (array $data) => ($data['duration'] ?? null) === 60)
            ->andReturn('https://meet.google.com/uniq-corp-room');
        $this->app->instance(GoogleMeetService::class, $meetFallbackMock);

        $fallbackLink = $service->generarlink($booking);
        $this->assertSame('https://meet.google.com/uniq-corp-room', $fallbackLink);
        $this->assertStringNotContainsString('upy-mxim-nrm', (string) $fallbackLink);
    }

    public function test_get_tutor_google_calendar_status_detects_missing_ok_and_needs_reconnect(): void
    {
        $this->assertSame('missing', SlotBookingService::getTutorGoogleCalendarStatus(500));

        AccountSetting::create([
            'user_id' => 500,
            'meta_key' => 'google_access_token',
            'meta_value' => ['data' => ['access_token' => 'abc', 'refresh_token' => 'ref-123']],
        ]);
        $this->assertSame('ok', SlotBookingService::getTutorGoogleCalendarStatus(500));

        AccountSetting::create([
            'user_id' => 500,
            'meta_key' => 'google_calendar_needs_reconnect',
            'meta_value' => ['needs_reconnect' => true],
        ]);
        $this->assertSame('needs_reconnect', SlotBookingService::getTutorGoogleCalendarStatus(500));
    }

    public function test_fcm_classify_exception_maps_google_http_v1_error_codes(): void
    {
        $c1 = FcmService::classifyException(new \RuntimeException('SENDER_ID_MISMATCH for project'));
        $this->assertSame('SENDER_ID_MISMATCH', $c1['code']);
        $this->assertTrue($c1['remove_token']);

        $c2 = FcmService::classifyException(new \RuntimeException('Requested entity was not found.'));
        $this->assertSame('UNREGISTERED', $c2['code']);
        $this->assertTrue($c2['remove_token']);

        $c3 = FcmService::classifyException(new \RuntimeException('The registration token is not a valid FCM registration token'));
        $this->assertSame('INVALID_ARGUMENT', $c3['code']);
        $this->assertTrue($c3['remove_token']);

        $c4 = FcmService::classifyException(new \RuntimeException('QUOTA_EXCEEDED'));
        $this->assertSame('QUOTA_EXCEEDED', $c4['code']);
        $this->assertFalse($c4['remove_token']);

        $c5 = FcmService::classifyException(new \RuntimeException('Service unavailable, request timed out'));
        $this->assertSame('UNAVAILABLE', $c5['code']);
        $this->assertFalse($c5['remove_token']);
    }

    public function test_booking_notification_service_normalizes_lowercase_status_and_includes_screen(): void
    {
        Mail::fake();

        $tutor = User::create(['email' => 'tutor_notif@classgo.test']);
        $student = User::create(['email' => 'student_notif@classgo.test']);
        // Sin filas en profiles a propósito para certificar null-safety

        FcmToken::create(['user_id' => $tutor->id, 'token' => 'tok_tutor_1']);
        FcmToken::create(['user_id' => $student->id, 'token' => 'tok_student_1']);

        $booking = SlotBooking::create([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'start_time' => '2026-12-20 16:00:00',
            'end_time' => '2026-12-20 16:20:00',
            'status' => BookingStatus::ACCEPTED,
        ]);

        $capturedPayloads = [];
        $fcmMock = Mockery::mock(FcmService::class);
        $fcmMock->shouldReceive('sendNotificationToTokens')
            ->times(3)
            ->andReturnUsing(function (array $tokens, string $title, string $body, array $data) use (&$capturedPayloads) {
                $capturedPayloads[] = $data;
                return array_map(fn ($t) => ['token' => $t, 'success' => true, 'remove_token' => false], $tokens);
            });
        $this->app->instance(FcmService::class, $fcmMock);

        $service = new BookingNotificationService();
        // Probar string minúscula (bug clásico de SlotBookingAdminController)
        $service->handleStatusChangeNotification($booking, 'pendiente', 'aceptado');
        $service->handleStatusChangeNotification($booking, 'aceptado', 'cursando');

        $this->assertCount(3, $capturedPayloads);
        foreach ($capturedPayloads as $payload) {
            $this->assertSame('booking_detail', $payload['screen'] ?? null);
            $this->assertSame((string) $booking->id, $payload['booking_id'] ?? null);
        }
        $this->assertSame('booking_accepted', $capturedPayloads[0]['type']);
        $this->assertSame('booking_accepted', $capturedPayloads[1]['type']);
        $this->assertSame('booking_cursando', $capturedPayloads[2]['type']);
    }

    public function test_complete_slot_bookings_closes_both_accepted_and_cursando_safely(): void
    {
        Mail::fake();

        $tutorWithoutProfile = User::create(['email' => 'tutor_noprofile@classgo.test']);

        $pastAccepted = SlotBooking::create([
            'student_id' => 1,
            'tutor_id' => $tutorWithoutProfile->id,
            'start_time' => now()->subMinutes(40)->toDateTimeString(),
            'end_time' => now()->subMinutes(10)->toDateTimeString(),
            'status' => BookingStatus::ACCEPTED,
        ]);

        $pastCursando = SlotBooking::create([
            'student_id' => 1,
            'tutor_id' => $tutorWithoutProfile->id,
            'start_time' => now()->subMinutes(35)->toDateTimeString(),
            'end_time' => now()->subMinutes(5)->toDateTimeString(),
            'status' => BookingStatus::IN_PROGRESS,
        ]);

        $pastPending = SlotBooking::create([
            'student_id' => 1,
            'tutor_id' => $tutorWithoutProfile->id,
            'start_time' => now()->subMinutes(35)->toDateTimeString(),
            'end_time' => now()->subMinutes(5)->toDateTimeString(),
            'status' => BookingStatus::PENDING,
        ]);

        $futureAccepted = SlotBooking::create([
            'student_id' => 1,
            'tutor_id' => $tutorWithoutProfile->id,
            'start_time' => now()->addMinutes(10)->toDateTimeString(),
            'end_time' => now()->addMinutes(30)->toDateTimeString(),
            'status' => BookingStatus::ACCEPTED,
        ]);

        $exitCode = Artisan::call('app:complete-slot-bookings');
        $this->assertSame(0, $exitCode);

        $this->assertSame(BookingStatus::COMPLETED, (int) DB::table('slot_bookings')->where('id', $pastAccepted->id)->value('status'));
        $this->assertSame(BookingStatus::COMPLETED, (int) DB::table('slot_bookings')->where('id', $pastCursando->id)->value('status'));
        $this->assertSame(BookingStatus::PENDING, (int) DB::table('slot_bookings')->where('id', $pastPending->id)->value('status'));
        $this->assertSame(BookingStatus::ACCEPTED, (int) DB::table('slot_bookings')->where('id', $futureAccepted->id)->value('status'));
    }

    public function test_prune_stale_fcm_tokens_command_deletes_only_old_tokens(): void
    {
        DB::table('fcm_tokens')->insert([
            [
                'user_id' => 1,
                'token' => 'stale_tok_90d',
                'last_refreshed_at' => now()->subDays(90),
                'created_at' => now()->subDays(90),
                'updated_at' => now()->subDays(90),
            ],
            [
                'user_id' => 1,
                'token' => 'fresh_tok_2d',
                'last_refreshed_at' => now()->subDays(2),
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ],
        ]);

        $exitCode = Artisan::call('fcm:prune-stale', ['--days' => 60]);
        $this->assertSame(0, $exitCode);

        $this->assertDatabaseMissing('fcm_tokens', ['token' => 'stale_tok_90d']);
        $this->assertDatabaseHas('fcm_tokens', ['token' => 'fresh_tok_2d']);
    }

    public function test_direct_schedule_request_service_lifecycle_listing_and_token_resolution(): void
    {
        $this->assertTrue(DirectScheduleRequestService::canMutateStatus('pending'));
        $this->assertTrue(DirectScheduleRequestService::canMutateStatus('countered_by_tutor'));
        $this->assertTrue(DirectScheduleRequestService::canMutateStatus('countered_by_student'));
        $this->assertFalse(DirectScheduleRequestService::canMutateStatus('accepted'));
        $this->assertFalse(DirectScheduleRequestService::canMutateStatus('rejected'));
        $this->assertFalse(DirectScheduleRequestService::canMutateStatus('paid'));

        $tutor = User::create(['email' => 'tutor_dr@classgo.test']);
        $student = User::create(['email' => 'student_dr@classgo.test']);

        DB::table('profiles')->insert([
            ['user_id' => $tutor->id, 'first_name' => 'Ana', 'last_name' => 'Tutor', 'price' => 25.00],
            ['user_id' => $student->id, 'first_name' => 'Luis', 'last_name' => 'Alumno', 'price' => 0],
        ]);

        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Cálculo I']);
        $acceptedDate = now('America/La_Paz')->addDays(2)->toDateString();
        $paidDate = now('America/La_Paz')->addDays(3)->toDateString();

        DB::table('tutor_requests')->insert([
            [
                'student_id' => $student->id,
                'tutor_id' => $tutor->id,
                'subject_id' => $subjectId,
                'status' => 'accepted',
                'current_date' => $acceptedDate,
                'current_time' => '14:00',
                'current_duration' => '1 hora',
                'note' => 'Derivadas',
                'student_token' => 'stu_tok_accepted_1',
                'tutor_token' => 'tut_tok_accepted_1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'student_id' => $student->id,
                'tutor_id' => $tutor->id,
                'subject_id' => $subjectId,
                'status' => 'paid',
                'current_date' => $paidDate,
                'current_time' => '16:00',
                'current_duration' => '20 min',
                'note' => 'Integrales',
                'student_token' => 'stu_tok_paid_2',
                'tutor_token' => 'tut_tok_paid_2',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $service = new DirectScheduleRequestService();

        // Listado para estudiante: no filtra tutor_token y calcula precio por 3 bloques (60 min * 25 = 75)
        $studentList = $service->listForUser($student, 'student');
        $this->assertCount(2, $studentList);
        $acceptedItem = $studentList->firstWhere('status', 'accepted');
        $this->assertSame('stu_tok_accepted_1', $acceptedItem->token);
        $this->assertFalse(property_exists($acceptedItem, 'tutor_token'));
        $this->assertTrue($acceptedItem->can_pay);
        $this->assertSame(60, $acceptedItem->duration_minutes);
        $this->assertSame(75.0, $acceptedItem->estimated_price);

        // Listado para tutor: no filtra student_token y excluye 'paid' de la bandeja activa
        $tutorList = $service->listForUser($tutor, 'tutor');
        $this->assertCount(1, $tutorList);
        $this->assertSame('tut_tok_accepted_1', $tutorList->first()->token);
        $this->assertFalse(property_exists($tutorList->first(), 'student_token'));

        // Resolución de horario para pago directo (sin requerir slot previo del tutor)
        $resolved = $service->resolveBookingScheduleFromToken('stu_tok_accepted_1', $student->id);
        $this->assertTrue($resolved['ok']);
        $this->assertSame($tutor->id, $resolved['tutor_id']);
        $this->assertSame(60, $resolved['duration_minutes']);
        $this->assertSame("{$acceptedDate} 14:00:00", $resolved['start_at']->toDateTimeString());
        $this->assertSame("{$acceptedDate} 15:00:00", $resolved['end_at']->toDateTimeString());

        // Protecciones de seguridad y estado
        $forbidden = $service->resolveBookingScheduleFromToken('stu_tok_accepted_1', 9999);
        $this->assertFalse($forbidden['ok']);
        $this->assertSame(403, $forbidden['http_status']);

        $alreadyPaid = $service->resolveBookingScheduleFromToken('stu_tok_paid_2', $student->id);
        $this->assertFalse($alreadyPaid['ok']);
        $this->assertSame(409, $alreadyPaid['http_status']);
    }

    public function test_instant_tutoring_service_separates_direct_and_broadcast_and_respects_rule_d1(): void
    {
        $this->assertSame(InstantTutoringService::MODE_BROADCAST, InstantTutoringService::resolveMode(null));
        $this->assertSame(InstantTutoringService::MODE_BROADCAST, InstantTutoringService::resolveMode(0));
        $this->assertSame(InstantTutoringService::MODE_DIRECT, InstantTutoringService::resolveMode(42));

        $tutorRoleId = DB::table('roles')->insertGetId(['name' => 'tutor', 'guard_name' => 'web']);
        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Física']);

        $freeTutor = User::create(['email' => 'free_tutor@classgo.test', 'terms_accepted_at' => now()]);
        $busyTutor = User::create(['email' => 'busy_tutor@classgo.test', 'terms_accepted_at' => now()]);
        $student = User::create(['email' => 'student_inst@classgo.test', 'terms_accepted_at' => now()]);

        foreach ([$freeTutor, $busyTutor] as $t) {
            DB::table('model_has_roles')->insert([
                'role_id' => $tutorRoleId,
                'model_type' => User::class,
                'model_id' => $t->id,
            ]);
            DB::table('user_subject')->insert([
                'user_id' => $t->id,
                'subject_id' => $subjectId,
            ]);
        }

        $now = Carbon::parse('2026-12-20 18:00:00');

        // freeTutor solo tiene una reserva No completada (3) y una Rechazada (4) -> NO debe bloquear
        DB::table('slot_bookings')->insert([
            [
                'student_id' => $student->id,
                'tutor_id' => $freeTutor->id,
                'start_time' => $now->copy()->subMinutes(5)->toDateTimeString(),
                'end_time' => $now->copy()->addMinutes(15)->toDateTimeString(),
                'booked_at' => $now->copy()->subMinutes(10)->toDateTimeString(),
                'status' => BookingStatus::NOT_COMPLETED,
            ],
            [
                'student_id' => $student->id,
                'tutor_id' => $freeTutor->id,
                'start_time' => $now->copy()->subMinutes(2)->toDateTimeString(),
                'end_time' => $now->copy()->addMinutes(18)->toDateTimeString(),
                'booked_at' => $now->copy()->subMinutes(2)->toDateTimeString(),
                'status' => BookingStatus::REJECTED,
            ],
        ]);

        // busyTutor tiene una tutoría en estado Cursando (6) -> SÍ debe bloquear
        DB::table('slot_bookings')->insert([
            'student_id' => 999,
            'tutor_id' => $busyTutor->id,
            'start_time' => $now->copy()->subMinutes(5)->toDateTimeString(),
            'end_time' => $now->copy()->addMinutes(15)->toDateTimeString(),
            'booked_at' => $now->copy()->subMinutes(6)->toDateTimeString(),
            'status' => BookingStatus::IN_PROGRESS,
        ]);

        $service = new InstantTutoringService();

        // Estudiante NO bloqueado por sus reservas 3/4
        $this->assertNull($service->findOngoingStudentClass($student->id, $now));

        // Modo Directo con tutor libre -> OK, batch_size = 1
        $directOk = $service->resolveCandidateTutorIds($subjectId, $freeTutor->id, null, $now);
        $this->assertTrue($directOk['ok']);
        $this->assertSame(InstantTutoringService::MODE_DIRECT, $directOk['mode']);
        $this->assertSame([$freeTutor->id], $directOk['tutor_ids']);
        $this->assertSame(1, $directOk['batch_size']);

        // Modo Directo con tutor en estado Cursando (6) -> 409 tutor_busy
        $directBusy = $service->resolveCandidateTutorIds($subjectId, $busyTutor->id, null, $now);
        $this->assertFalse($directBusy['ok']);
        $this->assertSame(409, $directBusy['http_status']);
        $this->assertSame('tutor_busy', $directBusy['code']);

        // Modo Broadcast -> devuelve solo freeTutor (excluye busyTutor en Cursando), batch_size = 30
        $broadcast = $service->resolveCandidateTutorIds($subjectId, null, null, $now);
        $this->assertTrue($broadcast['ok']);
        $this->assertSame(InstantTutoringService::MODE_BROADCAST, $broadcast['mode']);
        $this->assertSame([$freeTutor->id], $broadcast['tutor_ids']);
        $this->assertSame(30, $broadcast['batch_size']);

        // Si el estudiante entra en estado Cursando (6), findOngoingStudentClass sí lo detecta
        DB::table('slot_bookings')->insert([
            'student_id' => $student->id,
            'tutor_id' => $freeTutor->id,
            'start_time' => $now->copy()->subMinutes(1)->toDateTimeString(),
            'end_time' => $now->copy()->addMinutes(19)->toDateTimeString(),
            'booked_at' => $now->copy()->subMinutes(2)->toDateTimeString(),
            'status' => BookingStatus::IN_PROGRESS,
        ]);

        $ongoing = $service->findOngoingStudentClass($student->id, $now);
        $this->assertNotNull($ongoing);
        $this->assertSame($freeTutor->id, (int) $ongoing->tutor_id);
    }

    public function test_fcm_local_guardrail_blocks_production_topics_only_in_local_env(): void
    {
        $this->assertTrue(FcmService::isTopicBlockedInCurrentEnv('mass_notification', 'local'));
        $this->assertTrue(FcmService::isTopicBlockedInCurrentEnv('tutor', 'local'));
        $this->assertFalse(FcmService::isTopicBlockedInCurrentEnv('qa_custom_topic', 'local'));
        $this->assertFalse(FcmService::isTopicBlockedInCurrentEnv('mass_notification', 'production'));
        $this->assertFalse(FcmService::isTopicBlockedInCurrentEnv('mass_notification', 'staging'));
    }

    public function test_direct_schedule_request_auto_expires_outdated_proposals_as_rejected(): void
    {
        $tutor = User::create(['email' => 'tut_exp@classgo.test']);
        $student = User::create(['email' => 'stu_exp@classgo.test']);
        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Contabilidad']);

        $pastDate = now('America/La_Paz')->subMonths(4)->toDateString(); // ej. agosto
        $futureDate = now('America/La_Paz')->addDays(2)->toDateString();

        $pastPendingId = DB::table('tutor_requests')->insertGetId([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => DirectScheduleRequestService::STATUS_PENDING,
            'current_date' => $pastDate,
            'current_time' => '10:00 AM - 10:20 AM',
            'current_duration' => '20 minutos',
            'student_token' => 'stu_exp_past_pending',
            'tutor_token' => 'tut_exp_past_pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pastAcceptedId = DB::table('tutor_requests')->insertGetId([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => DirectScheduleRequestService::STATUS_ACCEPTED,
            'current_date' => $pastDate,
            'current_time' => '11:00 AM - 11:20 AM',
            'current_duration' => '20 minutos',
            'student_token' => 'stu_exp_past_accepted',
            'tutor_token' => 'tut_exp_past_accepted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pastPaidId = DB::table('tutor_requests')->insertGetId([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => DirectScheduleRequestService::STATUS_PAID,
            'current_date' => $pastDate,
            'current_time' => '12:00 PM - 12:20 PM',
            'current_duration' => '20 minutos',
            'student_token' => 'stu_exp_past_paid',
            'tutor_token' => 'tut_exp_past_paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $futurePendingId = DB::table('tutor_requests')->insertGetId([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => DirectScheduleRequestService::STATUS_PENDING,
            'current_date' => $futureDate,
            'current_time' => '15:00 - 15:40',
            'current_duration' => '40 minutos',
            'student_token' => 'stu_exp_future',
            'tutor_token' => 'tut_exp_future',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = new DirectScheduleRequestService();

        // Al listar para el tutor, caduca automáticamente las viejas en BD y solo devuelve la futura
        $tutorList = $service->listForUser($tutor, 'tutor');
        $this->assertCount(1, $tutorList);
        $this->assertSame($futurePendingId, $tutorList->first()->id);

        // Estados persistidos en BD: pasadas abiertas -> rejected, paid -> intacta, futura -> intacta
        $this->assertSame(DirectScheduleRequestService::STATUS_REJECTED, DB::table('tutor_requests')->where('id', $pastPendingId)->value('status'));
        $this->assertSame(DirectScheduleRequestService::STATUS_REJECTED, DB::table('tutor_requests')->where('id', $pastAcceptedId)->value('status'));
        $this->assertSame(DirectScheduleRequestService::STATUS_PAID, DB::table('tutor_requests')->where('id', $pastPaidId)->value('status'));
        $this->assertSame(DirectScheduleRequestService::STATUS_PENDING, DB::table('tutor_requests')->where('id', $futurePendingId)->value('status'));

        // No permite pagar una propuesta vencida por token
        $payAttempt = $service->resolveBookingScheduleFromToken('stu_exp_past_accepted', $student->id);
        $this->assertFalse($payAttempt['ok']);
        $this->assertSame(422, $payAttempt['http_status']);

        // Comando artisan tutor-requests:expire ejecuta en verde
        $this->assertSame(0, Artisan::call('tutor-requests:expire'));
    }

    public function test_google_meet_attendees_normalization_and_generarlink_passes_student_and_tutor(): void
    {
        $normalized = GoogleMeetService::normalizeAttendees([
            '  Estudiante@Gmail.com ',
            'estudiante@gmail.com',
            'invalido',
            '',
            null,
            'Tutor@ClassGo.com',
        ]);
        $this->assertSame([
            ['email' => 'estudiante@gmail.com'],
            ['email' => 'tutor@classgo.com'],
        ], $normalized);

        $tutor = User::create(['email' => 'gabriel@classgo.test']);
        $student = User::create(['email' => 'alumno@gmail.com']);
        $booking = (object) [
            'tutor_id' => $tutor->id,
            'student_id' => $student->id,
            'start_time' => '2026-12-30 15:00:00',
            'end_time' => '2026-12-30 15:40:00',
        ];

        $capturedTutorAttendees = null;
        $capturedFallbackAttendees = null;

        $meetMock = Mockery::mock(GoogleMeetService::class);
        $meetMock->shouldReceive('createMeetingPorTutord')
            ->once()
            ->andReturnUsing(function (array $data) use (&$capturedTutorAttendees) {
                $capturedTutorAttendees = $data['attendees'] ?? [];
                throw new \RuntimeException('Calendar disconnected');
            });
        $meetMock->shouldReceive('createMeetingConCredencialesApi')
            ->once()
            ->andReturnUsing(function (array $data) use (&$capturedFallbackAttendees) {
                $capturedFallbackAttendees = $data['attendees'] ?? [];
                return 'https://meet.google.com/xyz-uvwx-yz1';
            });
        $this->app->instance(GoogleMeetService::class, $meetMock);

        $link = (new SlotBookingService())->generarlink($booking);
        $this->assertSame('https://meet.google.com/xyz-uvwx-yz1', $link);
        $this->assertSame(['alumno@gmail.com'], $capturedTutorAttendees);
        $this->assertSame(['gabriel@classgo.test', 'alumno@gmail.com'], $capturedFallbackAttendees);
    }
}
