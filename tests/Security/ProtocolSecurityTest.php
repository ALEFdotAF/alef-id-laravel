<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Security;

use Alef\AlefId\Exception\ConfigurationException;
use Alef\AlefId\Exception\TokenValidationException;
use Alef\AlefId\Laravel\AlefId;
use Alef\AlefId\Laravel\Models\AlefAccount;
use Alef\AlefId\Laravel\Tests\Support\InteractsWithAlefId;
use Alef\AlefId\Laravel\Tests\Support\JwtKeys;
use Alef\AlefId\Laravel\Tests\Support\TestUser;
use Alef\AlefId\Laravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ProtocolSecurityTest extends TestCase
{
    use InteractsWithAlefId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAlefHttp();
        config()->set('alef-id.provisioner', fn (array $claims): TestUser => TestUser::query()->create());
    }

    #[DataProvider('invalidClaims')]
    public function testCallbackRejectsInvalidIdTokenClaims(array $claims): void
    {
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce'], $claims);

        $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'code',
            'state' => $query['state'],
        ]))->assertRedirect('/alef-id/login');

        $this->assertGuest();
        self::assertSame(0, AlefAccount::query()->count());
        self::assertNull($this->app->make(AlefId::class)->tokens());
    }

    public static function invalidClaims(): iterable
    {
        yield 'issuer' => [['iss' => 'https://attacker.example.test']];
        yield 'audience' => [['aud' => 'another-client']];
        yield 'expiry' => [['exp' => time() - 300]];
        yield 'issued in future' => [['iat' => time() + 300]];
        yield 'nonce' => [['nonce' => 'attacker-nonce']];
    }

    public function testCallbackRejectsUnknownKeyId(): void
    {
        [, $query] = $this->beginLogin();
        $this->queueDiscovery();
        $this->http->queueJson([
            'access_token' => 'access-token-value',
            'token_type' => 'Bearer',
            'id_token' => JwtKeys::encode([
                'iss' => 'https://id.example.test',
                'sub' => 'subject-123',
                'aud' => 'client-123',
                'exp' => time() + 300,
                'iat' => time(),
                'nonce' => $query['nonce'],
            ], 'unknown-key'),
        ]);
        $this->http->queueJson(['keys' => [JwtKeys::jwk()]]);

        $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'code',
            'state' => $query['state'],
        ]))->assertRedirect('/alef-id/login');

        $this->assertGuest();
    }

    public function testCallbackRejectsModifiedSignature(): void
    {
        [, $query] = $this->beginLogin();
        $idToken = JwtKeys::idToken($query['nonce']);
        $parts = explode('.', $idToken);
        $signature = $parts[2];
        $index = intdiv(strlen($signature), 2);
        $signature[$index] = $signature[$index] === 'A' ? 'B' : 'A';
        $tampered = $parts[0].'.'.$parts[1].'.'.$signature;
        $this->queueDiscovery();
        $this->http->queueJson([
            'access_token' => 'access-token-value',
            'token_type' => 'Bearer',
            'id_token' => $tampered,
        ]);
        $this->http->queueJson(['keys' => [JwtKeys::jwk()]]);

        $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'code',
            'state' => $query['state'],
        ]))->assertRedirect('/alef-id/login');

        $this->assertGuest();
    }

    public function testLoginRejectsNonExactRedirectBeforeNetworkAccess(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->app->make(AlefId::class)->login('https://app.example.test@attacker.example.test/callback');
        self::assertCount(0, $this->http->requests);
    }

    public function testUserInfoSubjectMustMatchTheSignedIdentity(): void
    {
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce']);
        $this->get('/alef-id/callback?'.http_build_query(['code' => 'code', 'state' => $query['state']]));
        $this->queueDiscovery();
        $this->http->queueJson(['sub' => 'attacker-subject']);

        $this->expectException(TokenValidationException::class);
        $this->app->make(AlefId::class)->profile();
    }

    public function testRemoteLogoutFailureStillClearsLocalAuthenticationAndTokens(): void
    {
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce']);
        $this->get('/alef-id/callback?'.http_build_query(['code' => 'code', 'state' => $query['state']]));

        $response = $this->post('/alef-id/logout');

        $response->assertRedirect('https://app.example.test/signed-out');
        $this->assertGuest();
        self::assertNull($this->app->make(AlefId::class)->tokens());
    }
}
