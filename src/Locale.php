<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;

final class Locale
{
    public const SUPPORTED = ['en', 'ps', 'da', 'ru', 'zh-CN'];

    public const RTL = ['ps', 'da'];

    public function __construct(
        private readonly Application $app,
        private readonly Config $config,
    ) {
    }

    public function current(?Request $request = null): string
    {
        $request ??= $this->request();

        foreach ([
            $this->explicitChoice($request),
            $this->configured(),
            $this->hostLanguage(),
        ] as $candidate) {
            $normalized = $this->normalize($candidate);

            if ($normalized !== null) {
                return $normalized;
            }
        }

        return 'en';
    }

    public function isRtl(?string $locale = null): bool
    {
        return in_array($locale ?? $this->current(), self::RTL, true);
    }

    public function rememberFromRequest(?Request $request = null): string
    {
        $request ??= $this->request();
        $locale = $this->current($request);

        if ($request !== null && $request->hasSession()) {
            $choice = $this->normalize($this->rawChoice($request));

            if ($choice !== null) {
                $request->session()->put($this->sessionKey(), $choice);
            }
        }

        return $locale;
    }

    public function normalize(mixed $locale): ?string
    {
        if (! is_string($locale) || $locale === '') {
            return null;
        }

        $value = str_replace('_', '-', trim($locale));
        $lower = strtolower($value);

        if (in_array($lower, ['zh-cn', 'zh-hans', 'zh-hans-cn'], true)) {
            return 'zh-CN';
        }

        $primary = strtolower(explode('-', $value, 2)[0]);

        return in_array($primary, ['en', 'ps', 'da', 'ru'], true) ? $primary : null;
    }

    private function explicitChoice(?Request $request): mixed
    {
        if ($request === null) {
            return null;
        }

        $fromRequest = $this->rawChoice($request);

        if ($this->normalize($fromRequest) !== null) {
            return $fromRequest;
        }

        if ($request->hasSession()) {
            return $request->session()->get($this->sessionKey());
        }

        return null;
    }

    private function rawChoice(Request $request): mixed
    {
        foreach (['alef_locale', 'locale', 'lang'] as $key) {
            $value = $request->query($key, $request->input($key));

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function configured(): mixed
    {
        return $this->config->get('alef-id.locale');
    }

    private function hostLanguage(): mixed
    {
        return $this->app->getLocale();
    }

    private function request(): ?Request
    {
        if (! $this->app->bound('request')) {
            return null;
        }

        $request = $this->app->make('request');

        return $request instanceof Request ? $request : null;
    }

    private function sessionKey(): string
    {
        return $this->config->get('alef-id.session_key', 'alef_id').'.locale';
    }
}
