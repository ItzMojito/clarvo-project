<?php

namespace Tests\Feature;

use App\Services\Tuntas\TuntasAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LanguageFilesTest extends TestCase
{
    use RefreshDatabase;

    /** Kunci yang sama diberi label "(menu)" dsb. bila satu teks Indonesia punya dua terjemahan; lang/id.json membuang labelnya. */
    private function texts(string $lang): array
    {
        return json_decode((string) file_get_contents(lang_path("{$lang}.json")), true, 512, JSON_THROW_ON_ERROR);
    }

    private function keysInCode(): array
    {
        $files = [
            ...glob(resource_path('views/*/*.blade.php')),
            ...glob(resource_path('views/*/*/*.blade.php')),
            ...glob(app_path('Services/Tuntas/*.php')),
        ];
        $keys = [];
        foreach ($files as $file) {
            preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file), $found);
            array_push($keys, ...array_map('stripslashes', $found[1]));
        }

        return array_values(array_unique($keys));
    }

    private function marks(string $text): array
    {
        preg_match_all('/:[a-z][a-z_0-9]*|<(?!\/?em>)[^>]+>/', $text, $found);
        sort($found[0]);

        return $found[0];
    }

    public function test_every_text_in_the_code_is_translated_into_every_offered_language(): void
    {
        $keys = $this->keysInCode();
        $this->assertGreaterThan(300, count($keys));

        foreach (array_diff(array_keys(TuntasAuthService::LOCALES), ['id']) as $lang) {
            $texts = $this->texts($lang);
            $this->assertSame([], array_values(array_diff($keys, array_keys($texts))), "Belum diterjemahkan di lang/{$lang}.json");
            $this->assertSame([], array_values(array_diff(array_keys($texts), $keys)), "Tidak dipakai lagi di lang/{$lang}.json");
        }
    }

    public function test_translations_keep_the_same_variables_and_tags_and_have_no_em_dash(): void
    {
        foreach (array_keys(TuntasAuthService::LOCALES) as $lang) {
            foreach ($this->texts($lang) as $key => $text) {
                $this->assertNotSame('', trim($text), "{$lang}: {$key}");
                $this->assertSame($this->marks($key), $this->marks($text), "{$lang}: {$key}");
                $this->assertStringNotContainsString("\u{2014}", $text, "{$lang}: {$key}");
            }
        }
    }

    public function test_labelled_keys_show_plain_indonesian(): void
    {
        $labelled = array_filter($this->keysInCode(), fn (string $key) => preg_match('/ \((menu|langkah|label langkah)\)$/', $key) === 1);

        $this->assertEqualsCanonicalizing(array_keys($this->texts('id')), array_values($labelled));
        $this->assertSame('Cek prasyarat', __('Cek prasyarat (label langkah)', [], 'id'));
    }

    public function test_the_page_changes_language_in_the_same_request(): void
    {
        Livewire::test('pages::tuntas.landing')
            ->assertSee('Bukan sekadar jawaban instan.')
            ->call('setLang', 'en')
            ->assertSee('Not just instant answers.')
            ->assertDontSee('Bukan sekadar jawaban instan.')
            ->call('setLang', 'id')
            ->assertSee('Bukan sekadar jawaban instan.');
    }
}
