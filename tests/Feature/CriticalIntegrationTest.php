<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\BookingController as ApiBookingController;
use App\Models\User;
use App\Notifications\EmailNotification;
use App\Services\BookingNotificationService;
use App\Services\RegisterService;
use App\Services\SlotBookingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CriticalIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Aislamiento absoluto: SQLite en memoria, cero conexión con MySQL existente
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'mail.default' => 'array',
            'mail.from.address' => 'no-reply@classgoapp.com',
            'mail.from.name' => 'ClassGo',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createIsolatedSchema();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function createIsolatedSchema(): void
    {
        $schema = Schema::connection('sqlite');

        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('fcm_token')->nullable();
            $table->boolean('available_for_tutoring')->default(0);
            $table->timestamps();
        });

        $schema->create('profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone_number')->nullable();
            $table->decimal('price', 10, 2)->default(50.00);
            $table->string('slug')->nullable();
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

        $schema->create('fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('token')->unique();
            $table->string('platform', 20)->nullable();
            $table->string('app_version', 30)->nullable();
            $table->timestamp('last_refreshed_at')->nullable();
            $table->timestamps();
        });

        $schema->create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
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
            $table->integer('duracion')->default(20);
            $table->timestamps();
        });

        $schema->create('slot_bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('tutor_id');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('user_subject_slot_id')->nullable();
            $table->double('session_fee')->default(0);
            $table->timestamp('start_time')->nullable();
            $table->timestamp('end_time')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->string('meeting_link')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->longText('meta_data')->nullable();
        });

        $schema->create('slot_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('slot_booking_id');
            $table->date('payment_date');
            $table->string('payment_method');
            $table->decimal('amount', 10, 2);
            $table->tinyInteger('status')->default(1);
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
            $table->string('status')->default('pending');
            $table->date('current_date');
            $table->string('current_time');
            $table->string('current_duration');
            $table->text('note')->nullable();
            $table->string('student_token')->unique();
            $table->string('tutor_token')->unique();
            $table->timestamps();
        });

        $schema->create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->nullable();
            $table->string('codigo');
            $table->string('estado')->default('activo');
            $table->decimal('descuento', 5, 2)->default(0);
            $table->integer('cantidad')->default(1);
            $table->unsignedBigInteger('referencia')->nullable();
            $table->date('fecha_caducidad')->nullable();
            $table->timestamps();
        });

        $schema->create('user_coupons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('coupon_id');
            $table->unsignedBigInteger('user_id');
            $table->string('estado')->default('activo');
            $table->integer('cantidad')->default(1);
            $table->timestamps();
        });

        $schema->create('company_courses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        $schema->create('company_course_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_course_id');
            $table->unsignedBigInteger('user_id');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        $schema->create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->string('role')->nullable();
            $table->string('status')->default('active');
            $table->json('content')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        $schema->create('optionbuilder__settings', function (Blueprint $table) {
            $table->id();
            $table->string('section')->nullable();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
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

        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'guard_name' => 'web'],
            ['id' => 2, 'name' => 'tutor', 'guard_name' => 'web'],
            ['id' => 3, 'name' => 'student', 'guard_name' => 'web'],
        ]);
    }

    public function test_fcm_guest_and_authenticated_token_lifecycle(): void
    {
        // 1. Dispositivo sin sesión iniciada registra token para promociones
        $guestRes = $this->postJson('/api/update-fcm-token', [
            'fcm_token' => 'guest_device_token_123456',
        ]);
        $guestRes->assertStatus(200);
        $this->assertDatabaseHas('fcm_tokens', [
            'token' => 'guest_device_token_123456',
            'user_id' => null,
        ]);

        // 2. Usuario inicia sesión y vincula el mismo token
        $user = User::create([
            'email' => 'student@outlook.com',
            'password' => bcrypt('Secret123!'),
        ]);

        $authRes = $this->postJson('/api/update-fcm-token', [
            'user_id' => $user->id,
            'fcm_token' => 'guest_device_token_123456',
        ]);
        $authRes->assertStatus(200);
        $this->assertDatabaseHas('fcm_tokens', [
            'token' => 'guest_device_token_123456',
            'user_id' => $user->id,
        ]);

        // 3. Al cerrar sesión, se desvincula user_id pero se conserva elegibilidad promocional
        $detachRes = $this->postJson('/api/detach-fcm-token', [
            'fcm_token' => 'guest_device_token_123456',
        ]);
        $detachRes->assertStatus(200);
        $this->assertDatabaseHas('fcm_tokens', [
            'token' => 'guest_device_token_123456',
            'user_id' => null,
        ]);
    }

    public function test_registration_sends_single_verification_email_and_verify_endpoint_completes_registration(): void
    {
        Notification::fake();

        $registerService = new RegisterService();
        $user = $registerService->registerUser([
            'first_name' => 'Carlos',
            'last_name' => 'Mendoza',
            'email' => 'carlos.mendoza@hotmail.com',
            'password' => 'Password123!',
            'phone_number' => '70012345',
            'user_role' => 'student',
        ]);

        // Solo 1 notificación de verificación (sin duplicado de Registered)
        Notification::assertSentToTimes($user, EmailNotification::class, 1);

        // Completar verificación vía enlace /verify
        $verifyRes = $this->get('/verify?id=' . $user->id . '&hash=' . sha1($user->email));
        $verifyRes->assertStatus(200);

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_booking_payment_receipt_overlap_protection_and_tutor_request_flow(): void
    {
        Mail::fake();

        $tutor = User::create(['email' => 'tutor@gmail.com', 'password' => bcrypt('123456')]);
        $student = User::create(['email' => 'student@outlook.com', 'password' => bcrypt('123456')]);
        $student2 = User::create(['email' => 'student2@hotmail.com', 'password' => bcrypt('123456')]);

        DB::table('profiles')->insert([
            ['user_id' => $tutor->id, 'first_name' => 'Ana', 'last_name' => 'Tutor', 'price' => 45.00],
            ['user_id' => $student->id, 'first_name' => 'Luis', 'last_name' => 'Est', 'price' => 0],
            ['user_id' => $student2->id, 'first_name' => 'Mia', 'last_name' => 'Est', 'price' => 0],
        ]);

        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Matemáticas']);
        DB::table('user_subject')->insert([
            'user_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => 'active',
        ]);

        $tomorrow = now()->addDay()->toDateString();
        $slotId = DB::table('user_subject_slots')->insertGetId([
            'user_id' => $tutor->id,
            'date' => $tomorrow,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'duracion' => 20,
        ]);

        DB::table('tutor_requests')->insert([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => 'accepted',
            'current_date' => $tomorrow,
            'current_time' => '10:00',
            'current_duration' => '20',
            'student_token' => 'stu_tok_123',
            'tutor_token' => 'tut_tok_123',
        ]);

        $mockSlotService = Mockery::mock(SlotBookingService::class);
        $mockSlotService->shouldReceive('generarlink')->andReturn('https://meet.google.com/test-link');
        $this->app->instance(SlotBookingService::class, $mockSlotService);

        $mockNotifService = Mockery::mock(BookingNotificationService::class);
        $mockNotifService->shouldReceive('handleStatusChangeNotification')->once();
        $this->app->instance(BookingNotificationService::class, $mockNotifService);

        $file = UploadedFile::fake()->image('comprobante.jpg');

        // 1. Reserva exitosa con pago y comprobante (autenticada vía Sanctum)
        $res = $this->actingAs($student, 'sanctum')->post('/api/slot-bookings', [
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'slot_id' => "{$slotId}|10:00|10:20",
            'comprobante' => $file,
            'tutor_request_token' => 'stu_tok_123',
        ]);

        $res->assertStatus(200)->assertJson(['success' => true]);
        $bookingId = $res->json('booking_id');

        $this->assertDatabaseHas('slot_bookings', [
            'id' => $bookingId,
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'status' => 1,
        ]);
        $this->assertDatabaseHas('slot_payments', [
            'slot_booking_id' => $bookingId,
            'amount' => 45.00,
            'payment_method' => 'transfer',
        ]);
        $this->assertDatabaseHas('payment_slot_bookings', [
            'slot_booking_id' => $bookingId,
        ]);
        $this->assertDatabaseHas('tutor_requests', [
            'student_token' => 'stu_tok_123',
            'status' => 'paid',
        ]);

        // Limpiar comprobante de prueba generado en public/storage/qr
        $payment = DB::table('slot_payments')->where('slot_booking_id', $bookingId)->first();
        if ($payment && $payment->receipt_pdf) {
            @unlink(public_path('storage/' . $payment->receipt_pdf));
        }

        // 2. Protección contra solapamiento horario (10:10-10:30 choca con 10:00-10:20) -> HTTP 409 Conflict
        $overlapRes = $this->actingAs($student2, 'sanctum')->post('/api/slot-bookings', [
            'student_id' => $student2->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'slot_id' => "{$slotId}|10:10|10:30",
            'comprobante' => UploadedFile::fake()->image('comprobante2.jpg'),
        ]);

        $overlapRes->assertStatus(409)->assertJson([
            'success' => false,
            'party' => 'tutor',
        ]);
        $this->assertSame(1, DB::table('slot_bookings')->count());
    }
}
