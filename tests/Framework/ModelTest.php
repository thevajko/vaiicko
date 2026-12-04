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

class ModelUserVisible extends ModelUser
{
    protected static ?array $visible = ['login', 'id', 'apiToken'];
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

    public function testVisibleIsAnAllowlist(): void
    {
        // only the listed properties, in the order of the model; a listed sensitive property is shown on purpose
        $this->assertSame(['id' => 1, 'login' => 'admin', 'apiToken' => 'token'], (new ModelUserVisible())->jsonSerialize());
    }

    public function testCustomHiddenIsAddedToDefault(): void
    {
        $this->assertSame(['id' => 1], (new ModelUserHideLogin())->jsonSerialize());
    }
}
