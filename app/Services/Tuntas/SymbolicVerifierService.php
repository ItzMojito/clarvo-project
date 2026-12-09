<?php

namespace App\Services\Tuntas;

use Illuminate\Support\Facades\Http;

class SymbolicVerifierService
{
    public function verify(string $studentInput, string $expectedExpr, string $requiredForm, string $lang = 'id'): array
    {
        $url = rtrim(config('services.sympy.url'), '/').'/verify';
        $fallbackNote = $lang === 'en'
            ? 'Symbolic verification service is not responding.'
            : 'Layanan verifikasi simbolik tidak merespons.';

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

            return $response->json();
        } catch (\Throwable $e) {
            return [
                'status' => 'verifier_error',
                'is_correct' => false,
                'diagnostic_note' => $fallbackNote,
            ];
        }
    }
}
