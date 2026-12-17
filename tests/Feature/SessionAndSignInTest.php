<?php

namespace Tests\Feature;

use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SessionAndSignInTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        config()->set('services.sympy.secret', 'test-secret');
        $this->seed();
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();
        parent::tearDown();
    }

    public function test_sign_in_gives_the_browser_a_new_session_id(): void
    {
        $auth = app(TuntasAuthService::class);

        foreach ([
            fn () => $auth->loginStudent('Class X-2', 'S01', ClassDemoSeeder::DEMO_STUDENT_PIN),
            fn () => $auth->loginTeacher('guru@tuntas.local', 'tuntas123'),
            fn () => $auth->loginIndividual('raka@tuntas.local', 'tuntas123'),
            fn () => $auth->enterGuestIndividual(),
        ] as $signIn) {
            session()->start();
            $before = session()->getId();
            $signIn();
            $this->assertNotSame($before, session()->getId());
            $auth->logout();
        }
    }

    public function test_sign_out_drops_the_old_session_but_keeps_the_language_and_guest_count(): void
    {
        $auth = app(TuntasAuthService::class);
        $auth->loginTeacher('guru@tuntas.local', 'tuntas123');
        session([TuntasAuthService::LOCALE_SESSION_KEY => 'en', TuntasAuthService::GUEST_SESSION_COUNT_SESSION_KEY => 2, 'leftover' => 'x']);
        $before = session()->getId();
        $token = session()->token();

        $auth->logout();

        $this->assertNotSame($before, session()->getId());
        $this->assertNotSame($token, session()->token());
        $this->assertNull(session('tuntas_auth'));
        $this->assertNull(session('leftover'));
        $this->assertSame('en', session(TuntasAuthService::LOCALE_SESSION_KEY));
        $this->assertSame(2, session(TuntasAuthService::GUEST_SESSION_COUNT_SESSION_KEY));
    }

    public function test_one_classroom_mistyping_at_once_does_not_lock_out_the_school_ip(): void
    {
        $joinCode = $this->classJoinCode();
        $auth = app(TuntasAuthService::class);
        for ($i = 1; $i <= 41; $i++) {
            $auth->registerStudent($joinCode, sprintf('K%02d', $i), '2468');
            $auth->logout();
        }

        // 40 pelajar salah ketik PIN sekali dalam semenit dari IP sekolah yang sama.
        for ($i = 1; $i <= 40; $i++) {
            $this->assertFalse($auth->loginStudent($joinCode, sprintf('K%02d', $i), '0000')['ok']);
        }

        $this->assertTrue($auth->loginStudent($joinCode, 'K41', '2468')['ok']);
    }

    public function test_registering_a_code_taken_a_moment_earlier_shows_the_friendly_error(): void
    {
        $joinCode = $this->classJoinCode();

        // Meniru dua pendaftaran bersamaan: baris lain dengan kode yang sama masuk tepat sebelum insert ini.
        DB::unprepared("CREATE TRIGGER race_r01 BEFORE INSERT ON learners WHEN NEW.code = 'R01' AND NOT EXISTS (SELECT 1 FROM learners WHERE code = 'R01') BEGIN INSERT INTO learners (code, class_name, is_private, pin_must_change, created_at, updated_at) VALUES ('R01', 'Class 10A', 0, 0, datetime('now'), datetime('now')); END;");

        Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'student')
            ->set('studentClass', $joinCode)
            ->set('studentCode', 'R01')
            ->set('studentPin', '2468')
            ->call('submitStudentAuth')
            ->assertNoRedirect()
            ->assertSee('Kode Pelajar R01 sudah terdaftar');
    }

    public function test_a_repeated_random_private_code_is_retried_instead_of_failing(): void
    {
        $codes = ['AAAAAA', 'AAAAAA', 'BBBBBB'];
        // Hanya kode 6 karakter yang dipalsukan; string acak lain (ID sesi, token) tetap acak.
        Str::createRandomStringsUsing(function (int $length) use (&$codes) {
            return $length === 6
                ? (array_shift($codes) ?? 'CCCCCC')
                : substr(bin2hex(random_bytes($length)), 0, $length);
        });

        $auth = app(TuntasAuthService::class);
        $auth->enterGuestIndividual();
        $first = $auth->ensureGuestLearner();
        $auth->logout();
        $auth->enterGuestIndividual();
        $second = $auth->ensureGuestLearner();

        $this->assertSame('IND-AAAAAA', $first['code']);
        $this->assertSame('IND-BBBBBB', $second['code']);
    }

    public function test_two_teacher_sign_ups_with_one_email_end_in_the_friendly_error(): void
    {
        DB::unprepared("CREATE TRIGGER race_email BEFORE INSERT ON users WHEN NEW.email = 'kembar@sekolah.sch.id' AND NOT EXISTS (SELECT 1 FROM users WHERE email = 'kembar@sekolah.sch.id') BEGIN INSERT INTO users (name, email, password, role, created_at, updated_at) VALUES ('Lain', 'kembar@sekolah.sch.id', 'x', 'teacher', datetime('now'), datetime('now')); END;");

        $res = app(TuntasAuthService::class)->registerTeacher('Bu Kembar', 'kembar@sekolah.sch.id', '9A', 'gurupass123');

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('sudah terdaftar', $res['error']);
    }
}
