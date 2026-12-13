<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\IsomorphicItemGeneratorService;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Issue #16: sesi menutup soal milik siswa, dan gerbang serta transfer aritmetika meniru bentuk soal siswa.
 */
class OwnProblemClosureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        $this->seed(QuadraticCurriculumSeeder::class);
        // Pemeriksa palsu menerima semua jawaban, jadi tes ini hanya menguji alur langkah.
        Http::fake(['127.0.0.1:8001/*' => Http::response(['status' => 'correct', 'is_correct' => true, 'diagnostic_note' => 'Tepat.'])]);
    }

    /** @return list<string> pesan tutor untuk tiap langkah, dari langkah 1 sampai sesi selesai */
    private function playWholeSession(string $problem, string $lang = 'id'): array
    {
        $gate = app(GateControllerService::class);
        $sessionId = $gate->startSession('T16', $problem, 'Mandiri', true, $lang)['session_id'];

        $messages = [];
        for ($i = 0; $i < 10 && $gate->getActiveStepData($sessionId); $i++) {
            $messages[] = $gate->submitAttempt($sessionId, 'jawaban', $lang)['tutor_message'];
        }

        return $messages;
    }

    public function test_the_learner_is_told_their_own_problem_is_solved_before_the_transfer(): void
    {
        $messages = $this->playWholeSession('1 + 1 =');

        $this->assertCount(4, $messages);
        $this->assertStringStartsWith('Kamu sudah menyelesaikan soalmu, 1 + 1: jawabannya 2.', $messages[2]);
        $this->assertStringNotContainsString('Kamu sudah menyelesaikan soalmu', $messages[1]);
    }

    public function test_the_closing_message_names_the_learners_own_problem(): void
    {
        $messages = $this->playWholeSession('1 + 1 =');

        $last = end($messages);
        $this->assertStringContainsString('seluruh langkah soal ini telah tuntas', $last);
        $this->assertStringContainsString('Kamu sudah menjawab soalmu, 1 + 1 (2)', $last);
    }

    public function test_a_quadratic_session_closes_on_the_learners_own_roots(): void
    {
        $messages = $this->playWholeSession('x^2 - 5x + 6 = 0');

        $this->assertMatchesRegularExpression('/Kamu sudah menjawab soalmu, x\^2 - 5x \+ 6 = 0 \((2, 3|3, 2)\)/', end($messages));
    }

    public function test_the_closing_lines_follow_english_mode(): void
    {
        $messages = $this->playWholeSession('1 + 1 =', 'en');

        $this->assertStringStartsWith('You solved your problem, 1 + 1: the answer is 2.', $messages[2]);
        $this->assertStringContainsString('You answered your problem, 1 + 1 (2)', end($messages));
    }

    public function test_the_arithmetic_gate_keeps_the_learners_operation_with_new_numbers(): void
    {
        $items = app(IsomorphicItemGeneratorService::class);
        $params = $items->parseProblem('1 + 1 =');

        for ($i = 0; $i < 25; $i++) {
            $gate = $items->forMainProblem(2, $params);

            $this->assertMatchesRegularExpression('/hasil dari (\d+) \+ (\d+)\?$/', $gate['prompt']);
            preg_match('/hasil dari (\d+) \+ (\d+)\?$/', $gate['prompt'], $m);
            $this->assertSame((string) ((int) $m[1] + (int) $m[2]), $gate['expected_expr']);
            $this->assertNotSame('2', $gate['expected_expr']);
        }
    }

    public function test_the_arithmetic_transfer_keeps_the_learners_shape_with_new_numbers(): void
    {
        $items = app(IsomorphicItemGeneratorService::class);
        $params = $items->parseProblem('(12 + 8) * 3');

        for ($i = 0; $i < 25; $i++) {
            $transfer = $items->forMainProblem(4, $params);

            $this->assertMatchesRegularExpression('/: \((\d+) \+ (\d+)\) × (\d+)\.$/u', $transfer['prompt']);
            preg_match('/: \((\d+) \+ (\d+)\) × (\d+)\.$/u', $transfer['prompt'], $m);
            $this->assertSame((string) (((int) $m[1] + (int) $m[2]) * (int) $m[3]), $transfer['expected_expr']);
            $this->assertNotSame('60', $transfer['expected_expr']);
        }
    }

    public function test_a_gate_on_a_division_part_still_has_a_whole_number_answer(): void
    {
        $items = app(IsomorphicItemGeneratorService::class);
        $params = $items->parseProblem('(18 / 3) + 4');

        for ($i = 0; $i < 25; $i++) {
            $gate = $items->forMainProblem(2, $params);

            $this->assertMatchesRegularExpression('/^\d+$/', $gate['expected_expr']);
            $this->assertMatchesRegularExpression('/hasil dari \d+ \/ \d+\?$/', $gate['prompt']);
        }
    }
}
