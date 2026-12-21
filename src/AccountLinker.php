<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel;

use Alef\AlefId\Laravel\Exceptions\AccountLinkException;
use Alef\AlefId\Laravel\Exceptions\UnlinkedIdentityException;
use Alef\AlefId\Laravel\Models\AlefAccount;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class AccountLinker
{
    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Config $config,
        private readonly Container $container,
    ) {
    }

    public function resolve(array $claims): Authenticatable
    {
        $issuer = $this->claim($claims, 'iss');
        $subject = $this->claim($claims, 'sub');
        $account = $this->find($issuer, $subject);

        if ($account !== null) {
            return $account->resolveUser();
        }

        $user = $this->auth->guard($this->guard())->user();

        if ($user === null) {
            $user = $this->provision($claims);
        }

        return $this->link($user, $issuer, $subject);
    }

    public function isLinked(Authenticatable $user, array $claims): bool
    {
        $account = $this->find($this->claim($claims, 'iss'), $this->claim($claims, 'sub'));

        return $account !== null
            && (string) $account->user_id === (string) $user->getAuthIdentifier();
    }

    public function link(Authenticatable $user, string $issuer, string $subject): Authenticatable
    {
        if ($issuer === '' || $subject === '') {
            throw new AccountLinkException('The issuer and subject must be non-empty.');
        }

        $userId = $user->getAuthIdentifier();

        if ($userId === null) {
            throw new AccountLinkException('The local account must be persisted before linking.');
        }

        try {
            return DB::transaction(function () use ($user, $userId, $issuer, $subject): Authenticatable {
                $existing = $this->find($issuer, $subject);

                if ($existing !== null) {
                    return (string) $existing->user_id === (string) $userId
                        ? $existing->resolveUser()
                        : throw new AccountLinkException('This ALEF ID identity is already linked to another local account.');
                }

                $anotherSubject = AlefAccount::query()
                    ->where('user_id', $userId)
                    ->where('issuer_hash', $this->digest($issuer))
                    ->first();

                if ($anotherSubject !== null) {
                    throw new AccountLinkException('This local account is already linked to a different ALEF ID subject.');
                }

                AlefAccount::query()->create([
                    'user_id' => $userId,
                    'issuer' => $issuer,
                    'subject' => $subject,
                    'issuer_hash' => $this->digest($issuer),
                    'subject_hash' => $this->digest($subject),
                ]);

                return $user;
            });
        } catch (QueryException $exception) {
            $existing = $this->find($issuer, $subject);

            if ($existing !== null && (string) $existing->user_id === (string) $userId) {
                return $existing->resolveUser();
            }

            throw new AccountLinkException(previous: $exception);
        }
    }

    private function provision(array $claims): Authenticatable
    {
        $provisioner = $this->config->get('alef-id.provisioner');

        if ($provisioner === null) {
            throw new UnlinkedIdentityException();
        }

        if (is_string($provisioner) && class_exists($provisioner)) {
            $provisioner = $this->container->make($provisioner);
        }

        if (! is_callable($provisioner)) {
            throw new UnexpectedValueException('The ALEF ID provisioner must be callable.');
        }

        $user = $provisioner($claims);

        if (! $user instanceof Authenticatable || $user->getAuthIdentifier() === null) {
            throw new UnexpectedValueException('The ALEF ID provisioner must return a persisted Authenticatable user.');
        }

        return $user;
    }

    private function find(string $issuer, string $subject): ?AlefAccount
    {
        $account = AlefAccount::query()
            ->where('issuer_hash', $this->digest($issuer))
            ->where('subject_hash', $this->digest($subject))
            ->first();

        if ($account === null) {
            return null;
        }

        return hash_equals($account->issuer, $issuer) && hash_equals($account->subject, $subject)
            ? $account
            : null;
    }

    private function digest(string $value): string
    {
        return hash('sha256', $value);
    }

    private function claim(array $claims, string $key): string
    {
        $value = $claims[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new AccountLinkException('The validated identity is missing a required issuer or subject.');
        }

        return $value;
    }

    private function guard(): ?string
    {
        $guard = $this->config->get('alef-id.guard');

        return is_string($guard) && $guard !== '' ? $guard : null;
    }
}
