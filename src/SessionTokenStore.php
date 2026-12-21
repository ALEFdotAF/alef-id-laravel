<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel;

use Alef\AlefId\TokenSet;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Session\Session;

final class SessionTokenStore implements TokenStore
{
    public function __construct(
        private readonly Session $session,
        private readonly Config $config,
    ) {
    }

    public function get(): ?TokenSet
    {
        $tokens = $this->session->get($this->key('tokens'));

        return $tokens instanceof TokenSet ? $tokens : null;
    }

    public function put(TokenSet $tokens): void
    {
        $this->session->put($this->key('tokens'), $tokens);
    }

    public function clear(): void
    {
        $this->session->forget($this->key('tokens'));
        $this->session->forget($this->key('profile'));
    }

    private function key(string $suffix): string
    {
        return $this->config->get('alef-id.session_key', 'alef_id').'.'.$suffix;
    }
}
