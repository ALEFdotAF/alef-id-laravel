<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Security;

use Alef\AlefId\Laravel\AccountLinker;
use Alef\AlefId\Laravel\Tests\Support\InteractsWithAlefId;
use Alef\AlefId\Laravel\Tests\Support\TestUser;
use Alef\AlefId\Laravel\Tests\TestCase;
use Alef\AlefId\Laravel\TokenStore;
use Alef\AlefId\TokenSet;
use Illuminate\Support\Facades\Route;

final class RedirectAndRefreshTest extends TestCase
{
    use InteractsWithAlefId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAlefHttp();
        config()->set('alef-id.provisioner', fn (array $claims): TestUser => TestUser::query()->create());
        Route::middleware(['web', 'alef-id.auth'])->get('/protected', fn () => response('ok'));
    }

    public function testCallbackDoesNotFollowAnExternalIntendedUrl(): void
    {
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce']);
        $this->withSession(['url.intended' => 'https://evil.example.test/phish']);

        $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'code',
            'state' => $query['state'],
        ]))->assertRedirect('/');
    }

    public function testCallbackDoesNotFollowAProtocolRelativeIntendedUrl(): void
    {
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce']);
        $this->withSession(['url.intended' => '//evil.example.test/phish']);

        $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'code',
            'state' => $query['state'],
        ]))->assertRedirect('/');
    }

    public function testCallbackFollowsASameOriginIntendedUrl(): void
    {
        $this->get('/protected')->assertRedirect('/alef-id/login');
        [, $query] = $this->beginLogin();
        $this->queueSuccessfulCallback($query['nonce']);

        $this->get('/alef-id/callback?'.http_build_query([
            'code' => 'code',
            'state' => $query['state'],
        ]))->assertRedirect('http://localhost/protected');
    }

    public function testFailedRefreshRejectsTheProtectedRouteWithoutAServerError(): void
    {
        $user = TestUser::query()->create();
        $this->actingAs($user);
        $this->app->make(AccountLinker::class)->link($user, 'https://id.example.test', 'subject-123');
        $this->app->make(TokenStore::class)->put(TokenSet::fromArray([
            'access_token' => 'access-token-value',
            'refresh_token' => 'refresh-token-value',
            'token_type' => 'Bearer',
            'expires_in' => 1,
        ], [
            'iss' => 'https://id.example.test',
            'sub' => 'subject-123',
        ], time() - 10));

        $this->queueDiscovery();
        $this->http->queueJson(['error' => 'invalid_grant'], 400);

        $this->get('/protected')->assertRedirect('/alef-id/login');
        self::assertNull($this->app->make(TokenStore::class)->get());
    }
}
