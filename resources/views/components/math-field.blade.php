@props([
    'id',
    'keypadId',
])
{{-- Input tetap berisi teks polos dan itulah yang dikirim. JavaScript hanya menggambar rumusnya di lapisan cermin. --}}
<div class="math-field">
    <div class="math-field-box" data-math-field="{{ $id }}">
        <div class="math-mirror" data-math-mirror="{{ $id }}" aria-hidden="true" wire:ignore></div>
        <input
            id="{{ $id }}"
            type="text"
            data-math-input="{{ $keypadId }}"
            autocomplete="off"
            autocorrect="off"
            autocapitalize="none"
            spellcheck="false"
            {{ $attributes->class('math-field-input') }}
        >
    </div>
    <div class="math-field-bar">
        <button
            type="button"
            data-math-toggle="{{ $keypadId }}"
            aria-expanded="false"
            aria-controls="{{ $keypadId }}"
            aria-label="{{ __('Tampilkan atau sembunyikan keyboard matematika') }}"
            class="math-tool math-kbd-toggle"
        >
            <svg class="size-5 shrink-0" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="5" width="20" height="14" rx="2"/>
                <path d="M6 9h.01M10 9h.01M14 9h.01M18 9h.01M6 13h.01M10 13h.01M14 13h.01M18 13h.01M7 16h10"/>
            </svg>
            <span>{{ __('Keyboard') }}</span>
        </button>
        {{ $slot }}
        <button type="button" data-math-clear="{{ $id }}" class="math-tool math-tool--clear">{{ __('Hapus') }}</button>
    </div>
</div>
