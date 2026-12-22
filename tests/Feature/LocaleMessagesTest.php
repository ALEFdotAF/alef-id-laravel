<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Feature;

use Alef\AlefId\Laravel\Tests\Support\InteractsWithAlefId;
use Alef\AlefId\Laravel\Tests\TestCase;
use Illuminate\Support\Facades\Route;

final class LocaleMessagesTest extends TestCase
{
    use InteractsWithAlefId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeAlefHttp();
        Route::middleware(['web', 'alef-id.auth'])->get('/protected', fn () => response()->json(['ok' => true]));
    }

    public function testJsonUnauthenticatedMessageUsesHostPashto(): void
    {
        $this->app->setLocale('ps');

        $this->getJson('/protected')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'هویت تایید نه شو.']);
    }

    public function testUnsupportedHostLanguageKeepsEnglishJsonMessage(): void
    {
        $this->app->setLocale('de');

        $this->getJson('/protected')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function testUserCanChooseDariForCallbackErrors(): void
    {
        [, $query] = $this->beginLogin();

        $this->get('/alef-id/callback?'.http_build_query([
            'error' => 'access_denied',
            'state' => $query['state'],
            'alef_locale' => 'da',
        ]))->assertRedirect('/alef-id/login');

        self::assertSame(
            'ورود با ALEF ID تکمیل نشد. لطفاً دوباره کوشش کنید.',
            session()->get('alef_id.error'),
        );
    }

    public function testLoginPassesChosenLocaleToTheProvider(): void
    {
        $this->queueDiscovery();
        $response = $this->get('/alef-id/login?alef_locale=ru')->assertRedirect();
        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

        self::assertSame('ru', $query['ui_locales']);
        self::assertSame('ru', session()->get('alef_id.locale'));
    }
}
