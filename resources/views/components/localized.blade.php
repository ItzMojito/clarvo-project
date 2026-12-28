@props(['text'])
{{-- Layout tidak dirender ulang oleh Livewire, jadi semua bahasa ditulis sekaligus dan CSS menampilkan yang aktif. --}}
@foreach (array_keys(\App\Services\Tuntas\TuntasAuthService::LOCALES) as $code)<span data-locale="{{ $code }}" lang="{{ $code }}">{!! $text($code) !!}</span>@endforeach
