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
        app()->setLocale($this->lang);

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
        $this->lang = TuntasAuthService::rememberLocale($lang);
        $this->dispatch(
            'clarvo-locale',
            lang: $this->lang,
            title: __('Clarvo · Paham dulu, baru lanjut.')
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
            $this->authError = __('Centang pernyataan usia atau persetujuan orang tua/wali untuk mendaftar.');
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
        $authService->enterGuestIndividual(__('Tamu'));
        return $this->redirectRoute('tuntas.workspace');
    }
};
?>

@php
    $photosOn = app(\App\Services\Tuntas\GeminiSocraticService::class)->canReadPhotos();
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
                        {{ __('Paham dulu, baru lanjut.') }}
                    </span>
                </a>

                <nav aria-label="{{ __('Utama') }}" class="flex items-center gap-2 sm:gap-3">
                    <div class="hidden md:flex items-center gap-6 mr-2 text-sm font-medium text-kawung-on-dark-muted">
                        <a href="#opsi-akun" class="hover:text-white transition py-2">
                            {{ __('Pilihan akun') }}
                        </a>
                        <a href="#cara-kerja" class="hover:text-white transition py-2">
                            {{ __('Cara kerja') }}
                        </a>
                        <a href="#tanya-jawab" class="hover:text-white transition py-2">
                            {{ __('Tanya jawab') }}
                        </a>
                    </div>

                    <x-language-menu :lang="$lang" class="hidden sm:inline-flex" />

                    <button
                        type="button"
                        wire:click="openAuth('login', 'student')"
                        class="clarvo-glass-btn hidden sm:inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold text-white min-h-11 cursor-pointer"
                    >
                        <span>{{ __('Masuk') }}</span>
                    </button>

                    <button
                        type="button"
                        wire:click="openAuth('register', 'student')"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white/10 border border-white/25 hover:bg-white/20 text-white text-xs font-bold whitespace-nowrap transition min-h-11 cursor-pointer"
                    >
                        <span>{{ __('Daftar') }}</span>
                    </button>

                    {{-- Mobile Hamburger Popover --}}
                    <button
                        type="button"
                        popovertarget="landing-mobile-menu"
                        popovertargetaction="toggle"
                        aria-controls="landing-mobile-menu"
                        aria-label="{{ __('Buka menu navigasi') }}"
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
                                {{ __('Pilihan akun') }}
                            </a>
                        </li>
                        <li>
                            <a href="#cara-kerja" onclick="this.closest('[popover]')?.hidePopover?.()" class="block px-4 py-3 rounded-xl text-white hover:bg-white/10 font-medium">
                                {{ __('Cara kerja') }}
                            </a>
                        </li>
                        <li>
                            <a href="#tanya-jawab" onclick="this.closest('[popover]')?.hidePopover?.()" class="block px-4 py-3 rounded-xl text-white hover:bg-white/10 font-medium">
                                {{ __('Tanya jawab') }}
                            </a>
                        </li>
                        <li class="px-4 py-2 flex items-center justify-between text-xs text-kawung-on-dark-muted border-t border-white/10">
                            <span>{{ __('Bahasa') }}</span>
                            <x-language-menu :lang="$lang" />
                        </li>
                        <li>
                            <button type="button" wire:click="startQuickIndividual" class="w-full text-left px-4 py-3 rounded-xl text-kawung-gold-hover hover:bg-white/10 font-semibold cursor-pointer">
                                {{ __('Coba dulu (3 soal)') }}
                            </button>
                        </li>
                        <li>
                            <button type="button" wire:click="openAuth('login', 'student')" class="w-full text-left px-4 py-3 rounded-xl text-white hover:bg-white/10 font-semibold cursor-pointer">
                                {{ __('Masuk ke akun') }}
                            </button>
                        </li>
                        <li>
                            <button type="button" wire:click="openAuth('register', 'student')" class="w-full text-left px-4 py-3 rounded-xl bg-[#EBB134] text-kawung-forest font-bold cursor-pointer">
                                {{ __('Daftar sekarang (menu)') }}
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
                        {{ __('Bukan sekadar jawaban instan.') }}
                        <span class="text-kawung-gold">{{ __('Paham dulu, baru lanjut.') }}</span>
                    </h1>

                    <p class="text-base sm:text-lg text-kawung-on-dark-muted max-w-[58ch] leading-relaxed">
                        {{ __('Clarvo membimbingmu memecahkan soal langkah demi langkah, melacak konsep prasyarat yang terlewat, memeriksa matematika secara simbolik dengan SymPy, dan mengunci langkah berikutnya hingga kamu benar-benar mandiri.') }}
                    </p>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <button
                            type="button"
                            wire:click="openAuth('register', 'student')"
                            class="px-5 sm:px-6 py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm sm:text-base font-semibold transition-colors cursor-pointer inline-flex items-center gap-2 min-h-12"
                        >
                            <span>{{ __('Daftar sekarang') }}</span>
                            <x-icon name="chevron" :size="18" />
                        </button>

                        <button
                            type="button"
                            wire:click="openAuth('login', 'student')"
                            class="clarvo-glass-btn px-5 sm:px-6 py-3 rounded-xl text-white text-sm sm:text-base font-semibold cursor-pointer inline-flex items-center min-h-12"
                        >
                            <span>{{ __('Masuk ke akun') }}</span>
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
                                {{ __('Coba') }}
                            </span>
                            <span wire:loading wire:target="startQuickIndividual">
                                {{ __('Membuka...') }}
                            </span>
                        </button>
                    </div>

                    <p class="text-xs text-kawung-on-dark-muted pt-1">
                        {{ __('Mau coba dulu tanpa daftar? Bisa dipakai untuk 3 soal pertama.') }}
                    </p>
                </div>

                {{-- Right Workspace Simulation Preview Card --}}
                <div class="lg:col-span-5 animate-flow-in animate-flow-delay-1">
                    <div class="bg-white rounded-2xl shadow-2xl overflow-hidden border border-white/20">

                        <div class="p-5 sm:p-6 space-y-5 text-kawung-forest">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-bold text-kawung-muted">
                                        {{ __('Simulasi ruang belajar') }}
                                    </p>
                                    <p class="math-expr text-xl sm:text-2xl font-bold text-kawung-forest mt-1">
                                        <var class="math-var">x</var><sup>2</sup> &minus; 5<var class="math-var">x</var> + 6 = 0
                                    </p>
                                </div>
                                <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#EAF2EF] text-kawung-forest text-xs font-bold shrink-0">
                                    {{ __('Target skor ≥ 0,85') }}
                                </span>
                            </div>

                            <div class="rounded-xl bg-[#F2F6F4] border border-[#DCE5E2] p-4 text-xs text-kawung-forest leading-relaxed math-expr">
                                {!! __('Sebelum memfaktorkan :equation, cari dua bilangan bulat dengan hasil kali +6 dan hasil jumlah &minus;5.', ['equation' => '<var class="math-var">x</var><sup>2</sup> &minus; 5<var class="math-var">x</var> + 6 = 0']) !!}
                            </div>

                            <div class="space-y-2">
                                <div class="flex items-baseline justify-between text-xs font-bold">
                                    <span class="text-kawung-muted">{{ __('Aturan bilangan bulat bertanda') }}</span>
                                    <span class="text-kawung-forest tabular-nums">{{ __('0,89 (tuntas)') }}</span>
                                </div>
                                <div class="relative h-2.5 w-full bg-[#DCE4E1] rounded-full overflow-visible">
                                    <div class="h-full rounded-full bg-[#0B352D] relative overflow-hidden" style="width: 89%"></div>
                                    <div class="absolute -top-1 -bottom-1 w-[3px] bg-[#D49B27] rounded-full" style="left: 85%" aria-hidden="true"></div>
                                </div>
                            </div>

                            <div class="pt-3 border-t border-[#E6EEEC] flex items-center justify-between text-xs font-medium text-kawung-muted">
                                <span class="inline-flex items-center gap-2">
                                    <x-icon name="shield" :size="14" />
                                    <span>{{ __('Kunci jawaban ditahan di dalam kode') }}</span>
                                </span>
                                <span class="font-bold text-kawung-forest">{{ __('SymPy · Nilai penguasaan') }}</span>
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
                aria-label="{{ __('Gulir ke pilihan akun') }}"
                class="clarvo-glass-btn inline-flex items-center gap-2 px-4 py-2 rounded-full text-xs font-medium text-kawung-on-dark-muted hover:text-white min-h-10"
            >
                <span>{{ __('Lihat selengkapnya') }}</span>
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
                    {{ __('Pilih cara kamu memakai Clarvo') }}
                </h2>
                <p class="text-base sm:text-lg text-kawung-muted leading-relaxed max-w-[60ch]">
                    {{ __('Berlatih bersama kelas, memantau kelas sebagai guru, atau belajar sendiri.') }}
                </p>
            </div>

            <div class="mt-10 grid grid-cols-1 md:grid-cols-3 gap-5 items-stretch">
                <article class="bg-white rounded-2xl border border-[#D9E4E0] p-6 flex flex-col">
                    <div class="flex items-center gap-2 text-kawung-forest">
                        <x-icon name="book" :size="22" />
                        <h3 class="text-xl font-bold">{{ __('Siswa') }}</h3>
                    </div>
                    <p class="mt-2 text-sm font-semibold text-kawung-forest">{{ __('Kode kelas, tanpa nama asli') }}</p>
                    <p class="mt-3 text-base text-kawung-muted leading-relaxed">{{ __('Untuk pelajar SMP, SMA, dan mahasiswa yang berlatih bersama kelas.') }}</p>
                    <ul class="mt-5 space-y-2 text-base text-kawung-forest flex-1">
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Kode pelajar anonim, misalnya S06') }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Teks jawabanmu tidak pernah disimpan') }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Guru diberi tanda setelah tiga kali salah di uji mandiri') }}</span>
                            </li>
                    </ul>
                    <button
                        type="button"
                        wire:click="openAuth('register', 'student')"
                        class="mt-6 w-full px-4 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-base font-semibold transition-colors cursor-pointer inline-flex items-center justify-center min-h-12"
                    >
                        {{ __('Daftar sebagai siswa') }}
                    </button>
                </article>

                <article class="bg-white rounded-2xl border border-[#D9E4E0] p-6 flex flex-col">
                    <div class="flex items-center gap-2 text-kawung-forest">
                        <x-icon name="graduation" :size="22" />
                        <h3 class="text-xl font-bold">{{ __('Guru') }}</h3>
                    </div>
                    <p class="mt-2 text-sm font-semibold text-kawung-forest">{{ __('Satu dasbor untuk kelasmu') }}</p>
                    <p class="mt-3 text-base text-kawung-muted leading-relaxed">{{ __('Lihat langkah, konsep terlemah, dan pelajar yang butuh bantuan tanpa mengoreksi satu per satu.') }}</p>
                    <ul class="mt-5 space-y-2 text-base text-kawung-forest flex-1">
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Dasbor guru dan ruang belajar') }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Konsep terlemah dan jumlah petunjuk tiap pelajar') }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Tanda otomatis untuk pelajar yang butuh bimbingan') }}</span>
                            </li>
                    </ul>
                    <button
                        type="button"
                        wire:click="openAuth('register', 'teacher')"
                        class="mt-6 w-full px-4 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-base font-semibold transition-colors cursor-pointer inline-flex items-center justify-center min-h-12"
                    >
                        {{ __('Daftar sebagai guru') }}
                    </button>
                </article>

                <article class="bg-white rounded-2xl border-2 border-[#EBB134] p-6 flex flex-col">
                    <div class="flex items-center gap-2 text-kawung-forest">
                        <x-icon name="user" :size="22" />
                        <h3 class="text-xl font-bold">{{ __('Individual') }}</h3>
                    </div>
                    <p class="mt-2 text-sm font-semibold text-kawung-forest">{{ __('Latihan pribadi tanpa kelas') }}</p>
                    <p class="mt-3 text-base text-kawung-muted leading-relaxed">{{ __('Untuk belajar sendiri atau bersiap menghadapi ujian.') }}</p>
                    <ul class="mt-5 space-y-2 text-base text-kawung-forest flex-1">
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Tidak perlu kode kelas') }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Tidak pernah muncul di dasbor guru') }}</span>
                            </li>
                            <li class="flex items-start gap-2">
                                <x-icon name="check" :size="18" class="mt-1 text-kawung-forest" />
                                <span>{{ __('Bimbingan dan skor penguasaan yang sama') }}</span>
                            </li>
                    </ul>
                    <button
                        type="button"
                        wire:click="openAuth('register', 'individual')"
                        class="mt-6 w-full px-4 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-base font-semibold transition-colors cursor-pointer inline-flex items-center justify-center min-h-12"
                    >
                        {{ __('Daftar individual') }}
                    </button>
                </article>
            </div>
        </section>

        {{-- SECTION 3: ARSITEKTUR PEDAGOGIS --}}
        <section id="cara-kerja" tabindex="-1" class="bg-white border-t border-[#E6EEEC] py-16 sm:py-20" aria-labelledby="how-heading">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="max-w-2xl space-y-3">
                    <h2 id="how-heading" class="text-3xl sm:text-4xl font-bold text-kawung-forest tracking-tight text-balance">
                        {{ __('AI menjelaskan, aturan pasti yang menilai') }}
                    </h2>
                    <p class="text-base sm:text-lg text-kawung-muted leading-relaxed max-w-[60ch]">
                        {{ __('Empat cara Clarvo memastikan kamu menguasai konsep, bukan menyalin solusi.') }}
                    </p>
                </div>

                <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-x-12">
                    <div class="flex gap-4 py-6 border-t border-[#E1EBE8]">
                        <span class="w-11 h-11 shrink-0 rounded-xl bg-[#EAF2EF] text-kawung-forest flex items-center justify-center">
                            <x-icon name="route" :size="22" />
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-kawung-forest">{{ __('Lacak prasyarat mundur') }}</h3>
                            <p class="mt-1 text-base text-kawung-muted leading-relaxed">{{ __('Mendeteksi bila kesulitanmu berasal dari konsep dasar sebelumnya, misalnya aturan tanda bilangan bulat.') }}</p>
                        </div>
                    </div>
                    <div class="flex gap-4 py-6 border-t border-[#E1EBE8]">
                        <span class="w-11 h-11 shrink-0 rounded-xl bg-[#EAF2EF] text-kawung-forest flex items-center justify-center">
                            <x-icon name="ladder" :size="22" />
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-kawung-forest">{{ __('Tangga tiga petunjuk') }}</h3>
                            <p class="mt-1 text-base text-kawung-muted leading-relaxed">{{ __('Memberi petunjuk bertahap yang memancing cara berpikir tanpa pernah membocorkan kunci jawaban.') }}</p>
                        </div>
                    </div>
                    <div class="flex gap-4 py-6 border-t border-[#E1EBE8]">
                        <span class="w-11 h-11 shrink-0 rounded-xl bg-[#EAF2EF] text-kawung-forest flex items-center justify-center">
                            <x-icon name="verify" :size="22" />
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-kawung-forest">{{ __('Pemeriksaan simbolik SymPy') }}</h3>
                            <p class="mt-1 text-base text-kawung-muted leading-relaxed">{{ __('Memeriksa kesetaraan aljabar dan bentuk faktor yang diminta secara pasti, bukan tebakan AI.') }}</p>
                        </div>
                    </div>
                    <div class="flex gap-4 py-6 border-t border-[#E1EBE8]">
                        <span class="w-11 h-11 shrink-0 rounded-xl bg-[#EAF2EF] text-kawung-forest flex items-center justify-center">
                            <x-icon name="lock" :size="22" />
                        </span>
                        <div>
                            <h3 class="text-lg font-semibold text-kawung-forest">{{ __('Target skor mandiri 0,85') }}</h3>
                            <p class="mt-1 text-base text-kawung-muted leading-relaxed">{{ __('Membuka langkah berikutnya hanya setelah kamu menjawab soal dengan angka baru tanpa bantuan.') }}</p>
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
                        {{ __('Yang paling sering ditanyakan') }}
                    </h2>
                    <p class="text-base text-kawung-muted leading-relaxed">
                        {{ __('Jawaban singkat tentang kunci jawaban, penilaian, privasi, dan pemakaian tanpa internet.') }}
                    </p>
                </div>

                <div class="lg:col-span-8 space-y-3">
                    @foreach ([
                        [
                            'q' => __('Apakah Clarvo memberi jawaban akhir?'),
                            'a' => __('Tidak. Tutor memberi petunjuk bertahap dan ulasan singkat, lalu soal baru dengan angka berbeda. Kunci jawaban tidak pernah dikirim ke AI dan tidak ditampilkan kepadamu.'),
                        ],
                        [
                            'q' => __('Siapa yang memeriksa jawabanku?'),
                            'a' => __('SymPy, pustaka matematika simbolik, memeriksa apakah jawabanmu setara dan sudah dalam bentuk yang diminta. AI (Gemini, opsional) hanya menyusun ulang kalimat umpan balik, dan saringan isSafe() menolak kalimat yang menambahkan angka atau bentuk jawaban yang tidak ada di pesan Clarvo.')
                                .($photosOn ? ' '.__('Foto soal dikirim ke Google Gemini untuk dibaca, dan Clarvo tidak menyimpannya.') : ''),
                        ],
                        [
                            'q' => __('Kapan langkah berikutnya terbuka?'),
                            'a' => __('Saat nilai penguasaan mencapai target 0,85. Hanya jawaban mandiri tanpa petunjuk yang dihitung. Konsep yang dikuasai lebih dari sehari lalu diuji ulang dengan angka baru di sesi berikutnya.'),
                        ],
                        [
                            'q' => __('Apa yang dilihat guru?'),
                            'a' => __('Kode pelajar, soal yang sedang dikerjakan, langkah saat ini, konsep terlemah, jumlah petunjuk, dan tanda perlu bantuan. Guru tidak melihat teks jawabanmu. Pelajar mode individual tidak pernah muncul di dasbor guru.'),
                        ],
                        [
                            'q' => __('Apakah jawabanku disimpan?'),
                            'a' => __('Teks jawaban tidak disimpan. Clarvo hanya mencatat hasil benar atau salah dan perubahan penguasaan. Percakapan dengan tutor hilang saat halaman ditutup. Pendaftaran individual menyimpan nama panggilan dan email.'),
                        ],
                        [
                            'q' => __('Topik apa saja yang didukung?'),
                            'a' => __('Persamaan kuadrat dalam enam langkah, serta persamaan linear, modulus, pembagian bersisa, dan rumus dasar seperti persen, Pythagoras, luas, akar, dan pangkat.'),
                        ],
                        [
                            'q' => __('Bisakah dipakai tanpa internet?'),
                            'a' => __('Bisa, bila Clarvo dijalankan di satu laptop, misalnya di kelas. Pemeriksaan SymPy berjalan di laptop itu. Tanpa internet, hanya penyusunan ulang kalimat oleh Gemini yang tidak aktif, dan umpan balik tetap tampil.'),
                        ],
                    ] as $faq)
                        <details class="faq-item group bg-white rounded-2xl border border-[#D9E4E0] open:border-[#0B352D]/30">
                            <summary class="flex items-center justify-between gap-4 px-5 py-4 min-h-11 cursor-pointer list-none text-sm sm:text-base font-bold text-kawung-forest">
                                <span>{{ $faq['q'] }}</span>
                                <svg class="faq-chevron w-5 h-5 shrink-0 text-kawung-muted group-open:text-kawung-forest" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6 9l6 6 6-6"/>
                                </svg>
                            </summary>
                            <p class="px-5 pb-5 text-base text-kawung-muted leading-relaxed max-w-prose">
                                {{ $faq['a'] }}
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
                    {{ __('Paham dulu, baru lanjut.') }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-kawung-on-dark-muted">
                <button type="button" data-open-dialog="about-clarvo-dialog" class="inline-flex items-center min-h-11 hover:text-white font-medium cursor-pointer">
                    {{ __('Tentang') }}
                </button>
                <button type="button" wire:click="openAuth('login', 'student')" class="inline-flex items-center min-h-11 hover:text-white font-medium cursor-pointer">
                    {{ __('Masuk') }}
                </button>
                <a href="{{ route('tuntas.privacy') }}" class="inline-flex items-center min-h-11 hover:text-white font-medium">
                    {{ __('Privasi') }}
                </a>
                <a href="https://github.com/ItzMojito/clarvo-project" class="inline-flex items-center min-h-11 hover:text-white font-medium underline underline-offset-2">
                    {{ __('Kode sumber (AGPL-3.0)') }}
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
                            {{ $authMode === 'register' ? __('Buat akun Clarvo') : __('Masuk ke akun Clarvo') }}
                        </h2>
                        <p class="text-xs font-medium text-kawung-gold">
                            {{ __('Pilih peran belajarmu di bawah') }}
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    data-close-dialog
                    aria-label="{{ __('Tutup form akun') }}"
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
                aria-label="{{ __('Jenis tindakan akun') }}"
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
                    {{ __('Daftar akun baru') }}
                </button>
                <button
                    type="button"
                    wire:click="setAuthMode('login')"
                    data-auth-mode-btn="login"
                    aria-pressed="{{ $authMode === 'login' ? 'true' : 'false' }}"
                    class="auth-mode-btn px-4 min-h-11 rounded-lg text-sm font-semibold cursor-pointer {{ $authMode === 'login' ? 'is-active' : '' }}"
                >
                    {{ __('Masuk ke akun') }}
                </button>
            </div>
        </div>

        {{-- 3 Accessible Role Tabs --}}
        <div
            role="tablist"
            aria-label="{{ __('Pilih peran akun') }}"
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
                <span>{{ __('Siswa') }}</span>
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
                <span>{{ __('Guru') }}</span>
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
                            {!! __('<strong>Privasi anonim:</strong> Tanpa nama asli maupun email.') !!}
                        </span>
                        @if ($authMode === 'login' && !app()->isProduction())
                            <button type="button" wire:click="fillDemoStudent" class="underline font-bold shrink-0 cursor-pointer">
                                {{ __('Isi demo S02') }}
                            </button>
                        @endif
                    </div>

                    <div>
                        <label for="auth-student-class" class="block text-sm font-semibold text-kawung-forest mb-2">
                            @if ($authMode === 'register')
                                {{ __('Kode gabung kelas') }}
                            @else
                                {{ __('Kode gabung atau nama kelas') }}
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
                            placeholder="{{ $authMode === 'register' ? __('6 karakter dari gurumu') : __('misal: K7Q29F atau Class 10A') }}"
                        >
                    </div>

                    <div>
                        <label for="auth-student-code" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ __('Kode pelajar anonim') }}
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
                            placeholder="{{ __('misal: S06') }}"
                        >
                    </div>

                    <div>
                        <label for="auth-student-pin" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ $authMode === 'register' ? __('PIN (4 sampai 6 angka)') : 'PIN' }}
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
                            placeholder="{{ $authMode === 'register' ? __('Dipakai setiap kali masuk') : __('Kosongkan kalau belum pernah membuat PIN') }}"
                        >
                    </div>

                    <button
                        type="submit"
                        class="w-full py-3 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-sm font-bold transition cursor-pointer min-h-[46px]"
                    >
                        <span wire:loading.remove wire:target="submitStudentAuth">
                            {{ $authMode === 'register' ? __('Daftar dan masuk ruang belajar') : __('Masuk sebagai siswa') }}
                        </span>
                        <span wire:loading wire:target="submitStudentAuth">{{ __('Memproses...') }}</span>
                    </button>
                </form>
            </div>

            {{-- PANEL 2: GURU (Dasbor Diagnostik + Simulasi Ruang Belajar) --}}
            <div role="tabpanel" class="auth-tabpanel" aria-labelledby="role-tab-teacher" @if($authRole !== 'teacher') hidden @endif>
                <form wire:submit="submitTeacherAuth" class="space-y-4">
                    <div class="rounded-xl bg-[#EAF2EF] border border-[#CFE0DA] px-4 py-2 text-xs text-kawung-forest flex items-center justify-between gap-2">
                        <span>
                            {!! __('Akses penuh <strong>Dasbor Guru</strong> &amp; simulasi Ruang Belajar.') !!}
                        </span>
                        @if ($authMode === 'login' && !app()->isProduction())
                            <button type="button" wire:click="fillDemoTeacher" class="underline font-bold shrink-0 cursor-pointer">
                                {{ __('Isi demo Guru') }}
                            </button>
                        @endif
                    </div>

                    @if ($authMode === 'register')
                        <div class="auth-field-flow" wire:key="teacher-name-field">
                            <label for="auth-teacher-name" class="block text-sm font-semibold text-kawung-forest mb-2">
                                {{ __('Nama guru') }}
                            </label>
                            <input
                                id="auth-teacher-name"
                                type="text"
                                wire:model="teacherName"
                                autocomplete="name"
                                required
                                class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                                placeholder="{{ __('misal: Ibu Sari') }}"
                            >
                        </div>
                    @endif

                    <div>
                        <label for="auth-teacher-email" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ __('Email guru') }}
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
                                {{ __('Kode kelas binaan') }}
                            </label>
                            <input
                                id="auth-teacher-class"
                                type="text"
                                wire:model="teacherClass"
                                autocorrect="off"
                                spellcheck="false"
                                required
                                class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base font-semibold text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                                placeholder="{{ __('misal: Class 10A') }}"
                            >
                        </div>
                    @endif

                    <div>
                        <label for="auth-teacher-password" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ __('Kata sandi') }}
                        </label>
                        <input
                            id="auth-teacher-password"
                            type="password"
                            wire:model="teacherPassword"
                            autocomplete="{{ $authMode === 'register' ? 'new-password' : 'current-password' }}"
                            minlength="6"
                            required
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            placeholder="{{ __('Minimal 6 karakter') }}"
                        >
                    </div>

                    <button
                        type="submit"
                        class="w-full py-3 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-sm font-bold transition cursor-pointer min-h-[46px]"
                    >
                        <span wire:loading.remove wire:target="submitTeacherAuth">
                            {{ $authMode === 'register' ? __('Daftar dan buka Dasbor Guru') : __('Masuk ke Dasbor Guru') }}
                        </span>
                        <span wire:loading wire:target="submitTeacherAuth">{{ __('Memproses...') }}</span>
                    </button>
                </form>
            </div>

            {{-- PANEL 3: INDIVIDUAL (Tanpa Kode Siswa & Tanpa Kode Kelas) --}}
            <div role="tabpanel" class="auth-tabpanel" aria-labelledby="role-tab-individual" @if($authRole !== 'individual') hidden @endif>
                <form wire:submit="submitIndividualAuth" class="space-y-4">
                    <div class="rounded-xl bg-kawung-sage border border-[#DCE6E2] px-4 py-2 text-xs text-kawung-forest flex items-center justify-between gap-2">
                        <span>
                            {!! __('<strong>Pribadi:</strong> Tanpa kode siswa &amp; tanpa kode kelas.') !!}
                        </span>
                        @if ($authMode === 'login' && !app()->isProduction())
                            <button type="button" wire:click="fillDemoIndividual" class="underline font-bold shrink-0 cursor-pointer">
                                {{ __('Isi demo Raka') }}
                            </button>
                        @endif
                    </div>

                    @if ($authMode === 'register')
                        <div class="auth-field-flow" wire:key="ind-name-field">
                            <label for="auth-ind-name" class="block text-sm font-semibold text-kawung-forest mb-2">
                                {{ __('Nama panggilan') }}
                            </label>
                            <input
                                id="auth-ind-name"
                                type="text"
                                wire:model="indName"
                                autocomplete="given-name"
                                required
                                class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                                placeholder="{{ __('misal: Raka') }}"
                            >
                        </div>
                    @endif

                    <div>
                        <label for="auth-ind-email" class="block text-sm font-semibold text-kawung-forest mb-2">
                            {{ __('Email pribadi') }}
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
                            {{ __('Kata sandi') }}
                        </label>
                        <input
                            id="auth-ind-password"
                            type="password"
                            wire:model="indPassword"
                            autocomplete="{{ $authMode === 'register' ? 'new-password' : 'current-password' }}"
                            minlength="6"
                            required
                            class="w-full rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base text-kawung-forest focus:bg-white focus:border-[#0B352D]"
                            placeholder="{{ __('Minimal 6 karakter') }}"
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
                                    {{ __('Saya berusia 18 tahun ke atas, atau orang tua/wali saya sudah menyetujui pendaftaran ini.') }}
                                </span>
                            </label>
                            <p class="text-xs text-kawung-muted ps-8">
                                {{ __('Clarvo menyimpan nama panggilan, email, dan hasil latihan. Teks jawabanmu tidak disimpan.') }}
                                <a href="{{ route('tuntas.privacy') }}" class="font-semibold text-kawung-forest underline underline-offset-2">{{ __('Baca halaman privasi') }}</a>
                            </p>
                        </div>
                    @endif

                    <button
                        type="submit"
                        class="w-full py-3 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-sm font-bold transition cursor-pointer min-h-[46px]"
                    >
                        <span wire:loading.remove wire:target="submitIndividualAuth">
                            {{ $authMode === 'register' ? __('Mulai latihan pribadi') : __('Masuk ke latihan pribadi') }}
                        </span>
                        <span wire:loading wire:target="submitIndividualAuth">{{ __('Memproses...') }}</span>
                    </button>

                    <div class="text-center pt-1">
                        <button
                            type="button"
                            wire:click="startQuickIndividual"
                            class="text-sm font-semibold text-kawung-forest hover:text-kawung-forest underline underline-offset-4 cursor-pointer inline-flex items-center min-h-11"
                        >
                            {{ __('Atau latihan tanpa daftar (mode tamu)') }}
                        </button>
                    </div>
                </form>
            </div>
            </div>
        </div>
    </dialog>
</div>
