<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel;

use Alef\AlefId\AuthorizationTransaction;
use Alef\AlefId\StateStoreInterface;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Session\Session;

final class SessionStateStore implements StateStoreInterface
{
    public function __construct(
        private readonly Session $session,
        private readonly Config $config,
    ) {
    }

    public function save(AuthorizationTransaction $transaction): void
    {
        $key = $this->key();
        $transactions = $this->session->get($key, []);
        $transactions[$this->stateKey($transaction->state)] = $transaction;
        $this->session->put($key, $transactions);
    }

    public function consume(string $state): ?AuthorizationTransaction
    {
        $key = $this->key();
        $stateKey = $this->stateKey($state);
        $transactions = $this->session->get($key, []);
        $transaction = $transactions[$stateKey] ?? null;

        unset($transactions[$stateKey]);
        $this->session->put($key, $transactions);

        return $transaction instanceof AuthorizationTransaction ? $transaction : null;
    }

    private function key(): string
    {
        return $this->config->get('alef-id.session_key', 'alef_id').'.transactions';
    }

    private function stateKey(string $state): string
    {
        return hash('sha256', $state);
    }
}
