<?php

namespace Tests\Feature;

use App\Services\Tuntas\SymbolicVerifierService;
use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class EnglishModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        $this->seed(QuadraticCurriculumSeeder::class);
        $this->seed(ClassDemoSeeder::class);
    }

    public function test_english_locale_persists_from_landing_to_workspace_and_teacher_dashboard(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->call('setLang', 'en')
            ->assertDispatched('clarvo-locale', lang: 'en')
            ->call('startQuickIndividual')
            ->assertRedirect(route('tuntas.workspace'));

        $this->assertSame('en', session(TuntasAuthService::LOCALE_SESSION_KEY));

        $this->get(route('tuntas.workspace'))
            ->assertOk()
            ->assertSee('<html lang="en" data-clarvo-lang="en">', false)
            ->assertSee('data-lang-switch', false)
            ->assertSee('data-active-lang="en"', false)
            ->assertSee('data-lang-swap', false)
            ->assertSee('Enter a math problem')
            ->assertSee('Guest')
            ->assertDontSee('Anonymous')
            ->assertDontSee('Anonim')
            ->assertDontSee('100% Private')
            ->assertDontSee('Private · Guest')
            ->assertSee('25% of 80')
            ->assertSee('rectangle area 8 x 5');

        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123', 'en');

        $this->get(route('tuntas.teacher'))
            ->assertOk()
            ->assertSee('Class progress monitor')
            ->assertSee('Target score 0.85')
            ->assertSee('Teacher Dashboard')
            ->assertSee('Total learners')
            ->assertSee('Needs help');
    }

    public function test_workspace_english_session_sign_error_remedial_and_hint_flow(): void
    {
        session([TuntasAuthService::LOCALE_SESSION_KEY => 'en']);

        $this->mock(SymbolicVerifierService::class)
            ->shouldReceive('verify')
            ->with('2, 3', '-3, -2', 'integers_pair', 'en')
            ->once()
            ->andReturn([
                'status' => 'sign_error',
                'is_correct' => false,
                'diagnostic_note' => 'The values match, wait: both signs are wrong. Check the +/- sign again.',
            ]);

        Livewire::test('pages::tuntas.workspace')
            ->assertSet('lang', 'en')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->assertSee('Your problem')
            ->assertSee('Step')
            ->assertSee('Brief Theory:')
            ->assertSee('Find two integers whose product is +6 and whose sum is &minus;5.', false)
            ->assertSee('Your Mastery')
            ->assertSee('Target score 0.85')
            ->assertSee('Check')
            ->assertSee('Hint')
            ->set('microAnswer', '2, 3')
            ->call('submitAnswer')
            ->assertSee('0.19')
            ->assertSee('Quick review · plain language')
            ->assertSee('Sign Rule: Positive Product, Negative Sum')
            ->assertSee('Continue with new numbers');
    }

    public function test_workspace_accepts_english_presets_and_gives_english_hints(): void
    {
        session([TuntasAuthService::LOCALE_SESSION_KEY => 'en']);

        Livewire::test('pages::tuntas.workspace')
            ->call('selectPreset', 'rectangle area 8 x 5')
            ->call('startNewProblem')
            ->assertSee('Rectangle area (8 × 5)')
            ->assertSee('First formula step')
            ->call('askHint')
            ->assertSee('Hint 1:');
    }

    public function test_teacher_dashboard_english_labels_notes_and_class_isolation(): void
    {
        session([TuntasAuthService::LOCALE_SESSION_KEY => 'en']);

        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123', 'en');

        Livewire::test('pages::tuntas.teacher')
            ->assertSet('lang', 'en')
            ->assertSee('Class progress monitor')
            ->assertSee('S01')
            ->assertSee('S02')
            ->assertSee('Signed integer rules (at 02 · Self-check 1: New numbers)')
            ->assertSee('Factoring trinomials (at 04 · Self-check 2: Factor new one)')
            ->assertSee('Completed')
            ->assertSee('Safe');
    }

    public function test_landing_auth_errors_localize_in_english(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->call('setLang', 'en')
            ->set('authMode', 'register')
            ->set('authRole', 'individual')
            ->set('indName', 'Alex')
            ->set('indEmail', 'alex@example.com')
            ->set('indPassword', 'secret123')
            ->call('submitIndividualAuth')
            ->assertNoRedirect()
            ->assertSet('authError', 'Please confirm that you are 18 or older, or have parent/guardian consent to sign up.');
    }
}
