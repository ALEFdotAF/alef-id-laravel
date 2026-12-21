<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel;

use Alef\AlefId\TokenSet;

interface TokenStore
{
    public function get(): ?TokenSet;

    public function put(TokenSet $tokens): void;

    public function clear(): void;
}
