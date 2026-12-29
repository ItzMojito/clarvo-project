<?php

namespace Tests\Unit;

use App\Services\Tuntas\IsomorphicItemGeneratorService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QuadraticFormsTest extends TestCase
{
    public static function sameProblemOtherForm(): array
    {
        return [
            'terms on both sides' => ['x^2 + 6 = 5x', 'x^2 - 5x + 6 = 0', [2, 3]],
            'other order' => ['6 - 5x + x^2 = 0', 'x^2 - 5x + 6 = 0', [2, 3]],
            'common factor' => ['2x^2 - 10x + 12 = 0', 'x^2 - 5x + 6 = 0', [2, 3]],
            'negative x^2' => ['-x² + 5x − 6 = 0', 'x^2 - 5x + 6 = 0', [2, 3]],
            'only a square' => ['x^2 = 9', 'x^2 - 9 = 0', [-3, 3]],
            'square and factor' => ['3x^2 = 12x', 'x^2 - 4x = 0', [0, 4]],
            'times sign' => ['2*x^2 + 2*x = 12', 'x^2 + x - 6 = 0', [-3, 2]],
            'right side only' => ['0 = x^2 - 5x + 6', 'x^2 - 5x + 6 = 0', [2, 3]],
        ];
    }

    #[DataProvider('sameProblemOtherForm')]
    public function test_equivalent_forms_become_the_standard_problem(string $input, string $standard, array $roots): void
    {
        $parsed = (new IsomorphicItemGeneratorService)->parseQuadratic($input);

        $this->assertNotNull($parsed);
        $this->assertSame($standard, $parsed['latex']);
        $this->assertEqualsCanonicalizing($roots, [$parsed['r1'], $parsed['r2']]);
        $this->assertTrue($parsed['rewritten']);
    }

    public function test_the_standard_form_is_not_marked_as_rewritten(): void
    {
        $items = new IsomorphicItemGeneratorService;

        foreach (['x^2 - 5x + 6 = 0', 'x² − 5x + 6', 'X^2-9=0'] as $input) {
            $this->assertArrayNotHasKey('rewritten', $items->parseQuadratic($input));
        }
    }

    public function test_larger_whole_number_roots_are_found(): void
    {
        $parsed = (new IsomorphicItemGeneratorService)->parseQuadratic('x^2 - 50x + 600 = 0');

        $this->assertSame([-30, -20], [$parsed['p'], $parsed['q']]);
    }

    public function test_problems_the_steps_cannot_teach_stay_rejected(): void
    {
        $items = new IsomorphicItemGeneratorService;

        // Akar pecahan, tidak ada akar bulat, bukan kuadrat, atau angka di luar batas pemeriksa jawaban.
        foreach (['2x^2 + 5x + 2 = 0', 'x^2 + x + 1 = 0', 'x^2 - 6 = 0', 'x^2 + 2x = x^2 + 6', 'x^2 = 1000000', 'x^2 - 999999999999999999x = 0', 'x^2 + 1 = 2 = x', 'x^2x + 1 = 0', '12x^23 = 0', '='] as $input) {
            $this->assertNull($items->parseQuadratic($input), $input);
        }
    }
}
