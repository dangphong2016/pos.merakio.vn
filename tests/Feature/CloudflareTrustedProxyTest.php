<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Production sits behind Cloudflare (proxied). These tests pin the
 * behaviour $request->ip() must have there:
 * - REMOTE_ADDR inside a Cloudflare range + XFF => client IP wins.
 * - REMOTE_ADDR outside the ranges => forwarded headers are ignored
 *   (a client must not be able to spoof its IP by sending XFF itself).
 */
class CloudflareTrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/ip', fn (Request $request) => response($request->ip()));
    }

    public function test_client_ip_wins_when_remote_is_cloudflare_edge(): void
    {
        // 104.16.0.0/13 is a Cloudflare range; 203.0.113.99 is TEST-NET-3.
        $response = $this->call(
            'GET',
            '/_test/ip',
            [],
            [],
            [],
            [
                'REMOTE_ADDR' => '104.16.5.5',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.99',
            ]
        );

        $response->assertOk()->assertContent('203.0.113.99');
    }

    public function test_forwarded_for_is_ignored_when_remote_is_not_trusted(): void
    {
        $response = $this->call(
            'GET',
            '/_test/ip',
            [],
            [],
            [],
            [
                'REMOTE_ADDR' => '198.51.100.7',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.99',
            ]
        );

        $response->assertOk()->assertContent('198.51.100.7');
    }
}
