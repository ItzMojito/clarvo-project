<?php

namespace App\Services\Tuntas;

/** Materi singkat dan soal latihan di layar awal. Tiga soal per topik, urut dari mudah ke sulit. */
class ProblemTopics
{
    /** @return list<array{title: string, subtitle: string, idea: string, questions: list<string>}> */
    public static function all(string $lang): array
    {
        // Pembaca soal hanya mengenal kata kunci Indonesia dan Inggris.
        $id = $lang === 'id';

        return [
            [
                'title' => __('Persamaan kuadrat', [], $lang),
                'subtitle' => __('Pemfaktoran', [], $lang),
                'idea' => __('Kalau semua suku habis dibagi bilangan yang sama, bagi dulu. Lalu cari dua bilangan yang hasil kalinya sama dengan konstanta dan jumlahnya sama dengan koefisien x.', [], $lang),
                'questions' => ['x^2 - 7x + 12 = 0', 'x^2 + 2x - 15 = 0', '3x^2 - 12x + 9 = 0'],
            ],
            [
                'title' => __('Persamaan linear', [], $lang),
                'subtitle' => __('Satu variabel', [], $lang),
                'idea' => __('Kumpulkan suku x di satu sisi dan bilangan di sisi lain. Lakukan hal yang sama di kedua sisi.', [], $lang),
                'questions' => ['x + 9 = 15', '3x - 5 = 16', '5x + 2 = 3x + 14'],
            ],
            [
                'title' => __('Pembagian dan modulo', [], $lang),
                'subtitle' => __('Hasil bagi dan sisa', [], $lang),
                'idea' => __('Hitung berapa kali pembagi muat di bilangan itu. Yang tersisa adalah sisa pembagian.', [], $lang),
                'questions' => ['19 / 4', '17 mod 5', '128 mod 9'],
            ],
            [
                'title' => __('Persen', [], $lang),
                'subtitle' => __('Bagian dari seratus', [], $lang),
                'idea' => __('Persen berarti per seratus. Ubah dulu persennya menjadi pecahan, lalu kalikan dengan bilangannya.', [], $lang),
                'questions' => $id ? ['10% dari 250', '25% dari 80', '35% dari 140'] : ['10% of 250', '25% of 80', '35% of 140'],
            ],
            [
                'title' => __('Geometri dasar', [], $lang),
                'subtitle' => __('Luas dan Pythagoras', [], $lang),
                'idea' => __('Gambar bangunnya dan tulis ukuran yang diketahui. Setelah itu, pilih rumus yang cocok.', [], $lang),
                'questions' => $id
                    ? ['luas persegi panjang 8 x 5', 'luas segitiga 10 x 6', 'pythagoras 3, 4']
                    : ['rectangle area 8 x 5', 'triangle area 10 x 6', 'pythagoras 3, 4'],
            ],
            [
                'title' => __('Akar dan pangkat', [], $lang),
                'subtitle' => __('Perkalian berulang', [], $lang),
                'idea' => __('Pangkat adalah perkalian berulang. Akar kuadrat mencari bilangan yang dikalikan dengan dirinya sendiri.', [], $lang),
                'questions' => ['2^5', 'sqrt(144)', 'sqrt(1225)'],
            ],
        ];
    }
}
