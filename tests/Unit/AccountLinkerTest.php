<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Unit;

use Alef\AlefId\Laravel\AccountLinker;
use Alef\AlefId\Laravel\Exceptions\AccountLinkException;
use Alef\AlefId\Laravel\Exceptions\UnlinkedIdentityException;
use Alef\AlefId\Laravel\Models\AlefAccount;
use Alef\AlefId\Laravel\Tests\Support\TestUser;
use Alef\AlefId\Laravel\Tests\TestCase;

final class AccountLinkerTest extends TestCase
{
    public function testIssuerAndSubjectResolveTheSameUserAcrossLogins(): void
    {
        $user = TestUser::query()->create(['email' => 'first@example.test']);
        $linker = $this->app->make(AccountLinker::class);
        $linker->link($user, 'https://id.example.test', 'subject-123');
        auth()->logout();

        $resolved = $linker->resolve([
            'iss' => 'https://id.example.test',
            'sub' => 'subject-123',
            'email' => 'changed@example.test',
        ]);

        self::assertTrue($resolved->is($user));
        self::assertSame(1, TestUser::query()->count());
        self::assertSame('first@example.test', $user->fresh()->email);
    }

    public function testSameSubjectAtAnotherIssuerGetsAnIndependentLink(): void
    {
        $user = TestUser::query()->create();
        $linker = $this->app->make(AccountLinker::class);
        $linker->link($user, 'https://id.example.test', 'shared-subject');
        $linker->link($user, 'https://other-id.example.test', 'shared-subject');

        self::assertSame(2, AlefAccount::query()->where('user_id', $user->id)->count());
    }

    public function testIdentityAlreadyLinkedToAnotherUserCannotBeTakenOver(): void
    {
        $first = TestUser::query()->create();
        $second = TestUser::query()->create();
        $linker = $this->app->make(AccountLinker::class);
        $linker->link($first, 'https://id.example.test', 'subject-123');

        $this->expectException(AccountLinkException::class);
        $linker->link($second, 'https://id.example.test', 'subject-123');
    }

    public function testOneUserCannotLinkTwoSubjectsAtTheSameIssuer(): void
    {
        $user = TestUser::query()->create();
        $linker = $this->app->make(AccountLinker::class);
        $linker->link($user, 'https://id.example.test', 'subject-123');

        $this->expectException(AccountLinkException::class);
        $linker->link($user, 'https://id.example.test', 'subject-456');
    }

    public function testIssuerAndSubjectMatchingIsCaseSensitive(): void
    {
        $first = TestUser::query()->create();
        $second = TestUser::query()->create();
        $linker = $this->app->make(AccountLinker::class);
        $linker->link($first, 'https://id.example.test', 'CaseSensitiveSubject');
        $linker->link($second, 'https://id.example.test', 'casesensitivesubject');

        self::assertSame(2, AlefAccount::query()->count());
        self::assertTrue($linker->isLinked($first, [
            'iss' => 'https://id.example.test',
            'sub' => 'CaseSensitiveSubject',
        ]));
        self::assertFalse($linker->isLinked($first, [
            'iss' => 'https://id.example.test',
            'sub' => 'casesensitivesubject',
        ]));
    }

    public function testMissingLinkFailsClosedWithoutProvisioner(): void
    {
        TestUser::query()->create(['email' => 'existing@example.test']);

        $this->expectException(UnlinkedIdentityException::class);
        $this->app->make(AccountLinker::class)->resolve([
            'iss' => 'https://id.example.test',
            'sub' => 'subject-123',
            'email' => 'existing@example.test',
        ]);
    }

    public function testProvisionerMustReturnPersistedAuthenticatable(): void
    {
        config()->set('alef-id.provisioner', fn (): TestUser => new TestUser());

        $this->expectException(\UnexpectedValueException::class);
        $this->app->make(AccountLinker::class)->resolve([
            'iss' => 'https://id.example.test',
            'sub' => 'subject-123',
        ]);
    }

    public function testValidatedClaimsCannotMissIssuerOrSubject(): void
    {
        $this->expectException(AccountLinkException::class);
        $this->app->make(AccountLinker::class)->resolve(['sub' => 'subject-123']);
    }
}
