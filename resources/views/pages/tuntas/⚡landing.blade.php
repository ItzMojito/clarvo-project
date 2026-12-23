<?php

use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Clarvo · Paham dulu, baru lanjut.')] class extends Component
{
    public string $lang = 'id';
    public string $authMode = 'register'; // 'login' | 'register'
    public string $authRole = 'student';  // 'student' | 'teacher' | 'individual'
    public bool $autoOpenAuth = false;
    public ?string $authError = null;

    // Form fields: Siswa
    public string $studentClass = '';
    public string $studentCode = '';
    public string $studentPin = '';

    // Form fields: Guru
    public string $teacherName = '';
    public string $teacherEmail = '';
    public string $teacherClass = 'Class 10A';
    public string $teacherPassword = '';

    // Form fields: Individual
    public string $indName = '';
    public string $indEmail = '';
    public string $indPassword = '';
    public bool $indConsent = false;

    public function mount(): void
    {
        $this->lang = TuntasAuthService::locale();

        $flashAuth = session()->pull('clarvo_open_auth');
        if (is_array($flashAuth)) {
            $mode = $flashAuth['mode'] ?? null;
            $role = $flashAuth['role'] ?? null;
            if (in_array($mode, ['login', 'register'], true)) {
                $this->authMode = $mode;
                $this->autoOpenAuth = true;
            }
            if (in_array($role, ['student', 'teacher', 'individual'], true)) {
                $this->authRole = $role;
                $this->autoOpenAuth = true;
            }
        }

        $queryAuth = request()->query('auth');
        $queryRole = request()->query('role');
        if (in_array($queryAuth, ['login', 'register'], true)) {
            $this->authMode = $queryAuth;
            $this->autoOpenAuth = true;
        }
        if (in_array($queryRole, ['student', 'teacher', 'individual'], true)) {
            $this->authRole = $queryRole;
            $this->autoOpenAuth = true;
        }
    }

    public function setLang(string $lang): void
    {
        $this->lang = in_array($lang, ['id', 'en'], true) ? $lang : 'id';
        session([TuntasAuthService::LOCALE_SESSION_KEY => $this->lang]);
        $this->dispatch(
            'clarvo-locale',
            lang: $this->lang,
            title: $this->lang === 'en'
                ? 'Clarvo · Understand first, then move on.'
                : 'Clarvo · Paham dulu, baru lanjut.'
        );
    }

    public function openAuth(string $mode = 'register', string $role = 'student'): void
    {
        $this->authMode = in_array($mode, ['login', 'register'], true) ? $mode : 'register';
        $this->authRole = in_array($role, ['student', 'teacher', 'individual'], true) ? $role : 'student';
        $this->authError = null;
        $this->dispatch('open-auth-dialog');
    }

    public function setAuthMode(string $mode): void
    {
        $this->authMode = in_array($mode, ['login', 'register'], true) ? $mode : 'register';
        $this->authError = null;
    }

    public function setAuthRole(string $role): void
    {
        $this->authRole = in_array($role, ['student', 'teacher', 'individual'], true) ? $role : 'student';
        $this->authError = null;
    }

    public function fillDemoStudent(): void
    {
        $this->studentClass = 'Class X-2';
        $this->studentCode = 'S02';
        $this->studentPin = ClassDemoSeeder::DEMO_STUDENT_PIN;
        $this->authError = null;
    }

    public function fillDemoTeacher(): void
    {
        $this->teacherEmail = 'guru@tuntas.local';
        $this->teacherPassword = 'tuntas123';
        $this->authError = null;
    }

    public function fillDemoIndividual(): void
    {
        $this->indEmail = 'raka@tuntas.local';
        $this->indPassword = 'tuntas123';
        $this->authError = null;
    }

    public function submitStudentAuth(TuntasAuthService $authService): mixed
    {
        $this->authError = null;
        $res = $this->authMode === 'register'
            ? $authService->registerStudent($this->studentClass, $this->studentCode, $this->studentPin, $this->lang)
            : $authService->loginStudent($this->studentClass, $this->studentCode, $this->studentPin, $this->lang);

        if (!$res['ok']) {
            $this->authError = $res['error'];
            return null;
        }

        return $this->redirectRoute('tuntas.workspace');
    }

    public function submitTeacherAuth(TuntasAuthService $authService): mixed
    {
        $this->authError = null;
        $res = $this->authMode === 'register'
            ? $authService->registerTeacher($this->teacherName, $this->teacherEmail, $this->teacherClass, $this->teacherPassword, $this->lang)
            : $authService->loginTeacher($this->teacherEmail, $this->teacherPassword, $this->lang);

        if (!$res['ok']) {
            $this->authError = $res['error'];
            return null;
        }

        return $this->redirectRoute('tuntas.teacher');
    }

    public function submitIndividualAuth(TuntasAuthService $authService): mixed
    {
        $this->authError = null;
        // UU PDP: data anak di bawah 18 tahun hanya boleh diproses dengan persetujuan orang tua/wali.
        if ($this->authMode === 'register' && !$this->indConsent) {
            $this->authError = $this->lang === 'en'
                ? 'Please confirm that you are 18 or older, or have parent/guardian consent to sign up.'
                : 'Centang pernyataan usia atau persetujuan orang tua/wali untuk mendaftar.';
            return null;
        }

        $res = $this->authMode === 'register'
            ? $authService->registerIndividual($this->indName, $this->indEmail, $this->indPassword, $this->lang)
            : $authService->loginIndividual($this->indEmail, $this->indPassword, $this->lang);

        if (!$res['ok']) {
            $this->authError = $res['error'];
            return null;
        }

        return $this->redirectRoute('tuntas.workspace');
    }

    public function startQuickIndividual(TuntasAuthService $authService): mixed
    {
        $authService->enterGuestIndividual($this->lang === 'en' ? 'Guest' : 'Tamu');
        return $this->redirectRoute('tuntas.workspace');
    }
};
?>

@php
    $en = $lang === 'en';
@endphp

<div class="min-h-dvh flex flex-col bg-[#F3F6F5] text-kawung-forest">
    {{-- FIXED TOP NAVBAR: tetap di atas layar saat halaman digulir --}}
    <div class="landing-topbar landing-topbar--fixed">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="py-3 flex items-center justify-between gap-4">
                <a href="{{ route('tuntas.landing') }}" data-landing-top class="flex items-center gap-3 group min-h-[44px]">
                    <x-logo-mark :size="36" class="text-white" />
                    <span class="font-bold tracking-wider text-lg text-white">Clarvo</span>
                    <span class="text-xs font-medium text-kawung-gold hidden sm:inline">
                        {{ $en ? 'Understand first, then move on.' : 'Paham dulu, baru lanjut.' }}
                    </span>
                </a>

                <nav aria-label="{{ $en ? 'Primary' : 'Utama' }}" class="flex items-center gap-2 sm:gap-3">
                    <div class="hidden md:flex items-center gap-6 mr-2 text-sm font-medium text-kawung-on-dark-muted">
                        <a href="#opsi-akun" class="hover:text-white transition py-2">
                            {{ $en ? 'Account options' : 'Pilihan akun' }}
                        </a>
                        <a href="#cara-kerja" class="hover:text-white transition py-2">
                            {{ $en ? 'How it works' : 'Cara kerja' }}
                        </a>
                        <a href="#tanya-jawab" class="hover:text-white transition py-2">
                            {{ $en ? 'Questions' : 'Tanya jawab' }}
                        </a>
                    </div>

                    {{-- ID | EN Language Toggle --}}
                    <div
                        class="lang-switch lang-switch--pill hidden sm:inline-grid bg-white/10 border border-white/15 text-xs font-bold"
                        data-lang-switch
                        data-active-lang="{{ $lang }}"
                        role="group"
                        aria-label="{{ $en ? 'Language' : 'Bahasa' }}"
                    >
                        <button
                            type="button"
                            wire:click="setLang('id')"
                            data-lang-btn="id"
                            aria-pressed="{{ $lang === 'id' ? 'true' : 'false' }}"
                            class="lang-switch-btn px-2 py-1 rounded-full cursor-pointer {{ $lang === 'id' ? 'is-active' : '' }}"
                        >
                            ID
                        </button>
                        <button
                            type="button"
                            wire:click="setLang('en')"
                            data-lang-btn="en"
                            aria-pressed="{{ $lang === 'en' ? 'true' : 'false' }}"
                            class="lang-switch-btn px-2 py-1 rounded-full cursor-pointer {{ $lang === 'en' ? 'is-active' : '' }}"
                        >
                            EN
                        </button>
                    </div>

                    <button
                        type="button"
                        wire:click="openAuth('login', 'student')"
                        class="clarvo-glass-btn hidden sm:inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold text-white min-h-11 cursor-pointer"
                    >
                        <span>{{ $en ? 'Sign in' : 'Masuk' }}</span>
                    </button>

                    <button
                        type="button"
                        wire:click="openAuth('register', 'student')"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white/10 border border-white/25 hover:bg-white/20 text-white text-xs font-bold transition min-h-11 cursor-pointer"
                    >
                        <span>{{ $en ? 'Sign up' : 'Daftar' }}</span>
                    </button>

                    {{-- Mobile Hamburger Popover --}}
                    <button
                        type="button"
                        popovertarget="landing-mobile-menu"
                        popovertargetaction="toggle"
                        aria-controls="landing-mobile-menu"
                        aria-label="{{ $en ? 'Open navigation menu' : 'Buka menu navigasi' }}"
                        style="anchor-name: --kawung-menu-btn"
                        class="md:hidden w-11 h-11 rounded-xl bg-white/10 border border-white/20 hover:bg-white/20 text-white flex items-center justify-center transition cursor-pointer"
                    >
                        <svg class="w-5 h-5" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                            <path d="M4 7h16M4 12h16M4 17h16"/>
                        </svg>
                    </button>

                    <ul id="landing-mobile-menu" class="kawung-mobile-menu md:hidden space-y-1 text-sm" popover="auto">
                        <li>
                            <a href="#opsi-akun" onclick="this.closest('[popover]')?.hidePopover?.()" class="block px-4 py-3 rounded-xl text-white hover:bg-white/10 font-medium">
                                {{ $en ? 'Account options' : 'Pilihan akun' }}
                            </a>
                        </li>
                        <li>
                            <a href="#cara-kerja" onclick="this.closest('[popover]')?.hidePopover?.()" class="block px-4 py-3 rounded-xl text-white hover:bg-white/10 font-medium">
                                {{ $en ? 'How it works' : 'Cara kerja' }}
                            </a>
                        </li>
                        <li>
                            <a href="#tanya-jawab" onclick="this.closest('[popover]')?.hidePopover?.()" class="block px-4 py-3 rounded-xl text-white hover:bg-white/10 font-medium">
                                {{ $en ? 'Questions' : 'Tanya jawab' }}
                            </a>
                        </li>
                        <li class="px-4 py-2 flex items-center justify-between text-xs text-kawung-on-dark-muted border-t border-white/10">
                            <span>{{ $en ? 'Language' : 'Bahasa' }}</span>
                            <div
                                class="lang-switch lang-switch--compact inline-grid border border-white/20 bg-[#072620]/70 font-bold"
                                data-lang-switch
                                data-active-lang="{{ $lang }}"
                                role="group"
                                aria-label="{{ $en ? 'Language' : 'Bahasa' }}"
                            >
                                <button type="button" wire:click="setLang('id')" data-lang-btn="id" aria-pressed="{{ $lang === 'id' ? 'true' : 'false' }}" class="lang-switch-btn px-2 py-1 rounded cursor-pointer {{ $lang === 'id' ? 'is-active' : '' }}">ID</button>
                                <button type="button" wire:click="setLang('en')" data-lang-btn="en" aria-pressed="{{ $lang === 'en' ? 'true' : 'false' }}" class="lang-switch-btn px-2 py-1 rounded cursor-pointer {{ $lang === 'en' ? 'is-active' : '' }}">EN</button>
                            </div>
                        </li>
                        <li>
                            <button type="button" wire:click="startQuickIndividual" class="w-full text-left px-4 py-3 rounded-xl text-kawung-gold-hover hover:bg-white/10 font-semibold cursor-pointer">
                                {{ $en ? 'Try free (3 problems)' : 'Coba dulu (3 soal)' }}
                            </button>
                        </li>
                        <li>
                            <button type="button" wire:click="openAuth('login', 'student')" class="w-full text-left px-4 py-3 rounded-xl text-white hover:bg-white/10 font-semibold cursor-pointer">
                                {{ $en ? 'Sign in' : 'Masuk ke akun' }}
                            </button>
                        </li>
                        <li>
                            <button type="button" wire:click="openAuth('register', 'student')" class="w-full text-left px-4 py-3 rounded-xl bg-[#EBB134] text-kawung-forest font-bold cursor-pointer">
                                {{ $en ? 'Sign up' : 'Daftar sekarang' }}
                            </button>
                        </li>
                    </ul>
                </nav>
            </div>
        </div>
    </div>

    {{-- FULL-SCREEN HERO BATIK KAWUNG --}}
    <header class="kawung-banner landing-hero" data-landing-hero>
        <div class="kawung-pattern-wrap" aria-hidden="true">
            <div class="kawung-pattern-layer" data-parallax-batik></div>
            <div class="kawung-glow-layer" data-parallax-glow></div>
        </div>

        <div class="landing-hero-content max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 relative z-10 flex-1 flex items-center" data-parallax-content data-lang-swap>
            {{-- Hero Split Layout --}}
            <div class="landing-hero-grid w-full py-6 sm:py-8 lg:py-6 xl:py-10 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10 items-center">
                {{-- Left Headline & CTA --}}
                <div class="lg:col-span-7 space-y-4 sm:space-y-5 animate-flow-in">
                    <h1 class="text-4xl sm:text-5xl lg:text-6xl font-bold text-white tracking-tight text-balance">
                        @if ($en)
                            Not just instant answers.
                            <span class="text-kawung-gold">Understand first, then move on.</span>
                        @else
                            Bukan sekadar jawaban instan.
                            <span class="text-kawung-gold">Paham dulu, baru lanjut.</span>
                        @endif
                    </h1>

                    <p class="text-base sm:text-lg text-kawung-on-dark-muted max-w-[58ch] leading-relaxed">
                        @if ($en)
                            Clarvo guides you step by step, traces missed prerequisite concepts backward, verifies algebra with SymPy, and keeps the next step locked until you master it independently.
                        @else
                            Clarvo membimbingmu memecahkan soal langkah demi langkah, melacak konsep prasyarat yang terlewat, memeriksa matematika secara simbolik dengan SymPy, dan mengunci langkah berikutnya hingga kamu benar-benar mandiri.
                        @endif
                    </p>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <button
                            type="button"
                            wire:click="openAuth('register', 'student')"
                            class="px-5 sm:px-6 py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm sm:text-base font-semibold transition-colors cursor-pointer inline-flex items-center gap-2 min-h-12"
                        >
                            <span>{{ $en ? 'Sign up now' : 'Daftar sekarang' }}</span>
                            <x-icon name="chevron" :size="18" />
                        </button>

                        <button
                            type="button"
                            wire:click="openAuth('login', 'student')"
                            class="clarvo-glass-btn px-5 sm:px-6 py-3 rounded-xl text-white text-sm sm:text-base font-semibold cursor-pointer inline-flex items-center min-h-12"
                        >
                            <span>{{ $en ? 'Sign in' : 'Masuk ke akun' }}</span>
                        </button>

                        <button
                            type="button"
                            wire:click="startQuickIndividual"
                            class="clarvo-glass-btn clarvo-try-btn px-5 sm:px-6 py-3 rounded-xl text-kawung-gold-hover hover:text-white text-sm sm:text-base font-semibold cursor-pointer inline-flex items-center gap-2 min-h-12"
                        >
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M8 5.14v13.72a1 1 0 0 0 1.52.85l10.86-6.86a1 1 0 0 0 0-1.7L9.52 4.29A1 1 0 0 0 8 5.14Z" />
                            </svg>
                            <span wire:loading.remove wire:target="startQuickIndividual">
                                {{ $en ? 'Try' : 'Coba' }}
                            </span>
                            <span wire:loading wire:target="startQuickIndividual">
                                {{ $en ? 'Opening...' : 'Membuka...' }}
                            </span>
                        </button>
                    </div>

                    <p class="text-xs text-kawung-on-dark-muted pt-1">
                        {{ $en
                            ? 'Want to try it first? You get 3 problems without signing in.'
                            : 'Mau coba dulu tanpa daftar? Bisa dipakai untuk 3 soal pertama.' }}
                    </p>
                </div>

                {{-- Right Workspace Simulation Preview Card --}}
                <div class="lg:col-span-5 animate-flow-in animate-flow-delay-1">
                    <div class="bg-white rounded-2xl shadow-2xl overflow-hidden border border-white/20">

                        <div class="p-5 sm:p-6 space-y-5 text-kawung-forest">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-bold text-kawung-muted">
                                        {{ $en ? 'Workspace preview' : 'Simulasi ruang belajar' }}
                                    </p>
                                    <p class="math-expr text-xl sm:text-2xl font-bold text-kawung-forest mt-1">
                                        <var class="math-var">x</var><sup>2</sup> &minus; 5<var class="math-var">x</var> + 6 = 0
                                    </p>
                                </div>
                                <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#EAF2EF] text-kawung-forest text-xs font-bold shrink-0">
                                    {{ $en ? 'Target score ≥ 0.85' : 'Target skor ≥ 0,85' }}
                                </span>
                            </div>

                            <div class="rounded-xl bg-[#F2F6F4] border border-[#DCE5E2] p-4 text-xs text-kawung-forest leading-relaxed math-expr">
                                @if ($en)
                                    Before factoring <var class="math-var">x</var><sup>2</sup> &minus; 5<var class="math-var">x</var> + 6 = 0, find two integers whose product is +6 and sum is &minus;5.
                                @else
                                    Sebelum memfaktorkan <var class="math-var">x</var><sup>2</sup> &minus; 5<var class="math-var">x</var> + 6 = 0, cari dua bilangan bulat dengan hasil kali +6 dan hasil jumlah &minus;5.
                                @endif
                            </div>

                            <div class="space-y-2">
                                <div class="flex items-baseline justify-between text-xs font-bold">
                                    <span class="text-kawung-muted">{{ $en ? 'Signed-integer rules' : 'Aturan bilangan bulat bertanda' }}</span>
                                    <span class="text-kawung-forest tabular-nums">{{ $en ? '0.89 (passed)' : '0,89 (tuntas)' }}</span>
                                </div>
                                <div class="relative h-2.5 w-full bg-[#DCE4E1] rounded-full overflow-visible">
                                    <div class="h-full rounded-full bg-[#0B352D] relative overflow-hidden" style="width: 89%"></div>
                                    <div class="absolute -top-1 -bottom-1 w-[3px] bg-[#D49B27] rounded-full" style="left: 85%" aria-hidden="true"></div>
                                </div>
                            </div>

                            <div class="pt-3 border-t border-[#E6EEEC] flex items-center justify-between text-xs font-medium text-kawung-muted">
                                <span class="inline-flex items-center gap-2">
                                    <x-icon name="shield" :size="14" />
                                    <span>{{ $en ? 'Answer key locked in backend' : 'Kunci jawaban ditahan di dalam kode' }}</span>
                                </span>
                                <span class="font-bold text-kawung-forest">{{ $en ? 'SymPy · Mastery score' : 'SymPy · Nilai penguasaan' }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="relative z-10 pb-4 sm:pb-5 pt-1 flex justify-center shrink-0">
            <a
                href="#opsi-akun"
                data-hero-scroll-btn
                aria-label="{{ $en ? 'Scroll down to account options' : 'Gulir ke pilihan akun' }}"
                class="clarvo-glass-btn inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-medium text-kawung-on-dark-muted hover:text-white min-h-10"
            >
                <span>{{ $en ? 'Explore Clarvo' : 'Lihat selengkapnya' }}</span>
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M6 9l6 6 6-6" />
                </svg>
            </a>
        </div>
    </header>

    <main id="main-content" tabindex="-1" class="flex-1" data-lang-swap>
        {{-- SECTION 2: TIGA OPSI PENDAFTARAN --}}
        <section id="opsi-akun" tabindex="-1" class="py-16 sm:py-20 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8" aria-labelledby="options-heading">
            <div class="max-w-2xl space-y-3">
                <h2 id="options-heading" class="text-3xl sm:text-4xl font-bold text-kawung-forest tracking-tight text-balance">
                    {{ $en ? 'Choose how you use Clarvo' : 'Pilih cara kamu memakai Clarvo' }}
                </h2>
                <p class="text-base sm:text-lg text-kawung-muted leading-relaxed max-w-[60ch]">
                    {{ $en
                        ? 'Practise with your class, follow a class as a teacher, or learn on your own.'
                        : 'Berlatih bersama kelas, memantau kelas sebagai guru, atau belajar sendiri.' }}
                </p>
            </div>

            <div class="mt-10 grid grid-cols-1 md:grid-cols-3 gap-5 items-stretch">
                <article class="bg-white rounded-2xl border border-[#D9E4E0] p-6 flex flex-col">
                    <div class="flex items-center gap-2 text-kawung-forest">
                        <x-icon name="book" :size="22" />
                        <h3 class="text-xl font-bold">{{ $en ? 'Student' : 'Siswa' }}</h3>
                    </div>
                    <p class="mt-2 text-sm font-semibold text-kawung-forest">{{ $en ? 'Class code, no real name' : 'Kode kelas, tanpa nama asli' }}</p>
                    <p class="mt-3 text-base text-kawung-muted leading-relaxed">{{ $en ? 'For secondary-school and university learners who practise with a class.' : 'Untuk pelajar SMP, SMA, dan mahasiswa yang berlatih bersama kelas.' }}</p>
                    <ul class="mt-5 space-y-2 text-base text-kawung-forest flex-1">
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'Anonymous learner code, for example S06' : 'Kode pelajar anonim, misalnya S06' }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'Your answer text is never stored' : 'Teks jawabanmu tidak pernah disimpan' }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'Your teacher sees a flag after three missed self-checks' : 'Guru diberi tanda setelah tiga kali salah di uji mandiri' }}</span>
                            </li>
                    </ul>
                    <button
                        type="button"
                        wire:click="openAuth('register', 'student')"
                        class="mt-6 w-full px-4 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-base font-semibold transition-colors cursor-pointer inline-flex items-center justify-center min-h-12"
                    >
                        {{ $en ? 'Sign up as a student' : 'Daftar sebagai siswa' }}
                    </button>
                </article>

                <article class="bg-white rounded-2xl border border-[#D9E4E0] p-6 flex flex-col">
                    <div class="flex items-center gap-2 text-kawung-forest">
                        <x-icon name="graduation" :size="22" />
                        <h3 class="text-xl font-bold">{{ $en ? 'Teacher' : 'Guru' }}</h3>
                    </div>
                    <p class="mt-2 text-sm font-semibold text-kawung-forest">{{ $en ? 'One dashboard for your class' : 'Satu dasbor untuk kelasmu' }}</p>
                    <p class="mt-3 text-base text-kawung-muted leading-relaxed">{{ $en ? 'See each learner\'s step, weakest concept and who needs help, without grading by hand.' : 'Lihat langkah, konsep terlemah, dan pelajar yang butuh bantuan tanpa mengoreksi satu per satu.' }}</p>
                    <ul class="mt-5 space-y-2 text-base text-kawung-forest flex-1">
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'Teacher dashboard and the learning space' : 'Dasbor guru dan ruang belajar' }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'Weakest concept and hints used per learner' : 'Konsep terlemah dan jumlah petunjuk tiap pelajar' }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'Learners who need guidance are flagged automatically' : 'Tanda otomatis untuk pelajar yang butuh bimbingan' }}</span>
                            </li>
                    </ul>
                    <button
                        type="button"
                        wire:click="openAuth('register', 'teacher')"
                        class="mt-6 w-full px-4 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-base font-semibold transition-colors cursor-pointer inline-flex items-center justify-center min-h-12"
                    >
                        {{ $en ? 'Sign up as a teacher' : 'Daftar sebagai guru' }}
                    </button>
                </article>

                <article class="bg-white rounded-2xl border-2 border-[#EBB134] p-6 flex flex-col">
                    <div class="flex items-center gap-2 text-kawung-forest">
                        <x-icon name="user" :size="22" />
                        <h3 class="text-xl font-bold">{{ $en ? 'Individual' : 'Individual' }}</h3>
                    </div>
                    <p class="mt-2 text-sm font-semibold text-kawung-forest">{{ $en ? 'Private practice, no class' : 'Latihan pribadi tanpa kelas' }}</p>
                    <p class="mt-3 text-base text-kawung-muted leading-relaxed">{{ $en ? 'For practising on your own or preparing for an exam.' : 'Untuk belajar sendiri atau bersiap menghadapi ujian.' }}</p>
                    <ul class="mt-5 space-y-2 text-base text-kawung-forest flex-1">
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'No class code needed' : 'Tidak perlu kode kelas' }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'Never shown on a teacher dashboard' : 'Tidak pernah muncul di dasbor guru' }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ $en ? 'Same guidance and mastery score' : 'Bimbingan dan skor penguasaan yang sama' }}</span>
                            </li>
                    </ul>
                    <button
                        type="button"
                        wire:click="openAuth('register', 'individual')"
                        class="mt-6 w-full px-4 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-base font-semibold transition-colors cursor-pointer inline-flex items-center justify-center min-h-12"
                    >
                        {{ $en ? 'Sign up individually' : 'Daftar individual' }}
                    </button>
                </article>
            </div>
        </section>

        {{-- SECTION 3: ARSITEKTUR PEDAGOGIS --}}
        <section id="cara-kerja" tabindex="-1" class="bg-white border-t border-[#E6EEEC] py-16 sm:py-20" aria-labelledby="how-heading">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="max-w-2xl space-y-3">
                    <h2 id="how-heading" class="text-3xl sm:text-4xl font-bold text-kawung-forest tracking-tight text-balance">
                        {{ $en ? 'AI explains, exact rules decide' : 'AI menjelaskan, aturan pasti yang menilai' }}
                    </h2>
                    <p class="text-base sm:text-lg text-kawung-muted leading-relaxed max-w-[60ch]">
                        {{ $en
                            ? 'Four ways Clarvo makes sure you master a concept instead of copying a solution.'
                            : 'Empat cara Clarvo memastikan kamu menguasai konsep, bukan menyalin solusi.' }}
                    </p>
                </div>

                <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-x-12">
                    <div class="flex gap-4 py-6 border-t border-[#E1EBE8]">
                        <span class="w-11 h-11 shrink-0 rounded-xl bg-[#EAF2EF] text-kawung-forest flex items-center justify-center">
                            <x-icon name="route" :size="22" />
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-kawung-forest">{{ $en ? 'Backward prerequisite trace' : 'Lacak prasyarat mundur' }}</h3>
                            <p class="mt-1 text-base text-kawung-muted leading-relaxed">{{ $en ? 'Detects when a struggle comes from an earlier concept, such as signed-integer rules.' : 'Mendeteksi bila kesulitanmu berasal dari konsep dasar sebelumnya, misalnya aturan tanda bilangan bulat.' }}</p>
                        </div>
                    </div>
                    <div class="flex gap-4 py-6 border-t border-[#E1EBE8]">
                        <span class="w-11 h-11 shrink-0 rounded-xl bg-[#EAF2EF] text-kawung-forest flex items-center justify-center">
                            <x-icon name="ladder" :size="22" />
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-kawung-forest">{{ $en ? 'Three-step hint ladder' : 'Tangga tiga petunjuk' }}</h3>
                            <p class="mt-1 text-base text-kawung-muted leading-relaxed">{{ $en ? 'Gives hints one step at a time that prompt your thinking, without ever revealing the answer key.' : 'Memberi petunjuk bertahap yang memancing cara berpikir tanpa pernah membocorkan kunci jawaban.' }}</p>
                        </div>
                    </div>
                    <div class="flex gap-4 py-6 border-t border-[#E1EBE8]">
                        <span class="w-11 h-11 shrink-0 rounded-xl bg-[#EAF2EF] text-kawung-forest flex items-center justify-center">
                            <x-icon name="verify" :size="22" />
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-kawung-forest">{{ $en ? 'SymPy symbolic checking' : 'Pemeriksaan simbolik SymPy' }}</h3>
                            <p class="mt-1 text-base text-kawung-muted leading-relaxed">{{ $en ? 'Checks algebraic equivalence and the requested factor form exactly, not by an AI guess.' : 'Memeriksa kesetaraan aljabar dan bentuk faktor yang diminta secara pasti, bukan tebakan AI.' }}</p>
                        </div>
                    </div>
                    <div class="flex gap-4 py-6 border-t border-[#E1EBE8]">
                        <span class="w-11 h-11 shrink-0 rounded-xl bg-[#EAF2EF] text-kawung-forest flex items-center justify-center">
                            <x-icon name="lock" :size="22" />
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-kawung-forest">{{ $en ? 'Unaided target score 0.85' : 'Target skor mandiri 0,85' }}</h3>
                            <p class="mt-1 text-base text-kawung-muted leading-relaxed">{{ $en ? 'Opens the next step only after you answer a problem with new numbers without help.' : 'Membuka langkah berikutnya hanya setelah kamu menjawab soal dengan angka baru tanpa bantuan.' }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Tanya jawab: hanya pertanyaan nyata dari guru dan pelajar, dengan jawaban yang bisa dicek di kode. --}}
        <section id="tanya-jawab" tabindex="-1" class="py-16 sm:py-20 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8" aria-labelledby="faq-heading">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
                <div class="lg:col-span-4 space-y-3">
                    <h2 id="faq-heading" class="text-3xl sm:text-4xl font-bold text-kawung-forest tracking-tight text-balance">
                        {{ $en ? 'What teachers and learners ask first' : 'Yang paling sering ditanyakan' }}
                    </h2>
                    <p class="text-base text-kawung-muted leading-relaxed">
                        {{ $en
                            ? 'Short answers about answers, grading, privacy and offline use.'
                            : 'Jawaban singkat tentang kunci jawaban, penilaian, privasi, dan pemakaian tanpa internet.' }}
                    </p>
                </div>

                <div class="lg:col-span-8 space-y-3">
                    @foreach ([
                        [
                            'q_id' => 'Apakah Clarvo memberi jawaban akhir?',
                            'q_en' => 'Does Clarvo give the final answer?',
                            'a_id' => 'Tidak. Tutor memberi petunjuk bertahap dan ulasan singkat, lalu soal baru dengan angka berbeda. Kunci jawaban tidak pernah dikirim ke AI dan tidak ditampilkan kepadamu.',
                            'a_en' => 'No. The tutor gives step-by-step hints and a short review, then a new problem with different numbers. The answer key is never sent to the AI and never shown to you.',
                        ],
                        [
                            'q_id' => 'Siapa yang memeriksa jawabanku?',
                            'q_en' => 'Who checks my answer?',
                            'a_id' => 'SymPy, pustaka matematika simbolik, memeriksa apakah jawabanmu setara dan sudah dalam bentuk yang diminta. AI (Gemini, opsional) hanya menyusun ulang kalimat umpan balik, dan saringan isSafe() menolak kalimat yang menambahkan angka atau bentuk jawaban yang tidak ada di pesan Clarvo.',
                            'a_en' => 'SymPy, a symbolic maths library, checks whether your answer is equivalent and in the requested form. The AI (Gemini, optional) only rewords the feedback, and the isSafe() filter rejects any reply that adds numbers or answer forms Clarvo did not write.',
                        ],
                        [
                            'q_id' => 'Kapan langkah berikutnya terbuka?',
                            'q_en' => 'When does the next step open?',
                            'a_id' => 'Saat nilai penguasaan mencapai target 0,85. Hanya jawaban mandiri tanpa petunjuk yang dihitung. Konsep yang dikuasai lebih dari sehari lalu diuji ulang dengan angka baru di sesi berikutnya.',
                            'a_en' => 'When your mastery score reaches 0.85. Only answers given without a hint count. A concept mastered more than a day ago is checked again with new numbers in your next session.',
                        ],
                        [
                            'q_id' => 'Apa yang dilihat guru?',
                            'q_en' => 'What does the teacher see?',
                            'a_id' => 'Kode pelajar, soal yang sedang dikerjakan, langkah saat ini, konsep terlemah, jumlah petunjuk, dan tanda perlu bantuan. Guru tidak melihat teks jawabanmu. Pelajar mode individual tidak pernah muncul di dasbor guru.',
                            'a_en' => 'The learner code, the current problem and step, the weakest concept, the number of hints, and a needs-help flag. Teachers do not see your answer text. Individual learners never appear on a teacher dashboard.',
                        ],
                        [
                            'q_id' => 'Apakah jawabanku disimpan?',
                            'q_en' => 'Is my answer stored?',
                            'a_id' => 'Teks jawaban tidak disimpan. Clarvo hanya mencatat hasil benar atau salah dan perubahan penguasaan. Percakapan dengan tutor hilang saat halaman ditutup. Pendaftaran individual menyimpan nama panggilan dan email.',
                            'a_en' => 'Your answer text is not stored. Clarvo only records whether it was right and how your mastery changed. The tutor conversation is gone when you close the page. Individual sign-up stores a nickname and an email.',
                        ],
                        [
                            'q_id' => 'Topik apa saja yang didukung?',
                            'q_en' => 'Which topics are supported?',
                            'a_id' => 'Persamaan kuadrat dalam enam langkah, serta persamaan linear, modulus, pembagian bersisa, dan rumus dasar seperti persen, Pythagoras, luas, akar, dan pangkat.',
                            'a_en' => 'Quadratic equations in six steps, plus linear equations, modulo, division with remainder, and basic formulas such as percentages, Pythagoras, area, square roots and powers.',
                        ],
                        [
                            'q_id' => 'Bisakah dipakai tanpa internet?',
                            'q_en' => 'Does it work without internet?',
                            'a_id' => 'Bisa, bila Clarvo dijalankan di satu laptop, misalnya di kelas. Pemeriksaan SymPy berjalan di laptop itu. Tanpa internet, hanya penyusunan ulang kalimat oleh Gemini yang tidak aktif, dan umpan balik tetap tampil.',
                            'a_en' => 'Yes, when Clarvo runs on one laptop, for example in a classroom. SymPy checking runs on that laptop. Without internet only the Gemini rewording is off, and feedback still appears.',
                        ],
                    ] as $faq)
                        <details class="faq-item group bg-white rounded-2xl border border-[#D9E4E0] open:border-[#0B352D]/30">
                            <summary class="flex items-center justify-between gap-4 px-5 py-4 min-h-11 cursor-pointer list-none text-sm sm:text-base font-bold text-kawung-forest">
                                <span>{{ $en ? $faq['q_en'] : $faq['q_id'] }}</span>
                                <svg class="faq-chevron w-5 h-5 shrink-0 text-kawung-muted group-open:text-kawung-forest" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6 9l6 6 6-6"/>
                                </svg>
                            </summary>
                            <p class="px-5 pb-5 text-base text-kawung-muted leading-relaxed max-w-prose">
                                {{ $en ? $faq['a_en'] : $faq['a_id'] }}
                            </p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    </main>

    {{-- FOOTER BATIK KAWUNG --}}
    <footer class="kawung-banner">
        <div class="kawung-pattern-wrap" aria-hidden="true">
            <div class="kawung-pattern-layer"></div>
            <div class="kawung-glow-layer"></div>
        </div>

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 relative z-10 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <x-logo-mark :size="32" class="text-white" />
                <span class="font-bold tracking-wider text-white text-sm">Clarvo</span>
                <span class="text-xs font-medium text-kawung-gold">
                    {{ $en ? 'Understand first, then move on.' : 'Paham dulu, baru lanjut.' }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-kawung-on-dark-muted">
                <button type="button" data-open-dialog="about-clarvo-dialog" class="inline-flex items-center min-h-11 hover:text-white font-medium cursor-pointer">
                    {{ $en ? 'About' : 'Tentang' }}
                </button>
                <button type="button" wire:click="openAuth('login', 'student')" class="inline-flex items-center min-h-11 hover:text-white font-medium cursor-pointer">
                    {{ $en ? 'Sign in' : 'Masuk' }}
                </button>
                <a href="https://github.com/ItzMojito/clarvo-project" class="inline-flex items-center min-h-11 hover:text-white font-medium underline underline-offset-2">
                    {{ $en ? 'Source code (AGPL-3.0)' : 'Kode sumber (AGPL-3.0)' }}
                </a>
                <span class="text-kawung-on-dark-muted">Clarvo &middot; 2026</span>
            </div>
        </div>
    </footer>


    {{-- MODAL LOGIN & SIGN UP 3 PERAN (NATIVE DIALOG) --}}
    <dialog
        id="tuntas-auth-dialog"
        wire:ignore.self
        data-auto-open="{{ $autoOpenAuth ? 'true' : 'false' }}"
        class="kawung-dialog"
        aria-labelledby="auth-dialog-title"
    >
        {{-- Modal Batik Header + Mode Toggle (Masuk / Daftar) --}}
        <div class="kawung-banner px-6 py-5">
            <div class="kawung-pattern-wrap" aria-hidden="true">
                <div class="kawung-pattern-layer"></div>
                <div class="kawung-glow-layer"></div>
            </div>

            <div class="relative z-10 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <x-logo-mark :size="36" class="text-white" />
                    <div>
                        <h2 id="auth-dialog-title" class="text-base font-bold text-white">
                            @if ($en)
                                {{ $authMode === 'register' ? 'Create Clarvo account' : 'Sign in to Clarvo' }}
                            @else
                                {{ $authMode === 'register' ? 'Buat akun Clarvo' : 'Masuk ke akun Clarvo' }}
                            @endif
                        </h2>
                        <p class="text-xs font-medium text-kawung-gold">
                            {{ $en ? 'Choose your learning role below' : 'Pilih peran belajarmu di bawah' }}
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    data-close-dialog
                    aria-label="{{ $en ? 'Close account form' : 'Tutup form akun' }}"
                    class="w-11 h-11 rounded-xl bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition cursor-pointer"
                >
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                        <path d="M18 6L6 18M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            {{-- Mode Toggle: Daftar vs Masuk --}}
            <div
                class="auth-mode-switch relative z-10 mt-4 inline-flex rounded-xl bg-white/10 p-1 border border-white/15"
                role="group"
                aria-label="{{ $en ? 'Account action' : 'Jenis tindakan akun' }}"
                data-auth-mode-switch
                data-active-mode="{{ $authMode }}"
            >
                <button
                    type="button"
                    wire:click="setAuthMode('register')"
                    data-auth-mode-btn="register"
                    aria-pressed="{{ $authMode === 'register' ? 'true' : 'false' }}"
                    class="auth-mode-btn px-4 min-h-11 rounded-lg text-sm font-semibold cursor-pointer {{ $authMode === 'register' ? 'is-active' : '' }}"
                >
                    {{ $en ? 'Create new account' : 'Daftar akun baru' }}
                </button>
                <button
                    type="button"
                    wire:click="setAuthMode('login')"
                    data-auth-mode-btn="login"
                    aria-pressed="{{ $authMode === 'login' ? 'true' : 'false' }}"
                    class="auth-mode-btn px-4 min-h-11 rounded-lg text-sm font-semibold cursor-pointer {{ $authMode === 'login' ? 'is-active' : '' }}"
                >
                    {{ $en ? 'Sign in' : 'Masuk ke akun' }}
                </button>
            </div>
        </div>

        {{-- 3 Accessible Role Tabs --}}
        <div
            role="tablist"
            aria-label="{{ $en ? 'Choose account role' : 'Pilih peran akun' }}"
            data-auth-role-tablist
            data-active-role="{{ $authRole }}"
            class="kawung-tablist grid grid-cols-3 border-b border-[#DCE5E2] bg-[#F7FAF9]"
        >
            <button
                type="button"
                id="role-tab-student"
                role="tab"
                wire:click="setAuthRole('student')"
                data-auth-role-tab="student"
                aria-selected="{{ $authRole === 'student' ? 'true' : 'false' }}"
                class="kawung-tab min-h-12 px-2 text-sm font-semibold cursor-pointer flex items-center justify-center gap-2 {{ $authRole === 'student' ? 'text-kawung-forest bg-white' : 'text-kawung-muted hover:text-kawung-forest' }}"
            >
                <x-icon name="book" :size="16" />
                <span>{{ $en ? 'Student' : 'Siswa' }}</span>
            </button>

            <button
                type="button"
                id="role-tab-teacher"
                role="tab"
                wire:click="setAuthRole('teacher')"
                data-auth-role-tab="teacher"
                aria-selected="{{ $authRole === 'teacher' ? 'true' : 'false' }}"
                class="kawung-tab min-h-12 px-2 text-sm font-semibold cursor-pointer flex items-center justify-center gap-2 {{ $authRole === 'teacher' ? 'text-kawung-forest bg-white' : 'text-kawung-muted hover:text-kawung-forest' }}"
            >
                <x-icon name="graduation" :size="16" />
                <span>{{ $en ? 'Teacher' : 'Guru' }}</span>
            </button>

            <button
                type="button"
                id="role-tab-individual"
                role="tab"
                wire:click="setAuthRole('individual')"
                data-auth-role-tab="individual"
                aria-selected="{{ $authRole === 'individual' ? 'true' : 'false' }}"
                class="kawung-tab min-h-12 px-2 text-sm font-semibold cursor-pointer flex items-center justify-center gap-2 {{ $authRole === 'individual' ? 'text-kawung-forest bg-white' : 'text-kawung-muted hover:text-kawung-forest' }}"
            >
                <x-icon name="user" :size="16" />
                <span>Individual</span>
            </button>
        </div>

        {{-- Role Forms Container --}}
        <div class="p-6 max-h-[65dvh] overflow-y-auto">
            <div class="auth-inputs-stage space-y-4" data-auth-inputs data-auth-state="{{ $authMode }}-{{ $authRole }}">
            @if ($authError)
                <div role="alert" class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-800 flex items-start gap-2">
                    <x-icon name="warning" :size="16" class="mt-1" />
                    <span>{{ $authError }}</span>
                </div>
            @endif

            {{-- PANEL 1: SISWA (Kode Kelas + Kode Anonim) --}}
            <div role="tabpanel" class="auth-tabpanel" aria-labelledby="role-tab-student" @if($authRole !== 'student') hidden @endif>
                <form wire:submit="submitStudentAuth" class="space-y-4">
                    <div class="rounded-xl bg-[#EAF2EF] border border-[#CFE0DA] px-4 py-2 text-xs text-kawung-forest flex items-center justify-between gap-2">
                        <span>
                            @if ($en)
                                <strong>Anonymous privacy:</strong> No real name or email needed.
                            @else
                                <strong>Privasi anonim:</strong> Tanpa nama asli maupun email.
                            @endif
                        </span>
                        @if ($authMode === 'login' && !app()->isProduction())
                            <button type="button" wire:click="fillDemoStudent" class="underline font-bold shrink-0 cursor-pointer">
                                {{ $en ? 'Fill demo S02' : 'Isi demo S02' }}
                            </button>
                        @endif
                    </div>

                    <div>
                        <label for="auth-student-class" class="block text-sm font-semibold text-kawung-forest mb-2">
                            @if ($authMode === 'register')
                                {{ $en ? 'Class join code' : 'Kode gabung kelas' }}
                            @else
                                {{ $en ? 'Class join code or class name' : 'Kode gabung atau nama kelas' }}
                            @endif
                        </label>
                        <input
                            id="auth-student-class"
                            type="text"
                            wire:model="studentClass"
                            autocorrect="off"
                            spellcheck="false"
                            required
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base font-semibold text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            autocapitalize="characters"
                            placeholder="{{ $authMode === 'register' ? ($en ? '6 characters from your teacher' : '6 karakter dari gurumu') : ($en ? 'e.g. K7Q29F or Class 10A' : 'misal: K7Q29F atau Class 10A') }}"
                        >
                    </div>

                    <div>
                        <label for="auth-student-code" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ $en ? 'Anonymous student code' : 'Kode pelajar anonim' }}
                        </label>
                        <input
                            id="auth-student-code"
                            type="text"
                            wire:model="studentCode"
                            autocorrect="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            required
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base font-bold text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            placeholder="{{ $en ? 'e.g. S06' : 'misal: S06' }}"
                        >
                    </div>

                    <div>
                        <label for="auth-student-pin" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ $authMode === 'register' ? ($en ? 'PIN (4 to 6 digits)' : 'PIN (4 sampai 6 angka)') : 'PIN' }}
                        </label>
                        <input
                            id="auth-student-pin"
                            type="password"
                            {{-- PIN lama boleh lebih panjang dan berisi huruf, jadi batas 6 angka hanya dipasang saat mendaftar --}}
                            @if ($authMode === 'register') inputmode="numeric" maxlength="6" @endif
                            wire:model="studentPin"
                            autocomplete="{{ $authMode === 'register' ? 'new-password' : 'current-password' }}"
                            @if ($authMode === 'register') required @endif
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            placeholder="{{ $authMode === 'register' ? ($en ? 'You will need it every time you sign in' : 'Dipakai setiap kali masuk') : ($en ? 'Leave empty if you never set one' : 'Kosongkan kalau belum pernah membuat PIN') }}"
                        >
                    </div>

                    <button
                        type="submit"
                        class="w-full py-3 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-sm font-bold transition cursor-pointer min-h-[46px]"
                    >
                        <span wire:loading.remove wire:target="submitStudentAuth">
                            @if ($en)
                                {{ $authMode === 'register' ? 'Sign up & open workspace' : 'Sign in as student' }}
                            @else
                                {{ $authMode === 'register' ? 'Daftar dan masuk ruang belajar' : 'Masuk sebagai siswa' }}
                            @endif
                        </span>
                        <span wire:loading wire:target="submitStudentAuth">{{ $en ? 'Processing...' : 'Memproses...' }}</span>
                    </button>
                </form>
            </div>

            {{-- PANEL 2: GURU (Dasbor Diagnostik + Simulasi Ruang Belajar) --}}
            <div role="tabpanel" class="auth-tabpanel" aria-labelledby="role-tab-teacher" @if($authRole !== 'teacher') hidden @endif>
                <form wire:submit="submitTeacherAuth" class="space-y-4">
                    <div class="rounded-xl bg-[#EAF2EF] border border-[#CFE0DA] px-4 py-2 text-xs text-kawung-forest flex items-center justify-between gap-2">
                        <span>
                            @if ($en)
                                Full access to <strong>Teacher Dashboard</strong> &amp; Workspace simulation.
                            @else
                                Akses penuh <strong>Dasbor Guru</strong> &amp; simulasi Ruang Belajar.
                            @endif
                        </span>
                        @if ($authMode === 'login' && !app()->isProduction())
                            <button type="button" wire:click="fillDemoTeacher" class="underline font-bold shrink-0 cursor-pointer">
                                {{ $en ? 'Fill Teacher demo' : 'Isi demo Guru' }}
                            </button>
                        @endif
                    </div>

                    @if ($authMode === 'register')
                        <div class="auth-field-flow" wire:key="teacher-name-field">
                            <label for="auth-teacher-name" class="block text-sm font-semibold text-kawung-forest mb-2">
                                {{ $en ? 'Teacher name' : 'Nama guru' }}
                            </label>
                            <input
                                id="auth-teacher-name"
                                type="text"
                                wire:model="teacherName"
                                autocomplete="name"
                                required
                                class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                                placeholder="{{ $en ? 'e.g. Ms. Sari' : 'misal: Ibu Sari' }}"
                            >
                        </div>
                    @endif

                    <div>
                        <label for="auth-teacher-email" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ $en ? 'Teacher email' : 'Email guru' }}
                        </label>
                        <input
                            id="auth-teacher-email"
                            type="email"
                            wire:model="teacherEmail"
                            autocomplete="email"
                            autocorrect="off"
                            spellcheck="false"
                            required
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            placeholder="guru@tuntas.local"
                        >
                    </div>

                    @if ($authMode === 'register')
                        <div class="auth-field-flow" wire:key="teacher-class-field">
                            <label for="auth-teacher-class" class="block text-sm font-semibold text-kawung-forest mb-2">
                                {{ $en ? 'Assigned class code' : 'Kode kelas binaan' }}
                            </label>
                            <input
                                id="auth-teacher-class"
                                type="text"
                                wire:model="teacherClass"
                                autocorrect="off"
                                spellcheck="false"
                                required
                                class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base font-semibold text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                                placeholder="{{ $en ? 'e.g. Class 10A' : 'misal: Class 10A' }}"
                            >
                        </div>
                    @endif

                    <div>
                        <label for="auth-teacher-password" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ $en ? 'Password' : 'Kata sandi' }}
                        </label>
                        <input
                            id="auth-teacher-password"
                            type="password"
                            wire:model="teacherPassword"
                            autocomplete="{{ $authMode === 'register' ? 'new-password' : 'current-password' }}"
                            minlength="6"
                            required
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            placeholder="{{ $en ? 'Minimum 6 characters' : 'Minimal 6 karakter' }}"
                        >
                    </div>

                    <button
                        type="submit"
                        class="w-full py-3 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-sm font-bold transition cursor-pointer min-h-[46px]"
                    >
                        <span wire:loading.remove wire:target="submitTeacherAuth">
                            @if ($en)
                                {{ $authMode === 'register' ? 'Sign up & open Teacher Dashboard' : 'Sign in to Teacher Dashboard' }}
                            @else
                                {{ $authMode === 'register' ? 'Daftar dan buka Dasbor Guru' : 'Masuk ke Dasbor Guru' }}
                            @endif
                        </span>
                        <span wire:loading wire:target="submitTeacherAuth">{{ $en ? 'Processing...' : 'Memproses...' }}</span>
                    </button>
                </form>
            </div>

            {{-- PANEL 3: INDIVIDUAL (Tanpa Kode Siswa & Tanpa Kode Kelas) --}}
            <div role="tabpanel" class="auth-tabpanel" aria-labelledby="role-tab-individual" @if($authRole !== 'individual') hidden @endif>
                <form wire:submit="submitIndividualAuth" class="space-y-4">
                    <div class="rounded-xl bg-kawung-sage border border-[#DCE6E2] px-4 py-2 text-xs text-kawung-forest flex items-center justify-between gap-2">
                        <span>
                            @if ($en)
                                <strong>Private:</strong> No student code &amp; no class code needed.
                            @else
                                <strong>Pribadi:</strong> Tanpa kode siswa &amp; tanpa kode kelas.
                            @endif
                        </span>
                        @if ($authMode === 'login' && !app()->isProduction())
                            <button type="button" wire:click="fillDemoIndividual" class="underline font-bold shrink-0 cursor-pointer">
                                {{ $en ? 'Fill demo Raka' : 'Isi demo Raka' }}
                            </button>
                        @endif
                    </div>

                    @if ($authMode === 'register')
                        <div class="auth-field-flow" wire:key="ind-name-field">
                            <label for="auth-ind-name" class="block text-sm font-semibold text-kawung-forest mb-2">
                                {{ $en ? 'Display name' : 'Nama panggilan' }}
                            </label>
                            <input
                                id="auth-ind-name"
                                type="text"
                                wire:model="indName"
                                autocomplete="given-name"
                                required
                                class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                                placeholder="{{ $en ? 'e.g. Raka' : 'misal: Raka' }}"
                            >
                        </div>
                    @endif

                    <div>
                        <label for="auth-ind-email" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ $en ? 'Personal email' : 'Email pribadi' }}
                        </label>
                        <input
                            id="auth-ind-email"
                            type="email"
                            wire:model="indEmail"
                            autocomplete="email"
                            autocorrect="off"
                            spellcheck="false"
                            required
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            placeholder="name@email.com"
                        >
                    </div>

                    <div>
                        <label for="auth-ind-password" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ $en ? 'Password' : 'Kata sandi' }}
                        </label>
                        <input
                            id="auth-ind-password"
                            type="password"
                            wire:model="indPassword"
                            autocomplete="{{ $authMode === 'register' ? 'new-password' : 'current-password' }}"
                            minlength="6"
                            required
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            placeholder="{{ $en ? 'Minimum 6 characters' : 'Minimal 6 karakter' }}"
                        >
                    </div>

                    @if ($authMode === 'register')
                        <div class="auth-field-flow space-y-2" wire:key="ind-consent-field">
                            <label for="auth-ind-consent" class="flex items-start gap-2 text-sm text-kawung-forest cursor-pointer">
                                <input
                                    id="auth-ind-consent"
                                    type="checkbox"
                                    wire:model="indConsent"
                                    required
                                    class="mt-1 size-5 shrink-0 accent-[#0B352D] cursor-pointer"
                                >
                                <span>
                                    {{ $en
                                        ? 'I am 18 years or older, or my parent/guardian has approved this registration.'
                                        : 'Saya berusia 18 tahun ke atas, atau orang tua/wali saya sudah menyetujui pendaftaran ini.' }}
                                </span>
                            </label>
                            <p class="text-xs text-kawung-muted ps-8">
                                {{ $en
                                    ? 'Clarvo saves only your display name, email, and practice results. Your written answers are never stored.'
                                    : 'Clarvo menyimpan nama panggilan, email, dan hasil latihan. Teks jawabanmu tidak disimpan.' }}
                            </p>
                        </div>
                    @endif

                    <button
                        type="submit"
                        class="w-full py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm font-bold transition cursor-pointer min-h-[46px]"
                    >
                        <span wire:loading.remove wire:target="submitIndividualAuth">
                            @if ($en)
                                {{ $authMode === 'register' ? 'Start private practice' : 'Sign in to private practice' }}
                            @else
                                {{ $authMode === 'register' ? 'Mulai latihan pribadi' : 'Masuk ke latihan pribadi' }}
                            @endif
                        </span>
                        <span wire:loading wire:target="submitIndividualAuth">{{ $en ? 'Processing...' : 'Memproses...' }}</span>
                    </button>

                    <div class="text-center pt-1">
                        <button
                            type="button"
                            wire:click="startQuickIndividual"
                            class="text-sm font-semibold text-kawung-forest hover:text-kawung-forest underline underline-offset-4 cursor-pointer inline-flex items-center min-h-11"
                        >
                            {{ $en ? 'Or practice without signing up (guest mode)' : 'Atau latihan tanpa daftar (mode tamu)' }}
                        </button>
                    </div>
                </form>
            </div>
            </div>
        </div>
    </dialog>
</div>
