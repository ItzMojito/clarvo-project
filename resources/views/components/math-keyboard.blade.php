@props([
    'keypadId',
    'inputId',
    'mode' => 'problem', // 'problem' | 'answer'
    'lang' => 'id',
])

@php
    // Pembaca soal hanya mengenal kata kunci Indonesia dan Inggris.
    $id = $lang === 'id';
    $quickChips = $mode === 'problem'
        ? [
            ['label' => '= 0', 'insert' => ' = 0', 'aria' => __('Sisipkan sama dengan nol')],
            ['label' => 'mod', 'insert' => ' mod ', 'aria' => __('Sisipkan operator modulus')],
            ['label' => __('% dari'), 'insert' => $id ? '% dari ' : '% of ', 'aria' => __('Sisipkan persen dari')],
            ['label' => 'pythagoras', 'insert' => 'pythagoras ', 'aria' => __('Sisipkan kata kunci pythagoras')],
            ['label' => __('luas pp'), 'insert' => $id ? 'luas persegi panjang ' : 'rectangle area ', 'aria' => __('Sisipkan kata kunci luas persegi panjang')],
            ['label' => '√(', 'insert' => 'sqrt(', 'aria' => __('Sisipkan akar kuadrat')],
        ]
        : [
            ['label' => '(x −', 'insert' => '(x - ', 'aria' => __('Sisipkan kurung faktor x kurang')],
            ['label' => '(x +', 'insert' => '(x + ', 'aria' => __('Sisipkan kurung faktor x tambah')],
            ['label' => 'x =', 'insert' => 'x = ', 'aria' => __('Sisipkan x sama dengan')],
            ['label' => '√(', 'insert' => 'sqrt(', 'aria' => __('Sisipkan akar kuadrat')],
            ['label' => ', ', 'insert' => ', ', 'aria' => __('Sisipkan koma pemisah')],
        ];
@endphp

<div
    id="{{ $keypadId }}"
    data-math-keypad
    data-target-input="{{ $inputId }}"
    role="group"
    aria-label="{{ __('Keyboard matematika bawaan') }}"
    hidden
    class="math-kbd-panel"
>
    {{-- Baris pintasan cepat sesuai konteks (box soal / box jawaban & chat AI) --}}
    <div class="flex items-start justify-between gap-2 pb-2 border-b border-[#DCE6E2]">
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($quickChips as $chip)
                <button
                    type="button"
                    data-math-insert="{{ $chip['insert'] }}"
                    aria-label="{{ $chip['aria'] }}"
                    class="math-kbd-chip"
                >
                    {{ $chip['label'] }}
                </button>
            @endforeach
        </div>

        <button
            type="button"
            data-math-action="close"
            aria-label="{{ __('Tutup keyboard matematika') }}"
            class="math-kbd-close"
        >
            {{ __('Tutup') }}
        </button>
    </div>

    {{-- Grid tombol matematika (Baris 1-4: 6 kolom) --}}
    <div class="grid grid-cols-6 gap-2">
        {{-- Baris 1 --}}
        <button type="button" data-math-insert="(" aria-label="{{ __('Kurung buka') }}" class="math-kbd-key math-kbd-key--fn math-expr">(</button>
        <button type="button" data-math-insert=")" aria-label="{{ __('Kurung tutup') }}" class="math-kbd-key math-kbd-key--fn math-expr">)</button>
        <button type="button" data-math-insert="^2" aria-label="{{ __('Pangkat dua') }}" class="math-kbd-key math-kbd-key--fn math-expr">□<sup>2</sup></button>
        <button type="button" data-math-insert="^" aria-label="{{ __('Pangkat') }}" class="math-kbd-key math-kbd-key--fn math-expr">□<sup>n</sup></button>
        <button type="button" data-math-insert="sqrt(" aria-label="{{ __('Akar kuadrat') }}" class="math-kbd-key math-kbd-key--fn math-expr">√□</button>
        <button type="button" data-math-insert="%" aria-label="{{ __('Persen atau modulus') }}" class="math-kbd-key math-kbd-key--fn">%</button>

        {{-- Baris 2 --}}
        <button type="button" data-math-insert="x" aria-label="{{ __('Variabel x') }}" class="math-kbd-key math-kbd-key--fn math-expr italic">x</button>
        <button type="button" data-math-insert="7" class="math-kbd-key">7</button>
        <button type="button" data-math-insert="8" class="math-kbd-key">8</button>
        <button type="button" data-math-insert="9" class="math-kbd-key">9</button>
        <button type="button" data-math-insert="/" aria-label="{{ __('Bagi') }}" class="math-kbd-key math-kbd-key--fn math-expr">÷</button>
        <button type="button" data-math-insert="*" aria-label="{{ __('Kali') }}" class="math-kbd-key math-kbd-key--fn math-expr">×</button>

        {{-- Baris 3 --}}
        <button type="button" data-math-insert="y" aria-label="{{ __('Variabel y') }}" class="math-kbd-key math-kbd-key--fn math-expr italic">y</button>
        <button type="button" data-math-insert="4" class="math-kbd-key">4</button>
        <button type="button" data-math-insert="5" class="math-kbd-key">5</button>
        <button type="button" data-math-insert="6" class="math-kbd-key">6</button>
        <button type="button" data-math-insert="-" aria-label="{{ __('Kurang atau minus') }}" class="math-kbd-key math-kbd-key--fn math-expr">−</button>
        <button type="button" data-math-insert="+" aria-label="{{ __('Tambah') }}" class="math-kbd-key math-kbd-key--fn math-expr">+</button>

        {{-- Baris 4 --}}
        <button type="button" data-math-insert=", " aria-label="{{ __('Koma pemisah') }}" class="math-kbd-key math-kbd-key--fn">,</button>
        <button type="button" data-math-insert="1" class="math-kbd-key">1</button>
        <button type="button" data-math-insert="2" class="math-kbd-key">2</button>
        <button type="button" data-math-insert="3" class="math-kbd-key">3</button>
        <button type="button" data-math-insert="." aria-label="{{ __('Titik desimal') }}" class="math-kbd-key math-kbd-key--fn">.</button>
        <button type="button" data-math-insert="=" aria-label="{{ __('Sama dengan') }}" class="math-kbd-key math-kbd-key--fn">=</button>
    </div>

    {{-- Baris 5: Tombol Aksi & Navigasi (7 kolom sesuai referensi gambar) --}}
    <div class="grid grid-cols-7 gap-1">
        <button type="button" data-math-action="abc" aria-label="{{ __('Ganti ke keyboard huruf biasa') }}" class="math-kbd-key math-kbd-key--accent text-xs">
            abc
        </button>
        <button type="button" data-math-insert="0" class="math-kbd-key">0</button>
        <button type="button" data-math-insert=" " aria-label="{{ __('Spasi') }}" class="math-kbd-key text-base">␣</button>
        <button type="button" data-math-action="left" aria-label="{{ __('Geser kursor ke kiri') }}" class="math-kbd-key math-kbd-key--accent">&lsaquo;</button>
        <button type="button" data-math-action="right" aria-label="{{ __('Geser kursor ke kanan') }}" class="math-kbd-key math-kbd-key--accent">&rsaquo;</button>
        <button type="button" data-math-action="backspace" aria-label="{{ __('Hapus karakter') }}" class="math-kbd-key math-kbd-key--accent">⌫</button>
        <button type="button" data-math-action="submit" aria-label="{{ __('Kirim') }}" class="math-kbd-key math-kbd-key--submit">↵</button>
    </div>
</div>
