@php
    $clarvoLang = session(\App\Services\Tuntas\TuntasAuthService::LOCALE_SESSION_KEY, 'id') === 'en' ? 'en' : 'id';
    $displayTitle = $title ?? ($clarvoLang === 'en' ? 'Clarvo · Understand first, then move on' : 'Clarvo · Paham dulu, baru lanjut');
    if ($clarvoLang === 'en') {
        $displayTitle = match ($displayTitle) {
            'Clarvo · Paham dulu, baru lanjut.' => 'Clarvo · Understand first, then move on.',
            'Clarvo · Ruang Belajar', 'Ruang Belajar · Clarvo' => 'Clarvo · Workspace',
            'Clarvo · Dasbor Guru', 'Dasbor Guru · Clarvo' => 'Clarvo · Teacher Dashboard',
            default => $displayTitle,
        };
    }
@endphp
<!DOCTYPE html>
<html lang="{{ $clarvoLang }}" data-clarvo-lang="{{ $clarvoLang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $displayTitle }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F3F6F5] text-kawung-forest antialiased min-h-dvh flex flex-col selection:bg-[#EBB134]/30 selection:text-kawung-forest">
    <a href="#main-content" class="skip-link visually-hidden">
        <span data-locale="id">Lewati ke konten utama</span>
        <span data-locale="en">Skip to main content</span>
    </a>

    {{ $slot }}

    {{-- AGPL-3.0 pasal 13: pengguna aplikasi yang di-hosting harus ditawari source code-nya. Beranda punya footer sendiri. --}}
    @unless (request()->routeIs('tuntas.landing'))
    <footer class="mt-auto border-t border-[#DCE6E2] px-4 py-4 text-sm text-kawung-muted">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2">
            <span>
                <span data-locale="id">Clarvo · Purwarupa</span>
                <span data-locale="en">Clarvo · Prototype</span>
            </span>
            <a href="https://github.com/ItzMojito/clarvo-project" class="font-medium text-kawung-forest underline underline-offset-2">
                <span data-locale="id">Kode sumber (AGPL-3.0)</span>
                <span data-locale="en">Source code (AGPL-3.0)</span>
            </a>
        </div>
    </footer>
    @endunless

    {{-- Modal Informasi "Tentang Clarvo" (Native Dialog) --}}
    <dialog id="about-clarvo-dialog" class="kawung-dialog" aria-labelledby="about-dialog-title">
        <div class="kawung-banner px-6 py-5 flex items-center justify-between">
            <div class="kawung-pattern-wrap" aria-hidden="true">
                <div class="kawung-pattern-layer"></div>
                <div class="kawung-glow-layer"></div>
            </div>
            <div class="relative z-10 flex items-center gap-3">
                <x-logo-mark :size="36" class="text-white" />
                <div>
                    <h2 id="about-dialog-title" class="text-base font-bold tracking-wide text-white">
                        <span data-locale="id">Tentang Clarvo</span>
                        <span data-locale="en">About Clarvo</span>
                    </h2>
                    <p class="text-xs font-medium text-kawung-gold">
                        <span data-locale="id">Paham dulu, baru lanjut.</span>
                        <span data-locale="en">Understand first, then move on.</span>
                    </p>
                </div>
            </div>
            <button
                type="button"
                data-close-dialog
                class="relative z-10 w-11 h-11 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors cursor-pointer"
                aria-label="Tutup dialog / Close dialog"
            >
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                    <path d="M18 6L6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="p-6 space-y-4 text-sm text-kawung-forest leading-relaxed">
            <p>
                <span data-locale="id"><strong>Clarvo</strong> adalah tutor matematika yang memadukan tiga komponen inti:</span>
                <span data-locale="en"><strong>Clarvo</strong> is a math tutor combining four core safeguards:</span>
            </p>
            <ul class="space-y-2 text-xs sm:text-sm">
                <li class="flex items-start gap-2">
                    <span class="w-2 h-2 rounded-full bg-[#EBB134] mt-2 shrink-0" aria-hidden="true"></span>
                    <span>
                        <span data-locale="id"><strong>Verifikasi Simbolik Deterministik (SymPy):</strong> Jawaban matematika diverifikasi secara eksak, bukan tebakan probabilitas LLM.</span>
                        <span data-locale="en"><strong>Deterministic Symbolic Verification (SymPy):</strong> Math answers are verified exactly rather than guessed probabilistically by an LLM.</span>
                    </span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="w-2 h-2 rounded-full bg-[#0B352D] mt-2 shrink-0" aria-hidden="true"></span>
                    <span>
                        <span data-locale="id"><strong>Bayesian Knowledge Tracing (BKT):</strong> Gerbang penguasaan terbuka hanya ketika <em>P</em>(<em>L</em>) &ge; 0,85 dari percobaan mandiri tanpa petunjuk.</span>
                        <span data-locale="en"><strong>Bayesian Knowledge Tracing (BKT):</strong> Mastery gates open only once <em>P</em>(<em>L</em>) &ge; 0.85 from independent, unassisted attempts.</span>
                    </span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="w-2 h-2 rounded-full bg-[#EBB134] mt-2 shrink-0" aria-hidden="true"></span>
                    <span>
                        <span data-locale="id"><strong>Tutor Sokratik Adaptif &amp; Anti-Kebocoran:</strong> AI menyesuaikan tingkat penjelasan mengikuti skor penguasaanmu dan disaring <em>guard</em> deterministik <code>isSafe()</code>.</span>
                        <span data-locale="en"><strong>Adaptive Socratic Tutor &amp; Anti-Leak Guard:</strong> Explanations adapt to your mastery score and pass through a deterministic <code>isSafe()</code> filter.</span>
                    </span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="w-2 h-2 rounded-full bg-[#0B352D] mt-2 shrink-0" aria-hidden="true"></span>
                    <span>
                        <span data-locale="id"><strong>Privasi Ketat:</strong> Pelajar dikenali lewat kode anonim; teks jawaban mentah dan percakapan tidak pernah disimpan ke basis data.</span>
                        <span data-locale="en"><strong>Strict Privacy:</strong> Learners are identified only by anonymous code; raw answers and chat text are never saved to the database.</span>
                    </span>
                </li>
            </ul>

            <div class="pt-2 flex flex-wrap items-center justify-between gap-2 border-t border-[#E6EEEC]">
                @if (!request()->routeIs('tuntas.landing'))
                    <button
                        type="button"
                        data-open-dialog="clarvo-welcome-dialog"
                        class="text-xs font-bold text-kawung-forest hover:text-kawung-forest underline underline-offset-4 cursor-pointer"
                        onclick="this.closest('dialog')?.close();"
                    >
                        <span data-locale="id">Lihat daftar soal yang didukung &rarr;</span>
                        <span data-locale="en">View supported problem types &rarr;</span>
                    </button>
                @else
                    <span></span>
                @endif
                <button
                    type="button"
                    data-close-dialog
                    class="px-5 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-base font-semibold transition-colors cursor-pointer min-h-12"
                >
                    <span data-locale="id">Mengerti</span>
                    <span data-locale="en">Got it</span>
                </button>
            </div>
        </div>
    </dialog>

    {{-- Pop-Up Informasi Pengembangan & Cakupan Soal Baru (Muncul Otomatis Setiap Baru Login) --}}
    @if (!request()->routeIs('tuntas.landing'))
        @php
            $showWelcomeModal = (bool) session()->pull(\App\Services\Tuntas\TuntasAuthService::WELCOME_SESSION_KEY, false);
        @endphp
        <dialog
            id="clarvo-welcome-dialog"
            data-auto-open="{{ $showWelcomeModal ? 'true' : 'false' }}"
            class="kawung-dialog"
            aria-labelledby="welcome-dialog-title"
        >
            <div class="kawung-banner px-6 py-5 flex items-center justify-between gap-3">
                <div class="kawung-pattern-wrap" aria-hidden="true">
                    <div class="kawung-pattern-layer"></div>
                    <div class="kawung-glow-layer"></div>
                </div>
                <div class="relative z-10 flex items-center gap-3">
                    <x-logo-mark :size="40" class="text-white" />
                    <div>
                        <span class="inline-flex items-center gap-2 px-2 py-1 rounded-full bg-[#072620] text-kawung-gold text-xs font-bold mb-1">
                            <span data-locale="id">Tahap pengembangan</span>
                            <span data-locale="en">Prototype stage</span>
                        </span>
                        <h2 id="welcome-dialog-title" class="text-base sm:text-lg font-bold text-white leading-tight">
                            <span data-locale="id">Selamat Datang di Clarvo</span>
                            <span data-locale="en">Welcome to Clarvo</span>
                        </h2>
                    </div>
                </div>
                <button
                    type="button"
                    data-close-dialog
                    class="relative z-10 w-11 h-11 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center transition-colors cursor-pointer"
                    aria-label="Tutup informasi pengembangan / Close prototype notice"
                >
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round">
                        <path d="M18 6L6 18M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="p-6 space-y-4 text-sm text-kawung-forest leading-relaxed">
                <div class="rounded-xl bg-kawung-sage border border-[#DCE6E2] px-4 py-3 text-xs sm:text-sm text-kawung-forest">
                    <span data-locale="id"><strong>Pemberitahuan Tahap Pengembangan:</strong> Website <strong>Clarvo</strong> saat ini masih dalam <strong>tahap pengembangan aktif</strong>. Topik, rumus, dan variasi soal terus diperluas secara bertahap.</span>
                    <span data-locale="en"><strong>Prototype Notice:</strong> <strong>Clarvo</strong> is currently under <strong>active development</strong>. Topics, formulas, and problem variations are being expanded progressively.</span>
                </div>

                <div class="space-y-2">
                    <p class="text-xs font-bold text-kawung-forest">
                        <span data-locale="id">Jenis soal &amp; rumus yang sudah didukung saat ini:</span>
                        <span data-locale="en">Problem types &amp; formulas currently supported:</span>
                    </p>
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                        <li class="rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-1">
                            <p class="font-bold text-kawung-forest">
                                <span data-locale="id">1. Persamaan Kuadrat</span>
                                <span data-locale="en">1. Quadratic Equations</span>
                            </p>
                            <p class="text-kawung-muted">
                                <span data-locale="id">Pemfaktoran &amp; mencari akar bulat.</span>
                                <span data-locale="en">Factoring &amp; finding integer roots.</span>
                            </p>
                            <code class="inline-block px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">x^2 - 5x + 6 = 0</code>
                        </li>
                        <li class="rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-1">
                            <p class="font-bold text-kawung-forest">
                                <span data-locale="id">2. Persamaan Linear</span>
                                <span data-locale="en">2. Linear Equations</span>
                            </p>
                            <p class="text-kawung-muted">
                                <span data-locale="id">Pindah ruas &amp; mencari nilai <em>x</em>.</span>
                                <span data-locale="en">Isolating terms &amp; solving for <em>x</em>.</span>
                            </p>
                            <code class="inline-block px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">2x + 6 = 14</code>
                        </li>
                        <li class="rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-1">
                            <p class="font-bold text-kawung-forest">
                                <span data-locale="id">3. Modulus (Sisa Bagi)</span>
                                <span data-locale="en">3. Modulo (Remainder)</span>
                            </p>
                            <p class="text-kawung-muted">
                                <span data-locale="id">Operasi <code>mod</code> atau <code>%</code>.</span>
                                <span data-locale="en">Operations using <code>mod</code> or <code>%</code>.</span>
                            </p>
                            <code class="inline-block px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">17 mod 5</code>
                        </li>
                        <li class="rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-1">
                            <p class="font-bold text-kawung-forest">
                                <span data-locale="id">4. Hasil Bagi &amp; Pembagian</span>
                                <span data-locale="en">4. Quotient &amp; Division</span>
                            </p>
                            <p class="text-kawung-muted">
                                <span data-locale="id">Hasil bagi bulat &amp; sisa pembagian.</span>
                                <span data-locale="en">Integer quotient &amp; remainder.</span>
                            </p>
                            <code class="inline-block px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">19 / 4</code>
                        </li>
                        <li class="sm:col-span-2 rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-2">
                            <p class="font-bold text-kawung-forest">
                                <span data-locale="id">5. Rumus &amp; Aritmetika Dasar Lainnya</span>
                                <span data-locale="en">5. Core Formulas &amp; Arithmetic</span>
                            </p>
                            <p class="text-kawung-muted">
                                <span data-locale="id">Persentase, pangkat &amp; akar, Pythagoras, luas/keliling bangun datar, dan hitung campur.</span>
                                <span data-locale="en">Percentages, powers &amp; roots, Pythagoras, area/perimeter geometry, and order of operations.</span>
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <code data-locale="id" class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">25% dari 80</code>
                                <code data-locale="en" class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">25% of 80</code>
                                <code class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">pythagoras 3, 4</code>
                                <code data-locale="id" class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">luas persegi panjang 8 x 5</code>
                                <code data-locale="en" class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">rectangle area 8 x 5</code>
                                <code class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">sqrt(144)</code>
                                <code class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">(12 + 8) * 3</code>
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="pt-2 flex justify-end border-t border-[#E6EEEC]">
                    <button
                        type="button"
                        data-close-dialog
                        class="px-5 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-kawung-forest text-base font-semibold transition-colors cursor-pointer min-h-12"
                    >
                        <span data-locale="id">Mengerti, mulai belajar</span>
                        <span data-locale="en">Got it, start learning</span>
                    </button>
                </div>
            </div>
        </dialog>
    @endif
</body>
</html>
