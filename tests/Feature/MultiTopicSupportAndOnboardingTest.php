<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\IsomorphicItemGeneratorService;
use App\Services\Tuntas\PrerequisiteGraphService;
use App\Services\Tuntas\SymbolicVerifierService;
use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class MultiTopicSupportAndOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        $this->seed(QuadraticCurriculumSeeder::class);
        $this->seed(ClassDemoSeeder::class);
    }

    public function test_clarvo_rebrand_and_masukkan_soal_labels_render_cleanly(): void
    {
        $this->get(route('tuntas.landing'))
            ->assertStatus(200)
            ->assertSee('Clarvo')
            ->assertSee('Buat akun Clarvo')
            ->assertDontSee('TUNTAS');

        app(TuntasAuthService::class)->registerStudent($this->classJoinCode(), 'S21', '2468');

        $this->get(route('tuntas.workspace'))
            ->assertStatus(200)
            ->assertSee('Clarvo')
            ->assertSee('Masukkan soal matematika')
            ->assertSee('Masukkan soal')
            ->assertDontSee('Mulai Latihan Persamaan Kuadrat')
            ->assertDontSee('Soal Persamaan Kuadrat');

        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');

        $this->get(route('tuntas.teacher'))
            ->assertStatus(200)
            ->assertSee('Clarvo')
            ->assertDontSee('Tentang TUNTAS');
    }

    public function test_post_login_welcome_popup_opens_once_per_login_for_every_role(): void
    {
        // 1. Siswa mendaftar -> redirect ke workspace -> pop-up tahap pengembangan & daftar dukungan auto-open sekali
        Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'student')
            ->set('studentClass', $this->classJoinCode())
            ->set('studentCode', 'S22')
            ->set('studentPin', '2468')
            ->call('submitStudentAuth')
            ->assertRedirect(route('tuntas.workspace'));

        $this->assertTrue((bool) session('clarvo_just_logged_in'));

        $this->get(route('tuntas.workspace'))
            ->assertStatus(200)
            ->assertSee('id="clarvo-welcome-dialog"', false)
            ->assertSee('data-auto-open="true"', false)
            ->assertSee('tahap pengembangan aktif', false)
            ->assertSee('Modulus')
            ->assertSee('Hasil Bagi')
            ->assertSee('Persamaan Linear');

        // Refresh berikutnya tidak membuka pop-up lagi secara otomatis
        $this->assertFalse((bool) session('clarvo_just_logged_in'));
        $this->get(route('tuntas.workspace'))
            ->assertStatus(200)
            ->assertSee('id="clarvo-welcome-dialog"', false)
            ->assertDontSee('id="clarvo-welcome-dialog" data-auto-open="true"', false);

        // 2. Guru login -> pop-up muncul otomatis di Dasbor Guru
        $this->post(route('tuntas.logout'));
        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');

        $this->get(route('tuntas.teacher'))
            ->assertStatus(200)
            ->assertSee('id="clarvo-welcome-dialog"', false)
            ->assertSee('data-auto-open="true"', false)
            ->assertSee('Tahap Pengembangan');

        // 3. Individual login -> pop-up muncul lagi
        $this->post(route('tuntas.logout'));
        app(TuntasAuthService::class)->enterGuestIndividual('Raka');
        $this->assertTrue((bool) session('clarvo_just_logged_in'));
    }

    public function test_parser_supports_modulo_division_linear_and_basic_formulas(): void
    {
        $gen = new IsomorphicItemGeneratorService;

        $mod = $gen->parseProblem('17 mod 5');
        $this->assertSame('modulo', $mod['family']);
        $this->assertSame(3, $mod['q']);
        $this->assertSame(2, $mod['r']);

        $modPct = $gen->parseProblem('29 % 6');
        $this->assertSame('modulo', $modPct['family']);
        $this->assertSame(5, $modPct['r']);

        $div = $gen->parseProblem('19 / 4');
        $this->assertSame('division', $div['family']);
        $this->assertSame(4, $div['q']);
        $this->assertSame(3, $div['r']);

        $divColon = $gen->parseProblem('48 : 6');
        $this->assertSame('division', $divColon['family']);
        $this->assertSame(8, $divColon['q']);
        $this->assertSame(0, $divColon['r']);

        $lin = $gen->parseProblem('2x + 6 = 14');
        $this->assertSame('linear', $lin['family']);
        $this->assertSame(8, $lin['rhs']);
        $this->assertSame('4', $lin['expected_x']);

        $pct = $gen->parseProblem('25% dari 80');
        $this->assertSame('formula', $pct['family']);
        $this->assertSame('percent', $pct['subtype']);
        $this->assertSame('20', $pct['expected']);

        $pyth = $gen->parseProblem('pythagoras 3, 4');
        $this->assertSame('formula', $pyth['family']);
        $this->assertSame('pythagoras', $pyth['subtype']);
        $this->assertSame('5', $pyth['expected']);

        $geom = $gen->parseProblem('luas persegi panjang 8 x 5');
        $this->assertSame('formula', $geom['family']);
        $this->assertSame('geometry', $geom['subtype']);
        $this->assertSame('40', $geom['expected']);

        $root = $gen->parseProblem('sqrt(144)');
        $this->assertSame('formula', $root['family']);
        $this->assertSame('root', $root['subtype']);
        $this->assertSame(12, $root['root']);

        $arith = $gen->parseProblem('(12 + 8) * 3');
        $this->assertSame('formula', $arith['family']);
        $this->assertSame('arithmetic', $arith['subtype']);
        $this->assertSame('60', $arith['expected']);
    }

    public function test_modulo_full_socratic_bkt_and_remedial_flow(): void
    {
        $verifier = $this->mock(SymbolicVerifierService::class);
        $verifier->shouldReceive('verify')->once()->andReturn([
            'status' => 'wrong',
            'is_correct' => false,
            'diagnostic_note' => 'Belum tepat.',
        ]);
        $verifier->shouldReceive('verify')->times(4)->andReturn([
            'status' => 'correct',
            'is_correct' => true,
            'diagnostic_note' => 'Tepat.',
        ]);

        $gate = app(GateControllerService::class);
        $start = $gate->startSession('M01', '17 mod 5');

        $this->assertTrue($start['ok']);
        $this->assertStringContainsString('modulus', mb_strtolower($start['theory_message']));
        $this->assertStringContainsString('17 mod 5', $start['challenge_message']);

        $sid = $start['session_id'];

        // Jawab salah langkah 1 -> turun ke tier baby & masuk remedial modulus
        $wrong = $gate->submitAttempt($sid, '2');
        $this->assertSame('baby', $wrong['theory_tier']);
        $this->assertTrue($wrong['entered_remedial']);

        $review = $gate->getRemedialReview($sid);
        $this->assertStringContainsString('modulus', $review['badge']);

        $gate->continueAfterReview($sid);

        // Selesaikan Gate 1 (2x benar -> 0.89), lanjut Step 3 (sisa modulus), lanjut Step 4 (transfer)
        $g1 = $gate->submitAttempt($sid, '4');
        $this->assertFalse($g1['gate_opened']);

        $g2 = $gate->submitAttempt($sid, '4');
        $this->assertTrue($g2['gate_opened']);
        $this->assertSame('advanced', $g2['theory_tier']);

        $step3 = $gate->submitAttempt($sid, '2');
        $this->assertTrue($step3['gate_opened']);

        $step4 = $gate->submitAttempt($sid, '5');
        $this->assertTrue($step4['gate_opened']);

        $this->assertSame('completed', DB::table('learning_sessions')->where('id', $sid)->value('status'));
    }

    public function test_workspace_livewire_renders_division_and_formula_4_step_flow(): void
    {
        Livewire::test('pages::tuntas.workspace')
            ->call('selectPreset', '19 / 4')
            ->call('startNewProblem')
            ->assertSee('Langkah 1/4')
            ->assertSeeHtml('Langkah <strong class="text-white">1</strong> dari 4')
            ->assertSee('Pembagian & hasil bagi')
            ->assertSee('19 ÷ 4')
            ->assertDontSee('Persamaan kuadrat');

        Livewire::test('pages::tuntas.workspace')
            ->call('selectPreset', '25% dari 80')
            ->call('startNewProblem')
            ->assertSee('Langkah 1/4')
            ->assertSeeHtml('Langkah <strong class="text-white">1</strong> dari 4')
            ->assertSee('Rumus & aritmetika dasar');
    }

    public function test_workspace_renders_built_in_math_keyboard_for_problem_and_ai_chat_answer_boxes(): void
    {
        // Box input soal
        Livewire::test('pages::tuntas.workspace')
            ->assertSee('data-math-input="problem-math-keypad"', false)
            ->assertSee('data-math-toggle="problem-math-keypad"', false)
            ->assertSee('id="problem-math-keypad"', false)
            ->assertSee('data-math-insert="^2"', false)
            ->assertSee('data-math-insert="sqrt("', false)
            ->assertSee('data-math-action="abc"', false)
            ->assertSee('data-math-action="backspace"', false);

        // Box jawaban / tanya Tutor AI saat sesi aktif
        Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->assertSee('data-math-input="answer-math-keypad"', false)
            ->assertSee('data-math-toggle="answer-math-keypad"', false)
            ->assertSee('id="answer-math-keypad"', false)
            ->assertSee('data-math-insert="(x - "', false)
            ->assertSee('data-math-action="submit"', false);
    }

    public function test_prerequisite_graph_uses_portable_sql_compatible_with_mariadb_and_sqlite(): void
    {
        $learnerId = DB::table('learners')->where('code', 'S01')->value('id');
        $quadId = DB::table('concepts')->where('code', 'quadratic_equations')->value('id');
        $graph = app(PrerequisiteGraphService::class);

        DB::enableQueryLog();
        $weak = $graph->weakestPrerequisites((int) $learnerId, (int) $quadId);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $weak);
        $this->assertNotEmpty($queries);
        $this->assertStringNotContainsStringIgnoringCase('AS REAL', $queries[0]['query']);

        // Boundary < 0.85 harus tetap terjaring meskipun 0.849
        $prereqId = DB::table('concepts')->where('code', 'factoring_trinomials')->value('id');
        DB::table('student_masteries')
            ->where('learner_id', $learnerId)
            ->where('concept_id', $prereqId)
            ->update(['p_l' => 0.8490]);

        $this->assertCount(1, $graph->weakestPrerequisites((int) $learnerId, (int) $quadId));
    }

    public function test_solved_summary_covers_all_supported_math_topics_in_id_and_en(): void
    {
        $items = app(IsomorphicItemGeneratorService::class);

        $cases = [
            ['x^2 - 5x + 6 = 0', 'x = 2 atau x = 3', 'x = 2 or x = 3'],
            ['2x + 6 = 14', 'x = 4', 'x = 4'],
            ['17 mod 5', '17 mod 5 = 2', '17 mod 5 = 2'],
            ['19 / 4', '19 ÷ 4 = 4 sisa 3', '19 ÷ 4 = 4 remainder 3'],
            ['48 / 6', '48 ÷ 6 = 8', '48 ÷ 6 = 8'],
            ['25% dari 80', '25% dari 80 = 20', '25% of 80 = 20'],
            ['pythagoras 3, 4', 'Pythagoras (3, 4) → c = 5', 'Pythagoras (3, 4) → c = 5'],
            ['luas persegi panjang 8 x 5', 'Luas persegi panjang (8 × 5) = 40', 'Rectangle area (8 × 5) = 40'],
            ['keliling persegi 6', 'Keliling persegi (s = 6) = 24', 'Perimeter of square (s = 6) = 24'],
            ['luas segitiga 10, 6', 'Luas segitiga (a = 10, t = 6) = 30', 'Triangle area (b = 10, h = 6) = 30'],
            ['sqrt(144)', '√144 = 12', '√144 = 12'],
            ['2^5', '2^5 = 32', '2^5 = 32'],
            ['(12 + 8) * 3', '(12 + 8) × 3 = 60', '(12 + 8) × 3 = 60'],
        ];

        foreach ($cases as [$input, $expectedId, $expectedEn]) {
            $parsed = $items->parseProblem($input, 'id');
            $this->assertNotNull($parsed, "Failed to parse {$input}");
            $this->assertStringContainsString($expectedId, $items->formatSolvedSummary($parsed, 'id')['summary'], "ID summary mismatch for {$input}");
            $this->assertStringContainsString($expectedEn, $items->formatSolvedSummary($parsed, 'en')['summary'], "EN summary mismatch for {$input}");
        }
    }

    public function test_completing_percent_problem_shows_original_problem_final_answer_only_after_solving(): void
    {
        $verifier = $this->mock(SymbolicVerifierService::class);
        $verifier->shouldReceive('verify')->andReturn([
            'status' => 'correct',
            'is_correct' => true,
            'diagnostic_note' => 'Tepat.',
        ]);

        $component = Livewire::test('pages::tuntas.workspace')
            ->call('selectPreset', '25% dari 80')
            ->call('startNewProblem');

        $sessionId = (int) $component->get('sessionId');
        $gate = app(GateControllerService::class);

        // Sebelum tuntas, ringkasan jawaban akhir tidak pernah diberikan
        $this->assertNull($gate->getSolvedSummary($sessionId, 'id'));

        // Langkah 1 (prasyarat), Langkah 2 (gerbang 1), Langkah 3 (25% dari 80 = 20), Langkah 4 (transfer)
        $component
            ->set('microAnswer', '2000')
            ->call('submitAnswer')
            ->set('microAnswer', '3000')
            ->call('submitAnswer')
            ->set('microAnswer', '20')
            ->call('submitAnswer')
            ->assertSee('Kamu sudah menyelesaikan soalmu, 25% dari 80: jawabannya 20.')
            ->set('microAnswer', '24')
            ->call('submitAnswer')
            ->assertSee('Kamu sudah menjawab soalmu, 25% dari 80 (20)')
            ->assertSee('Sesi Tuntas')
            ->assertSee('Jawaban akhir soalmu')
            ->assertSee('25% dari 80 = 20');

        $this->assertSame('25% dari 80 = 20', $gate->getSolvedSummary($sessionId, 'id')['summary']);
        $this->assertTrue((bool) DB::table('learning_sessions')->where('id', $sessionId)->value('final_answer_shown'));
    }
}
