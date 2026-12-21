<?php

namespace Tests\Feature;

use App\Casts\BookingStatus;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WebFrontendFlowsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $schema = Schema::connection('sqlite');
        $schema->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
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
        $schema->create('user_subject_slots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('duracion')->default('20 minutos');
            $table->timestamps();
        });
        $schema->create('optionbuilder__settings', function (Blueprint $table) {
            $table->id();
            $table->string('section')->nullable();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
        });
        $schema->create('slot_bookings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('tutor_id');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('user_subject_slot_id')->nullable();
            $table->timestamp('start_time')->nullable();
            $table->timestamp('end_time')->nullable();
            $table->tinyInteger('status')->default(BookingStatus::ACCEPTED);
        });

        DB::table('roles')->insert([
            ['id' => 2, 'name' => 'tutor', 'guard_name' => 'web'],
            ['id' => 3, 'name' => 'student', 'guard_name' => 'web'],
        ]);
    }

    public function test_web_horarios_multi_marks_student_busy_and_ignores_status_3_and_4(): void
    {
        $tutorA = User::create(['email' => 'web_tut_a@classgo.test', 'password' => bcrypt('123456'), 'email_verified_at' => now()]);
        $tutorB = User::create(['email' => 'web_tut_b@classgo.test', 'password' => bcrypt('123456'), 'email_verified_at' => now()]);
        $student = User::create(['email' => 'web_stu@classgo.test', 'password' => bcrypt('123456'), 'email_verified_at' => now()]);
        $tutorA->assignRole('tutor');
        $tutorB->assignRole('tutor');
        $student->assignRole('student');

        $tomorrow = now()->addDay()->toDateString();

        $slotId = DB::table('user_subject_slots')->insertGetId([
            'user_id' => $tutorB->id,
            'date' => $tomorrow,
            'start_time' => '15:00:00',
            'end_time' => '16:00:00',
        ]);

        // Tutor B tiene un booking No completado (3) a las 15:00 -> NO debe ocultar 15:00
        DB::table('slot_bookings')->insert([
            'student_id' => 999,
            'tutor_id' => $tutorB->id,
            'start_time' => "{$tomorrow} 15:00:00",
            'end_time' => "{$tomorrow} 15:20:00",
            'status' => BookingStatus::NOT_COMPLETED,
        ]);

        // Estudiante tiene una clase activa (Aceptado=1) con Tutor A de 15:20 a 15:40
        DB::table('slot_bookings')->insert([
            'student_id' => $student->id,
            'tutor_id' => $tutorA->id,
            'start_time' => "{$tomorrow} 15:20:00",
            'end_time' => "{$tomorrow} 15:40:00",
            'status' => BookingStatus::ACCEPTED,
        ]);

        // Estudiante tuvo una Rechazada (4) a las 15:40 -> NO debe marcarse como student_busy
        DB::table('slot_bookings')->insert([
            'student_id' => $student->id,
            'tutor_id' => $tutorA->id,
            'start_time' => "{$tomorrow} 15:40:00",
            'end_time' => "{$tomorrow} 16:00:00",
            'status' => BookingStatus::REJECTED,
        ]);

        $res = $this->actingAs($student)->getJson("/student/booking/horarios-multi/{$tutorB->id}");
        $res->assertStatus(200)->assertJson(['success' => true]);

        $slots = collect($res->json('slots'));

        $s1500 = $slots->firstWhere('id', "{$slotId}|15:00|15:20");
        $s1520 = $slots->firstWhere('id', "{$slotId}|15:20|15:40");
        $s1540 = $slots->firstWhere('id', "{$slotId}|15:40|16:00");

        $this->assertNotNull($s1500);
        $this->assertTrue($s1500['available']);
        $this->assertFalse($s1500['student_busy']);

        $this->assertNotNull($s1520);
        $this->assertFalse($s1520['available']);
        $this->assertTrue($s1520['student_busy']);
        $this->assertSame('15:40', $s1520['student_busy_until']);

        $this->assertNotNull($s1540);
        $this->assertTrue($s1540['available']);
        $this->assertFalse($s1540['student_busy']);
    }

    public function test_booking_wizard_and_reserva_views_contain_preventive_conflict_toast_logic(): void
    {
        $wizard = file_get_contents(resource_path('views/components/booking/_booking-wizard.blade.php'));
        $reserva = file_get_contents(resource_path('views/livewire/reserva.blade.php'));

        $this->assertStringContainsString('showBookingConflictToast', (string) $wizard);
        $this->assertStringContainsString('student_busy_until', (string) $wizard);
        $this->assertStringContainsString('student_busy_until', (string) $reserva);
    }
}
