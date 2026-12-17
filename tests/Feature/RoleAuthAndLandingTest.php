<?php

namespace Tests\Feature;

use App\Services\Tuntas\GateControllerService;
use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class RoleAuthAndLandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        $this->seed(QuadraticCurriculumSeeder::class);
        $this->seed(ClassDemoSeeder::class);
    }

    public function test_landing_page_renders_all_sections_and_bilingual_toggle(): void
    {
        $this->get(route('tuntas.landing'))
            ->assertStatus(200)
            ->assertSee('Bukan sekadar jawaban instan.')
            ->assertSee('Paham dulu, baru lanjut.')
            ->assertSee('Simulasi ruang belajar')
            ->assertSee('Daftar sebagai siswa')
            ->assertSee('Daftar sebagai guru')
            ->assertSee('Daftar individual')
            ->assertSee('AI menjelaskan, aturan pasti yang menilai');

        Livewire::test('pages::tuntas.landing')
            ->call('setLang', 'en')
            ->assertSee('Not just instant answers.')
            ->assertSee('Sign up as a student')
            ->assertSee('Sign up individually');
    }

    public function test_student_registers_with_anonymous_code_and_cannot_open_teacher_dashboard(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'student')
            ->set('studentClass', $this->classJoinCode())
            ->set('studentCode', 'S09')
            ->set('studentPin', '2468')
            ->call('submitStudentAuth')
            ->assertRedirect(route('tuntas.workspace'));

        // Pastikan tidak ada PII siswa di tabel learners
        $learner = DB::table('learners')->where('code', 'S09')->first();
        $this->assertNotNull($learner);
        $this->assertFalse((bool) $learner->is_private);

        // Header Ruang Belajar menampilkan lencana Anonim & pil Kode S09 tanpa Dasbor Guru
        $this->get(route('tuntas.workspace'))
            ->assertStatus(200)
            ->assertSee('Anonim')
            ->assertSee('Kode S09')
            ->assertDontSee('Dasbor Guru');

        // Siswa dilarang membuka /teacher
        $this->get(route('tuntas.teacher'))
            ->assertRedirect(route('tuntas.landing', ['auth' => 'login', 'role' => 'teacher']));
    }

    public function test_landing_has_a_faq_with_a_nav_link(): void
    {
        $this->get(route('tuntas.landing'))
            ->assertOk()
            ->assertSee('href="#tanya-jawab"', false)
            ->assertSee('id="tanya-jawab"', false)
            ->assertSee('Apakah Clarvo memberi jawaban akhir?')
            ->assertSee('Teks jawaban tidak disimpan.');
    }

    public function test_individual_sign_up_needs_the_age_or_guardian_consent(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'individual')
            ->set('indName', 'Bintang')
            ->set('indEmail', 'bintang@example.com')
            ->set('indPassword', 'rahasia123')
            ->call('submitIndividualAuth')
            ->assertNoRedirect()
            ->assertSet('authError', 'Centang pernyataan usia atau persetujuan orang tua/wali untuk mendaftar.');

        $this->assertDatabaseMissing('users', ['email' => 'bintang@example.com']);
    }

    public function test_individual_learner_is_private_and_never_shown_on_teacher_dashboard(): void
    {
        // Daftar Individual tanpa kode siswa & tanpa kode kelas
        Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'individual')
            ->set('indName', 'Bintang')
            ->set('indEmail', 'bintang@example.com')
            ->set('indPassword', 'rahasia123')
            ->set('indConsent', true)
            ->call('submitIndividualAuth')
            ->assertRedirect(route('tuntas.workspace'));

        $auth = session('tuntas_auth');
        $this->assertSame('individual', $auth['role']);
        $this->assertTrue($auth['is_private']);

        // Pastikan navigasi atas tanpa Dasbor Guru dan hanya tampil nama akun (tanpa label 100% Pribadi / Mandiri)
        $this->get(route('tuntas.workspace'))
            ->assertStatus(200)
            ->assertSee('Bintang')
            ->assertDontSee('100% Pribadi')
            ->assertDontSee('Mandiri · Bintang')
            ->assertDontSee(route('tuntas.teacher'), false)
            ->assertDontSee('Dasbor Guru')
            ->assertDontSee('Kode Pelajar');

        // Mulai soal pribadi x^2 + 2x - 8 = 0 sebagai Individual
        Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 + 2x - 8 = 0')
            ->call('startNewProblem')
            ->assertSee('Penguasaanmu');

        // Pastikan BKT session tercatat di DB untuk learner privat tersebut
        $this->assertDatabaseHas('learning_sessions', [
            'learner_id' => $auth['learner_id'],
            'original_problem_latex' => 'x^2 + 2x - 8 = 0',
        ]);

        // Sekarang login sebagai Guru dan pastikan sesi Individual Bintang TIDAK PERNAH muncul di Dasbor Guru
        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');

        Livewire::test('pages::tuntas.teacher')
            ->assertSee('S01')
            ->assertDontSee($auth['code'])
            ->assertDontSee('x^2 + 2x - 8 = 0');
    }

    public function test_quick_individual_mode_and_logout_flow(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->call('startQuickIndividual')
            ->assertRedirect(route('tuntas.workspace'));

        $this->get(route('tuntas.workspace'))
            ->assertStatus(200)
            ->assertSee('Tamu')
            ->assertDontSee('100% Pribadi')
            ->assertDontSee('Mandiri · Tamu')
            ->assertDontSee(route('tuntas.teacher'), false)
            ->assertDontSee('Dasbor Guru');

        $this->post(route('tuntas.logout'))
            ->assertRedirect(route('tuntas.landing'));

        $this->assertNull(session('tuntas_auth'));
    }

    public function test_teacher_signup_opens_teacher_dashboard_and_allows_workspace_simulation(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->set('authMode', 'register')
            ->set('authRole', 'teacher')
            ->set('teacherName', 'Pak Hendra')
            ->set('teacherEmail', 'hendra@sekolah.sch.id')
            ->set('teacherClass', '11 IPA 1')
            ->set('teacherPassword', 'gurupass123')
            ->call('submitTeacherAuth')
            ->assertRedirect(route('tuntas.teacher'));

        $this->get(route('tuntas.teacher'))
            ->assertStatus(200)
            ->assertSee('Guru · Pak Hendra')
            ->assertSee('Dasbor Guru')
            ->assertSee('Ruang Belajar');

        // Simulasi Ruang Belajar oleh guru tetap privat
        Livewire::test('pages::tuntas.workspace')
            ->set('problemInput', 'x^2 + 5x + 6 = 0')
            ->call('startNewProblem');

        Livewire::test('pages::tuntas.teacher')
            ->assertDontSee('x^2 + 5x + 6 = 0');
    }

    public function test_teacher_dashboard_only_shows_learners_from_teachers_own_class(): void
    {
        $gate = app(GateControllerService::class);
        $gate->startSession('A01', 'x^2 - 7x + 12 = 0', 'Class 11 IPA 1', false);
        $gate->startSession('B02', 'x^2 - 9 = 0', 'X-2', false);
        $this->placeInDemoClass('B02');

        // Guru demo hanya melihat pelajar di kelas demonya, bukan kelas 11 IPA 1.
        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');

        Livewire::test('pages::tuntas.teacher')
            ->assertSee('S01')
            ->assertSee('B02')
            ->assertDontSee('A01')
            ->assertDontSee('x^2 - 7x + 12 = 0');

        // Guru kelas 11 IPA 1 hanya melihat A01, bukan siswa demo Class X-2.
        // Guru kelas 11 IPA 1 hanya melihat pelajar yang bergabung lewat kode miliknya, bukan siswa demo Class X-2.
        $this->post(route('tuntas.logout'));
        app(TuntasAuthService::class)->registerTeacher('Bu Dina', 'dina@sekolah.sch.id', '11 IPA 1', 'gurupass123');
        $dinaId = DB::table('users')->where('email', 'dina@sekolah.sch.id')->value('id');
        DB::table('learners')->where('code', 'A01')->update(['classroom_id' => DB::table('classrooms')->where('teacher_user_id', $dinaId)->value('id')]);

        Livewire::test('pages::tuntas.teacher')
            ->assertSee('A01')
            ->assertDontSee('S01')
            ->assertDontSee('B02');
    }

    public function test_landing_shows_try_button_and_scroll_cue_in_both_languages(): void
    {
        $this->get(route('tuntas.landing'))
            ->assertOk()
            ->assertSee('Coba')
            ->assertSee('Lihat selengkapnya')
            ->assertSee('data-hero-scroll-btn', false);

        Livewire::test('pages::tuntas.landing')
            ->call('setLang', 'en')
            ->assertSee('Try')
            ->assertSee('Explore Clarvo');
    }

    public function test_guest_trial_mode_is_limited_to_three_problem_sessions_then_prompts_login(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->call('startQuickIndividual')
            ->assertRedirect(route('tuntas.workspace'));

        $component = Livewire::test('pages::tuntas.workspace')
            ->assertSet('isGuest', true)
            ->assertSet('guestSessionsUsed', 0)
            ->assertSee('Mode coba · Sisa 3/3 soal')
            // Soal 1: bisa kirim >3 bubble chat tanpa diblokir di tengah sesi
            ->set('problemInput', 'x^2 - 5x + 6 = 0')
            ->call('startNewProblem')
            ->assertSet('guestSessionsUsed', 1)
            ->assertSee('Mode coba · Soal 1/3')
            ->call('askHint')
            ->call('askHint')
            ->call('askHint')
            ->call('askHint')
            ->assertDontSee('Batas mode coba tercapai')
            // Soal 2
            ->call('changeProblem')
            ->assertSee('Mode coba · Sisa 2/3 soal')
            ->set('problemInput', '2x + 6 = 14')
            ->call('startNewProblem')
            ->assertSet('guestSessionsUsed', 2)
            ->assertSee('Mode coba · Soal 2/3')
            // Soal 3 (sesi terakhir masih bisa dipakai sampai selesai)
            ->call('changeProblem')
            ->assertSee('Mode coba · Sisa 1/3 soal')
            ->set('problemInput', '17 mod 5')
            ->call('startNewProblem')
            ->assertSet('guestSessionsUsed', 3)
            ->assertSee('Mode coba · Soal 3/3')
            ->call('askHint')
            ->assertDontSee('Batas mode coba tercapai');

        // Percobaan mulai soal ke-4 langsung menampilkan gerbang login dan diblokir server
        $component
            ->call('changeProblem')
            ->assertSee('Batas mode coba tercapai (3/3 soal)')
            ->assertSee('Masuk ke akun')
            ->assertSee('Buat akun baru')
            ->set('problemInput', 'sqrt(144)')
            ->call('startNewProblem')
            ->assertSet('sessionId', null)
            ->assertSet('guestSessionsUsed', 3);
    }

    public function test_authenticated_individual_has_no_three_session_limit(): void
    {
        app(TuntasAuthService::class)->loginIndividual('raka@tuntas.local', 'tuntas123');

        $component = Livewire::test('pages::tuntas.workspace')
            ->assertSet('isGuest', false);

        foreach (['x^2 - 5x + 6 = 0', '2x + 6 = 14', '17 mod 5', 'sqrt(144)'] as $equation) {
            $component
                ->set('problemInput', $equation)
                ->call('startNewProblem')
                ->assertNotSet('sessionId', null)
                ->call('changeProblem');
        }

        $component
            ->assertSet('guestSessionsUsed', 0)
            ->assertDontSee('Batas mode coba tercapai');
    }

    public function test_auth_modal_renders_sliding_mode_switch_and_fading_inputs_stage(): void
    {
        $this->get(route('tuntas.landing'))
            ->assertOk()
            ->assertSee('id="tuntas-auth-dialog"', false)
            ->assertSee('data-auto-open="false"', false);

        Livewire::test('pages::tuntas.landing')
            ->assertSet('autoOpenAuth', false)
            ->assertSee('data-auth-mode-switch', false)
            ->assertSee('data-auth-role-tablist', false)
            ->assertSee('data-auth-inputs', false)
            ->assertSee('data-auth-state="register-student"', false)
            ->call('setAuthMode', 'login')
            ->assertSee('data-auth-state="login-student"', false)
            ->call('setAuthRole', 'individual')
            ->assertSee('data-auth-state="login-individual"', false);
    }

    public function test_auth_redirect_opens_modal_once_without_leaving_sticky_query_on_landing(): void
    {
        $response = $this->get(route('tuntas.auth-redirect', ['mode' => 'login', 'role' => 'student']));
        $response->assertRedirect(route('tuntas.landing'));

        // Kunjungan pertama setelah redirect dari /workspace langsung membuka dialog sesuai pilihan
        $this->get(route('tuntas.landing'))
            ->assertOk()
            ->assertSee('data-auto-open="true"', false)
            ->assertSee('data-auth-state="login-student"', false);

        // Refresh berikutnya pada "/" tetap tertutup (tidak terus-terusan membuka popup login)
        $this->get(route('tuntas.landing'))
            ->assertOk()
            ->assertSee('data-auto-open="false"', false);
    }
}
