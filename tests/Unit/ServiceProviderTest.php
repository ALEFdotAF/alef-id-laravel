<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Unit;

use Alef\AlefId\ClientConfig;
use Alef\AlefId\Laravel\AlefId;
use Alef\AlefId\Laravel\AlefIdServiceProvider;
use Alef\AlefId\Laravel\SessionStateStore;
use Alef\AlefId\Laravel\SessionTokenStore;
use Alef\AlefId\Laravel\Tests\TestCase;
use Alef\AlefId\StateStoreInterface;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class ServiceProviderTest extends TestCase
{
    public function testPublicClientAndSessionIntegrationsAreRegistered(): void
    {
        self::assertTrue($this->app->make(ClientConfig::class)->isPublic());
        self::assertInstanceOf(SessionStateStore::class, $this->app->make(StateStoreInterface::class));
        self::assertInstanceOf(SessionTokenStore::class, $this->app->make(\Alef\AlefId\Laravel\TokenStore::class));
        self::assertSame($this->app->make(AlefId::class), $this->app->make(AlefId::class));
    }

    public function testExpectedRoutesAndMiddlewareAreRegistered(): void
    {
        self::assertSame('GET', Route::getRoutes()->getByName('alef-id.login')->methods()[0]);
        self::assertSame('GET', Route::getRoutes()->getByName('alef-id.callback')->methods()[0]);
        self::assertSame('POST', Route::getRoutes()->getByName('alef-id.logout')->methods()[0]);
        self::assertTrue(Route::has('alef-id.login'));
        self::assertSame(
            \Alef\AlefId\Laravel\Http\Middleware\AuthenticateAlefId::class,
            Route::getMiddleware()['alef-id.auth'] ?? null,
        );
    }

    public function testConfigAndMigrationArePublishable(): void
    {
        $config = ServiceProvider::pathsToPublish(AlefIdServiceProvider::class, 'alef-id-config');
        $migrations = ServiceProvider::pathsToPublish(AlefIdServiceProvider::class, 'alef-id-migrations');

        $lang = ServiceProvider::pathsToPublish(AlefIdServiceProvider::class, 'alef-id-lang');

        self::assertNotSame([], $config);
        self::assertNotSame([], $migrations);
        self::assertNotSame([], $lang);
        self::assertFileExists(array_key_first($config));
        self::assertDirectoryExists(array_key_first($migrations));
        self::assertDirectoryExists(array_key_first($lang));
    }
}
