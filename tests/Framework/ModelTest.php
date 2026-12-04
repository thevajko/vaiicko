<?php

namespace Tests\Framework;

use Framework\Core\Model;
use PHPUnit\Framework\TestCase;

class ModelUser extends Model
{
    public ?int $id = 1;
    public ?string $login = 'admin';
    public ?string $password = 'hash';
    public ?string $apiToken = 'token';
    public ?string $clientSecret = 'secret';
}

class ModelUserShowAll extends ModelUser
{
    protected static ?array $hidden = [];
}

class ModelUserHideLogin extends ModelUser
{
    protected static ?array $hidden = ['login'];
}

/**
 * Tests of Model that do not need the database (see ModelDatabaseTest for the others).
 */
class ModelTest extends TestCase
{
    public function testSensitivePropertiesAreHiddenByDefault(): void
    {
        $this->assertSame(['id' => 1, 'login' => 'admin'], (new ModelUser())->jsonSerialize());
    }

    public function testEmptyHiddenShowsAll(): void
    {
        $this->assertSame(['id' => 1, 'login' => 'admin', 'password' => 'hash', 'apiToken' => 'token', 'clientSecret' => 'secret'],
            (new ModelUserShowAll())->jsonSerialize());
    }

    public function testCustomHiddenReplacesDefault(): void
    {
        $this->assertSame(['id' => 1, 'password' => 'hash', 'apiToken' => 'token', 'clientSecret' => 'secret'],
            (new ModelUserHideLogin())->jsonSerialize());
    }
}
