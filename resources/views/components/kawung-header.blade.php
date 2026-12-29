@props([
    'current' => 'workspace',
    'role' => 'student',
    'badge' => 'Kode S06',
    'mobileBadge' => 'S06',
    'privacyTag' => null,
    'lang' => 'id',
])

@php
    $isTeacher = $role === 'teacher';
    $isIndividual = $role === 'individual';
@endphp

<header class="kawung-banner shadow-md">
    <div class="kawung-pattern-wrap" aria-hidden="true">
        <div class="kawung-pattern-layer"></div>
        <div class="kawung-glow-layer"></div>
    </div>

    {{-- Bilah atas solid, sama dengan beranda, supaya navigasi terpisah dari isi header --}}
    <div class="landing-topbar relative z-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6">
        <div class="py-3 flex items-center justify-between gap-2 sm:gap-3">
            <a href="{{ route('tuntas.landing') }}" class="flex items-center gap-2 group min-h-[44px] shrink-0" title="{{ __('Kembali ke Beranda Clarvo') }}">
                <x-logo-mark :size="36" class="text-white" />
                <span class="font-bold tracking-wider text-lg text-white">Clarvo</span>
                <span class="text-xs font-medium text-kawung-gold hidden xl:inline whitespace-nowrap">
                    {{ __('Paham dulu, baru lanjut.') }}
                </span>
            </a>

            <nav aria-label="{{ __('Utama') }}" class="flex items-center gap-2 sm:gap-2">
                {{-- Desktop Inline Links --}}
                <div class="hidden lg:flex items-center gap-1">
                    <a
                        href="{{ route('tuntas.workspace') }}"
                        @if($current === 'workspace') aria-current="page" @endif
                        class="px-3 py-2 rounded-xl text-sm whitespace-nowrap shrink-0 transition inline-flex items-center gap-2 min-h-11 {{ $current === 'workspace' ? 'bg-white/15 text-white font-bold ring-1 ring-white/30' : 'text-kawung-on-dark-muted hover:text-white hover:bg-white/10 font-medium' }}"
                    >
                        {{ __('Ruang Belajar') }}
                    </a>

                    @if ($isTeacher)
                        <a
                            href="{{ route('tuntas.teacher') }}"
                            @if($current === 'teacher') aria-current="page" @endif
                            class="px-3 py-2 rounded-xl text-sm whitespace-nowrap shrink-0 transition inline-flex items-center gap-2 min-h-11 {{ $current === 'teacher' ? 'bg-white/15 text-white font-bold ring-1 ring-white/30' : 'text-kawung-on-dark-muted hover:text-white hover:bg-white/10 font-medium' }}"
                        >
                            {{ __('Dasbor Guru') }}
                        </a>
                    @endif

                    <button
                        type="button"
                        data-open-dialog="clarvo-welcome-dialog"
                        class="px-2 py-2 rounded-xl text-sm whitespace-nowrap shrink-0 text-kawung-on-dark-muted hover:text-white hover:bg-white/10 font-medium transition-colors min-h-11 cursor-pointer"
                    >
                        {{ __('Cakupan Soal') }}
                    </button>

                    <button
                        type="button"
                        data-open-dialog="about-clarvo-dialog"
                        class="px-2 py-2 rounded-xl text-xs whitespace-nowrap shrink-0 text-kawung-on-dark-muted hover:text-white hover:bg-white/10 font-medium transition min-h-11 cursor-pointer"
                    >
                        {{ __('Tentang') }}
                    </button>
                </div>

                <x-language-menu :lang="$lang" class="hidden sm:inline-flex shrink-0" />

                {{-- Lencana Privasi & Pil Identitas Peran --}}
                <div class="hidden sm:flex items-center gap-2 shrink-0">
                    @if ($privacyTag)
                        <span class="inline-flex items-center gap-1 px-2 py-2 rounded-xl bg-white/10 border border-white/20 text-xs font-semibold text-white whitespace-nowrap">
                            {{ $privacyTag }}
                        </span>
                    @endif
                    <span class="inline-flex items-center px-3 py-2 rounded-xl bg-white/10 border border-white/15 text-xs font-semibold text-white tabular-nums whitespace-nowrap">
                        {{ $badge }}
                    </span>
                </div>

                <span class="sm:hidden inline-flex items-center px-2 py-1 rounded-full bg-white/10 border border-white/15 text-xs font-semibold text-white tabular-nums max-w-[140px] truncate">
                    {{ $mobileBadge }}
                </span>

                {{-- Tombol Keluar Desktop --}}
                <form method="POST" action="{{ route('tuntas.logout') }}" class="hidden lg:inline-flex shrink-0">
                    @csrf
                    <button
                        type="submit"
                        class="px-3 py-2 rounded-xl border border-white/20 bg-white/5 hover:bg-white/15 text-xs font-semibold text-white transition min-h-11 cursor-pointer whitespace-nowrap"
                        title="{{ __('Keluar atau ganti akun') }}"
                    >
                        {{ __('Keluar') }}
                    </button>
                </form>

                {{-- Mobile Hamburger Trigger (Native Popover) --}}
                <button
                    type="button"
                    popovertarget="kawung-mobile-menu"
                    popovertargetaction="toggle"
                    aria-controls="kawung-mobile-menu"
                    aria-label="{{ __('Buka menu navigasi') }}"
                    style="anchor-name: --kawung-menu-btn"
                    class="lg:hidden w-11 h-11 rounded-xl bg-white/10 border border-white/20 hover:bg-white/20 text-white flex items-center justify-center transition cursor-pointer"
                >
                    <svg class="w-5 h-5" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                        <path d="M4 7h16M4 12h16M4 17h16"/>
                    </svg>
                </button>

                {{-- Native Popover Menu List --}}
                <ul id="kawung-mobile-menu" class="kawung-mobile-menu lg:hidden space-y-1 text-sm" popover="auto">
                    <li class="px-4 py-2 border-b border-white/10 flex items-center justify-between text-xs text-kawung-on-dark-muted">
                        <span>{{ $badge }}</span>
                        @if ($privacyTag)
                            <span class="px-2 py-1 rounded-full bg-white/10 text-white font-semibold">{{ $privacyTag }}</span>
                        @endif
                    </li>
                    <li>
                        <a
                            href="{{ route('tuntas.workspace') }}"
                            @if($current === 'workspace') aria-current="page" @endif
                            class="flex items-center justify-between px-4 py-3 rounded-xl transition min-h-[44px] {{ $current === 'workspace' ? 'bg-white/15 text-white font-bold' : 'text-white hover:bg-white/10 font-medium' }}"
                        >
                            <span>{{ __('Ruang Belajar') }}</span>
                        </a>
                    </li>
                    @if ($isTeacher)
                        <li>
                            <a
                                href="{{ route('tuntas.teacher') }}"
                                @if($current === 'teacher') aria-current="page" @endif
                                class="flex items-center justify-between px-4 py-3 rounded-xl transition min-h-[44px] {{ $current === 'teacher' ? 'bg-white/15 text-white font-bold' : 'text-white hover:bg-white/10 font-medium' }}"
                            >
                                <span>{{ __('Dasbor Guru') }}</span>
                            </a>
                        </li>
                    @endif
                    <li>
                        <button
                            type="button"
                            data-open-dialog="clarvo-welcome-dialog"
                            class="w-full text-left flex items-center justify-between px-4 py-3 rounded-xl text-kawung-gold hover:bg-white/10 font-semibold transition min-h-[44px] cursor-pointer"
                        >
                            <span>{{ __('Cakupan soal') }}</span>
                        </button>
                    </li>
                    <li>
                        <button
                            type="button"
                            data-open-dialog="about-clarvo-dialog"
                            class="w-full text-left flex items-center justify-between px-4 py-3 rounded-xl text-white hover:bg-white/10 font-medium transition min-h-[44px] cursor-pointer"
                        >
                            <span>{{ __('Tentang Clarvo') }}</span>
                        </button>
                    </li>
                    <li class="px-4 py-2 flex items-center justify-between text-xs text-kawung-on-dark-muted border-t border-white/10">
                        <span>{{ __('Bahasa') }}</span>
                        <x-language-menu :lang="$lang" />
                    </li>
                    <li class="pt-1 border-t border-white/10">
                        <form method="POST" action="{{ route('tuntas.logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="w-full text-left flex items-center justify-between px-4 py-3 rounded-xl text-kawung-gold hover:bg-white/10 font-bold transition min-h-[44px] cursor-pointer"
                            >
                                <span>{{ __('Keluar atau ganti akun') }}</span>
                            </button>
                        </form>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 relative z-10" data-lang-swap>
        {{-- Hero Content Inside Batik Kawung Banner --}}
        @if(isset($slot) && !$slot->isEmpty())
            <div class="py-4 sm:py-5">
                {{ $slot }}
            </div>
        @endif
    </div>
</header>
