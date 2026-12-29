@php
    $clarvoLang = \App\Services\Tuntas\TuntasAuthService::locale();
    $displayTitle = match ($title ?? '') {
        'Clarvo · Ruang Belajar', 'Ruang Belajar · Clarvo' => __('Clarvo · Ruang Belajar'),
        'Clarvo · Dasbor Guru', 'Dasbor Guru · Clarvo' => __('Clarvo · Dasbor Guru'),
        'Clarvo · Privasi' => __('Clarvo · Privasi'),
        '', 'Clarvo · Paham dulu, baru lanjut.' => __('Clarvo · Paham dulu, baru lanjut.'),
        default => $title,
    };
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
        <x-localized :text="fn ($l) => __('Lewati ke konten utama', [], $l)" />
    </a>

    {{ $slot }}

    {{-- AGPL-3.0 pasal 13: pengguna aplikasi yang di-hosting harus ditawari source code-nya. Beranda punya footer sendiri. --}}
    @unless (request()->routeIs('tuntas.landing'))
    <footer class="mt-auto border-t border-[#DCE6E2] px-4 py-4 text-sm text-kawung-muted">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2">
            <span>
                <x-localized :text="fn ($l) => __('Clarvo · Purwarupa', [], $l)" />
            </span>
            <span class="flex flex-wrap items-center gap-x-5">
                <a href="{{ route('tuntas.privacy') }}" class="inline-flex min-h-11 items-center font-medium text-kawung-forest underline underline-offset-2">
                    <x-localized :text="fn ($l) => __('Privasi', [], $l)" />
                </a>
                <a href="https://github.com/ItzMojito/clarvo-project" class="inline-flex min-h-11 items-center font-medium text-kawung-forest underline underline-offset-2">
                    <x-localized :text="fn ($l) => __('Kode sumber (AGPL-3.0)', [], $l)" />
                </a>
            </span>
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
                        <x-localized :text="fn ($l) => __('Tentang Clarvo', [], $l)" />
                    </h2>
                    <p class="text-xs font-medium text-kawung-gold">
                        <x-localized :text="fn ($l) => __('Paham dulu, baru lanjut.', [], $l)" />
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
                <x-localized :text="fn ($l) => __('<strong>Clarvo</strong> adalah tutor matematika yang memadukan tiga komponen inti:', [], $l)" />
            </p>
            <ul class="space-y-2 text-xs">
                <li class="flex items-start gap-2">
                    <span class="w-2 h-2 rounded-full bg-[#EBB134] mt-2 shrink-0" aria-hidden="true"></span>
                    <span>
                        <x-localized :text="fn ($l) => __('<strong>Verifikasi Simbolik Deterministik (SymPy):</strong> Jawaban matematika diverifikasi secara eksak, bukan tebakan probabilitas LLM.', [], $l)" />
                    </span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="w-2 h-2 rounded-full bg-[#0B352D] mt-2 shrink-0" aria-hidden="true"></span>
                    <span>
                        <x-localized :text="fn ($l) => __('<strong>Pelacakan Nilai Penguasaan:</strong> Langkah baru terbuka hanya saat skor penguasaan mencapai &ge; 0,85 dari percobaan mandiri tanpa petunjuk.', [], $l)" />
                    </span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="w-2 h-2 rounded-full bg-[#EBB134] mt-2 shrink-0" aria-hidden="true"></span>
                    <span>
                        <x-localized :text="fn ($l) => __('<strong>Tutor Sokratik Adaptif &amp; Anti-Kebocoran:</strong> AI menyesuaikan tingkat penjelasan mengikuti skor penguasaanmu dan disaring <em>guard</em> deterministik <code>isSafe()</code>.', [], $l)" />
                    </span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="w-2 h-2 rounded-full bg-[#0B352D] mt-2 shrink-0" aria-hidden="true"></span>
                    <span>
                        <x-localized :text="fn ($l) => __('<strong>Privasi Ketat:</strong> Pelajar dikenali lewat kode anonim; teks jawaban mentah dan percakapan tidak pernah disimpan ke basis data.', [], $l)" />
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
                        <x-localized :text="fn ($l) => __('Lihat daftar soal yang didukung &rarr;', [], $l)" />
                    </button>
                @else
                    <span></span>
                @endif
                <button
                    type="button"
                    data-close-dialog
                    class="px-5 rounded-xl bg-[#0B352D] hover:bg-[#134A3F] text-white text-base font-semibold transition-colors cursor-pointer min-h-12"
                >
                    <x-localized :text="fn ($l) => __('Mengerti', [], $l)" />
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
                            <x-localized :text="fn ($l) => __('Tahap pengembangan', [], $l)" />
                        </span>
                        <h2 id="welcome-dialog-title" class="text-base sm:text-lg font-bold text-white leading-tight">
                            <x-localized :text="fn ($l) => __('Selamat Datang di Clarvo', [], $l)" />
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
                <div class="rounded-xl bg-kawung-sage border border-[#DCE6E2] px-4 py-3 text-xs text-kawung-forest">
                    <x-localized :text="fn ($l) => __('<strong>Pemberitahuan Tahap Pengembangan:</strong> Website <strong>Clarvo</strong> saat ini masih dalam <strong>tahap pengembangan aktif</strong>. Topik, rumus, dan variasi soal terus diperluas secara bertahap.', [], $l)" />
                </div>

                <div class="space-y-2">
                    <p class="text-xs font-bold text-kawung-forest">
                        <x-localized :text="fn ($l) => __('Jenis soal &amp; rumus yang sudah didukung saat ini:', [], $l)" />
                    </p>
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                        <li class="rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-1">
                            <p class="font-bold text-kawung-forest">
                                <x-localized :text="fn ($l) => __('1. Persamaan Kuadrat', [], $l)" />
                            </p>
                            <p class="text-kawung-muted">
                                <x-localized :text="fn ($l) => __('Pemfaktoran &amp; mencari akar bulat.', [], $l)" />
                            </p>
                            <code class="inline-block px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">x^2 - 5x + 6 = 0</code>
                        </li>
                        <li class="rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-1">
                            <p class="font-bold text-kawung-forest">
                                <x-localized :text="fn ($l) => __('2. Persamaan Linear', [], $l)" />
                            </p>
                            <p class="text-kawung-muted">
                                <x-localized :text="fn ($l) => __('Pindah ruas &amp; mencari nilai <em>x</em>.', [], $l)" />
                            </p>
                            <code class="inline-block px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">2x + 6 = 14</code>
                        </li>
                        <li class="rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-1">
                            <p class="font-bold text-kawung-forest">
                                <x-localized :text="fn ($l) => __('3. Modulus (Sisa Bagi)', [], $l)" />
                            </p>
                            <p class="text-kawung-muted">
                                <x-localized :text="fn ($l) => __('Operasi <code>mod</code> atau <code>%</code>.', [], $l)" />
                            </p>
                            <code class="inline-block px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">17 mod 5</code>
                        </li>
                        <li class="rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-1">
                            <p class="font-bold text-kawung-forest">
                                <x-localized :text="fn ($l) => __('4. Hasil Bagi &amp; Pembagian', [], $l)" />
                            </p>
                            <p class="text-kawung-muted">
                                <x-localized :text="fn ($l) => __('Hasil bagi bulat &amp; sisa pembagian.', [], $l)" />
                            </p>
                            <code class="inline-block px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">19 / 4</code>
                        </li>
                        <li class="sm:col-span-2 rounded-xl bg-[#F4F8F6] border border-[#DCE6E2] p-3 space-y-2">
                            <p class="font-bold text-kawung-forest">
                                <x-localized :text="fn ($l) => __('5. Rumus &amp; Aritmetika Dasar Lainnya', [], $l)" />
                            </p>
                            <p class="text-kawung-muted">
                                <x-localized :text="fn ($l) => __('Persentase, pangkat &amp; akar, Pythagoras, luas/keliling bangun datar, dan hitung campur.', [], $l)" />
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <code class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest"><x-localized :text="fn ($l) => __('25% dari 80', [], $l)" /></code>
                                <code class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest">pythagoras 3, 4</code>
                                <code class="px-2 py-1 rounded bg-white border border-[#DCE6E2] text-xs font-mono text-kawung-forest"><x-localized :text="fn ($l) => __('luas persegi panjang 8 x 5', [], $l)" /></code>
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
                        <x-localized :text="fn ($l) => __('Mengerti, mulai belajar', [], $l)" />
                    </button>
                </div>
            </div>
        </dialog>
    @endif
</body>
</html>
