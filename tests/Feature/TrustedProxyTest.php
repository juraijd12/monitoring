<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/_proxy-check', fn (Request $request) => [
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
            'url' => url('/x'),
        ]);
    }

    /** @return array<string, string> */
    private function forwarded(): array
    {
        return ['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'];
    }

    public function test_the_local_cloudflare_tunnel_is_trusted(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders($this->forwarded())
            ->get('/_proxy-check')
            ->assertJson(['ip' => '203.0.113.7', 'secure' => true])
            ->assertJsonPath('url', fn (string $url) => str_starts_with($url, 'https://'));
    }

    public function test_lan_clients_cannot_spoof_forwarded_headers(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.254.50'])
            ->withHeaders($this->forwarded())
            ->get('/_proxy-check')
            ->assertJson(['ip' => '192.168.254.50', 'secure' => false]);
    }
}
