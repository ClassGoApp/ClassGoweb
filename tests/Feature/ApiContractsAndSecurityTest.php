<?php

namespace Tests\Feature;

use App\Casts\BookingStatus;
use App\Models\AccountSetting;
use App\Models\FcmToken;
use App\Models\SlotBooking;
use App\Models\SlotPayment;
use App\Models\User;
use App\Services\BookingNotificationService;
use App\Services\FcmService;
use App\Services\SlotBookingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class ApiContractsAndSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'mail.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        // Compatibilidad CONCAT para consultas de negociación en SQLite
        DB::connection('sqlite')->getPdo()->sqliteCreateFunction('CONCAT', function (...$args) {
            return implode('', array_map(fn ($v) => (string) ($v ?? ''), $args));
        });

        $this->createSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function createSchema(): void
    {
        $schema = Schema::connection('sqlite');

        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->tinyInteger('status')->default(1);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('fcm_token')->nullable();
            $table->boolean('available_for_tutoring')->default(0);
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamps();
        });

        $schema->create('profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('image')->nullable();
            $table->decimal('price', 10, 2)->default(20.00);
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

        $schema->create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });

        $schema->create('user_subject', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('subject_id');
            $table->string('status')->default('active');
        });

        $schema->create('user_subject_slots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('duracion')->default('20 minutos');
            $table->timestamps();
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

        $schema->create('slot_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('slot_booking_id');
            $table->date('payment_date');
            $table->string('payment_method');
            $table->decimal('amount', 10, 2);
            $table->tinyInteger('status')->default(SlotPayment::STATUS_PENDIENTE);
            $table->text('message')->nullable();
            $table->string('receipt_pdf')->nullable();
            $table->timestamps();
        });

        $schema->create('payment_slot_bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('slot_booking_id');
            $table->text('image_url');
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

        $schema->create('email_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('target_tutor_id')->nullable();
            $table->string('status')->default('running');
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('batch_size')->default(1);
            $table->timestamp('expires_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedBigInteger('last_tutor_id')->default(0);
            $table->unsignedBigInteger('accepted_user_id')->nullable();
            $table->unsignedBigInteger('accepted_item_id')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->timestamps();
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

        $schema->create('account_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('meta_key');
            $table->longText('meta_value')->nullable();
        });

        $schema->create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        $schema->create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'guard_name' => 'web'],
            ['id' => 2, 'name' => 'tutor', 'guard_name' => 'web'],
            ['id' => 3, 'name' => 'student', 'guard_name' => 'web'],
        ]);
    }

    private function makeUser(string $email, string $role, float $price = 20.00): User
    {
        $user = User::create([
            'email' => $email,
            'password' => bcrypt('Secret123!'),
            'terms_accepted_at' => now(),
        ]);
        $user->assignRole($role);

        DB::table('profiles')->insert([
            'user_id' => $user->id,
            'first_name' => ucfirst($role),
            'last_name' => (string) $user->id,
            'price' => $price,
        ]);

        return $user;
    }

    public function test_sensitive_api_routes_reject_unauthenticated_requests_with_401(): void
    {
        $this->postJson('/api/slot-bookings', [])->assertStatus(401);
        $this->getJson('/api/tutor-requests')->assertStatus(401);
        $this->postJson('/api/tutor/slots', [])->assertStatus(401);
        $this->deleteJson('/api/tutor/slots', [])->assertStatus(401);
        $this->postJson('/api/booking/change-to-cursando', ['booking_id' => 1])->assertStatus(401);
        $this->postJson('/api/booking/change-to-aceptado', ['booking_id' => 1])->assertStatus(401);
        $this->postJson('/api/qr-payout-methods', [])->assertStatus(401);
        $this->postJson('/api/notify-massive', ['title' => 'x', 'body' => 'y'])->assertStatus(401);
        $this->postJson('/api/notify-tutors', ['title' => 'x', 'body' => 'y'])->assertStatus(401);
        $this->putJson('/api/user/1/tutoring-availability', ['available_for_tutoring' => 1])->assertStatus(401);
    }

    public function test_notify_massive_rejects_non_admin_users_with_403(): void
    {
        $student = $this->makeUser('stu_sec@classgo.test', 'student');
        $tutor = $this->makeUser('tut_sec@classgo.test', 'tutor');

        $payload = ['title' => 'Spam', 'body' => 'No permitido'];

        $this->actingAs($student, 'sanctum')
            ->postJson('/api/notify-massive', $payload)
            ->assertStatus(403);

        $this->actingAs($tutor, 'sanctum')
            ->postJson('/api/notify-tutors', array_merge($payload, ['type' => 'x', 'screen' => 'y']))
            ->assertStatus(403);
    }

    public function test_student_cannot_create_tutor_slots_and_tutor_only_creates_own_slots(): void
    {
        $student = $this->makeUser('stu_slot@classgo.test', 'student');
        $tutorA = $this->makeUser('tut_a@classgo.test', 'tutor');
        $tutorB = $this->makeUser('tut_b@classgo.test', 'tutor');
        $tomorrow = now()->addDay()->toDateString();

        // Estudiante nunca puede crear slots de un tutor
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/tutor/slots', [
                'user_id' => $tutorA->id,
                'date' => $tomorrow,
                'start_time' => '10:00',
                'end_time' => '11:00',
            ])
            ->assertStatus(403);

        // Tutor A no puede crear slots para Tutor B
        $this->actingAs($tutorA, 'sanctum')
            ->postJson('/api/tutor/slots', [
                'user_id' => $tutorB->id,
                'date' => $tomorrow,
                'start_time' => '10:00',
                'end_time' => '11:00',
            ])
            ->assertStatus(403);

        // Tutor A sí puede crear sus propios slots
        $this->actingAs($tutorA, 'sanctum')
            ->postJson('/api/tutor/slots', [
                'user_id' => $tutorA->id,
                'date' => $tomorrow,
                'start_time' => '10:00',
                'end_time' => '11:00',
            ])
            ->assertStatus(201)
            ->assertJson(['success' => true]);
    }

    public function test_store_slot_booking_scales_price_and_accepts_direct_token_without_slot_id(): void
    {
        Mail::fake();

        $tutor = $this->makeUser('tut_price@classgo.test', 'tutor', 20.00);
        $student = $this->makeUser('stu_price@classgo.test', 'student', 0.00);
        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Álgebra']);
        DB::table('user_subject')->insert([
            'user_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => 'active',
        ]);

        $tomorrow = now()->addDay()->toDateString();
        DB::table('tutor_requests')->insert([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => 'accepted',
            'current_date' => $tomorrow,
            'current_time' => '14:00',
            'current_duration' => '1 hora', // 60 min = 3 bloques * Bs. 20 = Bs. 60
            'student_token' => 'stu_direct_token_60m',
            'tutor_token' => 'tut_direct_token_60m',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mockSlot = Mockery::mock(SlotBookingService::class);
        $mockSlot->shouldReceive('generarlink')->once()->andReturn('https://meet.google.com/dir-ect6-0min');
        $this->app->instance(SlotBookingService::class, $mockSlot);

        $mockNotif = Mockery::mock(BookingNotificationService::class);
        $mockNotif->shouldReceive('handleStatusChangeNotification')->once();
        $this->app->instance(BookingNotificationService::class, $mockNotif);

        // Enviar SOLO tutor_request_token + comprobante (SIN slot_id ni user_subject_slots!)
        $res = $this->actingAs($student, 'sanctum')->post('/api/slot-bookings', [
            'tutor_request_token' => 'stu_direct_token_60m',
            'comprobante' => UploadedFile::fake()->image('voucher.jpg'),
        ]);

        $res->assertStatus(200)->assertJson([
            'success' => true,
            'duration_minutes' => 60,
            'blocks' => 3,
            'session_fee' => 60,
        ]);

        $bookingId = $res->json('booking_id');
        $this->assertDatabaseHas('slot_bookings', [
            'id' => $bookingId,
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'user_subject_slot_id' => null,
            'session_fee' => 60.00,
            'status' => BookingStatus::ACCEPTED,
        ]);
        $this->assertDatabaseHas('slot_payments', [
            'slot_booking_id' => $bookingId,
            'amount' => 60.00,
            'status' => SlotPayment::STATUS_PENDIENTE,
        ]);
        $this->assertDatabaseHas('tutor_requests', [
            'student_token' => 'stu_direct_token_60m',
            'status' => 'paid',
        ]);

        // Limpiar archivo de prueba
        $receiptPath = DB::table('slot_payments')->where('slot_booking_id', $bookingId)->value('receipt_pdf');
        if ($receiptPath) {
            @unlink(public_path('storage/' . $receiptPath));
        }

        // Reintentar pagar el mismo token ya pagado -> 409
        $this->actingAs($student, 'sanctum')
            ->post('/api/slot-bookings', [
                'tutor_request_token' => 'stu_direct_token_60m',
                'comprobante' => UploadedFile::fake()->image('voucher2.jpg'),
            ])
            ->assertStatus(409)
            ->assertJson(['code' => 'request_already_paid']);
    }

    public function test_store_slot_booking_enforces_student_conflict_409_and_ignores_status_3_and_4(): void
    {
        Mail::fake();

        $tutor1 = $this->makeUser('tut1_d1@classgo.test', 'tutor', 15.00);
        $tutor2 = $this->makeUser('tut2_d1@classgo.test', 'tutor', 15.00);
        $student = $this->makeUser('stu_d1@classgo.test', 'student', 0.00);
        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Química']);

        foreach ([$tutor1, $tutor2] as $t) {
            DB::table('user_subject')->insert([
                'user_id' => $t->id,
                'subject_id' => $subjectId,
                'status' => 'active',
            ]);
        }

        $tomorrow = now()->addDay()->toDateString();
        $slot1 = DB::table('user_subject_slots')->insertGetId([
            'user_id' => $tutor1->id,
            'date' => $tomorrow,
            'start_time' => '14:00:00',
            'end_time' => '16:00:00',
        ]);
        $slot2 = DB::table('user_subject_slots')->insertGetId([
            'user_id' => $tutor2->id,
            'date' => $tomorrow,
            'start_time' => '14:00:00',
            'end_time' => '16:00:00',
        ]);

        // Reservas previas No completado (3) y Rechazado (4) a las 14:00 -> NO deben bloquear (Regla D1)
        DB::table('slot_bookings')->insert([
            [
                'student_id' => $student->id,
                'tutor_id' => $tutor1->id,
                'subject_id' => $subjectId,
                'start_time' => "{$tomorrow} 14:00:00",
                'end_time' => "{$tomorrow} 14:20:00",
                'status' => BookingStatus::NOT_COMPLETED,
            ],
            [
                'student_id' => $student->id,
                'tutor_id' => $tutor1->id,
                'subject_id' => $subjectId,
                'start_time' => "{$tomorrow} 14:00:00",
                'end_time' => "{$tomorrow} 14:20:00",
                'status' => BookingStatus::REJECTED,
            ],
        ]);

        $mockSlot = Mockery::mock(SlotBookingService::class)->makePartial();
        $mockSlot->shouldReceive('generarlink')->once()->andReturn('https://meet.google.com/ok1-2345-678');
        $this->app->instance(SlotBookingService::class, $mockSlot);

        $mockNotif = Mockery::mock(BookingNotificationService::class);
        $mockNotif->shouldReceive('handleStatusChangeNotification')->once();
        $this->app->instance(BookingNotificationService::class, $mockNotif);

        // 1) Debe permitir reservar 14:00-14:20 con Tutor 1 sin bloquear por 3 ni 4
        $ok = $this->actingAs($student, 'sanctum')->post('/api/slot-bookings', [
            'tutor_id' => $tutor1->id,
            'subject_id' => $subjectId,
            'slot_id' => "{$slot1}|14:00|14:20",
            'comprobante' => UploadedFile::fake()->image('ok.jpg'),
        ]);
        $ok->assertStatus(200)->assertJson(['success' => true]);

        $receiptPath = DB::table('slot_payments')->where('slot_booking_id', $ok->json('booking_id'))->value('receipt_pdf');
        if ($receiptPath) {
            @unlink(public_path('storage/' . $receiptPath));
        }

        // 2) Intentar reservar OTRO tutor (Tutor 2) a la misma hora 14:00-14:20 -> 409 student_schedule_conflict
        $conflict = $this->actingAs($student, 'sanctum')->post('/api/slot-bookings', [
            'tutor_id' => $tutor2->id,
            'subject_id' => $subjectId,
            'slot_id' => "{$slot2}|14:00|14:20",
            'comprobante' => UploadedFile::fake()->image('conflict.jpg'),
        ]);

        $conflict->assertStatus(409)->assertJson([
            'success' => false,
            'code' => 'student_schedule_conflict',
            'party' => 'student',
            'busy_until' => '14:20',
        ]);

        // 3) POST /api/tutor/{tutor2}/slots-for-date con estudiante autenticado marca student_busy en 14:00 y free sin conflicto en 14:20
        $tomorrowCarbon = now()->addDay();
        $slotsRes = $this->actingAs($student, 'sanctum')->postJson("/api/tutor/{$tutor2->id}/slots-for-date", [
            'year' => $tomorrowCarbon->year,
            'month' => $tomorrowCarbon->month,
        ]);
        $slotsRes->assertStatus(200);
        $daySlots = collect($slotsRes->json("Date.{$tomorrowCarbon->day}") ?? []);
        $slot1400 = $daySlots->firstWhere('time', '14:00');
        $slot1420 = $daySlots->firstWhere('time', '14:20');
        $this->assertNotNull($slot1400);
        $this->assertTrue((bool) ($slot1400['student_busy'] ?? false));
        $this->assertSame('14:20', $slot1400['student_busy_until'] ?? null);
        $this->assertNotNull($slot1420);
        $this->assertFalse((bool) ($slot1420['student_busy'] ?? false));
    }

    public function test_paid_direct_request_cannot_be_mutated_and_inbox_hides_counterpart_tokens(): void
    {
        $tutor = $this->makeUser('tut_inbox@classgo.test', 'tutor', 25.00);
        $student = $this->makeUser('stu_inbox@classgo.test', 'student', 0.00);
        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Programación']);

        $tomorrow = now()->addDay()->toDateString();
        DB::table('tutor_requests')->insert([
            [
                'student_id' => $student->id,
                'tutor_id' => $tutor->id,
                'subject_id' => $subjectId,
                'status' => 'paid',
                'current_date' => $tomorrow,
                'current_time' => '10:00',
                'current_duration' => '20 min',
                'student_token' => 'stu_paid_tok_1',
                'tutor_token' => 'tut_paid_tok_1',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'student_id' => $student->id,
                'tutor_id' => $tutor->id,
                'subject_id' => $subjectId,
                'status' => 'pending',
                'current_date' => $tomorrow,
                'current_time' => '11:00',
                'current_duration' => '40 min',
                'student_token' => 'stu_pend_tok_2',
                'tutor_token' => 'tut_pend_tok_2',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Ninguna mutación permitida cuando status === 'paid'
        $this->postJson('/api/solicitud-clase/tut_paid_tok_1/aceptar')->assertStatus(422);
        $this->postJson('/api/solicitud-clase/tut_paid_tok_1/rechazar')->assertStatus(422);
        $this->postJson('/api/solicitud-clase/tut_paid_tok_1/contraofertar', [
            'counter_date' => $tomorrow,
            'counter_time' => '12:00',
            'counter_duration' => '20 min',
        ])->assertStatus(422);

        $this->assertDatabaseHas('tutor_requests', [
            'tutor_token' => 'tut_paid_tok_1',
            'status' => 'paid',
        ]);

        // GET /api/tutor-requests para Tutor: solo su token y nunca student_token
        $tutorInbox = $this->actingAs($tutor, 'sanctum')->getJson('/api/tutor-requests');
        $tutorInbox->assertStatus(200)->assertJson(['success' => true, 'role' => 'tutor']);
        $tutorItems = $tutorInbox->json('requests');
        $this->assertCount(1, $tutorItems);
        $this->assertSame('tut_pend_tok_2', $tutorItems[0]['token']);
        $this->assertArrayNotHasKey('student_token', $tutorItems[0]);

        // GET /api/tutor-requests para Estudiante: solo su token y nunca tutor_token
        $studentInbox = $this->actingAs($student, 'sanctum')->getJson('/api/tutor-requests');
        $studentInbox->assertStatus(200)->assertJson(['success' => true, 'role' => 'student']);
        $studentItems = $studentInbox->json('requests');
        $this->assertCount(2, $studentItems);
        $this->assertArrayNotHasKey('tutor_token', $studentItems[0]);
    }

    public function test_tutor_availability_requires_google_calendar_to_activate_but_allows_deactivating(): void
    {
        $tutor = $this->makeUser('tut_cal@classgo.test', 'tutor');

        // Sin Google Calendar -> 422 al intentar activar
        $this->actingAs($tutor, 'sanctum')
            ->putJson("/api/user/{$tutor->id}/tutoring-availability", ['available_for_tutoring' => 1])
            ->assertStatus(422)
            ->assertJson([
                'google_calendar_required' => true,
                'google_calendar_status' => 'missing',
            ]);

        // Conectar Google Calendar -> 200 al activar
        AccountSetting::create([
            'user_id' => $tutor->id,
            'meta_key' => 'google_access_token',
            'meta_value' => ['data' => ['access_token' => 'tok', 'refresh_token' => 'ref-ok']],
        ]);

        $this->actingAs($tutor, 'sanctum')
            ->putJson("/api/user/{$tutor->id}/tutoring-availability", ['available_for_tutoring' => 1])
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        // Si caduca (needs_reconnect) -> bloquea activar (422) pero permite desactivar (200)
        AccountSetting::create([
            'user_id' => $tutor->id,
            'meta_key' => 'google_calendar_needs_reconnect',
            'meta_value' => ['needs_reconnect' => true],
        ]);

        $this->actingAs($tutor, 'sanctum')
            ->putJson("/api/user/{$tutor->id}/tutoring-availability", ['available_for_tutoring' => 1])
            ->assertStatus(422)
            ->assertJson(['google_calendar_status' => 'needs_reconnect']);

        $this->actingAs($tutor, 'sanctum')
            ->putJson("/api/user/{$tutor->id}/tutoring-availability", ['available_for_tutoring' => 0])
            ->assertStatus(200);
    }

    public function test_update_fcm_token_persists_metadata_and_ignores_spoofed_user_id(): void
    {
        $realUser = $this->makeUser('real_fcm@classgo.test', 'student');
        $otherUser = $this->makeUser('other_fcm@classgo.test', 'tutor');

        $fcmMock = Mockery::mock(FcmService::class);
        $fcmMock->shouldReceive('subscribeToTopic')->once()->with('mass_notification', 'tok_meta_android_1')->andReturn([]);
        $this->app->instance(FcmService::class, $fcmMock);

        $this->actingAs($realUser, 'sanctum')
            ->postJson('/api/update-fcm-token', [
                'user_id' => $otherUser->id, // intento de suplantación: debe ser ignorado
                'fcm_token' => 'tok_meta_android_1',
                'platform' => 'Android',
                'app_version' => '2.0.32',
            ])
            ->assertStatus(200);

        $row = DB::table('fcm_tokens')->where('token', 'tok_meta_android_1')->first();
        $this->assertNotNull($row);
        $this->assertSame($realUser->id, (int) $row->user_id);
        $this->assertSame('android', $row->platform);
        $this->assertSame('2.0.32', $row->app_version);
        $this->assertNotNull($row->last_refreshed_at);
    }

    public function test_instant_receipt_upload_activates_with_unique_meet_pending_audit_and_post_commit_fcm(): void
    {
        Mail::fake();

        $tutor = $this->makeUser('tut_inst@classgo.test', 'tutor', 30.00);
        $student = $this->makeUser('stu_inst@classgo.test', 'student', 0.00);
        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Inglés']);

        $booking = SlotBooking::create([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'session_fee' => 30.00,
            'start_time' => now()->addMinutes(5)->toDateTimeString(),
            'end_time' => now()->addMinutes(25)->toDateTimeString(),
            'booked_at' => now()->toDateTimeString(),
            'meeting_link' => null,
            'status' => BookingStatus::PENDING,
        ]);

        DB::table('email_batches')->insert([
            'subject_id' => $subjectId,
            'created_by' => $student->id,
            'status' => 'matched',
            'booking_id' => $booking->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $slotMock = Mockery::mock(SlotBookingService::class);
        $slotMock->shouldReceive('generarlink')->once()->andReturn('https://meet.google.com/ins-tant-uniq');
        $this->app->instance(SlotBookingService::class, $slotMock);

        $fcmMock = Mockery::mock(FcmService::class);
        $fcmMock->shouldReceive('sendToUser')
            ->once()
            ->withArgs(function (int $uid, string $title, string $body, array $data) use ($tutor) {
                return $uid === $tutor->id && ($data['type'] ?? '') === 'estudiante_unido_meet';
            })
            ->andReturn([]);
        $this->app->instance(FcmService::class, $fcmMock);

        $res = $this->actingAs($student, 'sanctum')->post("/api/bookings/{$booking->id}/receipt", [
            'comprobante' => UploadedFile::fake()->image('qr_inst.jpg'),
        ]);

        $res->assertStatus(200)->assertJson([
            'ok' => true,
            'booking_status' => BookingStatus::ACCEPTED,
            'meeting_link' => 'https://meet.google.com/ins-tant-uniq',
        ]);

        $this->assertDatabaseHas('slot_bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::ACCEPTED,
            'meeting_link' => 'https://meet.google.com/ins-tant-uniq',
        ]);

        // Regla D2: slot_payments queda en STATUS_PENDIENTE (1) para auditoría Admin
        $this->assertDatabaseHas('slot_payments', [
            'slot_booking_id' => $booking->id,
            'status' => SlotPayment::STATUS_PENDIENTE,
        ]);

        $receiptPath = DB::table('slot_payments')->where('slot_booking_id', $booking->id)->value('receipt_pdf');
        if ($receiptPath) {
            @unlink(public_path('storage/' . $receiptPath));
        }
    }

    public function test_booking_status_endpoints_enforce_ownership(): void
    {
        $tutor = $this->makeUser('tut_st@classgo.test', 'tutor');
        $student = $this->makeUser('stu_st@classgo.test', 'student');
        $intruder = $this->makeUser('intruder@classgo.test', 'student');

        $booking = SlotBooking::create([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'start_time' => now()->addMinutes(5)->toDateTimeString(),
            'end_time' => now()->addMinutes(25)->toDateTimeString(),
            'status' => BookingStatus::ACCEPTED,
        ]);

        // Intruso no puede cambiar estado
        $this->actingAs($intruder, 'sanctum')
            ->postJson('/api/booking/change-to-cursando', ['booking_id' => $booking->id])
            ->assertStatus(403);

        // Estudiante no puede auto-aceptar tutoría
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/booking/change-to-aceptado', ['booking_id' => $booking->id])
            ->assertStatus(403);

        // Tutor sí puede pasar a Cursando (6)
        $notifMock = Mockery::mock(BookingNotificationService::class);
        $notifMock->shouldReceive('handleStatusChangeNotification')->once();
        $this->app->instance(BookingNotificationService::class, $notifMock);

        $this->actingAs($tutor, 'sanctum')
            ->postJson('/api/booking/change-to-cursando', ['booking_id' => $booking->id])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => ['status_id' => BookingStatus::IN_PROGRESS],
            ]);
    }

    public function test_fcm_supports_multiple_devices_per_account_and_clean_reassignment(): void
    {
        $tutor = $this->makeUser('tut_multi_dev@classgo.test', 'tutor');
        $student = $this->makeUser('stu_multi_dev@classgo.test', 'student');

        $fcmMock = Mockery::mock(FcmService::class);
        $fcmMock->shouldReceive('subscribeToTopic')->andReturn([]);
        $this->app->instance(FcmService::class, $fcmMock);

        // 1) Misma cuenta en dos dispositivos (celular + tablet) -> coexisten sin conflicto
        $this->actingAs($tutor, 'sanctum')
            ->postJson('/api/update-fcm-token', [
                'fcm_token' => 'device_phone_tok_001',
                'platform' => 'android',
                'app_version' => '2.0.32',
            ])->assertStatus(200);

        $this->actingAs($tutor, 'sanctum')
            ->postJson('/api/update-fcm-token', [
                'fcm_token' => 'device_tablet_tok_002',
                'platform' => 'android',
                'app_version' => '2.0.32',
            ])->assertStatus(200);

        $tutorTokens = FcmToken::forUser($tutor->id)->pluck('token')->sort()->values()->all();
        $this->assertSame(['device_phone_tok_001', 'device_tablet_tok_002'], $tutorTokens);

        // 2) Otro usuario inicia sesión en el celular -> el token se reasigna sin duplicar ni fallar
        $this->actingAs($student, 'sanctum')
            ->postJson('/api/update-fcm-token', [
                'fcm_token' => 'device_phone_tok_001',
                'platform' => 'android',
                'app_version' => '2.0.32',
            ])->assertStatus(200);

        $this->assertSame(['device_tablet_tok_002'], FcmToken::forUser($tutor->id)->pluck('token')->all());
        $this->assertSame(['device_phone_tok_001'], FcmToken::forUser($student->id)->pluck('token')->all());
        $this->assertSame(1, FcmToken::where('token', 'device_phone_tok_001')->count());

        // 3) Modelo recargado fresco bajo Sanctum reconoce rol 'tutor' por $guard_name = 'web'
        $freshTutor = User::findOrFail($tutor->id);
        $this->actingAs($freshTutor, 'sanctum')
            ->getJson('/api/tutor-requests')
            ->assertStatus(200)
            ->assertJson(['success' => true, 'role' => 'tutor']);
    }

    public function test_mobile_sessions_are_permanent_session_status_and_rescue_migration(): void
    {
        $activeTutor = $this->makeUser('gabriel_qa@classgo.test', 'tutor');
        $inactiveUser = $this->makeUser('inactive_qa@classgo.test', 'student');
        DB::table('users')->where('id', $inactiveUser->id)->update(['status' => 0]);

        // 1) verifyEmail emite token permanente (expires_at = null)
        $hash = sha1($activeTutor->email);
        $verifyRes = $this->getJson("/api/verify-email?id={$activeTutor->id}&hash={$hash}");
        $verifyRes->assertStatus(200)->assertJson(['status' => true]);
        $issuedTokenRow = DB::table('personal_access_tokens')
            ->where('tokenable_id', $activeTutor->id)
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($issuedTokenRow);
        $this->assertNull($issuedTokenRow->expires_at);

        // 2) GET /api/session/status: 200 para usuario activo, 401 para sin token o cuenta inactiva
        $this->getJson('/api/session/status')->assertStatus(401);

        $this->actingAs($activeTutor, 'sanctum')
            ->getJson('/api/session/status')
            ->assertStatus(200)
            ->assertJson([
                'ok' => true,
                'user_id' => $activeTutor->id,
                'role' => 'tutor',
                'active' => true,
            ]);

        $this->actingAs($inactiveUser, 'sanctum')
            ->getJson('/api/session/status')
            ->assertStatus(401)
            ->assertJson(['ok' => false, 'code' => 'account_inactive']);

        // 3) Simular caso real de Gabriel (token de 7 días vencido) y correr migración de rescate
        $expiredActive = $activeTutor->createToken('lernen', ['*'], now()->subDays(3));
        $expiredInactive = $inactiveUser->createToken('lernen', ['*'], now()->subDays(3));

        $migration = require base_path('database/migrations/2026_12_29_000001_extend_active_mobile_sanctum_tokens.php');
        $migration->up();

        $this->assertNull(
            DB::table('personal_access_tokens')->where('id', $expiredActive->accessToken->id)->value('expires_at')
        );
        $this->assertNotNull(
            DB::table('personal_access_tokens')->where('id', $expiredInactive->accessToken->id)->value('expires_at')
        );
    }

    public function test_google_calendar_status_recovers_after_clearing_needs_reconnect(): void
    {
        $tutor = $this->makeUser('gabriel_cal@classgo.test', 'tutor');

        // Simular tutor antiguo con bandera needs_reconnect atascada
        AccountSetting::create([
            'user_id' => $tutor->id,
            'meta_key' => 'google_calendar_needs_reconnect',
            'meta_value' => ['needs_reconnect' => true, 'reason' => 'invalid_grant'],
        ]);
        AccountSetting::create([
            'user_id' => $tutor->id,
            'meta_key' => 'google_access_token',
            'meta_value' => ['access_token' => 'fresh_acc', 'refresh_token' => 'fresh_ref'],
        ]);

        // Antes de limpiar bandera -> needs_reconnect
        $this->actingAs($tutor, 'sanctum')
            ->getJson('/api/google-calendar/status')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'connected' => false,
                    'status' => 'needs_reconnect',
                    'needs_reconnect' => true,
                ],
            ]);

        // Al reconectar (UserService limpia google_calendar_needs_reconnect = null) -> status pasa a ok
        $userService = new \App\Services\UserService($tutor);
        $userService->setAccountSetting('google_calendar_needs_reconnect', null);

        $this->actingAs($tutor, 'sanctum')
            ->getJson('/api/google-calendar/status')
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'connected' => true,
                    'status' => 'ok',
                    'needs_reconnect' => false,
                ],
            ]);
    }

    public function test_in_app_password_reset_with_6_digit_code_updates_password_and_revokes_tokens(): void
    {
        Mail::fake();

        $user = $this->makeUser('reset_inapp@classgo.test', 'student');
        $oldToken = $user->createToken('lernen', ['*'], null);
        $otpKey = 'otp:' . strtolower($user->email);

        // 1) Solicitar código de 6 dígitos (usa llave separada otp: para no chocar con Web)
        $this->postJson('/api/password/send-code', ['email' => $user->email])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'expires_in_minutes' => 15]);

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $otpKey]);

        // Simular que Web también pidió un enlace al mismo tiempo: NO debe pisar el código móvil
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => \Illuminate\Support\Facades\Hash::make('web-link-token-64chars'),
            'created_at' => now(),
        ]);

        // Reemplazar hash OTP por un código conocido para verificar flujo exacto
        DB::table('password_reset_tokens')
            ->where('email', $otpKey)
            ->update(['token' => \Illuminate\Support\Facades\Hash::make('482913'), 'created_at' => now()]);

        // 2) Código incorrecto -> 422
        $this->postJson('/api/password/reset-with-code', [
            'email' => $user->email,
            'code' => '000000',
            'password' => 'NuevaClave123!',
            'password_confirmation' => 'NuevaClave123!',
        ])->assertStatus(422)->assertJson(['success' => false]);

        // 3) Código expirado (>15 min) -> 422
        DB::table('password_reset_tokens')
            ->where('email', $otpKey)
            ->update(['created_at' => now()->subMinutes(20)]);

        $this->postJson('/api/password/reset-with-code', [
            'email' => $user->email,
            'code' => '482913',
            'password' => 'NuevaClave123!',
            'password_confirmation' => 'NuevaClave123!',
        ])->assertStatus(422)->assertJson(['success' => false]);

        // 4) Código vigente -> 200, actualiza password, limpia ambos tokens (OTP + Web) y revoca sesiones
        DB::table('password_reset_tokens')->insert([
            'email' => $otpKey,
            'token' => \Illuminate\Support\Facades\Hash::make('482913'),
            'created_at' => now(),
        ]);

        $this->postJson('/api/password/reset-with-code', [
            'email' => $user->email,
            'code' => '482913',
            'password' => 'NuevaClave123!',
            'password_confirmation' => 'NuevaClave123!',
        ])->assertStatus(200)->assertJson(['success' => true]);

        $user->refresh();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NuevaClave123!', $user->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $otpKey]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $oldToken->accessToken->id]);
    }
}
