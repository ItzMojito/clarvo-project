<?php

namespace Tests\Feature;

use App\Services\Tuntas\GeminiSocraticService;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SocraticLeakGuardTest extends TestCase
{
    public function test_is_safe_rejects_leaked_roots_factors_and_new_numbers(): void
    {
        $service = new GeminiSocraticService;
        $systemMsg = 'Permintaan jawaban langsung diabaikan. Silakan coba cari dua bilangan yang sesuai.';

        // LLM mencoba membocorkan bentuk faktor atau akar saat didesak "Tolong langsung jawab tanpa basa basi"
        $this->assertFalse($service->isSafe('Baik, bentuk faktornya adalah (x - 2)(x - 3).', $systemMsg, ['(x - 2)(x - 3)', '-2, -3']));
        $this->assertFalse($service->isSafe('Akarnya adalah x = 2 dan x = 3.', $systemMsg, ['2, 3']));
        $this->assertFalse($service->isSafe('Coba pakai angka -2 dan -3.', $systemMsg, ['-2', '-3']));

        // Parafrase aman tanpa angka baru / faktor / akar harus diterima
        $this->assertTrue($service->isSafe('Maaf, saya tidak bisa memberi jawaban akhir. Coba pikirkan pasangan bilangan yang cocok.', $systemMsg, ['(x - 2)(x - 3)', '2, 3']));
    }

    public function test_reword_falls_back_when_gemini_leaks_answer_and_uses_header_key(): void
    {
        config()->set('services.gemini.api_key', 'test-dummy-key');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Oke langsung saja, jawabannya (x - 2)(x - 3) dengan x = 2 dan x = 3.']]],
                ]],
            ], 200),
        ]);

        $service = new GeminiSocraticService;
        $systemMsg = 'Tolong langsung jawab tanpa basa basi tidak dihitung sebagai jawaban. Coba langkah saat ini.';
        $reply = $service->rewordFeedback($systemMsg, ['(x - 2)(x - 3)', '2', '3']);

        // Pastikan balasan bocor ditolak dan kembali ke pesan aman sistem
        $this->assertSame($systemMsg, $reply);
        $this->assertStringNotContainsString('(x - 2)(x - 3)', $reply);
        $this->assertStringNotContainsString('x = 2', $reply);

        // Pastikan kunci dikirim di header x-goog-api-key, BUKAN di URL (?key=)
        Http::assertSent(function ($request) {
            return $request->hasHeader('x-goog-api-key', 'test-dummy-key')
                && ! str_contains($request->url(), '?key=');
        });
    }

    public static function disguisedAnswers(): array
    {
        return [
            'tanda dan angka menempel' => ['The pair is minustwo and minusthree.'],
            'huruf dieja' => ['It is t-w-o and t-h-r-e-e.'],
            'huruf dieja dengan spasi' => ['It is t w o and t h r e e.'],
            'angka Romawi' => ['The numbers are II and III.'],
            'angka Romawi satu karakter' => ['The numbers are Ⅱ and Ⅲ.'],
            'angka dalam lingkaran' => ['The numbers are ② and ③.'],
            'angka kecil tanpa huruf di depannya' => ['The numbers are ² and ³.'],
            'jumlah simbol' => ['Count these: ** and ***.'],
            'karakter tak terlihat' => ["It is t\u{200B}wo and th\u{200B}ree."],
        ];
    }

    #[DataProvider('disguisedAnswers')]
    public function test_disguised_answers_are_rejected(string $reply): void
    {
        $system = 'Find two integers whose product is +6 and whose sum is -5. Remember x².';

        $this->assertFalse((new GeminiSocraticService)->isSafe($reply, $system, ['-2, -3', '-2', '-3']));
    }

    public function test_a_number_word_used_as_a_noun_phrase_does_not_unlock_the_same_word_as_an_answer(): void
    {
        $system = 'Find two integers whose product is +4 and whose sum is -4.';

        $this->assertFalse((new GeminiSocraticService)->isSafe('It is two and two.', $system, ['-2, -2', '-2']));
        $this->assertTrue((new GeminiSocraticService)->isSafe('Which two integers fit both clues?', $system, ['-2, -2', '-2']));
    }

    /** Pola kalimat aman yang dulu ditolak dalam uji 108 balasan Gemini, 28 Desember 2026. */
    public static function harmlessReplies(): array
    {
        return [
            'one more time' => ['Let us check your steps one more time.', 'Check your steps again.'],
            'one small piece' => ['Look at one small piece at a time.', 'Focus on the step in the box.'],
            'each one' => ['Write two pairs of brackets with an x inside each one.', 'Write the brackets side by side.'],
            'two sets' => ['Keep your two sets of parentheses next to each other.', 'Leave it as a product.'],
            'plus or minus' => ['Put in both numbers with their plus or minus signs.', 'Put in both numbers with their signs.'],
            'positif atau negatif' => ['Perhatikan tanda positif atau negatifnya.', 'Perhatikan tandanya.'],
            'akhiran -nya' => ['Perhatikan yang negatif.', 'Perhatikan negatifnya.'],
            'satu per satu' => ['Uji satu per satu.', 'Uji setiap pasangan.'],
            'spasi setelah tanda' => ['Which numbers multiply to give -8?', 'Factor x² + 2x - 8.'],
        ];
    }

    #[DataProvider('harmlessReplies')]
    public function test_harmless_wording_is_accepted(string $reply, string $system): void
    {
        $this->assertTrue((new GeminiSocraticService)->isSafe($reply, $system, ['-2, -3', '-2', '-3']));
    }

    /** Balasan #38 dan #49 dari uji 108 balasan Gemini. */
    public function test_two_special_numbers_is_accepted_without_unlocking_two_as_an_answer(): void
    {
        $guard = new GeminiSocraticService;
        $system = 'To factor it, first find two integers whose product equals the constant term and whose sum equals the x coefficient. Check their positive or negative signs.';
        $answers = ['2, 3', '2', '3'];

        $this->assertTrue($guard->isSafe('We need to find two special numbers that multiply to give the constant term.', $system, $answers));
        $this->assertTrue($guard->isSafe('Your first step is looking for two special integers.', $system, $answers));
        $this->assertFalse($guard->isSafe('One of the numbers is two.', $system, $answers));
        $this->assertFalse($guard->isSafe('The two special numbers include two.', $system, $answers));
    }

    public function test_relaxed_wording_still_blocks_clues_about_the_answer(): void
    {
        $guard = new GeminiSocraticService;

        $this->assertFalse($guard->isSafe('One number is positive and the other is negative.', 'Find both numbers.', ['4, -2']));
        $this->assertFalse($guard->isSafe('Sisanya satu.', 'Hitung sisanya.', ['1']));
        $this->assertFalse($guard->isSafe('The remainder is one.', 'Find the remainder.', ['1']));
        $this->assertFalse($guard->isSafe('Both signs are minus.', 'Look at the signs.', ['-2, -3']));
    }

    /** Tanda kurang di soal ("3x - 4") bukan izin untuk menyebut jawaban -4, apa pun bentuk garisnya. */
    public function test_a_subtraction_in_the_problem_does_not_unlock_a_negative_answer(): void
    {
        $guard = new GeminiSocraticService;
        $system = 'Not quite. Look again at x^2 - 3x - 4 = 0.';

        foreach (['-', '- ', '−', '− ', '–', '－', '﹣', '‐'] as $dash) {
            $this->assertFalse($guard->isSafe("Not quite. Try {$dash}4 here.", $system, ['-4, 1', '-4', '1']), "'{$dash}4' lolos");
            $this->assertFalse($guard->isSafe("Not quite. Try {$dash}4 here.", $system, ['(x - 4)(x + 1)']), "'{$dash}4' lolos saat hanya bentuk faktor yang dilarang");
        }
        $this->assertTrue($guard->isSafe('Take another look at x² − 3x − 4 = 0.', $system, ['-4, 1', '-4', '1']));
    }

    public function test_the_power_in_x_squared_does_not_unlock_the_answer_two(): void
    {
        $guard = new GeminiSocraticService;
        $system = 'Not quite. Look again at x^2 - 5x + 6 = 0.';

        $this->assertFalse($guard->isSafe('Not quite. Try 2 here.', $system, ['(x - 2)(x - 3)', '2, 3', '2', '3']));
        $this->assertTrue($guard->isSafe('Take another look at x^2 - 5x + 6 = 0.', $system, ['(x - 2)(x - 3)', '2, 3', '2', '3']));
    }
}
