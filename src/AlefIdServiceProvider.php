<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel;

use Alef\AlefId\AlefIdClient;
use Alef\AlefId\ClientConfig;
use Alef\AlefId\Laravel\Http\Middleware\AuthenticateAlefId;
use Alef\AlefId\StateStoreInterface;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

final class AlefIdServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/alef-id.php', 'alef-id');

        $this->app->singleton(ClientConfig::class, function (Application $app): ClientConfig {
            $config = $app->make(Config::class);
            $redirectUri = $config->get('alef-id.redirect_uri');
            $postLogoutUri = $config->get('alef-id.post_logout_redirect_uri');
            $secret = $config->get('alef-id.client_secret');

            return new ClientConfig(
                issuer: (string) $config->get('alef-id.issuer'),
                clientId: (string) $config->get('alef-id.client_id'),
                redirectUris: [is_string($redirectUri) ? $redirectUri : ''],
                clientSecret: is_string($secret) && $secret !== '' ? $secret : null,
                postLogoutRedirectUris: is_string($postLogoutUri) && $postLogoutUri !== '' ? [$postLogoutUri] : [],
                clockSkewSeconds: (int) $config->get('alef-id.clock_skew', 60),
            );
        });

        $this->app->bind(ClientInterface::class, function (Application $app): ClientInterface {
            $config = $app->make(Config::class);

            return new HttpClient([
                'timeout' => (float) $config->get('alef-id.http.timeout', 10),
                'connect_timeout' => (float) $config->get('alef-id.http.connect_timeout', 5),
                'allow_redirects' => false,
                'http_errors' => false,
            ]);
        });
        $this->app->singleton(HttpFactory::class);
        $this->app->alias(HttpFactory::class, RequestFactoryInterface::class);
        $this->app->alias(HttpFactory::class, StreamFactoryInterface::class);
        $this->app->scoped(SessionStateStore::class);
        $this->app->alias(SessionStateStore::class, StateStoreInterface::class);
        $this->app->scoped(SessionTokenStore::class);
        $this->app->alias(SessionTokenStore::class, TokenStore::class);
        $this->app->scoped(AccountLinker::class);
        $this->app->scoped(AlefIdClient::class);
        $this->app->scoped(AlefId::class);
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/alef-id.php' => config_path('alef-id.php'),
        ], 'alef-id-config');
        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'alef-id-migrations');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->make(Config::class)->get('alef-id.routes.enabled', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }

        $this->app->make('router')->aliasMiddleware('alef-id.auth', AuthenticateAlefId::class);
    }
}
