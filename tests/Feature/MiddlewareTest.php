<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Feature;

use Alef\AlefId\Laravel\AccountLinker;
use Alef\AlefId\Laravel\Tests\Support\InteractsWithAlefId;
use Alef\AlefId\Laravel\Tests\Support\TestUser;
use Alef\AlefId\Laravel\Tests\TestCase;
use Alef\AlefId\Laravel\TokenStore;
use Alef\AlefId\TokenSet;
use Illuminate\Support\Facades\Route;

final class MiddlewareTest extends TestCase
{
    use InteractsWithAlefId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAlefHttp();
        Route::middleware(['web', 'alef-id.auth'])->get('/protected', fn () => response()->json(['ok' => true]));
    }

    public function testGuestIsRedirectedWithoutCopyingQueryCredentialsIntoIntendedUrl(): void
    {
        $response = $this->get('/protected?access_token=must-not-be-copied&next=ignored');

        $response->assertRedirect('/alef-id/login');
        self::assertSame('http://localhost/protected', session()->get('url.intended'));
        self::assertStringNotContainsString('must-not-be-copied', session()->get('url.intended'));
    }

    public function testJsonGuestReceivesGenericUnauthorizedResponse(): void
    {
        $this->getJson('/protected')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function testLocalLoginAloneDoesNotPassAlefMiddleware(): void
    {
        $this->actingAs(TestUser::query()->create());

        $this->get('/protected')->assertRedirect('/alef-id/login');
    }

    public function testLinkedUserWithValidSessionTokensPasses(): void
    {
        $user = TestUser::query()->create();
        $this->actingAs($user);
        $this->app->make(AccountLinker::class)->link($user, 'https://id.example.test', 'subject-123');
        $this->app->make(TokenStore::class)->put($this->tokens());

        $this->get('/protected')->assertOk()->assertExactJson(['ok' => true]);
    }

    public function testSessionTokensCannotAuthorizeAnotherLocalAccount(): void
    {
        $owner = TestUser::query()->create();
        $attacker = TestUser::query()->create();
        $this->app->make(AccountLinker::class)->link($owner, 'https://id.example.test', 'subject-123');
        $this->actingAs($attacker);
        $this->app->make(TokenStore::class)->put($this->tokens());

        $this->get('/protected')->assertRedirect('/alef-id/login');
    }

    public function testExpiredTokenWithoutRefreshTokenIsRejected(): void
    {
        $user = TestUser::query()->create();
        $this->actingAs($user);
        $this->app->make(AccountLinker::class)->link($user, 'https://id.example.test', 'subject-123');
        $this->app->make(TokenStore::class)->put($this->tokens(['expires_in' => 1], time() - 10));

        $this->get('/protected')->assertRedirect('/alef-id/login');
        self::assertCount(0, $this->http->requests);
    }

    private function tokens(array $overrides = [], ?int $now = null): TokenSet
    {
        return TokenSet::fromArray([
            'access_token' => 'access-token-value',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            ...$overrides,
        ], [
            'iss' => 'https://id.example.test',
            'sub' => 'subject-123',
        ], $now);
    }
}
