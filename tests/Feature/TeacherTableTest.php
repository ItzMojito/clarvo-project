<?php

namespace Tests\Feature;

use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class TeacherTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(QuadraticCurriculumSeeder::class);
        $this->seed(ClassDemoSeeder::class);
        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');
    }

    public function test_students_who_need_help_come_first(): void
    {
        $codes = Livewire::test('pages::tuntas.teacher')->viewData('rows')->map(fn ($r) => [$r->code, $r->state])->all();

        $this->assertCount(5, $codes);
        $this->assertSame(['help', 'help'], array_column(array_slice($codes, 0, 2), 1));
        $this->assertEqualsCanonicalizing(['S02', 'S04'], array_column(array_slice($codes, 0, 2), 0));
        $this->assertNotContains('help', array_column(array_slice($codes, 2), 1));
    }

    public function test_the_help_note_shows_only_when_it_names_another_step(): void
    {
        $rows = fn () => Livewire::test('pages::tuntas.teacher')->viewData('rows')->keyBy('code');
        $this->assertNull($rows()['S02']->help_detail);

        $learnerId = DB::table('learners')->where('code', 'S02')->value('id');
        DB::table('learning_sessions')->where('learner_id', $learnerId)->update(['current_step_label' => 'Find the roots']);

        $this->assertStringContainsString('Uji mandiri 1', $rows()['S02']->help_detail);
    }

    public function test_the_last_activity_is_relative_and_keeps_the_exact_time(): void
    {
        $this->travelTo(now()->addHours(2));

        Livewire::test('pages::tuntas.teacher')->assertSee('2 jam yang lalu')->assertSee('title="'.now()->subHours(2)->format('d/m/Y, H:i').'"', false);
        session([TuntasAuthService::LOCALE_SESSION_KEY => 'en']);
        Livewire::test('pages::tuntas.teacher')->assertSee('2 hours ago');
    }
}
