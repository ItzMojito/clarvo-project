@props([
    'current' => 'workspace',
    'role' => 'student',
    'badge' => 'Kode S06',
    'mobileBadge' => 'S06',
    'privacyTag' => 'Anonim',
    'lang' => 'id',
])

@php
    $isTeacher = $role === 'teacher';
    $isIndividual = $role === 'individual';
    $en = $lang === 'en';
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
            <a href="{{ route('tuntas.landing') }}" class="flex items-center gap-2.5 group min-h-[44px] shrink-0" title="{{ $en ? 'Back to Clarvo Home' : 'Kembali ke Beranda Clarvo' }}">
                <x-logo-mark :size="36" class="text-[#F3F7F5]" />
                <span class="font-bold tracking-wider text-lg sm:text-xl text-white">Clarvo</span>
                <span class="text-xs sm:text-sm font-medium text-[#EBB134] hidden xl:inline whitespace-nowrap">
                    {{ $en ? 'Understand first, then move on.' : 'Paham dulu, baru lanjut.' }}
                </span>
            </a>

            <nav aria-label="{{ $en ? 'Primary' : 'Utama' }}" class="flex items-center gap-1.5 sm:gap-2">
                {{-- Desktop Inline Links --}}
                <div class="hidden md:flex items-center gap-1">
                    <a
                        href="{{ route('tuntas.workspace') }}"
                        @if($current === 'workspace') aria-current="page" @endif
                        class="px-3 py-2 rounded-xl text-sm whitespace-nowrap shrink-0 transition inline-flex items-center gap-1.5 min-h-11 {{ $current === 'workspace' ? 'bg-[#EBB134] text-[#092B24] font-bold shadow-xs' : 'text-[#D2E3DB] hover:text-white hover:bg-white/10 font-medium' }}"
                    >
                        {{ $en ? 'Workspace' : 'Ruang Belajar' }}
                    </a>

                    @if ($isTeacher)
                        <a
                            href="{{ route('tuntas.teacher') }}"
                            @if($current === 'teacher') aria-current="page" @endif
                            class="px-3 py-2 rounded-xl text-sm whitespace-nowrap shrink-0 transition inline-flex items-center gap-1.5 min-h-11 {{ $current === 'teacher' ? 'bg-[#EBB134] text-[#092B24] font-bold shadow-xs' : 'text-[#D2E3DB] hover:text-white hover:bg-white/10 font-medium' }}"
                        >
                            {{ $en ? 'Teacher Dashboard' : 'Dasbor Guru' }}
                        </a>
                    @endif

                    <button
                        type="button"
                        data-open-dialog="clarvo-welcome-dialog"
                        class="px-2.5 py-2 rounded-xl text-sm whitespace-nowrap shrink-0 text-[#D2E3DB] hover:text-white hover:bg-white/10 font-medium transition-colors min-h-11 cursor-pointer"
                    >
                        {{ $en ? 'Problem Scope' : 'Cakupan Soal' }}
                    </button>

                    <button
                        type="button"
                        data-open-dialog="about-clarvo-dialog"
                        class="px-2.5 py-2 rounded-xl text-xs sm:text-sm whitespace-nowrap shrink-0 text-[#D2E3DB] hover:text-white hover:bg-white/10 font-medium transition min-h-11 cursor-pointer"
                    >
                        {{ $en ? 'About' : 'Tentang' }}
                    </button>
                </div>

                {{-- Language Switcher (ID | EN) --}}
                <div
                    class="lang-switch hidden sm:inline-grid shrink-0 border border-white/20 bg-[#072620]/70 text-xs font-bold"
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
                        class="lang-switch-btn px-2.5 py-1.5 rounded-lg cursor-pointer {{ $lang === 'id' ? 'is-active' : '' }}"
                    >
                        ID
                    </button>
                    <button
                        type="button"
                        wire:click="setLang('en')"
                        data-lang-btn="en"
                        aria-pressed="{{ $lang === 'en' ? 'true' : 'false' }}"
                        class="lang-switch-btn px-2.5 py-1.5 rounded-lg cursor-pointer {{ $lang === 'en' ? 'is-active' : '' }}"
                    >
                        EN
                    </button>
                </div>

                {{-- Lencana Privasi & Pil Identitas Peran --}}
                <div class="hidden sm:flex items-center gap-1.5 shrink-0">
                    @if ($privacyTag)
                        <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-white/10 border border-white/20 text-xs font-semibold text-[#F3F7F5] whitespace-nowrap">
                            {{ $privacyTag }}
                        </span>
                    @endif
                    <span class="inline-flex items-center px-3 py-1.5 rounded-xl bg-white/10 border border-white/15 text-xs font-semibold text-[#F3F7F5] tabular-nums whitespace-nowrap">
                        {{ $badge }}
                    </span>
                </div>

                <span class="sm:hidden inline-flex items-center px-2.5 py-1 rounded-full bg-white/10 border border-white/15 text-xs font-semibold text-[#F3F7F5] tabular-nums max-w-[140px] truncate">
                    {{ $mobileBadge }}
                </span>

                {{-- Tombol Keluar Desktop --}}
                <form method="POST" action="{{ route('tuntas.logout') }}" class="hidden md:inline-flex shrink-0">
                    @csrf
                    <button
                        type="submit"
                        class="px-3 py-2 rounded-xl border border-white/20 bg-white/5 hover:bg-white/15 text-xs font-semibold text-[#F3F7F5] transition min-h-11 cursor-pointer whitespace-nowrap"
                        title="{{ $en ? 'Sign out or switch account' : 'Keluar atau ganti akun' }}"
                    >
                        {{ $en ? 'Sign out' : 'Keluar' }}
                    </button>
                </form>

                {{-- Mobile Hamburger Trigger (Native Popover) --}}
                <button
                    type="button"
                    popovertarget="kawung-mobile-menu"
                    popovertargetaction="toggle"
                    aria-controls="kawung-mobile-menu"
                    aria-label="{{ $en ? 'Open navigation menu' : 'Buka menu navigasi' }}"
                    style="anchor-name: --kawung-menu-btn"
                    class="md:hidden w-11 h-11 rounded-xl bg-[#EBB134] hover:bg-[#F5C04B] text-[#092B24] flex items-center justify-center shadow-xs transition cursor-pointer"
                >
                    <svg class="w-5 h-5" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round">
                        <path d="M4 7h16M4 12h16M4 17h16"/>
                    </svg>
                </button>

                {{-- Native Popover Menu List --}}
                <ul id="kawung-mobile-menu" class="kawung-mobile-menu md:hidden space-y-1 text-sm" popover="auto">
                    <li class="px-3.5 py-2 border-b border-white/10 flex items-center justify-between text-xs text-[#D2E3DB]">
                        <span>{{ $badge }}</span>
                        @if ($privacyTag)
                            <span class="px-2 py-0.5 rounded-full bg-white/10 text-[#F3F7F5] font-semibold">{{ $privacyTag }}</span>
                        @endif
                    </li>
                    <li>
                        <a
                            href="{{ route('tuntas.workspace') }}"
                            @if($current === 'workspace') aria-current="page" @endif
                            class="flex items-center justify-between px-3.5 py-3 rounded-xl transition min-h-[44px] {{ $current === 'workspace' ? 'bg-[#EBB134] text-[#092B24] font-bold' : 'text-white hover:bg-white/10 font-medium' }}"
                        >
                            <span>{{ $en ? 'Workspace' : 'Ruang Belajar' }}</span>
                        </a>
                    </li>
                    @if ($isTeacher)
                        <li>
                            <a
                                href="{{ route('tuntas.teacher') }}"
                                @if($current === 'teacher') aria-current="page" @endif
                                class="flex items-center justify-between px-3.5 py-3 rounded-xl transition min-h-[44px] {{ $current === 'teacher' ? 'bg-[#EBB134] text-[#092B24] font-bold' : 'text-white hover:bg-white/10 font-medium' }}"
                            >
                                <span>{{ $en ? 'Teacher Dashboard' : 'Dasbor Guru' }}</span>
                            </a>
                        </li>
                    @endif
                    <li>
                        <button
                            type="button"
                            data-open-dialog="clarvo-welcome-dialog"
                            class="w-full text-left flex items-center justify-between px-3.5 py-3 rounded-xl text-[#EBB134] hover:bg-white/10 font-semibold transition min-h-[44px] cursor-pointer"
                        >
                            <span>{{ $en ? 'Problem scope' : 'Cakupan soal' }}</span>
                        </button>
                    </li>
                    <li>
                        <button
                            type="button"
                            data-open-dialog="about-clarvo-dialog"
                            class="w-full text-left flex items-center justify-between px-3.5 py-3 rounded-xl text-white hover:bg-white/10 font-medium transition min-h-[44px] cursor-pointer"
                        >
                            <span>{{ $en ? 'About Clarvo' : 'Tentang Clarvo' }}</span>
                        </button>
                    </li>
                    <li class="px-3.5 py-2 flex items-center justify-between text-xs text-[#D2E3DB] border-t border-white/10">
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
                    <li class="pt-1 border-t border-white/10">
                        <form method="POST" action="{{ route('tuntas.logout') }}">
                            @csrf
                            <button
                                type="submit"
                                class="w-full text-left flex items-center justify-between px-3.5 py-3 rounded-xl text-[#EBB134] hover:bg-white/10 font-bold transition min-h-[44px] cursor-pointer"
                            >
                                <span>{{ $en ? 'Sign out or switch account' : 'Keluar atau ganti akun' }}</span>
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
