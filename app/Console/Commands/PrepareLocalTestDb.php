<?php

namespace App\Console\Commands;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PrepareLocalTestDb extends Command
{
    protected $signature = 'local:prepare-test-db {--force : Ejecutar sin pedir confirmación interactiva}';

    protected $description = 'Sanitiza una BD local importada (borra tokens reales y anonimiza usuarios) y crea 5 cuentas de prueba limpias.';

    public function handle(): int
    {
        $env = app()->environment();
        $dbHost = (string) config('database.connections.' . config('database.default') . '.host');
        $allowedHosts = ['mysql', '127.0.0.1', 'localhost', '::1', ''];

        if ($env !== 'local' || !in_array($dbHost, $allowedHosts, true)) {
            $this->error("ABORTADO: Este comando SOLO puede ejecutarse en APP_ENV=local y host de BD local (actual: env={$env}, host={$dbHost}).");
            return self::FAILURE;
        }

        if (!$this->option('force') && !$this->confirm('Esto anonimizará correos/teléfonos y borrará TODOS los tokens FCM/Google de la BD LOCAL. ¿Continuar?')) {
            $this->warn('Cancelado.');
            return self::SUCCESS;
        }

        $this->info('1/3 Limpiando tokens reales, colas y sesiones activas...');
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        foreach ([
            'fcm_tokens',
            'personal_access_tokens',
            'sessions',
            'jobs',
            'failed_jobs',
            'email_batch_items',
            'email_batches',
            'tutor_requests',
        ] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->truncate();
            }
        }

        if (Schema::hasTable('account_settings')) {
            DB::table('account_settings')
                ->whereIn('meta_key', [
                    'google_access_token',
                    'google_calendar_needs_reconnect',
                    'google_calendar_info',
                ])
                ->delete();
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->info('2/3 Anonimizando usuarios existentes para no molestar a nadie real...');
        $testEmails = [
            'admin@classgo.test',
            'tutor1@classgo.test',
            'tutor2@classgo.test',
            'tutor3@classgo.test',
            'estudiante1@classgo.test',
            'estudiante2@classgo.test',
            'estudiante3@classgo.test',
            'estudiante4@classgo.test',
        ];

        $defaultPasswordHash = Hash::make('ClassGoTest123!');

        DB::table('users')
            ->whereNotIn('email', $testEmails)
            ->update([
                'email' => DB::raw("CONCAT('anon_', id, '@test.local')"),
                'fcm_token' => null,
                'provider' => null,
                'provider_id' => null,
                'available_for_tutoring' => 0,
                'password' => $defaultPasswordHash,
                'updated_at' => now(),
            ]);

        if (Schema::hasTable('profiles')) {
            DB::table('profiles')->update([
                'phone_number' => '70000000',
            ]);
        }

        $this->info('3/3 Creando cuentas determinísticas de prueba (password: ClassGoTest123!)...');

        $this->ensureCanonicalRoles();
        $subjectIds = $this->ensureSampleSubjects();

        $this->upsertTestUser([
            'email' => 'admin@classgo.test',
            'first_name' => 'Admin',
            'last_name' => 'QA',
            'role' => 'admin',
            'password' => $defaultPasswordHash,
            'price' => null,
            'available' => 0,
        ], []);

        $this->upsertTestUser([
            'email' => 'tutor1@classgo.test',
            'first_name' => 'Carlos',
            'last_name' => 'Tutor QA',
            'role' => 'tutor',
            'password' => $defaultPasswordHash,
            'price' => 25.00,
            'available' => 1,
        ], $subjectIds);

        $this->upsertTestUser([
            'email' => 'tutor2@classgo.test',
            'first_name' => 'Lucia',
            'last_name' => 'Tutora QA',
            'role' => 'tutor',
            'password' => $defaultPasswordHash,
            'price' => 30.00,
            'available' => 1,
        ], $subjectIds);

        $this->upsertTestUser([
            'email' => 'tutor3@classgo.test',
            'first_name' => 'Gabriel',
            'last_name' => 'Tutor QA',
            'role' => 'tutor',
            'password' => $defaultPasswordHash,
            'price' => 35.00,
            'available' => 1,
        ], $subjectIds);

        $this->upsertTestUser([
            'email' => 'estudiante1@classgo.test',
            'first_name' => 'Mateo',
            'last_name' => 'Estudiante QA',
            'role' => 'student',
            'password' => $defaultPasswordHash,
            'price' => null,
            'available' => 0,
        ], []);

        $this->upsertTestUser([
            'email' => 'estudiante2@classgo.test',
            'first_name' => 'Sofia',
            'last_name' => 'Estudiante QA',
            'role' => 'student',
            'password' => $defaultPasswordHash,
            'price' => null,
            'available' => 0,
        ], []);

        $this->upsertTestUser([
            'email' => 'estudiante3@classgo.test',
            'first_name' => 'Diego',
            'last_name' => 'Estudiante QA',
            'role' => 'student',
            'password' => $defaultPasswordHash,
            'price' => null,
            'available' => 0,
        ], []);

        $this->upsertTestUser([
            'email' => 'estudiante4@classgo.test',
            'first_name' => 'Valeria',
            'last_name' => 'Estudiante QA',
            'role' => 'student',
            'password' => $defaultPasswordHash,
            'price' => null,
            'available' => 0,
        ], []);

        if (class_exists(\Spatie\Permission\PermissionRegistrar::class)) {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }

        $this->newLine();
        $this->info('✅ BD local sanitizada y lista para pruebas.');
        $this->table(
            ['Rol', 'Email', 'Password'],
            [
                ['admin', 'admin@classgo.test', 'ClassGoTest123!'],
                ['tutor', 'tutor1@classgo.test', 'ClassGoTest123!'],
                ['tutor', 'tutor2@classgo.test', 'ClassGoTest123!'],
                ['tutor', 'tutor3@classgo.test', 'ClassGoTest123!'],
                ['student', 'estudiante1@classgo.test', 'ClassGoTest123!'],
                ['student', 'estudiante2@classgo.test', 'ClassGoTest123!'],
                ['student', 'estudiante3@classgo.test', 'ClassGoTest123!'],
                ['student', 'estudiante4@classgo.test', 'ClassGoTest123!'],
            ]
        );

        return self::SUCCESS;
    }

    private function upsertTestUser(array $cfg, array $subjectIds): void
    {
        $now = now();
        $user = User::where('email', $cfg['email'])->first();

        if (!$user) {
            $userId = DB::table('users')->insertGetId([
                'email' => $cfg['email'],
                'status' => 1,
                'email_verified_at' => $now,
                'password' => $cfg['password'],
                'available_for_tutoring' => $cfg['available'],
                'terms_accepted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $user = User::find($userId);
        } else {
            DB::table('users')->where('id', $user->id)->update([
                'status' => 1,
                'email_verified_at' => $now,
                'password' => $cfg['password'],
                'available_for_tutoring' => $cfg['available'],
                'terms_accepted_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Rol Spatie (limpia roles previos en la cuenta QA para evitar ambigüedad)
        $roleRow = DB::table('roles')->where('name', $cfg['role'])->where('guard_name', 'web')->first()
            ?? DB::table('roles')->where('name', $cfg['role'])->first();
        if ($roleRow) {
            DB::table('model_has_roles')
                ->where('model_type', User::class)
                ->where('model_id', $user->id)
                ->delete();

            DB::table('model_has_roles')->insert([
                'role_id' => $roleRow->id,
                'model_type' => User::class,
                'model_id' => $user->id,
            ]);
        }

        // Perfil
        $slug = Str::slug($cfg['first_name'] . '-' . $cfg['last_name']) . '-' . $user->id;
        $existingProfile = DB::table('profiles')->where('user_id', $user->id)->first();
        if ($existingProfile) {
            DB::table('profiles')->where('id', $existingProfile->id)->update([
                'first_name' => $cfg['first_name'],
                'last_name' => $cfg['last_name'],
                'price' => $cfg['price'],
                'verified_at' => $now,
                'deleted_at' => null,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('profiles')->insert([
                'user_id' => $user->id,
                'first_name' => $cfg['first_name'],
                'last_name' => $cfg['last_name'],
                'price' => $cfg['price'],
                'slug' => $slug,
                'phone_number' => '70000001',
                'verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Si es tutor: verificación de identidad + materias + horarios futuros
        if ($cfg['role'] === 'tutor') {
            if (Schema::hasTable('user_identity_verifications')) {
                $existingVerif = DB::table('user_identity_verifications')->where('user_id', $user->id)->first();
                if ($existingVerif) {
                    DB::table('user_identity_verifications')->where('id', $existingVerif->id)->update([
                        'status' => 1,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('user_identity_verifications')->insert([
                        'user_id' => $user->id,
                        'name' => $cfg['first_name'] . ' ' . $cfg['last_name'],
                        'personal_photo' => 'placeholder.png',
                        'status' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            if (Schema::hasTable('user_subject')) {
                $userSubjectData = [
                    'status' => 'active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (Schema::hasColumn('user_subject', 'price')) {
                    $userSubjectData['price'] = $cfg['price'];
                }
                foreach ($subjectIds as $subjectId) {
                    DB::table('user_subject')->updateOrInsert(
                        ['user_id' => $user->id, 'subject_id' => $subjectId],
                        $userSubjectData
                    );
                }
            }

            if (Schema::hasTable('user_subject_slots')) {
                DB::table('user_subject_slots')
                    ->where('user_id', $user->id)
                    ->where('date', '>=', Carbon::today()->toDateString())
                    ->delete();

                for ($d = 0; $d < 7; $d++) {
                    $date = Carbon::today()->addDays($d)->toDateString();
                    DB::table('user_subject_slots')->insert([
                        'user_id' => $user->id,
                        'date' => $date,
                        'start_time' => '08:00:00',
                        'end_time' => '22:00:00',
                        'duracion' => '20',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    private function ensureCanonicalRoles(): void
    {
        if (!Schema::hasTable('roles')) {
            return;
        }

        $now = now();
        foreach (['admin', 'tutor', 'student'] as $roleName) {
            $exists = DB::table('roles')
                ->where('name', $roleName)
                ->where('guard_name', 'web')
                ->exists();

            if (!$exists) {
                DB::table('roles')->insert([
                    'name' => $roleName,
                    'guard_name' => 'web',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function ensureSampleSubjects(): array
    {
        if (!Schema::hasTable('subjects')) {
            return [];
        }

        $subjectIds = DB::table('subjects')
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->orderBy('id')
            ->limit(5)
            ->pluck('id')
            ->toArray();

        if (!empty($subjectIds)) {
            return $subjectIds;
        }

        if (!Schema::hasTable('subject_groups')) {
            return [];
        }

        $groupId = DB::table('subject_groups')
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->value('id');

        if (!$groupId) {
            $groupId = DB::table('subject_groups')->insertGetId([
                'name' => 'Ciencias QA',
                'description' => 'Grupo de materias locales para pruebas QA',
                'status' => 'active',
            ]);
        }

        foreach (['Matemáticas', 'Física', 'Programación'] as $name) {
            $subjectIds[] = DB::table('subjects')->insertGetId([
                'subject_group_id' => $groupId,
                'name' => $name,
                'description' => "Materia QA local: {$name}",
                'status' => 'active',
            ]);
        }

        return $subjectIds;
    }
}
