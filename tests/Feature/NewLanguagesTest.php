<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\GeminiSocraticService;
use App\Services\Tuntas\SymbolicVerifierService;
use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NewLanguagesTest extends TestCase
{
    use RefreshDatabase;

    private const PROBLEMS = ['x^2 - 5x + 6 = 0', '2x^2 + 12 = 10x', '2x + 6 = 14', '17 mod 5', '19 / 4', '25% of 80', 'pythagoras 3, 4', 'rectangle area 8 x 5', '2^5', '(12 + 8) * 3'];

    public static function newLanguages(): array
    {
        return ['Melayu' => ['ms'], 'Vietnam' => ['vi'], 'Thai' => ['th']];
    }

    #[DataProvider('newLanguages')]
    public function test_whole_lessons_run_without_indonesian_or_unfilled_variables(string $lang): void
    {
        $this->seed(QuadraticCurriculumSeeder::class);
        config(['services.gemini.api_key' => '']);
        $correct = true;
        Http::fake(function () use (&$correct) {
            return Http::response($correct
                ? ['status' => 'correct', 'is_correct' => true, 'diagnostic_note' => 'Tepat.']
                : ['status' => 'wrong', 'is_correct' => false, 'diagnostic_note' => 'Kedua akar persamaan sudah tepat.']);
        });
        $gate = app(GateControllerService::class);

        foreach (self::PROBLEMS as $i => $problem) {
            $start = $gate->startSession("L{$i}", $problem, 'Kelas', true, $lang);
            $this->assertTrue($start['ok'] ?? false, $problem);
            $shown = [$start['challenge_message'], $gate->requestHint($start['session_id'], $lang)];
            foreach ([false, false, false, null, true, true, true, true, true, true, true, true, true, true] as $verdict) {
                $correct = (bool) $verdict;
                $shown[] = $verdict === null
                    ? $gate->continueAfterReview($start['session_id'], $lang)
                    : $gate->submitAttempt($start['session_id'], '3', $lang);
                $shown[] = $gate->getRemedialReview($start['session_id'], $lang);
            }
            $shown[] = $summary = $gate->getSolvedSummary($start['session_id'], $lang);
            $this->assertNotNull($summary, $problem);

            $text = json_encode($shown, JSON_UNESCAPED_UNICODE);
            preg_match_all('/(?<![\w:"]):[a-z][a-z_0-9]+|\b(?:kamu|soalmu|jawabanmu|hasil kali|hasil bagi|kurung)\b/iu', $text, $leftover);
            $this->assertSame([], array_values(array_unique($leftover[0])), $problem);
        }
    }

    #[DataProvider('newLanguages')]
    public function test_every_checker_note_is_translated(string $lang): void
    {
        preg_match_all('/_t\(\s*lang,\s*"([^"]+)",/', file_get_contents(base_path('sympy-service/main.py')), $found);
        $notes = array_unique($found[1]);
        $this->assertGreaterThan(18, count($notes));
        $texts = json_decode(file_get_contents(lang_path("{$lang}.json")), true);

        $sent = '';
        Http::fake(function () use (&$sent) {
            return Http::response(['status' => 'wrong', 'is_correct' => false, 'diagnostic_note' => $sent]);
        });

        $verifier = app(SymbolicVerifierService::class);
        foreach ($notes as $sent) {
            $this->assertArrayHasKey($sent, $texts);
            $this->assertSame($texts[$sent], $verifier->verify('1', '2', 'integers_pair', $lang)['diagnostic_note']);
        }

        $sent = 'Belum tepat: -2 × 3 = -6 dan -2 + 3 = 1. Kamu butuh hasil kali 6 dan hasil jumlah -5.';
        $shown = $verifier->verify('1', '2', 'integers_pair', $lang)['diagnostic_note'];
        $this->assertStringNotContainsString('Kamu butuh', $shown);
        preg_match_all('/-?\d+/', $shown, $numbers);
        $this->assertSame(['-2', '3', '-6', '-2', '3', '1', '6', '-5'], $numbers[0]);
    }

    #[DataProvider('newLanguages')]
    public function test_gemini_never_rewords_a_language_without_a_safety_word_list(string $lang): void
    {
        config(['services.gemini.api_key' => 'test-key']);
        Http::fake();

        $gemini = app(GeminiSocraticService::class);
        $this->assertSame('Teks Clarvo', $gemini->adaptTheoryMessage('Teks Clarvo', 'standard', [], $lang));
        $this->assertSame('Teks Clarvo', $gemini->rewordFeedback('Teks Clarvo', [], $lang));

        Http::assertNothingSent();
    }

    #[DataProvider('newLanguages')]
    public function test_the_pages_render_in_the_language(string $lang): void
    {
        $this->seed();
        session([TuntasAuthService::LOCALE_SESSION_KEY => $lang]);
        $texts = json_decode(file_get_contents(lang_path("{$lang}.json")), true);

        $this->get('/')->assertOk()->assertSee("<html lang=\"{$lang}\"", false)->assertSee($texts['Bukan sekadar jawaban instan.']);

        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123', $lang);
        Livewire::test('pages::tuntas.teacher')->assertSee($texts['Soal dan langkah'])->assertDontSee('Soal dan langkah');
        Livewire::test('pages::tuntas.workspace')->assertSee($texts['Masukkan soal matematika']);
    }

    public function test_decimals_follow_the_language(): void
    {
        $this->assertSame(['0,85', '0.85', '0.85', '0,85', '0.85'], array_map(
            fn (string $lang) => TuntasAuthService::number(0.85, $lang),
            array_keys(TuntasAuthService::LOCALES),
        ));
    }
}
