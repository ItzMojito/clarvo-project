<?php

namespace Tests\Feature;

use App\Services\Tuntas\TuntasAuthService;
use Database\Seeders\ClassDemoSeeder;
use Database\Seeders\QuadraticCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LanguageMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('services.gemini.api_key', '');
        $this->seed(QuadraticCurriculumSeeder::class);
        $this->seed(ClassDemoSeeder::class);
    }

    public static function pages(): array
    {
        return [
            'landing' => ['tuntas.landing', null],
            'workspace' => ['tuntas.workspace', 'guest'],
            'teacher' => ['tuntas.teacher', 'teacher'],
        ];
    }

    #[DataProvider('pages')]
    public function test_every_page_offers_the_languages_in_a_menu_on_desktop_and_phone(string $route, ?string $as): void
    {
        if ($as === 'guest') {
            Livewire::test('pages::tuntas.landing')->call('startQuickIndividual');
        } elseif ($as === 'teacher') {
            app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');
        }
        session([TuntasAuthService::LOCALE_SESSION_KEY => 'en']);

        $html = $this->get(route($route))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-lang-select'));
        $this->assertSame(2, preg_match_all('/<option value="id" lang="id"\s*>\s*Indonesia\s*<\/option>/', $html));
        $this->assertSame(2, preg_match_all('/<option value="en" lang="en"\s+selected\s*>\s*English\s*<\/option>/', $html));
    }

    public function test_languages_without_a_native_speaker_check_are_marked_beta(): void
    {
        $html = (string) $this->blade('<x-language-menu />');

        foreach (['ms' => 'Melayu', 'vi' => 'Tiếng Việt', 'th' => 'ไทย'] as $code => $name) {
            $this->assertMatchesRegularExpression('/<option value="'.$code.'"[^>]*>\s*'.$name.' \(Beta\)\s*<\/option>/u', $html);
        }
        $this->assertSame(3, substr_count($html, '(Beta)'));
    }

    public function test_the_signed_in_header_keeps_the_phone_menu_on_tablets(): void
    {
        // Di lebar 768px deretan tautan lengkap keluar dari layar bersama menu bahasa dan tombol Keluar.
        $html = (string) $this->blade('<x-kawung-header />');

        $this->assertStringNotContainsString('md:hidden', $html);
        $this->assertStringNotContainsString('md:flex', $html);
        $this->assertStringContainsString('lg:hidden', $html);
        $this->assertStringContainsString('lg:flex', $html);
    }

    #[DataProvider('components')]
    public function test_choosing_a_language_is_remembered_and_unknown_ones_fall_back_to_indonesian(string $component): void
    {
        app(TuntasAuthService::class)->loginTeacher('guru@tuntas.local', 'tuntas123');

        Livewire::test($component)
            ->call('setLang', 'en')
            ->assertSet('lang', 'en')
            ->assertDispatched('clarvo-locale', lang: 'en')
            ->call('setLang', 'xx')
            ->assertSet('lang', 'id');

        $this->assertSame('id', session(TuntasAuthService::LOCALE_SESSION_KEY));
    }

    public static function components(): array
    {
        return [
            'landing' => ['pages::tuntas.landing'],
            'workspace' => ['pages::tuntas.workspace'],
            'teacher' => ['pages::tuntas.teacher'],
        ];
    }
}
