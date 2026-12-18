<?php

namespace Tests\Feature;

use App\Services\Tuntas\IsomorphicItemGeneratorService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Livewire\Livewire;
use Tests\TestCase;

class ProblemInputLimitsTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        config()->set('services.sympy.secret', 'test-secret');
        $this->seed();
    }

    public function test_huge_numbers_get_the_normal_format_message_instead_of_an_error(): void
    {
        Livewire::test('pages::tuntas.landing')->call('startQuickIndividual');

        foreach ([
            '99999999999 * 99999999999',
            '9223372036854775807 + 1',
            '100000000000000000000 + 1',
            'x + 9223372036854775807 = -9223372036854775807',
            '20000x = 1',
        ] as $input) {
            Livewire::test('pages::tuntas.workspace')
                ->set('problemInput', $input)
                ->call('startNewProblem')
                ->assertSet('sessionId', null)
                ->assertSee('Format soal belum dikenali');
        }
    }

    public function test_numbers_inside_the_limit_still_work(): void
    {
        $gen = app(IsomorphicItemGeneratorService::class);

        // Semua angka di bawah batas 10000, walau hasil antaranya (19998) di atasnya.
        $this->assertSame('10020', $gen->parseProblem('9999 * 2 - 9978')['expected'] ?? null);
        $this->assertSame('3', $gen->parseProblem('7x - 3 = 2x + 12')['expected_x'] ?? null);
    }

    public function test_square_root_of_zero_is_not_offered_as_a_positive_integer_problem(): void
    {
        $gen = app(IsomorphicItemGeneratorService::class);

        $this->assertNull($gen->parseProblem('sqrt(0)'));
        $this->assertNotNull($gen->parseProblem('sqrt(1)'));
    }
}
