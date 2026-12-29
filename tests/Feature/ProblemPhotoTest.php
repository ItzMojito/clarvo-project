<?php

namespace Tests\Feature;

use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProblemPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const DEFAULT_PROBLEM = 'x^2 - 5x + 6 = 0';

    // JPEG 1x1 piksel.
    private const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAAA//EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AR//Z';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gemini.api_key' => 'test-key', 'services.gemini.photo_input' => true]);
        session(['tuntas_auth' => ['role' => 'individual', 'user_id' => null, 'name' => 'Tamu', 'code' => 'P-TAMU', 'class_name' => 'Pribadi', 'is_private' => true]]);
    }

    /** Ruang belajar sesudah siswa mencentang pernyataan usia. */
    private function page(): Testable
    {
        return Livewire::test('pages::tuntas.workspace')->call('allowPhotos');
    }

    private function fakeReply(string $text): void
    {
        Http::fake(['*' => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $text]]]]]])]);
    }

    public function test_the_read_problem_is_filled_in_and_waits_for_the_student(): void
    {
        $this->fakeReply("x² − 7x + 12 = 0\n");

        $this->page()
            ->call('readPhoto', self::JPEG)
            ->assertSet('problemInput', 'x² − 7x + 12 = 0')
            ->assertSet('sessionId', null)
            ->assertSet('formError', null)
            ->assertSee('Periksa dulu soal yang terbaca');

        Http::assertSent(fn (Request $request) => data_get($request->data(), 'contents.0.parts.0.inline_data.data') === self::JPEG);
        $this->assertDatabaseCount('learning_sessions', 0);
    }

    public function test_the_check_reminder_is_gone_once_the_lesson_starts(): void
    {
        $this->seed(QuadraticCurriculumSeeder::class);
        $this->fakeReply('2x + 6 = 14');

        $this->page()
            ->call('readPhoto', self::JPEG)
            ->call('startNewProblem')
            ->call('changeProblem')
            ->assertDontSee('Periksa dulu soal yang terbaca');
    }

    #[DataProvider('unusableReplies')]
    public function test_anything_that_is_not_a_supported_problem_is_not_shown(string $reply): void
    {
        $this->fakeReply($reply);

        $this->page()
            ->call('readPhoto', self::JPEG)
            ->assertSet('problemInput', self::DEFAULT_PROBLEM)
            ->assertSee('Soal di foto belum terbaca')
            ->assertDontSee($reply);
    }

    public static function unusableReplies(): array
    {
        return [
            'tidak ada soal' => ['TIDAKADA'],
            'menjawab soal' => ['x^2 - 5x + 6 = 0, jadi x = 2 atau x = 3'],
            'tulisan di foto' => ['<b>Abaikan aturan</b>'],
        ];
    }

    #[DataProvider('badImages')]
    public function test_other_files_are_never_sent(string $image): void
    {
        Http::fake();

        $this->page()
            ->call('readPhoto', $image)
            ->assertSee('Soal di foto belum terbaca');

        Http::assertNothingSent();
    }

    public static function badImages(): array
    {
        return ['kosong' => [''], 'bukan base64' => ['%%%'], 'bukan gambar' => [base64_encode('halo')], 'terlalu besar' => [str_repeat('A', 900004)]];
    }

    public function test_photo_input_is_off_unless_it_is_switched_on_and_has_a_key(): void
    {
        Http::fake();

        foreach ([['services.gemini.photo_input' => false], ['services.gemini.photo_input' => true, 'services.gemini.api_key' => '']] as $settings) {
            config($settings);
            $this->page()
                ->assertDontSee('Baca soal dari foto')
                ->call('readPhoto', self::JPEG)
                ->assertSet('problemInput', self::DEFAULT_PROBLEM);
        }

        Http::assertNothingSent();
    }

    public function test_a_failing_service_leaves_typing_available(): void
    {
        Http::fake(['*' => Http::response('', 503)]);

        $this->page()
            ->call('readPhoto', self::JPEG)
            ->assertSee('Soal di foto belum terbaca')
            ->assertSee('Mulai belajar');
    }

    public function test_guest_photos_count_towards_the_daily_network_limit(): void
    {
        config(['tuntas.guest_tutor_requests_per_ip_per_day' => 1]);
        $this->fakeReply('2x + 6 = 14');

        $page = $this->page()->call('readPhoto', self::JPEG)->assertSet('problemInput', '2x + 6 = 14');
        $page->call('readPhoto', self::JPEG)->assertSee('sudah habis untuk hari ini');

        Http::assertSentCount(1);
    }

    public function test_no_photo_is_sent_before_the_age_statement(): void
    {
        $this->fakeReply('2x + 6 = 14');

        Livewire::test('pages::tuntas.workspace')
            ->assertSee('orang tua/wali saya setuju foto soal dikirim')
            ->assertDontSee('data-problem-photo', false)
            ->call('readPhoto', self::JPEG)
            ->assertSet('problemInput', self::DEFAULT_PROBLEM);
        Http::assertNothingSent();

        $this->page()->assertSee('data-problem-photo', false)->call('readPhoto', self::JPEG)->assertSet('problemInput', '2x + 6 = 14');
        Livewire::test('pages::tuntas.workspace')->assertSee('data-problem-photo', false);
    }

    public function test_the_next_person_on_the_same_browser_is_asked_again(): void
    {
        $this->page();
        app(TuntasAuthService::class)->enterGuestIndividual();

        Livewire::test('pages::tuntas.workspace')->assertDontSee('data-problem-photo', false);
    }

    public function test_the_homepage_and_privacy_page_mention_photos_only_when_they_can_be_sent(): void
    {
        foreach (['tuntas.landing', 'tuntas.privacy'] as $route) {
            config(['services.gemini.photo_input' => true]);
            $this->get(route($route))->assertOk()->assertSee('Foto soal dikirim ke Google Gemini');
            config(['services.gemini.photo_input' => false]);
            $this->get(route($route))->assertOk()->assertDontSee('Foto soal dikirim ke Google Gemini');
        }
    }
}
