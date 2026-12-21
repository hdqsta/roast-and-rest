<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    private const FORWARDED = [
        'X-Forwarded-Host' => 'evil.example',
        'X-Forwarded-Proto' => 'https',
    ];

    public function test_forwarded_headers_from_an_unknown_client_are_ignored(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->get('/t/tidak-ada', self::FORWARDED)
            ->assertSee('Scan QR Meja')
            ->assertSee('img/logo.svg')
            ->assertDontSee('evil.example');
    }

    public function test_forwarded_headers_from_the_local_nginx_are_trusted(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/t/tidak-ada', self::FORWARDED)
            ->assertSee('Scan QR Meja')
            ->assertSee('https://evil.example/img/logo.svg', false);
    }

    public function test_trusted_proxies_can_be_extended_through_config(): void
    {
        config(['trustedproxy.proxies' => '127.0.0.1, 173.245.48.0/20']);

        $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])
            ->get('/t/tidak-ada', self::FORWARDED)
            ->assertSee('Scan QR Meja')
            ->assertSee('https://evil.example/img/logo.svg', false);
    }
}
