<?php

namespace Tests\Feature;

use App\Livewire\TutoriasDetalles;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class DirectTutorRequestsTest extends TestCase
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
        DB::connection('sqlite')->getPdo()->sqliteCreateFunction('CONCAT', function (...$args) {
            return implode('', array_map(fn($v) => (string) ($v ?? ''), $args));
        });

        $schema = Schema::connection('sqlite');
        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });
        $schema->create('profiles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('image')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        $schema->create('optionbuilder__settings', function (Blueprint $table) {
            $table->id();
            $table->string('section')->nullable();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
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
            $table->timestamps();
        });
        $schema->create('slot_bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('tutor_id');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamp('start_time')->nullable();
            $table->timestamp('end_time')->nullable();
            $table->tinyInteger('status')->default(1);
        });
        $schema->create('fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('token')->unique();
            $table->timestamps();
        });
        $schema->create('account_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('meta_key');
            $table->text('meta_value')->nullable();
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

        DB::table('roles')->insert([
            ['id' => 2, 'name' => 'tutor', 'guard_name' => 'web'],
            ['id' => 3, 'name' => 'student', 'guard_name' => 'web'],
        ]);
    }

    private function seedTutorStudentAndRequest(string $tutorToken, string $studentToken): array
    {
        $tutor = User::create(['email' => 'tutor_' . $tutorToken . '@test.com', 'password' => bcrypt('123456')]);
        $student = User::create(['email' => 'student_' . $studentToken . '@test.com', 'password' => bcrypt('123456')]);
        $tutor->assignRole('tutor');
        $student->assignRole('student');

        DB::table('profiles')->insert([
            ['user_id' => $tutor->id, 'first_name' => 'Ana', 'last_name' => 'Tutor'],
            ['user_id' => $student->id, 'first_name' => 'Badi', 'last_name' => 'Luizaga'],
        ]);

        $subjectId = DB::table('subjects')->insertGetId(['name' => 'Computación']);

        DB::table('tutor_requests')->insert([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
            'subject_id' => $subjectId,
            'status' => 'pending',
            'current_date' => now()->addDay()->toDateString(),
            'current_time' => '10:00',
            'current_duration' => '20 min',
            'note' => 'Necesito ayuda con algoritmos',
            'student_token' => $studentToken,
            'tutor_token' => $tutorToken,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tutor, $student];
    }

    public function test_tutor_panel_shows_direct_requests_and_student_does_not(): void
    {
        [$tutor, $student] = $this->seedTutorStudentAndRequest('tut_vis_1', 'stu_vis_1');

        $this->actingAs($tutor);
        Livewire::test(TutoriasDetalles::class)
            ->assertSee('Solicitudes de tutoría directa')
            ->assertSee('Badi Luizaga')
            ->assertSee('Computación');

        $this->actingAs($student);
        Livewire::test(TutoriasDetalles::class)
            ->assertDontSee('Solicitudes de tutoría directa')
            ->assertSee('Mis solicitudes enviadas')
            ->assertSee('Ana Tutor')
            ->assertSee('Computación')
            ->assertDontSee('tut_vis_1');
    }

    public function test_student_tray_shows_pay_now_action_when_request_is_accepted(): void
    {
        [$tutor, $student] = $this->seedTutorStudentAndRequest('tut_pay_1', 'stu_pay_1');
        DB::table('tutor_requests')
            ->where('student_token', 'stu_pay_1')
            ->update(['status' => 'accepted']);

        $this->actingAs($student);
        Livewire::test(TutoriasDetalles::class)
            ->assertSee('Mis solicitudes enviadas')
            ->assertSee('Aceptada')
            ->assertSee('Pagar ahora')
            ->assertSee('stu_pay_1?open_payment=1')
            ->assertDontSee('tut_pay_1');
    }

    public function test_solicitud_tutor_blade_uses_valid_csrf_header_without_typo(): void
    {
        $blade = file_get_contents(resource_path('views/vistas/view/pages/solicitud-tutor.blade.php'));
        $this->assertNotFalse($blade);
        $this->assertStringNotContainsString('X-CSR-TOKEN', $blade);
        $this->assertGreaterThanOrEqual(4, substr_count($blade, 'X-CSRF-TOKEN'));
    }

    public function test_tutor_can_accept_direct_request(): void
    {
        Mail::fake();
        [$tutor] = $this->seedTutorStudentAndRequest('tut_acc_1', 'stu_acc_1');

        $res = $this->actingAs($tutor)->postJson('/solicitud-clase/tut_acc_1/aceptar');
        $res->assertStatus(200)->assertJson(['success' => true]);

        $this->assertDatabaseHas('tutor_requests', [
            'tutor_token' => 'tut_acc_1',
            'status' => 'accepted',
        ]);
    }

    public function test_tutor_can_reject_direct_request(): void
    {
        Mail::fake();
        [$tutor] = $this->seedTutorStudentAndRequest('tut_rej_1', 'stu_rej_1');

        $res = $this->actingAs($tutor)->postJson('/solicitud-clase/tut_rej_1/rechazar');
        $res->assertStatus(200)->assertJson(['success' => true]);

        $this->assertDatabaseHas('tutor_requests', [
            'tutor_token' => 'tut_rej_1',
            'status' => 'rejected',
        ]);
    }

    public function test_tutor_can_counter_direct_request(): void
    {
        Mail::fake();
        [$tutor] = $this->seedTutorStudentAndRequest('tut_cnt_1', 'stu_cnt_1');

        $newDate = now()->addDays(2)->toDateString();
        $res = $this->actingAs($tutor)->postJson('/solicitud-clase/tut_cnt_1/contraofertar', [
            'counter_date' => $newDate,
            'counter_time' => '15:30',
            'counter_duration' => '40 min',
            'note' => 'Puedo a las 15:30',
        ]);
        $res->assertStatus(200)->assertJson(['success' => true]);

        $this->assertDatabaseHas('tutor_requests', [
            'tutor_token' => 'tut_cnt_1',
            'status' => 'countered_by_tutor',
            'current_date' => $newDate,
            'current_time' => '03:30 PM - 04:10 PM',
            'current_duration' => '40 min',
        ]);
    }

    public function test_api_counter_direct_request_normalizes_mobile_format(): void
    {
        Mail::fake();
        $this->seedTutorStudentAndRequest('tut_api_1', 'stu_api_1');

        $newDate = now()->addDays(2)->toDateString();
        $res = $this->postJson('/api/solicitud-clase/tut_api_1/contraofertar', [
            'counter_date' => $newDate,
            'counter_time' => '02:30 PM - 03:30 PM',
            'counter_duration' => '60 minutos (1h)',
            'note' => 'Desde móvil',
        ]);
        $res->assertStatus(200)->assertJson(['success' => true]);

        $this->assertDatabaseHas('tutor_requests', [
            'tutor_token' => 'tut_api_1',
            'status' => 'countered_by_tutor',
            'current_date' => $newDate,
            'current_time' => '02:30 PM - 03:30 PM',
            'current_duration' => '1 hora',
        ]);
    }
}
