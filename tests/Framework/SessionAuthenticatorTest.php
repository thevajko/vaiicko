<?php

namespace Tests\Framework;

use Framework\Auth\SessionAuthenticator;
use Framework\Core\IIdentity;
use PHPUnit\Framework\TestCase;

class MemoryIdentity implements IIdentity
{
    public function __construct(public string $login, public string $hash)
    {
    }

    public function getId(): mixed
    {
        return $this->login;
    }

    public function getName(): string
    {
        return $this->login;
    }
}

/**
 * An authenticator with users in memory, it records the updated hashes.
 */
class MemoryAuthenticator extends SessionAuthenticator
{
    /** @var array<string, MemoryIdentity> */
    public array $users = [];
    public int $updates = 0;

    protected function findByLogin(string $login): ?IIdentity
    {
        return $this->users[$login] ?? null;
    }

    protected function getPasswordHash(IIdentity $identity): ?string
    {
        /** @var MemoryIdentity $identity */
        return $identity->hash;
    }

    protected function updatePasswordHash(IIdentity $identity, string $hash): void
    {
        /** @var MemoryIdentity $identity */
        $identity->hash = $hash;
        $this->updates++;
    }

    protected function loadIdentity(mixed $id): ?IIdentity
    {
        return $this->users[$id] ?? null;
    }
}

class SessionAuthenticatorTest extends TestCase
{
    private function authenticate(MemoryAuthenticator $auth, string $login, string $password): ?IIdentity
    {
        return (new \ReflectionMethod($auth, 'authenticate'))->invoke($auth, $login, $password);
    }

    private function authenticator(string $hash): MemoryAuthenticator
    {
        $auth = (new \ReflectionClass(MemoryAuthenticator::class))->newInstanceWithoutConstructor();
        $auth->users['jano'] = new MemoryIdentity('jano', $hash);
        return $auth;
    }

    public function testHashWithOtherCostIsReplacedAfterLogin(): void
    {
        // e.g. a hash from an older PHP version or from an SQL script: another cost than the dummy hash
        $otherCost = PASSWORD_BCRYPT_DEFAULT_COST === 10 ? 11 : 10;
        $auth = $this->authenticator(password_hash('secret', PASSWORD_BCRYPT, ['cost' => $otherCost]));

        $this->assertNull($this->authenticate($auth, 'jano', 'wrong'));
        $this->assertSame(0, $auth->updates, 'a wrong password changes nothing');

        $this->assertNotNull($this->authenticate($auth, 'jano', 'secret'));
        $this->assertSame(1, $auth->updates);
        $this->assertFalse(password_needs_rehash($auth->users['jano']->hash, PASSWORD_DEFAULT));
        $this->assertTrue(password_verify('secret', $auth->users['jano']->hash));
    }

    public function testHashWithDefaultSettingsIsKept(): void
    {
        $auth = $this->authenticator(password_hash('secret', PASSWORD_DEFAULT));
        $this->assertNotNull($this->authenticate($auth, 'jano', 'secret'));
        $this->assertSame(0, $auth->updates);
        $this->assertNull($this->authenticate($auth, 'nobody', 'secret'));
    }
}
