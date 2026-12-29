@props(['lang' => 'id'])

{{-- Hapus kodenya dari daftar ini setelah penutur asli memeriksa terjemahannya. --}}
@php($beta = ['ms', 'vi', 'th'])

{{-- autocomplete="off": Firefox menyimpan pilihan lama saat halaman dimuat ulang, padahal bahasanya diatur server. --}}
<select
    wire:change="setLang($event.target.value)"
    data-lang-select
    autocomplete="off"
    aria-label="{{ __('Bahasa') }}"
    {{ $attributes->class('lang-select') }}
>
    @foreach (\App\Services\Tuntas\TuntasAuthService::LOCALES as $code => $name)
        <option value="{{ $code }}" lang="{{ $code }}" @selected($code === $lang)>{{ $name }}{{ in_array($code, $beta, true) ? ' (Beta)' : '' }}</option>
    @endforeach
</select>
