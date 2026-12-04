<?php

namespace Tests\Framework;

use Framework\Core\Model;
use Framework\Http\Request;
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

class ModelProduct extends Model
{
    public ?int $id = null;
    public ?string $name = null;
    public ?int $count = null;
    public ?float $price = null;
    public bool $active = false;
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

    public function testSetFromRequestConvertsByType(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['id' => '9', 'name' => 'Pen', 'count' => '', 'price' => '1.5', 'active' => 'on'];
        try {
            $product = new ModelProduct();
            $invalid = $product->setFromRequest(new Request(), ['id', 'name', 'count', 'price', 'active']);
            $this->assertSame([], $invalid);
            $this->assertNull($product->id, 'the primary key is never set');
            $this->assertSame('Pen', $product->name);
            $this->assertNull($product->count, 'an empty number field is null');
            $this->assertSame(1.5, $product->price);
            $this->assertTrue($product->active);

            $_POST = ['name' => ['x'], 'count' => '5abc', 'price' => 'abc', 'active' => 'maybe'];
            $product = new ModelProduct();
            $invalid = $product->setFromRequest(new Request(), ['name', 'count', 'price', 'active']);
            $this->assertSame(['name', 'count', 'price', 'active'], $invalid);
            $this->assertNull($product->name, 'an invalid value is not set');
            $this->assertNull($product->count);
        } finally {
            $_POST = [];
            unset($_SERVER['REQUEST_METHOD']);
        }
    }

    public function testSetFromRequestRejectsGet(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['name' => 'set by a link'];
        try {
            (new ModelProduct())->setFromRequest(new Request(), ['name']);
            $this->fail('No error for GET');
        } catch (\Framework\Http\HttpException $e) {
            $this->assertSame(405, $e->getCode());
        } finally {
            $_GET = [];
            unset($_SERVER['REQUEST_METHOD']);
        }
    }

    public function testSensitiveNamesInOtherForms(): void
    {
        $model = new class extends Model {
            public ?int $id = 1;
            public ?string $heslo = 'h';
            public ?string $pwdHash = 'h';
            public ?string $apiKey = 'k';
            public ?string $private_key = 'k';
            public ?string $title = 't';
        };
        $this->assertSame(['id' => 1, 'title' => 't'], $model->jsonSerialize());
    }
}
