<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Unit;

use Alef\AlefId\AuthorizationTransaction;
use Alef\AlefId\Laravel\SessionStateStore;
use Alef\AlefId\Laravel\TokenStore;
use Alef\AlefId\Laravel\Tests\TestCase;
use Alef\AlefId\TokenSet;

final class SessionStoresTest extends TestCase
{
    public function testAuthorizationStateIsStoredInSessionAndConsumedOnce(): void
    {
        $store = $this->app->make(SessionStateStore::class);
        $transaction = new AuthorizationTransaction(
            'state-value',
            'nonce-value',
            str_repeat('a', 43),
            'https://app.example.test/alef-id/callback',
            time() + 300,
        );
        $store->save($transaction);

        self::assertSame($transaction, $store->consume('state-value'));
        self::assertNull($store->consume('state-value'));
        self::assertSame([], session()->get('alef_id.transactions'));
        self::assertArrayNotHasKey('state-value', session()->all());
    }

    public function testTokensAreSessionOnlyAndDebugOutputIsRedacted(): void
    {
        $tokens = TokenSet::fromArray([
            'access_token' => 'sensitive-access-token',
            'refresh_token' => 'sensitive-refresh-token',
            'id_token' => 'sensitive-id-token',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ], ['iss' => 'https://id.example.test', 'sub' => 'subject-123']);
        $store = $this->app->make(TokenStore::class);
        $store->put($tokens);

        self::assertSame($tokens, $store->get());
        $debug = print_r($store->get(), true);
        self::assertStringNotContainsString('sensitive-access-token', $debug);
        self::assertStringNotContainsString('sensitive-refresh-token', $debug);
        self::assertStringNotContainsString('sensitive-id-token', $debug);

        $store->clear();
        self::assertNull($store->get());
    }
}
