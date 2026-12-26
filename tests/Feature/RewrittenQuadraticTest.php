<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RewrittenQuadraticTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_student_is_told_when_the_problem_was_rewritten(): void
    {
        $this->seed(QuadraticCurriculumSeeder::class);
        $gate = app(GateControllerService::class);

        $id = $gate->startSession('Q1', '2x^2 + 12 = 10x', 'Kelas', true);
        $en = $gate->startSession('Q2', '2x^2 + 12 = 10x', 'Kelas', true, 'en');
        $plain = $gate->startSession('Q3', 'x^2 - 5x + 6 = 0', 'Kelas', true);

        $this->assertStringContainsString('Setelah dirapikan, soalmu menjadi x^2 - 5x + 6 = 0.', $id['challenge_message']);
        $this->assertStringContainsString('Tidied up, your problem is x^2 - 5x + 6 = 0.', $en['challenge_message']);
        $this->assertStringNotContainsString('Setelah dirapikan', $plain['challenge_message']);
    }

    public function test_what_the_student_typed_is_not_stored(): void
    {
        $this->seed(QuadraticCurriculumSeeder::class);
        app(GateControllerService::class)->startSession('Q1', '2x^2 + 12 = 10x', 'Kelas', true);

        $this->assertStringNotContainsString('10x', json_encode(DB::table('learning_sessions')->get()));
    }
}
