@props(['lang' => 'id'])

{{-- autocomplete="off": Firefox menyimpan pilihan lama saat halaman dimuat ulang, padahal bahasanya diatur server. --}}
<select
    wire:change="setLang($event.target.value)"
    data-lang-select
    autocomplete="off"
    aria-label="{{ $lang === 'en' ? 'Language' : 'Bahasa' }}"
    {{ $attributes->class('lang-select') }}
>
    @foreach (\App\Services\Tuntas\TuntasAuthService::LOCALES as $code => $name)
        <option value="{{ $code }}" lang="{{ $code }}" @selected($code === $lang)>{{ $name }}</option>
    @endforeach
</select>
