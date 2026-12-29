<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ClassJoinCodeTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        config()->set('services.sympy.secret', 'test-secret');
        $this->seed();
    }

    private function registerTeacherViaLanding(string $name, string $email, string $class): string
    {
        Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'teacher')
            ->set('teacherName', $name)
            ->set('teacherEmail', $email)
            ->set('teacherClass', $class)
            ->set('teacherPassword', 'gurupass123')
            ->call('submitTeacherAuth')
            ->assertRedirect(route('tuntas.teacher'));

        $userId = DB::table('users')->where('email', $email)->value('id');

        return (string) DB::table('classrooms')->where('teacher_user_id', $userId)->value('join_code');
    }

    private function registerStudentViaLanding(string $classCode, string $code): Testable
    {
        return Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'student')
            ->set('studentClass', $classCode)
            ->set('studentCode', $code)
            ->set('studentPin', '2468')
            ->call('submitStudentAuth');
    }

    public function test_teacher_sees_join_code_and_students_who_join_with_it(): void
    {
        $joinCode = $this->registerTeacherViaLanding('Bu Dina', 'dina@sekolah.sch.id', '11 IPA 1');
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $joinCode);

        Livewire::test('pages::tuntas.teacher')->assertSee($joinCode);

        $this->post(route('tuntas.logout'));
        $this->registerStudentViaLanding(strtolower($joinCode), 'A01')->assertRedirect(route('tuntas.workspace'));
        app(GateControllerService::class)->startSession('A01', 'x^2 - 7x + 12 = 0');

        $this->post(route('tuntas.logout'));
        app(TuntasAuthService::class)->loginTeacher('dina@sekolah.sch.id', 'gurupass123');

        Livewire::test('pages::tuntas.teacher')->assertSee('A01');
    }

    public function test_second_teacher_with_the_same_class_name_cannot_see_the_first_class(): void
    {
        $joinCode = $this->registerTeacherViaLanding('Bu Dina', 'dina@sekolah.sch.id', '11 IPA 1');
        $this->post(route('tuntas.logout'));
        $this->registerStudentViaLanding($joinCode, 'A01')->assertRedirect(route('tuntas.workspace'));
        app(GateControllerService::class)->startSession('A01', 'x^2 - 7x + 12 = 0');

        $this->post(route('tuntas.logout'));
        $otherCode = $this->registerTeacherViaLanding('Penyusup', 'penyusup@contoh.id', '11 IPA 1');

        $this->assertNotSame($joinCode, $otherCode);
        Livewire::test('pages::tuntas.teacher')
            ->assertDontSee('A01')
            ->assertDontSee('x^2 - 7x + 12 = 0');
    }

    public function test_student_registration_rejects_a_class_name_or_unknown_join_code(): void
    {
        $this->registerStudentViaLanding('11 IPA 1', 'A02')
            ->assertNoRedirect()
            ->assertSee('Kode gabung kelas tidak ditemukan');

        $this->assertDatabaseMissing('learners', ['code' => 'A02']);
    }

    public function test_demo_class_accepts_no_new_students_and_ignores_legacy_learners_with_its_name(): void
    {
        $demoCode = (string) DB::table('classrooms')->where('is_demo', true)->value('join_code');
        $this->assertNotSame('', $demoCode);

        $this->registerStudentViaLanding($demoCode, 'S99')
            ->assertNoRedirect()
            ->assertSee('Kelas demo tidak menerima pelajar baru');
        $this->assertDatabaseMissing('learners', ['code' => 'S99']);

        // Pelajar lama yang kebetulan bernama kelas X-2 tidak ikut tampil di dasbor guru demo yang publik.
        app(GateControllerService::class)->startSession('B02', 'x^2 - 9 = 0', 'X-2', false);
        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');

        Livewire::test('pages::tuntas.teacher')
            ->assertSee('S01')
            ->assertDontSee('B02');
    }

    public function test_student_can_still_sign_in_with_class_name_or_join_code(): void
    {
        $joinCode = $this->registerTeacherViaLanding('Bu Dina', 'dina@sekolah.sch.id', '11 IPA 1');
        $this->post(route('tuntas.logout'));
        $this->registerStudentViaLanding($joinCode, 'A03')->assertRedirect(route('tuntas.workspace'));
        $this->post(route('tuntas.logout'));

        $auth = app(TuntasAuthService::class);
        $this->assertTrue($auth->loginStudent($joinCode, 'A03', '2468')['ok']);
        $auth->logout();
        $this->assertTrue($auth->loginStudent('Class 11 IPA 1', 'A03', '2468')['ok']);
        $auth->logout();
        $this->assertTrue($auth->loginStudent('Class X-2', 'S01', ClassDemoSeeder::DEMO_STUDENT_PIN)['ok']);
    }

    public function test_migration_gives_each_existing_teacher_their_class_but_not_the_demo_one(): void
    {
        // Mundur ke sebelum migrasi kelas (dua migrasi terakhir), isi data lama, lalu migrasi lagi.
        Artisan::call('migrate:rollback', ['--step' => 2]);
        DB::table('learners')->delete();

        $teacherId = DB::table('users')->insertGetId([
            'name' => 'Bu Lama', 'email' => 'lama@sekolah.sch.id', 'password' => Hash::make('x'),
            'role' => 'teacher', 'class_name' => 'Class 9B', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([['L01', 'Class 9B'], ['L02', 'kelas 9b'], ['L03', 'Class X-2'], ['L04', 'Class 7C']] as [$code, $class]) {
            DB::table('learners')->insert(['code' => $code, 'class_name' => $class, 'is_private' => false, 'created_at' => now(), 'updated_at' => now()]);
        }

        Artisan::call('migrate');

        $classroom = DB::table('classrooms')->where('teacher_user_id', $teacherId)->first();
        $this->assertNotNull($classroom);
        $this->assertSame('Class 9B', $classroom->name);
        $linked = DB::table('learners')->where('classroom_id', $classroom->id)->orderBy('code')->pluck('code')->all();
        $this->assertSame(['L01', 'L02'], $linked);

        // Guru demo tidak mewarisi pelajar sungguhan bernama kelas X-2, dan kelas tanpa guru tetap tanpa pemilik.
        $this->assertNull(DB::table('learners')->where('code', 'L03')->value('classroom_id'));
        $this->assertNull(DB::table('learners')->where('code', 'L04')->value('classroom_id'));
    }

    public function test_a_student_who_has_not_started_a_problem_is_on_the_dashboard(): void
    {
        $auth = app(TuntasAuthService::class);
        $auth->registerTeacher('Bu Rina', 'rina@sekolah.sch.id', '12 IPS 2', 'gurupass123');
        $joinCode = (string) DB::table('classrooms')->where('name', 'Class 12 IPS 2')->value('join_code');
        $auth->registerStudent($joinCode, 'BARU1', '4821');
        $learnerId = (int) DB::table('learners')->where('code', 'BARU1')->value('id');
        $auth->loginTeacher('rina@sekolah.sch.id', 'gurupass123');

        Livewire::test('pages::tuntas.teacher')
            ->assertSee('BARU1')
            ->assertSee('Belum mulai')
            ->call('resetPin', $learnerId)
            ->assertSee('PIN sementara')
            ->call('setFilter', 'active')
            ->assertDontSee('wire:key="teacher-row-'.$learnerId.'"', false);
    }

    private function studentWithoutClass(string $code): void
    {
        DB::table('learners')->insert([
            'code' => $code,
            'class_name' => 'Class 10A',
            'is_private' => false,
            'pin_hash' => Hash::make('4821'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertTrue(app(TuntasAuthService::class)->loginStudent('10A', $code, '4821')['ok']);
    }

    public function test_a_student_without_a_class_joins_with_a_code_after_signing_in(): void
    {
        $joinCode = $this->classJoinCode('Class 10A');
        $this->studentWithoutClass('LAMA1');

        Livewire::test('pages::tuntas.workspace')
            ->assertSee('Gabung ke kelasmu')
            ->set('joinCode', 'SALAH9')
            ->call('joinClass')
            ->assertSee('Kode gabung kelas tidak ditemukan')
            ->set('joinCode', strtolower($joinCode))
            ->call('joinClass')
            ->assertDontSee('Gabung ke kelasmu')
            ->assertSee('Kamu sudah bergabung');

        $classroomId = DB::table('classrooms')->where('join_code', $joinCode)->value('id');
        $this->assertDatabaseHas('learners', ['code' => 'LAMA1', 'classroom_id' => $classroomId]);
        $this->assertTrue(app(TuntasAuthService::class)->loginStudent($joinCode, 'LAMA1', '4821')['ok']);
    }

    public function test_only_students_without_a_class_can_join_one_and_never_the_demo_class(): void
    {
        $auth = app(TuntasAuthService::class);
        $first = $this->classJoinCode('Class 10A');
        $second = $this->classJoinCode('Class 10B');

        $auth->registerStudent($first, 'KELAS1', '4821');
        $this->assertFalse($auth->joinClassroom($second)['ok']);
        $this->assertDatabaseHas('learners', ['code' => 'KELAS1', 'classroom_id' => DB::table('classrooms')->where('join_code', $first)->value('id')]);

        $this->studentWithoutClass('LAMA2');
        $this->assertFalse($auth->joinClassroom(ClassDemoSeeder::DEMO_JOIN_CODE)['ok']);

        $auth->enterGuestIndividual();
        $this->assertFalse($auth->joinClassroom($second)['ok']);
        Livewire::test('pages::tuntas.workspace')->assertDontSee('Gabung ke kelasmu');
    }

    public function test_join_code_guesses_are_limited(): void
    {
        $joinCode = $this->classJoinCode('Class 10A');
        $this->studentWithoutClass('LAMA3');
        $auth = app(TuntasAuthService::class);

        for ($i = 0; $i < 10; $i++) {
            $auth->joinClassroom('SALAH'.$i);
        }

        $this->assertStringContainsString('Terlalu banyak', $auth->joinClassroom($joinCode)['error']);
        $this->travel(61)->minutes();
        $this->assertTrue($auth->joinClassroom($joinCode)['ok']);
    }
}
