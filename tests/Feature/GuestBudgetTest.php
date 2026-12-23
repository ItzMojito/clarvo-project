<?php

namespace Tests\Feature;

use App\Services\Tuntas\GeminiSocraticService;
use App\Services\Tuntas\TuntasAuthService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class GuestBudgetTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        config()->set('services.sympy.secret', 'test-secret');
        $this->seed();
    }

    /** Pengunjung baru tanpa cookie: sesi kosong, lalu masuk mode coba. */
    private function freshGuest(): void
    {
        session()->flush();
        Livewire::test('pages::tuntas.landing')
            ->call('startQuickIndividual')
            ->assertRedirect(route('tuntas.workspace'));
    }

    public function test_opening_the_workspace_without_cookies_creates_no_learner_until_a_problem_starts(): void
    {
        $before = DB::table('learners')->count();

        for ($i = 0; $i < 3; $i++) {
            session()->flush();
            $this->get(route('tuntas.workspace'))->assertOk();
        }
        $this->assertSame($before, DB::table('learners')->count());

        Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->assertSet('formError', null);

        $this->assertSame($before + 1, DB::table('learners')->count());
        $learnerId = (int) session('tuntas_auth')['learner_id'];
        $this->assertDatabaseHas('learning_sessions', ['learner_id' => $learnerId]);
    }

    public function test_clearing_cookies_does_not_reset_the_guest_problem_limit_for_one_network(): void
    {
        config()->set('tuntas.guest_sessions_per_ip_per_day', 3);

        for ($i = 0; $i < 3; $i++) {
            $this->freshGuest();
            Livewire::test('pages::tuntas.workspace')
                ->set('problemInput', 'x^2 - 5x + 6 = 0')
                ->call('startNewProblem')
                ->assertSet('formError', null);
        }

        $this->freshGuest();
        Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->assertSee('Batas soal mode coba dari jaringan ini');

        // Akun yang masuk tidak terkena batas mode coba.
        app(TuntasAuthService::class)->loginIndividual('raka@tuntas.local', 'tuntas123');
        Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->assertSet('formError', null);
    }

    public function test_guest_tutor_requests_are_capped_per_network_per_day(): void
    {
        config()->set('tuntas.guest_tutor_requests_per_ip_per_day', 4);
        $this->freshGuest();

        $component = Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem');

        for ($i = 0; $i < 3; $i++) {
            $component->call('askHint');
        }
        $component->call('askHint')->assertSee('Batas interaksi mode coba dari jaringan ini');
    }

    public function test_a_new_session_belongs_to_the_signed_in_learner_even_if_its_code_changed(): void
    {
        $auth = app(TuntasAuthService::class);
        $auth->loginIndividual('raka@tuntas.local', 'tuntas123');
        $learnerId = (int) session('tuntas_auth')['learner_id'];

        // Kode di sesi login tidak lagi cocok dengan baris learner (misalnya kode diubah admin).
        DB::table('learners')->where('id', $learnerId)->update(['code' => 'IND-BARU1']);

        Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->assertSet('formError', null);

        $this->assertDatabaseHas('learning_sessions', ['learner_id' => $learnerId]);
        $this->assertDatabaseMissing('learners', ['code' => 'IND-RAKA']);
    }

    public function test_refused_guest_requests_do_not_use_up_the_networks_daily_limit(): void
    {
        $this->freshGuest();
        $component = Livewire::test('pages::tuntas.workspace')->set('problemInput', 'halo');

        for ($i = 0; $i < 90; $i++) {
            $component->call('startNewProblem');
            if ($i % 20 === 19) {
                $this->travel(61)->seconds();
            }
        }

        $component->assertSee('Batas interaksi mode coba tercapai');
        $this->assertSame(80, RateLimiter::attempts('clarvo:tutor:guest_ip_day:'.sha1('127.0.0.1')));
    }

    public function test_sign_ups_are_capped_per_network_per_hour(): void
    {
        config()->set('tuntas.sign_ups_per_ip_per_hour', 3);
        $auth = app(TuntasAuthService::class);
        $joinCode = $this->classJoinCode();

        $this->assertTrue($auth->registerTeacher('Guru', 'guru-baru@contoh.id', '10B', 'rahasia123')['ok']);
        $this->assertTrue($auth->registerStudent($joinCode, 'T01', '4821')['ok']);
        $this->assertFalse($auth->registerIndividual('A', 'bukan-email', 'rahasia123')['ok']);
        $this->assertTrue($auth->registerIndividual('A', 'a@contoh.id', 'rahasia123')['ok']);

        foreach ([
            $auth->registerTeacher('Guru', 'guru-lagi@contoh.id', '10C', 'rahasia123'),
            $auth->registerStudent($joinCode, 'T02', '4821'),
            $auth->registerIndividual('B', 'b@contoh.id', 'rahasia123'),
        ] as $blocked) {
            $this->assertFalse($blocked['ok']);
            $this->assertStringContainsString('Terlalu banyak pendaftaran', $blocked['error']);
        }

        $this->travel(61)->minutes();
        $this->assertTrue($auth->registerIndividual('B', 'b@contoh.id', 'rahasia123')['ok']);
    }

    public function test_one_network_cannot_use_up_the_whole_gemini_budget(): void
    {
        config()->set('services.gemini.api_key', 'kunci-uji');
        config()->set('services.gemini.daily_limit_per_ip', 2);
        Http::fake(['*' => Http::response([
            'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'Coba cek lagi ya.']]]]],
        ])]);
        $gemini = app(GeminiSocraticService::class);

        for ($i = 0; $i < 3; $i++) {
            $gemini->rewordFeedback('Periksa kembali masukanmu.');
        }
        Http::assertSentCount(2);

        // Jaringan lain tetap punya jatah.
        request()->server->set('REMOTE_ADDR', '203.0.113.9');
        $this->assertSame('Coba cek lagi ya.', $gemini->rewordFeedback('Periksa kembali masukanmu.'));
        Http::assertSentCount(3);
    }
}
