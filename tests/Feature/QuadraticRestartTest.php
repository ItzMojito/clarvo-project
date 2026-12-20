<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QuadraticRestartTest extends TestCase
{
    use RefreshDatabase;

    private GateControllerService $gate;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        $this->seed(QuadraticCurriculumSeeder::class);
        $this->gate = app(GateControllerService::class);
    }

    private function verifierSays(bool $correct): void
    {
        Http::swap(new Factory);
        Http::fake(['127.0.0.1:8001/*' => Http::response([
            'status' => $correct ? 'correct' : 'wrong',
            'is_correct' => $correct,
            'diagnostic_note' => $correct ? 'Tepat.' : 'Belum tepat.',
        ])]);
    }

    private function start(string $problem): int
    {
        return $this->gate->startSession('T01', $problem)['session_id'];
    }

    private function activeStep(int $sessionId): int
    {
        return (int) $this->gate->getActiveStepData($sessionId)['step']->step_order;
    }

    private function mastery(string $concept): object
    {
        return DB::table('student_masteries as sm')
            ->join('concepts as c', 'c.id', '=', 'sm.concept_id')
            ->where('c.code', $concept)
            ->first(['sm.p_l', 'sm.total_attempts', 'sm.last_practiced_at']);
    }

    private function finish(int $sessionId): void
    {
        $this->verifierSays(true);
        // Batas 20 hanya pengaman supaya tes gagal, bukan berputar terus.
        for ($i = 0; $i < 20 && $this->gate->getActiveStepData($sessionId); $i++) {
            $this->gate->submitAttempt($sessionId, 'jawaban benar');
        }
        $this->assertSame('completed', DB::table('learning_sessions')->where('id', $sessionId)->value('status'));
    }

    public function test_a_learner_who_finished_a_quadratic_starts_the_next_one_at_the_factor_form(): void
    {
        $this->finish($this->start('x^2 - 5x + 6 = 0'));

        $this->assertSame(3, $this->activeStep($this->start('x^2 + 7x + 12 = 0')));
    }

    public function test_the_prerequisite_is_rechecked_once_the_waiting_time_has_passed(): void
    {
        $this->finish($this->start('x^2 - 5x + 6 = 0'));
        $this->travel(config('tuntas.recheck_after_hours') + 1)->hours();

        $this->assertSame(2, $this->activeStep($this->start('x^2 + 7x + 12 = 0')));
    }

    public function test_the_pair_exercise_scores_both_the_sign_rules_and_the_product_and_sum(): void
    {
        $sessionId = $this->start('x^2 - 5x + 6 = 0');

        $this->verifierSays(false);
        $this->gate->submitAttempt($sessionId, '2, 3');

        // Angka yang sama dengan contoh kerja di esai: 0,30 turun menjadi 0,19.
        $this->assertEqualsWithDelta(0.19, (float) $this->mastery('signed_integer_rules')->p_l, 0.005);
        $this->assertEqualsWithDelta(0.19, (float) $this->mastery('integer_product_sum')->p_l, 0.005);
        $this->assertSame(1, (int) $this->mastery('integer_product_sum')->total_attempts);
    }

    public function test_a_hinted_correct_pair_scores_neither_concept(): void
    {
        $sessionId = $this->start('x^2 - 5x + 6 = 0');
        $this->gate->requestHint($sessionId);

        $this->verifierSays(true);
        $this->gate->submitAttempt($sessionId, '-2, -3');

        $this->assertEqualsWithDelta(0.30, (float) $this->mastery('signed_integer_rules')->p_l, 0.0001);
        $this->assertEqualsWithDelta(0.30, (float) $this->mastery('integer_product_sum')->p_l, 0.0001);
    }

    public function test_linear_practice_does_not_count_as_product_and_sum(): void
    {
        $this->finish($this->start('2x + 6 = 14'));

        $this->assertGreaterThanOrEqual(0.85, (float) $this->mastery('signed_integer_rules')->p_l);
        $this->assertEqualsWithDelta(0.30, (float) $this->mastery('integer_product_sum')->p_l, 0.0001);
        $this->assertSame(1, $this->activeStep($this->start('x^2 - 5x + 6 = 0')));
    }
}
