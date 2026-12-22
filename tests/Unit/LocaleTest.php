<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Unit;

use Alef\AlefId\Laravel\Locale;
use Alef\AlefId\Laravel\Tests\TestCase;
use Illuminate\Http\Request;

final class LocaleTest extends TestCase
{
    public function testHostLanguageIsUsedWhenSupported(): void
    {
        $this->app->setLocale('ps');

        self::assertSame('ps', $this->app->make(Locale::class)->current());
        self::assertTrue($this->app->make(Locale::class)->isRtl());
    }

    public function testUnsupportedHostLanguageFallsBackToEnglish(): void
    {
        $this->app->setLocale('fr');

        self::assertSame('en', $this->app->make(Locale::class)->current());
        self::assertFalse($this->app->make(Locale::class)->isRtl('en'));
    }

    public function testConfiguredLocaleOverridesHostLanguage(): void
    {
        $this->app->setLocale('en');
        config()->set('alef-id.locale', 'ru');

        self::assertSame('ru', $this->app->make(Locale::class)->current());
    }

    public function testExplicitRequestChoiceOverridesConfiguration(): void
    {
        config()->set('alef-id.locale', 'ru');
        $request = Request::create('/alef-id/login', 'GET', ['alef_locale' => 'zh-CN']);

        self::assertSame('zh-CN', $this->app->make(Locale::class)->current($request));
    }

    public function testDariAndPashtoAreRtl(): void
    {
        $locale = $this->app->make(Locale::class);

        self::assertTrue($locale->isRtl('da'));
        self::assertTrue($locale->isRtl('ps'));
        self::assertFalse($locale->isRtl('zh-CN'));
        self::assertSame('zh-CN', $locale->normalize('zh_CN'));
        self::assertNull($locale->normalize('de'));
    }
}
