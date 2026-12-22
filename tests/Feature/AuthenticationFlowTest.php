<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Feature;

use Alef\AlefId\Laravel\Facades\AlefId;
use Alef\AlefId\Laravel\Models\AlefAccount;
use Alef\AlefId\Laravel\Tests\Support\InteractsWithAlefId;
use Alef\AlefId\Laravel\Tests\Support\TestUser;
use Alef\AlefId\Laravel\Tests\TestCase;

final class AuthenticationFlowTest extends TestCase
{
    use InteractsWithAlefId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAlefHttp();
    }

    public function testLoginCreatesStateNonceAndS256PkceWithoutClientSecret(): void
    {
        [$location, $query] = $this->beginLogin();

        self::assertStringStartsWith('https://id.example.test/authorize?', $location);
        self::assertSame('code', $query['response_type']);
        self::assertSame('client-123', $query['client_id']);
        self::assertSame('https://app.example.test/alef-id/callback', $query['redirect_uri']);
        self::assertSame('openid profile email', $query['scope']);
        self::assertSame('S256', $query['code_challenge_method']);
        self::assertNotSame($query['code_challenge'], $query['nonce']);
        self::assertArrayNotHasKey('client_secret', $query);
        self::assertArrayNotHasKey('code_verifier', $query);
        self::assertArrayNotHasKey('access_token', $query);
        self::assertNotEmpty($query['state']);
        self::assertNotEmpty($query['nonce']);
        self::assertSame('en', $query['ui_locales']);

        $transactions = session()->get('alef_id.transactions');
        self::assertCount(1, $transactions);
        $transaction = array_values($transactions)[0];
        self::assertSame($query['code_challenge'], \Alef\AlefId\Pkce::challenge($transaction->codeVerifier));
    }

    public function testCallbackProvisionsOnlyThroughExplicitProvisionerAndStoresSessionTokens(): void
    {
        config()->set('alef-id.provisioner', function (array $claims): TestUser {
            return TestUser::query()->create([
                'name' => $claims['name'] ?? null,
                'email' => $claims['email'] ?? null,
            ]);
        });

        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce'], [
            'name' => 'ALEF User',
            'email' => 'person@example.test',
        ]);

        $response = $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'authorization-code',
            'state' => $query['state'],
        ]));

        $response->assertRedirect('/');
        $this->assertAuthenticated();
        self::assertSame('person@example.test', AlefId::user()->email);
        self::assertSame('subject-123', AlefId::tokens()->claims()['sub']);
        self::assertSame('access-token-value', AlefId::tokens()->accessToken());
        $this->assertDatabaseHas('alef_id_accounts', [
            'issuer' => 'https://id.example.test',
            'subject' => 'subject-123',
        ]);
        $tokenRequest = $this->http->requests[2];
        parse_str((string) $tokenRequest->getBody(), $body);
        self::assertSame('authorization_code', $body['grant_type']);
        self::assertSame('client-123', $body['client_id']);
        self::assertSame('https://app.example.test/alef-id/callback', $body['redirect_uri']);
        self::assertArrayNotHasKey('client_secret', $body);
        self::assertNotEmpty($body['code_verifier']);
        self::assertStringNotContainsString('access-token-value', (string) $tokenRequest->getUri());
    }

    public function testStateCannotBeReplayed(): void
    {
        config()->set('alef-id.provisioner', fn (array $claims): TestUser => TestUser::query()->create([
            'email' => $claims['email'] ?? null,
        ]));
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce']);
        $callback = '/alef-id/callback?'.http_build_query(['code' => 'code', 'state' => $query['state']]);

        $this->get($callback)->assertRedirect('/');
        $requestCount = count($this->http->requests);
        $this->get($callback)->assertRedirect('/alef-id/login');

        self::assertCount($requestCount, $this->http->requests);
        self::assertSame('ALEF ID sign-in could not be completed. Please try again.', session()->get('alef_id.error'));
    }

    public function testUnlinkedIdentityDoesNotMergeByEmail(): void
    {
        $existing = TestUser::query()->create([
            'name' => 'Existing local user',
            'email' => 'same@example.test',
        ]);
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce'], ['email' => 'same@example.test']);

        $response = $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'code',
            'state' => $query['state'],
        ]));

        $response->assertRedirect('/alef-id/login');
        $this->assertGuest();
        self::assertSame(0, AlefAccount::query()->count());
        self::assertSame(1, TestUser::query()->count());
        self::assertSame($existing->id, TestUser::query()->sole()->id);
        self::assertNull(AlefId::tokens());
    }

    public function testValidatedIdentityCanLinkTheCurrentLocalUser(): void
    {
        $user = TestUser::query()->create(['email' => 'local@example.test']);
        $this->actingAs($user);
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce'], ['email' => 'different@example.test']);

        $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'code',
            'state' => $query['state'],
        ]))->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('alef_id_accounts', [
            'user_id' => $user->id,
            'issuer' => 'https://id.example.test',
            'subject' => 'subject-123',
        ]);
    }

    public function testProfileUsesBearerHeaderAndValidatedSubject(): void
    {
        config()->set('alef-id.provisioner', fn (array $claims): TestUser => TestUser::query()->create());
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce']);
        $this->get('/alef-id/callback?'.http_build_query(['code' => 'code', 'state' => $query['state']]));

        $this->queueDiscovery();
        $this->http->queueJson(['sub' => 'subject-123', 'name' => 'ALEF User']);
        $profile = AlefId::profile();

        self::assertSame('ALEF User', $profile->claims()['name']);
        $request = end($this->http->requests);
        self::assertSame('Bearer access-token-value', $request->getHeaderLine('Authorization'));
        self::assertStringNotContainsString('access-token-value', (string) $request->getUri());
    }

    public function testRefreshRotatesTokensAndPreservesValidatedClaimsWhenIdTokenIsOmitted(): void
    {
        config()->set('alef-id.provisioner', fn (array $claims): TestUser => TestUser::query()->create());
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce'], tokenOverrides: ['expires_in' => 1]);
        $this->get('/alef-id/callback?'.http_build_query(['code' => 'code', 'state' => $query['state']]));

        $this->queueDiscovery();
        $this->http->queueJson([
            'access_token' => 'new-access-token',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ]);
        $accessToken = AlefId::accessToken();

        self::assertSame('new-access-token', $accessToken);
        self::assertSame('subject-123', AlefId::tokens()->claims()['sub']);
        self::assertSame('refresh-token-value', AlefId::tokens()->refreshToken());
        $body = $this->http->lastFormBody();
        self::assertSame('refresh_token', $body['grant_type']);
        self::assertSame('refresh-token-value', $body['refresh_token']);
        self::assertArrayNotHasKey('client_secret', $body);
    }

    public function testLogoutRevokesInRequestBodiesAndNeverPutsTokensInUrls(): void
    {
        config()->set('alef-id.provisioner', fn (array $claims): TestUser => TestUser::query()->create());
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce']);
        $this->get('/alef-id/callback?'.http_build_query(['code' => 'code', 'state' => $query['state']]));

        $this->queueDiscovery();
        $this->http->queueResponse();
        $this->http->queueResponse();
        $response = $this->post('/alef-id/logout');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        self::assertStringStartsWith('https://id.example.test/logout?', $location);
        self::assertStringNotContainsString('id_token', $location);
        self::assertStringNotContainsString('access-token-value', $location);
        self::assertStringNotContainsString('refresh-token-value', $location);
        $this->assertGuest();
        self::assertNull(AlefId::tokens());

        $revocationRequests = array_slice($this->http->requests, -2);
        foreach ($revocationRequests as $request) {
            self::assertSame('POST', $request->getMethod());
            self::assertStringNotContainsString('token-value', (string) $request->getUri());
        }
        self::assertSame('access-token-value', $this->http->lastFormBody()['token'] ?? null);
    }

    public function testOauthErrorDescriptionIsNotReflected(): void
    {
        [, $query] = $this->beginLogin();

        $response = $this->get('/alef-id/callback?'.http_build_query([
            'error' => 'access_denied',
            'error_description' => 'sensitive-upstream-description',
            'state' => $query['state'],
        ]));

        $response->assertRedirect('/alef-id/login');
        self::assertStringNotContainsString('sensitive-upstream-description', $response->headers->get('Location'));
        self::assertStringNotContainsString('sensitive-upstream-description', session()->get('alef_id.error'));
    }
}
