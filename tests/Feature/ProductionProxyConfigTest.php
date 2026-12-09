<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProductionProxyConfigTest extends TestCase
{
    public function test_trusted_proxies_and_force_https_configs_are_wired(): void
    {
        $this->assertArrayHasKey('proxies', config('trustedproxy'));
        $this->assertFalse(config('app.force_https'));

        URL::forceScheme('https');

        try {
            $this->assertStringStartsWith('https://', route('tuntas.landing'));
        } finally {
            URL::forceScheme(null);
        }
    }
}
