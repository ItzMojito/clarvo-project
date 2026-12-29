<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Lottery;
use Tests\TestCase;

class AuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(QuadraticCurriculumSeeder::class);
    }

    protected function tearDown(): void
    {
        Lottery::determineResultsNormally();
        parent::tearDown();
    }

    private function guest(string $code, int $daysOld, ?int $lastPractice = null): int
    {
        $id = DB::table('learners')->insertGetId([
            'code' => $code, 'class_name' => 'Mandiri', 'is_private' => true,
            'created_at' => now()->subDays($daysOld), 'updated_at' => now()->subDays($daysOld),
        ]);
        app(GateControllerService::class)->startSession($code, '2x + 6 = 14', 'Mandiri', true, 'id', $id);
        DB::table('learning_sessions')->where('learner_id', $id)->update(['updated_at' => now()->subDays($lastPractice ?? $daysOld)]);

        return $id;
    }

    public function test_new_pins_that_are_easy_to_guess_are_refused(): void
    {
        $joinCode = $this->classJoinCode();
        $auth = app(TuntasAuthService::class);

        foreach (['0000', '1234', '4321', '123456', '1212', '1122', '123123', '2009', '1998'] as $pin) {
            $res = $auth->registerStudent($joinCode, 'MUDAH', $pin);
            $this->assertFalse($res['ok'], $pin);
            $this->assertStringContainsString('mudah ditebak', $res['error']);
        }
        foreach (['4821', '2468', '9135', '200914'] as $i => $pin) {
            $this->assertTrue($auth->registerStudent($joinCode, "SULIT{$i}", $pin)['ok'], $pin);
        }

        DB::table('learners')->where('code', 'SULIT3')->update(['pin_must_change' => true]);
        $auth->loginStudent($joinCode, 'SULIT3', '200914');
        $this->assertStringContainsString('mudah ditebak', $auth->setStudentPin('1111', '1111')['error']);
        $this->assertTrue($auth->setStudentPin('7391', '7391')['ok']);
    }

    public function test_a_wrong_answer_is_shown_to_the_student_but_never_sent_to_gemini(): void
    {
        config(['services.gemini.api_key' => 'test-key']);
        $note = 'Belum tepat: -77 × 83 = -6391 dan -77 + 83 = 6. Kamu butuh hasil kali 6 dan hasil jumlah -5.';
        $sent = [];
        Http::fake(function ($request) use (&$sent, $note) {
            if (str_ends_with($request->url(), '/verify')) {
                return Http::response(['status' => 'wrong', 'is_correct' => false, 'diagnostic_note' => $note]);
            }
            $sent[] = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

            return Http::response([], 500);
        });

        $gate = app(GateControllerService::class);
        $session = $gate->startSession('AUDIT1', 'x^2 - 5x + 6 = 0')['session_id'];
        $sent = [];
        $reply = $gate->submitAttempt($session, '-77, 83')['tutor_message'];

        $this->assertStringStartsWith($note, $reply);
        $this->assertNotEmpty($sent);
        foreach (['77', '83', '6391'] as $number) {
            $this->assertStringNotContainsString($number, implode(' ', $sent));
        }
    }

    public function test_pages_send_security_headers(): void
    {
        foreach (['/', '/workspace', '/privasi'] as $page) {
            $this->get($page)
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'")
                ->assertHeaderMissing('Strict-Transport-Security');
        }
        $this->assertStringContainsString('max-age=', (string) $this->get('https://localhost/')->headers->get('Strict-Transport-Security'));

        // Hugging Face menampilkan aplikasinya di dalam bingkai huggingface.co.
        config(['app.frame_ancestors' => "'self' https://huggingface.co"]);
        $this->assertStringContainsString('https://huggingface.co', (string) $this->get('/')->headers->get('Content-Security-Policy'));
    }

    public function test_only_old_guest_practice_is_removed(): void
    {
        $auth = app(TuntasAuthService::class);
        $account = $auth->registerIndividual('Nadia', 'nadia@example.test', 'rahasia-1')['auth']['learner_id'];
        $auth->registerStudent($this->classJoinCode(), 'KELAS1', '4821');
        $student = DB::table('learners')->where('code', 'KELAS1')->value('id');
        DB::table('learners')->update(['created_at' => now()->subDays(90)]);
        $old = $this->guest('IND-LAMA01', 31);
        $recent = $this->guest('IND-BARU01', 29);
        $stillPractising = $this->guest('IND-AKTIF1', 60, 2);

        $this->assertSame(1, $auth->deleteOldGuestPractice());

        $this->assertDatabaseMissing('learners', ['id' => $old]);
        $this->assertDatabaseMissing('learning_sessions', ['learner_id' => $old]);
        $this->assertDatabaseMissing('student_masteries', ['learner_id' => $old]);
        foreach ([$account, $student, $recent, $stillPractising] as $kept) {
            $this->assertDatabaseHas('learners', ['id' => $kept]);
        }
    }

    public function test_a_new_guest_sometimes_triggers_the_clean_up(): void
    {
        $old = $this->guest('IND-LAMA02', 31);
        $auth = app(TuntasAuthService::class);

        Lottery::alwaysLose();
        $auth->enterGuestIndividual();
        $auth->ensureGuestLearner();
        $this->assertDatabaseHas('learners', ['id' => $old]);

        Lottery::alwaysWin();
        $auth->enterGuestIndividual();
        $this->assertNotEmpty($auth->ensureGuestLearner()['learner_id']);
        $this->assertDatabaseMissing('learners', ['id' => $old]);
    }
}
