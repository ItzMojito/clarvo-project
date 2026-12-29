<?php

namespace Tests\Feature;

use App\Services\Tuntas\IsomorphicItemGeneratorService;
use App\Services\Tuntas\ProblemTopics;
use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WorkspaceTopicsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(QuadraticCurriculumSeeder::class);
    }

    public function test_every_suggested_question_can_be_opened_in_every_language(): void
    {
        $items = app(IsomorphicItemGeneratorService::class);

        foreach (array_keys(TuntasAuthService::LOCALES) as $lang) {
            $topics = ProblemTopics::all($lang);
            $this->assertCount(6, $topics);
            foreach ($topics as $topic) {
                $this->assertCount(3, $topic['questions']);
                foreach ($topic['questions'] as $question) {
                    $this->assertNotNull($items->parseProblem($question, $lang), "{$lang}: {$question}");
                }
            }
        }
    }

    public function test_the_start_screen_offers_topics_instead_of_quick_examples(): void
    {
        Livewire::test('pages::tuntas.workspace')
            ->assertSee('Belum punya soal?')
            ->assertSee('Geometri dasar')
            ->assertDontSee('Contoh cepat')
            ->call('selectPreset', '3x - 5 = 16')
            ->assertSet('problemInput', '3x - 5 = 16')
            ->call('startNewProblem')
            ->assertSet('formError', null)
            ->assertDontSee('Belum punya soal?');
    }

    public function test_both_boxes_can_show_what_is_typed_as_maths(): void
    {
        Livewire::test('pages::tuntas.workspace')
            ->assertSee('data-math-mirror="problem-input"', false)
            ->call('startNewProblem')
            ->assertSee('data-math-mirror="micro-answer"', false);
    }

    public function test_the_photo_button_says_coming_soon_while_photo_input_is_off(): void
    {
        config(['services.gemini.photo_input' => false]);
        Livewire::test('pages::tuntas.workspace')
            ->assertSee('Segera hadir')
            ->assertSee('Foto soal belum tersedia')
            ->assertDontSee('data-problem-photo', false);

        config(['services.gemini.photo_input' => true, 'services.gemini.api_key' => 'kunci-uji']);
        Livewire::test('pages::tuntas.workspace')
            ->call('allowPhotos')
            ->assertDontSee('Segera hadir')
            ->assertSee('data-problem-photo', false);
    }
}
