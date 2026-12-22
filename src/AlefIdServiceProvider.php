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
                allowInsecureHttp: (bool) $config->get('alef-id.allow_insecure_http', false),
            );
        });

        $this->app->scoped(SessionStateStore::class);
        $this->app->alias(SessionStateStore::class, StateStoreInterface::class);
        $this->app->scoped(SessionTokenStore::class);
        $this->app->alias(SessionTokenStore::class, TokenStore::class);
        $this->app->scoped(AccountLinker::class);
        $this->app->scoped(Locale::class);
        $this->app->scoped(AlefIdClient::class, function (Application $app): AlefIdClient {
            $config = $app->make(Config::class);
            $http = $app->bound(ClientInterface::class)
                ? $app->make(ClientInterface::class)
                : new HttpClient([
                    'timeout' => (float) $config->get('alef-id.http.timeout', 10),
                    'connect_timeout' => (float) $config->get('alef-id.http.connect_timeout', 5),
                    'allow_redirects' => false,
                    'http_errors' => false,
                ]);
            $factory = $app->bound(HttpFactory::class)
                ? $app->make(HttpFactory::class)
                : new HttpFactory();

            return new AlefIdClient(
                $app->make(ClientConfig::class),
                $app->make(StateStoreInterface::class),
                $http,
                $factory,
                $factory,
            );
        });
        $this->app->scoped(AlefId::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'alef-id');

        $this->publishes([
            __DIR__.'/../config/alef-id.php' => config_path('alef-id.php'),
        ], 'alef-id-config');
        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/alef-id'),
        ], 'alef-id-lang');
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
