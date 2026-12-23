<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\TuntasAuthService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class StudentPinTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        config()->set('services.sympy.secret', 'test-secret');
        $this->seed();
    }

    private function registerStudent(string $joinCode, string $code, string $pin): Testable
    {
        return Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'student')
            ->set('studentClass', $joinCode)
            ->set('studentCode', $code)
            ->set('studentPin', $pin)
            ->call('submitStudentAuth');
    }

    private function legacyLearnerWithoutPin(string $joinCode, string $code): void
    {
        DB::table('learners')->insert([
            'code' => $code,
            'class_name' => 'Class 10A',
            'classroom_id' => DB::table('classrooms')->where('join_code', $joinCode)->value('id'),
            'is_private' => false,
            'pin_hash' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_sign_up_without_a_numeric_pin_is_refused(): void
    {
        $joinCode = $this->classJoinCode();

        foreach (['', '12', 'abcd', '1234567'] as $pin) {
            $this->registerStudent($joinCode, 'P01', $pin)
                ->assertNoRedirect()
                ->assertSee('PIN wajib 4 sampai 6 angka');
        }

        $this->assertDatabaseMissing('learners', ['code' => 'P01']);
        $this->registerStudent($joinCode, 'P01', '2468')->assertRedirect(route('tuntas.workspace'));
    }

    public function test_student_without_a_pin_must_set_one_before_using_the_workspace(): void
    {
        $joinCode = $this->classJoinCode();
        $this->legacyLearnerWithoutPin($joinCode, 'P02');

        $this->assertTrue(app(TuntasAuthService::class)->loginStudent('Class 10A', 'P02')['ok']);

        Livewire::test('pages::tuntas.workspace')
            ->assertSee('Buat PIN dulu')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->set('newPin', '1357')
            ->set('newPinConfirm', '1358')
            ->call('savePin')
            ->assertSee('Kedua PIN tidak sama')
            ->set('newPinConfirm', '1357')
            ->call('savePin')
            ->assertDontSee('Buat PIN dulu');

        $learnerId = DB::table('learners')->where('code', 'P02')->value('id');
        $this->assertDatabaseMissing('learning_sessions', ['learner_id' => $learnerId]);

        $auth = app(TuntasAuthService::class);
        $auth->logout();
        $this->assertFalse($auth->loginStudent('Class 10A', 'P02')['ok']);
        $this->assertTrue($auth->loginStudent('Class 10A', 'P02', '1357')['ok']);
    }

    public function test_pin_guessing_hits_an_hourly_cap_per_account(): void
    {
        $joinCode = $this->classJoinCode();
        $this->registerStudent($joinCode, 'P03', '9135');
        $auth = app(TuntasAuthService::class);
        $auth->logout();

        // Empat tebakan salah tiap menit lolos dari batas per menit, tetapi batas per jam tetap menahan.
        for ($minute = 0; $minute < 5; $minute++) {
            for ($i = 0; $i < 4; $i++) {
                $this->assertFalse($auth->loginStudent($joinCode, 'P03', sprintf('%04d', $minute * 4 + $i))['ok']);
            }
            $this->travel(61)->seconds();
        }

        $blocked = $auth->loginStudent($joinCode, 'P03', '9135');
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', $blocked['error']);

        $this->travel(61)->minutes();
        $this->assertTrue($auth->loginStudent($joinCode, 'P03', '9135')['ok']);
    }

    public function test_teacher_resets_a_pin_in_their_own_class_only(): void
    {
        $auth = app(TuntasAuthService::class);
        $auth->registerTeacher('Bu Dina', 'dina@sekolah.sch.id', '11 IPA 1', 'gurupass123');
        $dinaId = DB::table('users')->where('email', 'dina@sekolah.sch.id')->value('id');
        $joinCode = (string) DB::table('classrooms')->where('teacher_user_id', $dinaId)->value('join_code');
        $auth->logout();

        $this->registerStudent($joinCode, 'P04', '4826');
        app(GateControllerService::class)->startSession('P04', 'x^2 - 5x + 6 = 0');
        $learnerId = (int) DB::table('learners')->where('code', 'P04')->value('id');
        $auth->logout();

        // Guru lain tidak bisa mereset PIN pelajar kelas Bu Dina.
        $auth->registerTeacher('Penyusup', 'penyusup@contoh.id', '11 IPA 1', 'gurupass123');
        Livewire::test('pages::tuntas.teacher')->call('resetPin', $learnerId)->assertDontSee('PIN sementara');
        $auth->logout();
        $this->assertTrue($auth->loginStudent($joinCode, 'P04', '4826')['ok']);
        $auth->logout();

        $auth->loginTeacher('dina@sekolah.sch.id', 'gurupass123');
        $component = Livewire::test('pages::tuntas.teacher')->call('resetPin', $learnerId)->assertSee('PIN sementara');
        $tempPin = (string) $component->get('resetNotice')['pin'];
        $this->assertMatchesRegularExpression('/^\d{6}$/', $tempPin);
        $auth->logout();

        $this->assertFalse($auth->loginStudent($joinCode, 'P04', '4826')['ok']);
        $this->assertTrue($auth->loginStudent($joinCode, 'P04', $tempPin)['ok']);
        Livewire::test('pages::tuntas.workspace')->assertSee('Buat PIN dulu');
    }

    public function test_a_set_pin_screen_left_open_cannot_replace_the_pin_the_student_chose(): void
    {
        $joinCode = $this->classJoinCode();
        $this->legacyLearnerWithoutPin($joinCode, 'P05');
        $auth = app(TuntasAuthService::class);

        $auth->loginStudent($joinCode, 'P05');
        $leftOpen = session('tuntas_auth');
        $auth->loginStudent($joinCode, 'P05');
        $this->assertTrue($auth->setStudentPin('4821', '4821')['ok']);

        session(['tuntas_auth' => $leftOpen]);
        $this->assertFalse($auth->setStudentPin('1357', '1357')['ok']);

        $auth->logout();
        $this->assertTrue($auth->loginStudent($joinCode, 'P05', '4821')['ok']);
    }

    public function test_a_pin_reset_signs_out_browsers_that_were_already_signed_in(): void
    {
        $joinCode = $this->classJoinCode();
        $this->registerStudent($joinCode, 'P06', '4821');
        $oldBrowser = session('tuntas_auth');
        $openTab = Livewire::test('pages::tuntas.workspace');

        $this->resetPinAsOwner($joinCode, 'P06');

        session(['tuntas_auth' => $oldBrowser]);
        $learners = DB::table('learners')->count();
        $openTab->set('problemInput', '2x + 6 = 14');
        session(['tuntas_auth' => $oldBrowser]);
        $openTab->call('startNewProblem')
            ->assertRedirect(route('tuntas.landing', ['auth' => 'login', 'role' => 'student']));
        $this->assertSame(0, DB::table('learning_sessions')->where('learner_id', $oldBrowser['learner_id'])->count());
        $this->assertSame($learners, DB::table('learners')->count());

        session(['tuntas_auth' => $oldBrowser]);
        $this->get(route('tuntas.workspace'))
            ->assertRedirect(route('tuntas.landing', ['auth' => 'login', 'role' => 'student']));
    }

    public function test_the_temporary_pin_works_after_a_lockout_but_cannot_be_kept(): void
    {
        $joinCode = $this->classJoinCode();
        $this->registerStudent($joinCode, 'P07', '4821');
        $auth = app(TuntasAuthService::class);
        for ($i = 0; $i < 10; $i++) {
            $auth->loginStudent($joinCode, 'P07', '0000');
        }
        $this->assertStringContainsString('Terlalu banyak', $auth->loginStudent($joinCode, 'P07', '4821')['error']);

        $tempPin = $this->resetPinAsOwner($joinCode, 'P07');

        $this->assertTrue($auth->loginStudent($joinCode, 'P07', $tempPin)['ok']);
        $this->assertFalse($auth->setStudentPin($tempPin, $tempPin)['ok']);
        $this->assertTrue($auth->setStudentPin('7391', '7391')['ok']);
        Livewire::test('pages::tuntas.workspace')->assertNoRedirect()->assertDontSee('Buat PIN dulu');
    }

    public function test_the_sign_in_field_accepts_old_pins_longer_than_six_characters(): void
    {
        $pinField = function (string $mode): string {
            $html = Livewire::test('pages::tuntas.landing')->call('openAuth', $mode, 'student')->html();
            preg_match('/<input[^>]*id="auth-student-pin"[^>]*>/s', $html, $match);

            return $match[0];
        };

        $this->assertStringNotContainsString('maxlength', $pinField('login'));
        $this->assertStringNotContainsString('inputmode', $pinField('login'));
        $this->assertStringContainsString('maxlength="6"', $pinField('register'));
    }

    private function resetPinAsOwner(string $joinCode, string $code): string
    {
        $auth = app(TuntasAuthService::class);
        $teacherId = DB::table('classrooms')->where('join_code', $joinCode)->value('teacher_user_id');
        $auth->logout();
        $auth->loginTeacher((string) DB::table('users')->where('id', $teacherId)->value('email'), 'gurupass123');
        $res = $auth->resetStudentPin((int) DB::table('learners')->where('code', $code)->value('id'));
        $auth->logout();

        return (string) $res['pin'];
    }

    public function test_guesses_with_the_wrong_class_do_not_lock_the_student_out(): void
    {
        $joinCode = $this->classJoinCode();
        $this->registerStudent($joinCode, 'P08', '4821');
        $auth = app(TuntasAuthService::class);
        $auth->logout();

        $this->guessWrong(fn () => $auth->loginStudent('Class 12Z', 'P08', '0000'));

        $this->fromAnotherNetwork();
        $this->assertTrue($auth->loginStudent($joinCode, 'P08', '4821')['ok']);
    }

    public function test_a_browser_that_signed_in_before_is_not_locked_out_by_someone_else(): void
    {
        $joinCode = $this->classJoinCode();
        $this->registerStudent($joinCode, 'P09', '4821');
        $ownBrowser = $this->rememberedBrowser();
        $auth = app(TuntasAuthService::class);
        $auth->logout();

        // Teman sekelas di Wi-Fi yang sama, tahu kelas dan kode pelajarnya.
        $this->guessWrong(fn () => $auth->loginStudent($joinCode, 'P09', '0000'));
        $this->assertStringContainsString('Terlalu banyak', $auth->loginStudent($joinCode, 'P09', '4821')['error']);

        $this->useBrowser($ownBrowser);
        $this->assertTrue($auth->loginStudent($joinCode, 'P09', '4821')['ok']);
    }

    public function test_a_remembered_browser_still_has_its_own_guess_limit(): void
    {
        $joinCode = $this->classJoinCode();
        $this->registerStudent($joinCode, 'P10', '4821');
        $this->useBrowser($this->rememberedBrowser());
        $auth = app(TuntasAuthService::class);
        $auth->logout();

        $this->guessWrong(fn () => $auth->loginStudent($joinCode, 'P10', '0000'));

        $this->assertStringContainsString('Terlalu banyak', $auth->loginStudent($joinCode, 'P10', '4821')['error']);
    }

    public function test_a_pin_reset_makes_the_browser_a_stranger_again(): void
    {
        $joinCode = $this->classJoinCode();
        $this->registerStudent($joinCode, 'P11', '4821');
        $oldBrowser = $this->rememberedBrowser();
        $tempPin = $this->resetPinAsOwner($joinCode, 'P11');
        $auth = app(TuntasAuthService::class);

        $this->guessWrong(fn () => $auth->loginStudent($joinCode, 'P11', '0000'));

        $this->useBrowser($oldBrowser);
        $this->assertStringContainsString('Terlalu banyak', $auth->loginStudent($joinCode, 'P11', $tempPin)['error']);
    }

    public function test_a_teachers_own_browser_is_not_locked_out_either(): void
    {
        $auth = app(TuntasAuthService::class);
        $auth->registerTeacher('Bu Tia', 'tia@sekolah.sch.id', '10D', 'gurupass123');
        $ownBrowser = $this->rememberedBrowser();
        $auth->logout();

        $this->guessWrong(fn () => $auth->loginTeacher('tia@sekolah.sch.id', 'salah'));
        $this->assertFalse($auth->loginTeacher('tia@sekolah.sch.id', 'gurupass123')['ok']);

        $this->useBrowser($ownBrowser);
        $this->assertTrue($auth->loginTeacher('tia@sekolah.sch.id', 'gurupass123')['ok']);
    }

    /** 20 tebakan dalam sekitar empat menit: cukup untuk mengunci akun selama sejam. */
    private function guessWrong(\Closure $attempt): void
    {
        for ($minute = 0; $minute < 5; $minute++) {
            for ($i = 0; $i < 4; $i++) {
                $attempt();
            }
            $this->travel(61)->seconds();
        }
    }

    private function fromAnotherNetwork(): void
    {
        request()->server->set('REMOTE_ADDR', '203.0.113.9');
    }

    private function rememberedBrowser(): string
    {
        $cookie = Cookie::queued(TuntasAuthService::KNOWN_BROWSER_COOKIE);
        $this->assertNotNull($cookie);
        Cookie::unqueue(TuntasAuthService::KNOWN_BROWSER_COOKIE);

        return (string) $cookie->getValue();
    }

    private function useBrowser(string $cookie): void
    {
        request()->cookies->set(TuntasAuthService::KNOWN_BROWSER_COOKIE, $cookie);
    }
}
