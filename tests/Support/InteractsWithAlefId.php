<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Support;

use Psr\Http\Client\ClientInterface;

trait InteractsWithAlefId
{
    private TestHttpClient $http;

    private function fakeAlefHttp(): TestHttpClient
    {
        $this->http = new TestHttpClient();
        $this->app->instance(ClientInterface::class, $this->http);

        return $this->http;
    }

    private function queueDiscovery(): void
    {
        $this->http->queueJson([
            'issuer' => 'https://id.example.test',
            'authorization_endpoint' => 'https://id.example.test/authorize',
            'token_endpoint' => 'https://id.example.test/token',
            'jwks_uri' => 'https://id.example.test/jwks',
            'userinfo_endpoint' => 'https://id.example.test/userinfo',
            'revocation_endpoint' => 'https://id.example.test/revoke',
            'end_session_endpoint' => 'https://id.example.test/logout',
            'code_challenge_methods_supported' => ['S256'],
        ]);
    }

    private function beginLogin(): array
    {
        $this->queueDiscovery();
        $response = $this->get('/alef-id/login')->assertRedirect();
        $location = $response->headers->get('Location');
        self::assertIsString($location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return [$location, $query];
    }

    private function queueSuccessfulCallback(string $nonce, array $claims = [], array $tokenOverrides = []): void
    {
        $this->queueDiscovery();
        $this->http->queueJson([
            'access_token' => 'access-token-value',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'refresh_token' => 'refresh-token-value',
            'id_token' => JwtKeys::idToken($nonce, $claims),
            ...$tokenOverrides,
        ]);
        $this->http->queueJson(['keys' => [JwtKeys::jwk()]]);
    }
}
