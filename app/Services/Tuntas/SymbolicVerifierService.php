<?php

namespace App\Services\Tuntas;

use Illuminate\Support\Facades\Http;

class SymbolicVerifierService
{
    public function verify(string $studentInput, string $expectedExpr, string $requiredForm, string $lang = 'id'): array
    {
        $url = rtrim(config('services.sympy.url'), '/').'/verify';
        $fallbackNote = __('Layanan verifikasi simbolik tidak merespons.', [], $lang);

        try {
            $response = Http::withHeaders([
                'X-API-KEY' => config('services.sympy.secret'),
            ])->timeout(15)->post($url, [
                'student_input' => $studentInput,
                'expected_expr' => $expectedExpr,
                'required_form' => $requiredForm,
                'lang' => $lang,
            ]);

            if ($response->failed()) {
                return [
                    'status' => 'verifier_error',
                    'is_correct' => false,
                    'diagnostic_note' => $fallbackNote,
                ];
            }

            $result = $response->json();
            if (isset($result['diagnostic_note'])) {
                $result['diagnostic_note'] = $this->localizeNote((string) $result['diagnostic_note'], $lang);
            }

            return $result;
        } catch (\Throwable $e) {
            return [
                'status' => 'verifier_error',
                'is_correct' => false,
                'diagnostic_note' => $fallbackNote,
            ];
        }
    }

    /** Layanan SymPy hanya menulis catatan dalam bahasa Indonesia dan Inggris; bahasa lain diterjemahkan di sini. */
    private function localizeNote(string $note, string $lang): string
    {
        if (in_array($lang, ['id', 'en'], true)) {
            return $note;
        }
        if (preg_match('/^Belum tepat: (-?\d+) × (-?\d+) = (-?\d+) dan \1 \+ \2 = (-?\d+)\. Kamu butuh hasil kali (-?\d+) dan hasil jumlah (-?\d+)\.$/u', $note, $m) === 1) {
            return __('Belum tepat: :a × :b = :product dan :a + :b = :sum. Kamu butuh hasil kali :target_product dan hasil jumlah :target_sum.', ['a' => $m[1], 'b' => $m[2], 'product' => $m[3], 'sum' => $m[4], 'target_product' => $m[5], 'target_sum' => $m[6]], $lang);
        }

        return match ($note) {
            'Ekspresi ekuivalen dan sudah dalam bentuk faktor.' => __('Ekspresi ekuivalen dan sudah dalam bentuk faktor.', [], $lang),
            'Nilai akar belum tepat. Cek nilai x yang membuat masing-masing kurung bernilai 0.' => __('Nilai akar belum tepat. Cek nilai x yang membuat masing-masing kurung bernilai 0.', [], $lang),
            'Belum tepat: periksa kembali langkah hitungannya.' => __('Belum tepat: periksa kembali langkah hitungannya.', [], $lang),
            'Hasil bagi bulatnya masih belum pas. Cek berapa kali pembagi masuk utuh ke bilangan awal.' => __('Hasil bagi bulatnya masih belum pas. Cek berapa kali pembagi masuk utuh ke bilangan awal.', [], $lang),
            'Hasil bagi bulatnya sudah tepat, tetapi sisanya belum cocok. Hitung selisihnya kembali.' => __('Hasil bagi bulatnya sudah tepat, tetapi sisanya belum cocok. Hitung selisihnya kembali.', [], $lang),
            'Masukan harus berupa tepat dua bilangan bulat.' => __('Masukan harus berupa tepat dua bilangan bulat.', [], $lang),
            'Tepat.' => __('Tepat.', [], $lang),
            'Tulis bentuk faktor dengan angka kecil dan pangkat 2 saja, misalnya (x - a)(x - b).' => __('Tulis bentuk faktor dengan angka kecil dan pangkat 2 saja, misalnya (x - a)(x - b).', [], $lang),
            'Ekspresi belum ekuivalen dengan bentuk kuadrat pada soal.' => __('Ekspresi belum ekuivalen dengan bentuk kuadrat pada soal.', [], $lang),
            'Ekspresi ekuivalen, tetapi belum ditulis sebagai perkalian dua faktor.' => __('Ekspresi ekuivalen, tetapi belum ditulis sebagai perkalian dua faktor.', [], $lang),
            'Masukkan kedua nilai akar persamaan.' => __('Masukkan kedua nilai akar persamaan.', [], $lang),
            'Kedua akar persamaan sudah tepat.' => __('Kedua akar persamaan sudah tepat.', [], $lang),
            'Masukkan satu nilai angka (misal 8, -3, 12.5, atau 3/2).' => __('Masukkan satu nilai angka (misal 8, -3, 12.5, atau 3/2).', [], $lang),
            'Tepat (pembagian habis tanpa sisa).' => __('Tepat (pembagian habis tanpa sisa).', [], $lang),
            'Masukan harus berupa hasil bagi dan sisa (format: hasil_bagi, sisa).' => __('Masukan harus berupa hasil bagi dan sisa (format: hasil_bagi, sisa).', [], $lang),
            'Hasil bagi dan sisa pembagian sudah tepat.' => __('Hasil bagi dan sisa pembagian sudah tepat.', [], $lang),
            'Diabaikan: bukan jawaban matematika.' => __('Diabaikan: bukan jawaban matematika.', [], $lang),
            'Format verifikasi tidak dikenali.' => __('Format verifikasi tidak dikenali.', [], $lang),
            'Pembagi tidak boleh bernilai nol.' => __('Pembagi tidak boleh bernilai nol.', [], $lang),
            'Masukkan satu nilai angka yang valid.' => __('Masukkan satu nilai angka yang valid.', [], $lang),
            'Ekspresi matematika tidak dapat dibaca.' => __('Ekspresi matematika tidak dapat dibaca.', [], $lang),
            default => $note,
        };
    }
}
