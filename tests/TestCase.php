<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests;

use Alef\AlefId\Laravel\AlefIdServiceProvider;
use Alef\AlefId\Laravel\Tests\Support\TestUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });

        $migration = require __DIR__.'/../database/migrations/2026_01_01_000000_create_alef_id_accounts_table.php';
        $migration->up();
    }

    protected function getPackageProviders($app): array
    {
        return [AlefIdServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('session.driver', 'array');
        $app['config']->set('auth.providers.users.model', TestUser::class);
        $app['config']->set('alef-id.issuer', 'https://id.example.test');
        $app['config']->set('alef-id.client_id', 'client-123');
        $app['config']->set('alef-id.redirect_uri', 'https://app.example.test/alef-id/callback');
        $app['config']->set('alef-id.post_logout_redirect_uri', 'https://app.example.test/signed-out');
        $app['config']->set('alef-id.user_model', TestUser::class);
    }
}
