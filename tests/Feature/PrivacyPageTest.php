<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    private function signUp(string $email = 'nadia@example.test'): array
    {
        return app(TuntasAuthService::class)->registerIndividual('Nadia', $email, 'rahasia-1')['auth'];
    }

    public function test_the_page_is_open_to_everyone_in_every_language(): void
    {
        foreach (array_keys(TuntasAuthService::LOCALES) as $lang) {
            session([TuntasAuthService::LOCALE_SESSION_KEY => $lang]);
            $this->get('/privasi')->assertOk()
                ->assertSee("<html lang=\"{$lang}\"", false)
                ->assertSee(__('Privasi di Clarvo', [], $lang))
                ->assertDontSee('wire:submit="deleteAccount"', false);
        }
        $this->assertNull(session('tuntas_auth'));
    }

    public function test_every_page_and_the_sign_up_form_link_to_it(): void
    {
        $link = 'href="'.route('tuntas.privacy').'"';

        $this->get('/workspace')->assertSee($link, false);
        $this->assertGreaterThanOrEqual(2, substr_count($this->get('/')->getContent(), $link));
    }

    public function test_deleting_an_account_removes_everything_that_belongs_to_it(): void
    {
        $this->seed(QuadraticCurriculumSeeder::class);
        $other = $this->signUp('lain@example.test');
        $gate = app(GateControllerService::class);
        $gate->startSession($other['code'], '2x + 6 = 14', 'Mandiri', true, 'id', $other['learner_id']);
        $before = [];
        $tables = ['users', 'learners', 'student_masteries', 'learning_sessions', 'session_steps', 'micro_check_attempts'];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->count();
        }

        $auth = $this->signUp();
        $session = $gate->startSession($auth['code'], 'x^2 - 5x + 6 = 0', 'Mandiri', true, 'id', $auth['learner_id'])['session_id'];
        DB::table('micro_check_attempts')->insert([
            'learning_session_id' => $session,
            'session_step_id' => DB::table('session_steps')->where('learning_session_id', $session)->value('id'),
            'concept_id' => DB::table('concepts')->value('id'),
            'verifier_status' => 'wrong', 'p_l_before' => 0.3, 'p_l_after' => 0.2, 'gate_status_after' => 'locked',
        ]);

        Livewire::test('pages::tuntas.privacy')
            ->set('password', 'rahasia-1')
            ->call('deleteAccount')
            ->assertRedirect(route('tuntas.privacy'));

        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->count(), $table);
        }
        $this->assertDatabaseMissing('users', ['email' => 'nadia@example.test']);
        $this->assertNull(session('tuntas_auth'));
        $this->get('/privasi')->assertSee('Akunmu dan semua hasil latihannya sudah dihapus');
    }

    public function test_a_wrong_password_deletes_nothing_and_guesses_are_limited(): void
    {
        $this->signUp();
        $page = Livewire::test('pages::tuntas.privacy');

        for ($i = 0; $i < 5; $i++) {
            $page->set('password', 'salah')->call('deleteAccount')->assertSee('Kata sandi tidak sesuai');
        }
        $page->set('password', 'rahasia-1')->call('deleteAccount')->assertSee('Terlalu banyak percobaan');

        $this->assertDatabaseHas('users', ['email' => 'nadia@example.test']);
    }

    public function test_guesses_from_other_browsers_do_not_stop_the_owner_from_deleting(): void
    {
        $this->signUp();
        $cookie = Cookie::queued(TuntasAuthService::KNOWN_BROWSER_COOKIE);
        $this->assertNotNull($cookie);
        $service = app(TuntasAuthService::class);
        for ($i = 0; $i < 20; $i++) {
            request()->server->set('REMOTE_ADDR', "10.0.0.{$i}");
            $service->loginIndividual('nadia@example.test', 'salah');
        }
        request()->server->set('REMOTE_ADDR', '10.0.1.1');
        request()->cookies->set(TuntasAuthService::KNOWN_BROWSER_COOKIE, (string) $cookie->getValue());

        $this->assertTrue($service->deleteIndividualAccount('rahasia-1')['ok']);
    }

    public function test_deletion_requests_go_to_the_team_email_and_not_to_a_public_page(): void
    {
        $this->get('/privasi')
            ->assertSee('mailto:triverga.tech@gmail.com', false)
            ->assertDontSee('clarvo-project/issues');
    }

    public function test_the_page_mentions_the_cookie_that_remembers_a_browser(): void
    {
        $this->get('/privasi')->assertSee('180 hari');
    }

    public function test_demo_teacher_and_guest_sign_ins_cannot_delete_anything(): void
    {
        $this->seed(QuadraticCurriculumSeeder::class);
        $this->seed(ClassDemoSeeder::class);
        $auth = app(TuntasAuthService::class);
        $users = DB::table('users')->count();

        $auth->loginIndividual('raka@tuntas.local', 'tuntas123');
        $this->assertFalse($auth->deleteIndividualAccount('tuntas123')['ok']);
        $auth->loginTeacher('guru@tuntas.local', 'tuntas123');
        $this->assertFalse($auth->deleteIndividualAccount('tuntas123')['ok']);
        $auth->enterGuestIndividual();
        $this->assertFalse($auth->deleteIndividualAccount('')['ok']);

        $this->assertSame($users, DB::table('users')->count());
    }

    public function test_another_browser_is_signed_out_after_the_account_is_deleted(): void
    {
        $this->seed(QuadraticCurriculumSeeder::class);
        $auth = $this->signUp();
        $page = Livewire::test('pages::tuntas.workspace');
        app(TuntasAuthService::class)->deleteIndividualAccount('rahasia-1');
        session(['tuntas_auth' => $auth]);
        $learners = DB::table('learners')->count();

        $page->call('startNewProblem')->assertRedirect();

        $this->assertNull(session('tuntas_auth'));
        $this->assertSame($learners, DB::table('learners')->count());
    }
}
