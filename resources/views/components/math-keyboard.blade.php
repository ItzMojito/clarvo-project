@props([
    'keypadId',
    'inputId',
    'mode' => 'problem', // 'problem' | 'answer'
    'lang' => 'id',
])

@php
    $en = $lang === 'en';
    $quickChips = $mode === 'problem'
        ? [
            ['label' => '= 0', 'insert' => ' = 0', 'aria' => $en ? 'Insert equals zero' : 'Sisipkan sama dengan nol'],
            ['label' => 'mod', 'insert' => ' mod ', 'aria' => $en ? 'Insert modulo operator' : 'Sisipkan operator modulus'],
            ['label' => $en ? '% of' : '% dari', 'insert' => $en ? '% of ' : '% dari ', 'aria' => $en ? 'Insert percent of' : 'Sisipkan persen dari'],
            ['label' => 'pythagoras', 'insert' => 'pythagoras ', 'aria' => $en ? 'Insert pythagoras keyword' : 'Sisipkan kata kunci pythagoras'],
            ['label' => $en ? 'rect area' : 'luas pp', 'insert' => $en ? 'rectangle area ' : 'luas persegi panjang ', 'aria' => $en ? 'Insert rectangle area keyword' : 'Sisipkan kata kunci luas persegi panjang'],
            ['label' => '√(', 'insert' => 'sqrt(', 'aria' => $en ? 'Insert square root' : 'Sisipkan akar kuadrat'],
        ]
        : [
            ['label' => '(x −', 'insert' => '(x - ', 'aria' => $en ? 'Insert factor parenthesis x minus' : 'Sisipkan kurung faktor x kurang'],
            ['label' => '(x +', 'insert' => '(x + ', 'aria' => $en ? 'Insert factor parenthesis x plus' : 'Sisipkan kurung faktor x tambah'],
            ['label' => 'x =', 'insert' => 'x = ', 'aria' => $en ? 'Insert x equals' : 'Sisipkan x sama dengan'],
            ['label' => '√(', 'insert' => 'sqrt(', 'aria' => $en ? 'Insert square root' : 'Sisipkan akar kuadrat'],
            ['label' => ', ', 'insert' => ', ', 'aria' => $en ? 'Insert comma separator' : 'Sisipkan koma pemisah'],
        ];
@endphp

<div
    id="{{ $keypadId }}"
    data-math-keypad
    data-target-input="{{ $inputId }}"
    role="group"
    aria-label="{{ $en ? 'Built-in math keyboard' : 'Keyboard matematika bawaan' }}"
    hidden
    class="math-kbd-panel"
>
    {{-- Baris pintasan cepat sesuai konteks (box soal / box jawaban & chat AI) --}}
    <div class="flex items-start justify-between gap-2 pb-1.5 border-b border-[#DCE6E2]">
        <div class="flex flex-wrap items-center gap-1.5">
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
            aria-label="{{ $en ? 'Close math keyboard' : 'Tutup keyboard matematika' }}"
            class="math-kbd-close"
        >
            {{ $en ? 'Close' : 'Tutup' }}
        </button>
    </div>

    {{-- Grid tombol matematika (Baris 1-4: 6 kolom) --}}
    <div class="grid grid-cols-6 gap-1.5">
        {{-- Baris 1 --}}
        <button type="button" data-math-insert="(" aria-label="{{ $en ? 'Open parenthesis' : 'Kurung buka' }}" class="math-kbd-key math-kbd-key--fn math-expr">(</button>
        <button type="button" data-math-insert=")" aria-label="{{ $en ? 'Close parenthesis' : 'Kurung tutup' }}" class="math-kbd-key math-kbd-key--fn math-expr">)</button>
        <button type="button" data-math-insert="^2" aria-label="{{ $en ? 'Squared' : 'Pangkat dua' }}" class="math-kbd-key math-kbd-key--fn math-expr">□<sup>2</sup></button>
        <button type="button" data-math-insert="^" aria-label="{{ $en ? 'Exponent' : 'Pangkat' }}" class="math-kbd-key math-kbd-key--fn math-expr">□<sup>n</sup></button>
        <button type="button" data-math-insert="sqrt(" aria-label="{{ $en ? 'Square root' : 'Akar kuadrat' }}" class="math-kbd-key math-kbd-key--fn math-expr">√□</button>
        <button type="button" data-math-insert="%" aria-label="{{ $en ? 'Percent or modulo' : 'Persen atau modulus' }}" class="math-kbd-key math-kbd-key--fn">%</button>

        {{-- Baris 2 --}}
        <button type="button" data-math-insert="x" aria-label="{{ $en ? 'Variable x' : 'Variabel x' }}" class="math-kbd-key math-kbd-key--fn math-expr italic">x</button>
        <button type="button" data-math-insert="7" class="math-kbd-key">7</button>
        <button type="button" data-math-insert="8" class="math-kbd-key">8</button>
        <button type="button" data-math-insert="9" class="math-kbd-key">9</button>
        <button type="button" data-math-insert="/" aria-label="{{ $en ? 'Divide' : 'Bagi' }}" class="math-kbd-key math-kbd-key--fn math-expr">÷</button>
        <button type="button" data-math-insert="*" aria-label="{{ $en ? 'Multiply' : 'Kali' }}" class="math-kbd-key math-kbd-key--fn math-expr">×</button>

        {{-- Baris 3 --}}
        <button type="button" data-math-insert="y" aria-label="{{ $en ? 'Variable y' : 'Variabel y' }}" class="math-kbd-key math-kbd-key--fn math-expr italic">y</button>
        <button type="button" data-math-insert="4" class="math-kbd-key">4</button>
        <button type="button" data-math-insert="5" class="math-kbd-key">5</button>
        <button type="button" data-math-insert="6" class="math-kbd-key">6</button>
        <button type="button" data-math-insert="-" aria-label="{{ $en ? 'Minus or negative' : 'Kurang atau minus' }}" class="math-kbd-key math-kbd-key--fn math-expr">−</button>
        <button type="button" data-math-insert="+" aria-label="{{ $en ? 'Plus' : 'Tambah' }}" class="math-kbd-key math-kbd-key--fn math-expr">+</button>

        {{-- Baris 4 --}}
        <button type="button" data-math-insert=", " aria-label="{{ $en ? 'Comma separator' : 'Koma pemisah' }}" class="math-kbd-key math-kbd-key--fn">,</button>
        <button type="button" data-math-insert="1" class="math-kbd-key">1</button>
        <button type="button" data-math-insert="2" class="math-kbd-key">2</button>
        <button type="button" data-math-insert="3" class="math-kbd-key">3</button>
        <button type="button" data-math-insert="." aria-label="{{ $en ? 'Decimal point' : 'Titik desimal' }}" class="math-kbd-key math-kbd-key--fn">.</button>
        <button type="button" data-math-insert="=" aria-label="{{ $en ? 'Equals' : 'Sama dengan' }}" class="math-kbd-key math-kbd-key--fn">=</button>
    </div>

    {{-- Baris 5: Tombol Aksi & Navigasi (7 kolom sesuai referensi gambar) --}}
    <div class="grid grid-cols-7 gap-1.5">
        <button type="button" data-math-action="abc" aria-label="{{ $en ? 'Switch to letter keyboard' : 'Ganti ke keyboard huruf biasa' }}" class="math-kbd-key math-kbd-key--accent text-xs sm:text-sm">
            abc
        </button>
        <button type="button" data-math-insert="0" class="math-kbd-key">0</button>
        <button type="button" data-math-insert=" " aria-label="{{ $en ? 'Space' : 'Spasi' }}" class="math-kbd-key text-base">␣</button>
        <button type="button" data-math-action="left" aria-label="{{ $en ? 'Move cursor left' : 'Geser kursor ke kiri' }}" class="math-kbd-key math-kbd-key--accent">&lsaquo;</button>
        <button type="button" data-math-action="right" aria-label="{{ $en ? 'Move cursor right' : 'Geser kursor ke kanan' }}" class="math-kbd-key math-kbd-key--accent">&rsaquo;</button>
        <button type="button" data-math-action="backspace" aria-label="{{ $en ? 'Delete character' : 'Hapus karakter' }}" class="math-kbd-key math-kbd-key--accent">⌫</button>
        <button type="button" data-math-action="submit" aria-label="{{ $en ? 'Submit' : 'Kirim' }}" class="math-kbd-key math-kbd-key--submit">↵</button>
    </div>
</div>
