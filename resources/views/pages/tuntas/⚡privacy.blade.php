<?php

use App\Services\Tuntas\GeminiSocraticService;
use App\Services\Tuntas\TuntasAuthService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Clarvo · Privasi')] class extends Component
{
    #[Locked]
    public string $lang = 'id';
    public string $password = '';
    public ?string $deleteError = null;

    public function mount(): void
    {
        $this->lang = TuntasAuthService::locale();
        app()->setLocale($this->lang);
    }

    public function setLang(string $lang): void
    {
        $this->lang = TuntasAuthService::rememberLocale($lang);
        $this->deleteError = null;
        $this->dispatch('clarvo-locale', lang: $this->lang, title: __('Clarvo · Privasi'));
    }

    public function deleteAccount(TuntasAuthService $authService): mixed
    {
        $res = $authService->deleteIndividualAccount($this->password, $this->lang);
        $this->reset('password');
        if (! $res['ok']) {
            $this->deleteError = $res['error'];

            return null;
        }
        session()->flash('clarvo_account_deleted', true);

        return $this->redirectRoute('tuntas.privacy');
    }

    public function with(TuntasAuthService $authService, GeminiSocraticService $gemini): array
    {
        $auth = $authService->current();

        return [
            'canDelete' => ($auth['role'] ?? null) === 'individual' && ! $authService->isGuest($auth),
            'photosOn' => $gemini->canReadPhotos(),
        ];
    }
};
?>

@php
    $sections = [
        [__('Data yang disimpan'), [
            __('Siswa: kode pelajar, nama kelas, dan PIN dalam bentuk teracak. Nama asli tidak diminta.'),
            __('Akun individual: nama panggilan, email, dan kata sandi dalam bentuk teracak.'),
            __('Guru: nama, email, nama kelas, dan kata sandi dalam bentuk teracak.'),
            __('Saat berlatih: soal yang dimasukkan, langkah, jumlah petunjuk, hasil benar atau salah, dan skor penguasaan.'),
            __('Saat halaman dibuka: alamat IP dan jenis browser. Keduanya dipakai untuk menjaga sesi masuk dan membatasi penyalahgunaan.'),
            __('Di browsermu: cookie yang mengingat selama 180 hari bahwa kamu pernah masuk dari sini, supaya tebakan orang lain tidak mengunci akunmu.'),
        ]],
        [__('Data yang tidak disimpan'), [
            __('Teks jawabanmu dan percakapan dengan tutor tidak masuk ke basis data.'),
            __('Clarvo tidak memasang iklan atau pelacak.'),
        ]],
        [__('Siapa yang menerima data'), array_values(array_filter([
            __('Guru melihat kode, soal, langkah, skor, dan jumlah petunjuk pelajar di kelasnya sendiri. Pelajar individual tidak terlihat oleh guru.'),
            __('Pemeriksa jawaban milik Clarvo menerima jawabanmu untuk dicek, lalu tidak menyimpannya.'),
            __('Google Gemini, bila diaktifkan, hanya menerima teks yang sudah ditulis Clarvo. Jawabanmu dan kunci jawaban tidak dikirim.'),
            $photosOn ? __('Foto soal dikirim ke Google Gemini untuk dibaca, dan Clarvo tidak menyimpannya.') : null,
            __('Penyedia server tempat Clarvo berjalan menyimpan basis datanya.'),
        ]))],
        [__('Pelajar di bawah 18 tahun'), [
            __('Pendaftaran individual memerlukan persetujuan orang tua atau wali.'),
            __('Untuk pemakaian di kelas, sekolah perlu mengatur persetujuan dengan orang tua lebih dulu.'),
        ]],
    ];
@endphp

<div class="flex flex-1 flex-col">
    <header class="landing-topbar">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <a href="{{ route('tuntas.landing') }}" class="flex min-h-11 items-center gap-2" title="{{ __('Kembali ke Beranda Clarvo') }}">
                <x-logo-mark :size="36" class="text-white" />
                <span class="text-lg font-bold tracking-wider text-white">Clarvo</span>
            </a>
            <x-language-menu :lang="$lang" />
        </div>
    </header>

    <main id="main-content" class="mx-auto w-full max-w-3xl space-y-8 px-4 py-8 text-base leading-relaxed sm:px-6 sm:py-10">
        @if (session('clarvo_account_deleted'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 font-semibold text-emerald-800">
                {{ __('Akunmu dan semua hasil latihannya sudah dihapus.') }}
            </p>
        @endif

        <div class="space-y-2">
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">{{ __('Privasi di Clarvo') }}</h1>
            <p class="text-kawung-muted">{{ __('Halaman ini menjelaskan data yang disimpan Clarvo, siapa yang menerimanya, dan cara menghapusnya.') }}</p>
        </div>

        @foreach ($sections as [$heading, $items])
            <section class="space-y-2">
                <h2 class="text-lg font-bold">{{ $heading }}</h2>
                <ul class="list-disc space-y-2 ps-5">
                    @foreach ($items as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        <section class="space-y-3">
            <h2 class="text-lg font-bold">{{ __('Menghapus data') }}</h2>
            <p>{{ __('Data akun disimpan sampai akunnya dihapus. Latihan tamu disimpan dengan kode acak, tanpa nama atau email, lalu dihapus berkala setelah :days hari.', ['days' => TuntasAuthService::guestPracticeDays()]) }}</p>
            <p>
                {{ __('Akun individual bisa dihapus sendiri di halaman ini setelah masuk. Siswa dan guru bisa meminta penghapusan lewat email tim Clarvo. Sebutkan kelas dan kode pelajarmu, tetapi jangan kirim PIN atau kata sandi.') }}
                <a href="mailto:triverga.tech@gmail.com" class="font-semibold underline underline-offset-2">triverga.tech@gmail.com</a>
            </p>

            @if ($canDelete)
                <form
                    wire:submit="deleteAccount"
                    wire:confirm="{{ __('Hapus akun ini dan semua hasil latihannya? Ini tidak bisa dibatalkan.') }}"
                    class="space-y-3 rounded-2xl border border-[#D9E4E0] bg-white p-5"
                >
                    <h3 class="font-bold">{{ __('Hapus akunku') }}</h3>
                    <p id="delete-note" class="text-sm text-kawung-muted">{{ __('Nama, email, skor, dan semua hasil latihanmu dihapus permanen.') }}</p>
                    <div class="space-y-1">
                        <label for="delete-password" class="block text-sm font-semibold">{{ __('Kata sandi') }}</label>
                        <input
                            id="delete-password"
                            type="password"
                            wire:model="password"
                            autocomplete="current-password"
                            required
                            aria-describedby="delete-note{{ $deleteError ? ' delete-error' : '' }}"
                            class="w-full max-w-sm rounded-xl border border-kawung-border bg-[#FAFDFC] px-4 py-3 text-base"
                        >
                    </div>
                    @if ($deleteError)
                        <p id="delete-error" role="alert" class="text-sm font-semibold text-rose-800">{{ $deleteError }}</p>
                    @endif
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="deleteAccount"
                        class="min-h-11 cursor-pointer rounded-xl bg-rose-800 px-5 text-sm font-bold text-white transition hover:bg-rose-900 disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {{ __('Hapus akun dan data') }}
                    </button>
                </form>
            @endif
        </section>
    </main>
</div>
