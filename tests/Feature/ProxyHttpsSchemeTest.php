<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProxyHttpsSchemeTest extends TestCase
{
    public function test_local_http_request_keeps_http_scheme_without_hsts(): void
    {
        $response = $this->get('http://127.0.0.1:8000/login');

        $response->assertStatus(200);
        $response->assertHeaderMissing('Strict-Transport-Security');
        $response->assertSee('http://127.0.0.1:8000/login', false);
    }

    public function test_forwarded_https_tunnel_request_generates_https_urls_and_sets_hsts(): void
    {
        $response = $this->withHeaders([
            'Host' => 'demo-preview.trycloudflare.com',
            'X-Forwarded-Host' => 'demo-preview.trycloudflare.com',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Port' => '443',
        ])->get('http://demo-preview.trycloudflare.com/login');

        $response->assertStatus(200);
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $response->assertSee('https://demo-preview.trycloudflare.com/login', false);
        $response->assertDontSee('http://demo-preview.trycloudflare.com/build/', false);
    }
}
