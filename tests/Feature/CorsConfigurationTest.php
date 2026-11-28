<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsConfigurationTest extends TestCase
{
    public function test_credentialed_preflight_allows_the_configured_frontend_origin(): void
    {
        config()->set('cors.allowed_origins', ['https://tcchoice.online']);

        $response = $this->withHeaders([
            'Origin' => 'https://tcchoice.online',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'content-type',
        ])->options('/api/v1/auth/session');

        $response
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://tcchoice.online')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_preflight_never_reflects_an_untrusted_origin(): void
    {
        config()->set('cors.allowed_origins', ['https://tcchoice.online']);

        $response = $this->withHeaders([
            'Origin' => 'https://untrusted.example',
            'Access-Control-Request-Method' => 'GET',
        ])->options('/api/v1/auth/session');

        $response
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://tcchoice.online')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');

        $this->assertNotSame(
            'https://untrusted.example',
            $response->headers->get('Access-Control-Allow-Origin'),
        );
    }
}
