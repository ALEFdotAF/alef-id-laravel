<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel;

use Alef\AlefId\AlefIdClient;
use Alef\AlefId\Exception\AlefIdException;
use Alef\AlefId\TokenSet;
use Alef\AlefId\UserInfo;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

final class AlefId
{
    public function __construct(
        private readonly AlefIdClient $client,
        private readonly AccountLinker $accounts,
        private readonly TokenStore $tokens,
        private readonly AuthFactory $auth,
        private readonly Session $session,
        private readonly Config $config,
        private readonly Locale $locale,
    ) {
    }

    public function login(?string $redirectUri = null): RedirectResponse
    {
        $locale = $this->locale->rememberFromRequest();
        $request = $this->client->createAuthorizationRequest(
            redirectUri: $redirectUri,
            scopes: $this->scopes(),
            parameters: ['ui_locales' => $locale],
        );

        return new RedirectResponse($request->authorizationUrl);
    }

    public function callback(array $parameters): Authenticatable
    {
        $tokens = $this->client->handleCallback($parameters);
        $user = $this->accounts->resolve($tokens->claims());

        $this->tokens->put($tokens);
        $this->guard()->login($user);
        $this->session->regenerate(true);

        return $user;
    }

    public function user(): ?Authenticatable
    {
        return $this->guard()->user();
    }

    public function tokens(): ?TokenSet
    {
        return $this->tokens->get();
    }

    public function accessToken(): ?string
    {
        $tokens = $this->tokens->get();

        if ($tokens === null) {
            return null;
        }

        if ($tokens->expiresAt() !== null && $tokens->expiresAt() <= time() + 30) {
            $expired = $tokens->expiresAt() <= time();

            if ($expired || $tokens->refreshToken() !== null) {
                try {
                    $tokens = $this->refresh();
                } catch (AlefIdException $exception) {
                    $this->logRemoteFailure('ALEF ID access token refresh failed.', $exception);

                    if ($expired) {
                        $this->tokens->clear();

                        return null;
                    }
                }
            }
        }

        return $tokens?->accessToken();
    }

    public function refresh(): ?TokenSet
    {
        $current = $this->tokens->get();
        $refreshToken = $current?->refreshToken();

        if ($current === null || $refreshToken === null) {
            return null;
        }

        $refreshed = $this->client->refresh($refreshToken);

        if ($refreshed->claims() === []) {
            $response = [
                'access_token' => $refreshed->accessToken(),
                'token_type' => $refreshed->tokenType(),
                'refresh_token' => $refreshed->refreshToken(),
                'id_token' => $refreshed->idToken(),
                'scope' => $refreshed->scope(),
            ];

            if ($refreshed->expiresAt() !== null) {
                $response['expires_in'] = max(1, $refreshed->expiresAt() - time());
            }

            $refreshed = TokenSet::fromArray($response, $current->claims());
        }

        $this->tokens->put($refreshed);

        return $refreshed;
    }

    public function profile(): ?UserInfo
    {
        $tokens = $this->tokens->get();
        $accessToken = $this->accessToken();
        $subject = $tokens?->claims()['sub'] ?? null;

        if ($tokens === null || $accessToken === null || ! is_string($subject) || $subject === '') {
            return null;
        }

        return $this->client->userInfo($accessToken, $subject);
    }

    public function logout(): ?string
    {
        $tokens = $this->tokens->get();
        $postLogout = $this->config->get('alef-id.post_logout_redirect_uri');
        $logoutUrl = null;
        $logoutState = null;

        try {
            $metadata = $this->client->discover();

            foreach ([
                [$tokens?->refreshToken(), 'refresh_token'],
                [$tokens?->accessToken(), 'access_token'],
            ] as [$token, $hint]) {
                if (! is_string($token) || $token === '') {
                    continue;
                }

                try {
                    $this->client->revoke($token, $hint, $metadata);
                } catch (Throwable $exception) {
                    $this->logRemoteFailure('Token revocation failed during ALEF ID logout.', $exception);
                }
            }

            if (is_string($postLogout) && $postLogout !== '') {
                $logoutState = bin2hex(random_bytes(32));
                $logoutUrl = $this->client->createLogoutUrl($postLogout, $logoutState, $metadata);
            }
        } catch (Throwable $exception) {
            $this->logRemoteFailure('Remote ALEF ID logout could not be initialized.', $exception);
        }

        $this->tokens->clear();
        $this->guard()->logout();
        $this->session->invalidate();
        $this->session->regenerateToken();

        if ($logoutState !== null) {
            $this->session->put($this->key('logout_state'), $logoutState);
        }

        return $logoutUrl;
    }

    public function guard(): StatefulGuard
    {
        $guard = $this->config->get('alef-id.guard');
        $guard = $this->auth->guard(is_string($guard) && $guard !== '' ? $guard : null);

        if (! $guard instanceof StatefulGuard) {
            throw new \UnexpectedValueException('The configured ALEF ID guard must support session login and logout.');
        }

        return $guard;
    }

    public function locale(): Locale
    {
        return $this->locale;
    }

    private function scopes(): array
    {
        $scopes = $this->config->get('alef-id.scopes', ['openid', 'profile', 'email']);

        return is_array($scopes) ? array_values($scopes) : ['openid', 'profile', 'email'];
    }

    private function key(string $suffix): string
    {
        return $this->config->get('alef-id.session_key', 'alef_id').'.'.$suffix;
    }

    private function logRemoteFailure(string $message, Throwable $exception): void
    {
        Log::warning($message, ['exception' => $exception::class]);
    }
}
