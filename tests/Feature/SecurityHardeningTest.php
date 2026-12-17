<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\GeminiSocraticService;
use App\Services\Tuntas\TuntasAuthService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        config()->set('services.sympy.secret', 'test-secret');
        $this->seed();
        RateLimiter::clear('clarvo:gemini:daily:'.now()->toDateString());
    }

    public function test_workspace_identity_properties_are_locked_against_client_tampering(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->call('startQuickIndividual')
            ->assertRedirect(route('tuntas.workspace'));

        foreach ([
            ['sessionId', 999],
            ['learnerCode', 'S02'],
            ['className', 'Class X-2'],
            ['isPrivate', false],
            ['isGuest', false],
            ['guestSessionsUsed', 0],
            ['role', 'student'],
        ] as [$property, $tamperedValue]) {
            $caught = false;

            try {
                Livewire::test('pages::tuntas.workspace')->set($property, $tamperedValue);
            } catch (CannotUpdateLockedPropertyException) {
                $caught = true;
            }

            $this->assertTrue($caught, "Expected locked property exception for {$property}");
        }
    }

    public function test_teacher_class_property_is_locked_and_queries_stay_isolated(): void
    {
        $gate = app(GateControllerService::class);
        $gate->startSession('A01', 'x^2 - 7x + 12 = 0', 'Class 11 IPA 1', false);
        $gate->startSession('B02', 'x^2 - 9 = 0', 'Kelas X-2', false);
        $this->placeInDemoClass('B02');

        app(TuntasAuthService::class)->registerTeacher('Bu Dina', 'dina@sekolah.sch.id', '11 IPA 1', 'gurupass123');
        $dinaId = DB::table('users')->where('email', 'dina@sekolah.sch.id')->value('id');
        DB::table('learners')->where('code', 'A01')->update(['classroom_id' => DB::table('classrooms')->where('teacher_user_id', $dinaId)->value('id')]);

        $caught = false;
        try {
            Livewire::test('pages::tuntas.teacher')->set('teacherClass', 'Class X-2');
        } catch (CannotUpdateLockedPropertyException) {
            $caught = true;
        }
        $this->assertTrue($caught);

        Livewire::test('pages::tuntas.teacher')
            ->assertSee('A01')
            ->assertDontSee('S01')
            ->assertDontSee('B02');

        // Guru demo melihat pelajar kelas demonya, termasuk yang tercatat dengan format Kelas X-2.
        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');

        Livewire::test('pages::tuntas.teacher')
            ->assertSee('S01')
            ->assertSee('B02')
            ->assertDontSee('A01');
    }

    public function test_login_rate_limiter_blocks_repeated_failed_attempts(): void
    {
        $auth = app(TuntasAuthService::class);
        $auth->registerStudent($this->classJoinCode(), 'S15', '4321');
        $auth->logout();

        for ($i = 0; $i < 5; $i++) {
            $res = $auth->loginTeacher('guru@tuntas.local', 'salah');
            $this->assertFalse($res['ok']);
        }
        $blockedTeacher = $auth->loginTeacher('guru@tuntas.local', 'tuntas123');
        $this->assertFalse($blockedTeacher['ok']);
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', $blockedTeacher['error']);

        for ($i = 0; $i < 5; $i++) {
            $res = $auth->loginStudent('Class 10A', 'S15', '0000');
            $this->assertFalse($res['ok']);
        }
        $blockedStudent = $auth->loginStudent('Class 10A', 'S15', '4321');
        $this->assertFalse($blockedStudent['ok']);
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', $blockedStudent['error']);

        for ($i = 0; $i < 5; $i++) {
            $res = $auth->loginIndividual('raka@tuntas.local', 'salah');
            $this->assertFalse($res['ok']);
        }
        $blockedInd = $auth->loginIndividual('raka@tuntas.local', 'tuntas123');
        $this->assertFalse($blockedInd['ok']);
        $this->assertStringContainsString('Terlalu banyak percobaan masuk', $blockedInd['error']);
    }

    public function test_workspace_tutor_rate_limiter_stops_excessive_guest_requests(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->call('startQuickIndividual')
            ->assertRedirect(route('tuntas.workspace'));

        $component = Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->assertNotSet('sessionId', null);

        // 1 startNewProblem + 24 askHint = 25 (batas per menit tamu), aksi ke-26 ditolak sebelum ke tutor/Gemini
        for ($i = 0; $i < 24; $i++) {
            $component->call('askHint');
        }

        $component
            ->call('askHint')
            ->assertSee('Terlalu banyak permintaan ke tutor dalam waktu singkat');
    }

    public function test_gemini_daily_limit_gracefully_falls_back_to_system_message(): void
    {
        config()->set('services.gemini.api_key', 'fake-key');
        config()->set('services.gemini.daily_limit', 2);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => 'Versi parafrase aman.']]],
                ]],
            ], 200),
        ]);

        $gemini = app(GeminiSocraticService::class);
        $fallback = 'Periksa kembali tanda negatif pada kedua faktor.';

        $this->assertSame('Versi parafrase aman.', $gemini->rewordFeedback($fallback));
        $this->assertSame('Versi parafrase aman.', $gemini->rewordFeedback($fallback));
        $this->assertSame($fallback, $gemini->rewordFeedback($fallback));

        Http::assertSentCount(2);
    }

    public function test_deployment_configs_disable_demo_seeding_by_default(): void
    {
        $renderYaml = file_get_contents(base_path('render.yaml'));
        $dockerfile = file_get_contents(base_path('Dockerfile'));

        $this->assertNotFalse($renderYaml);
        $this->assertNotFalse($dockerfile);
        $this->assertDoesNotMatchRegularExpression('/CLARVO_SEED_DEMO\s*\n\s*value:\s*true/', $renderYaml);
        $this->assertStringContainsString('CLARVO_SEED_DEMO=false', $dockerfile);
    }
}
