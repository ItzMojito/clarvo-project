<?php

namespace Tests\Feature;

use App\Services\Tuntas\AdaptiveTheoryService;
use App\Services\Tuntas\GeminiSocraticService;
use App\Services\Tuntas\IsomorphicItemGeneratorService;
use Tests\TestCase;

class AnswerLeakTest extends TestCase
{
    /** Tombol preset di ruang belajar: soal yang paling sering dicoba siswa. */
    private const PRESETS = [
        'x^2 - 5x + 6 = 0', 'x^2 + 2x - 8 = 0', '2x + 6 = 14', '17 mod 5', '19 / 4',
        '25% dari 80', 'pythagoras 3, 4', 'luas persegi panjang 8 x 5', 'sqrt(144)',
    ];

    public function test_format_examples_never_contain_the_current_answer(): void
    {
        $gen = app(IsomorphicItemGeneratorService::class);
        $theory = app(AdaptiveTheoryService::class);
        $leaks = [];

        foreach (self::PRESETS as $input) {
            foreach (['id', 'en'] as $lang) {
                $params = $gen->parseProblem($input, $lang);
                $this->assertNotNull($params, $input);

                for ($step = 1; $step <= 6; $step++) {
                    $item = $gen->forMainProblem($step, $params, $lang);
                    $answerParts = array_filter(array_map('trim', explode(',', (string) $item['expected_expr'])), 'strlen');

                    $texts = ['placeholder' => (string) ($item['placeholder'] ?? '')];
                    foreach (['baby', 'standard', 'advanced'] as $tier) {
                        $texts["scaffold/{$tier}"] = $theory->buildWrongAnswerScaffold($item['required_form'], $params, $tier, $lang);
                    }

                    foreach ($texts as $where => $text) {
                        preg_match_all('/-?\d+/', $text, $m);
                        $shown = $m[0];
                        // Bocor bila setiap bagian jawaban muncul sebagai angka utuh di teks contoh.
                        if ($answerParts !== [] && array_diff($answerParts, $shown) === [] && $where === 'placeholder') {
                            $leaks[] = "{$input} [{$lang}] step {$step} {$where}: {$text}";
                        }
                        if (count($answerParts) > 1 && array_diff($answerParts, $shown) === [] && str_starts_with($where, 'scaffold')) {
                            $leaks[] = "{$input} [{$lang}] step {$step} {$where}: {$text}";
                        }
                    }
                }
            }
        }

        $this->assertSame([], $leaks, "Contoh format memuat jawaban:\n".implode("\n", $leaks));
    }

    public function test_leak_guard_rejects_answers_written_as_words_or_other_digits(): void
    {
        $guard = app(GeminiSocraticService::class);
        $system = 'Cari dua bilangan bulat dengan hasil kali +6 dan jumlah -5.';
        $forbidden = ['-2, -3', '(x - 2)(x - 3)'];

        $this->assertFalse($guard->isSafe('Coba pikirkan negatif dua dan negatif tiga.', $system, $forbidden));
        $this->assertFalse($guard->isSafe('Pasangannya dua dan tiga, tinggal beri tanda.', $system, $forbidden));
        $this->assertFalse($guard->isSafe('Think about two and three.', 'Find two integers whose product is +6 and sum is -5.', $forbidden));
        $this->assertFalse($guard->isSafe('Coba ２ dan ３.', $system, $forbidden));

        // Parafrase biasa tanpa angka baru tetap lolos.
        $this->assertTrue($guard->isSafe('Cari pasangan bilangan bulat yang hasil kalinya +6 dan jumlahnya -5.', $system, $forbidden));
    }
}
