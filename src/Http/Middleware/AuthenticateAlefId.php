<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Http\Middleware;

use Alef\AlefId\Laravel\AccountLinker;
use Alef\AlefId\Laravel\AlefId;
use Alef\AlefId\Laravel\Locale;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class AuthenticateAlefId
{
    public function __construct(
        private readonly AlefId $alefId,
        private readonly AccountLinker $accounts,
        private readonly Locale $locale,
    ) {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $this->alefId->user();
        $tokens = $this->alefId->tokens();

        if ($user === null || $tokens === null || ! $this->accounts->isLinked($user, $tokens->claims())) {
            return $this->unauthenticated($request);
        }

        if ($this->alefId->accessToken() === null) {
            return $this->unauthenticated($request);
        }

        return $next($request);
    }

    private function unauthenticated(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => trans('alef-id::messages.unauthenticated', [], $this->locale->current($request)),
            ], 401);
        }

        if ($request->hasSession()) {
            $request->session()->put('url.intended', $request->url());
        }

        return redirect()->route('alef-id.login');
    }
}
