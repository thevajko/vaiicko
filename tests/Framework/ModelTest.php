<?php

namespace Tests\Framework;

use Framework\Core\Model;
use Framework\DB\DefaultConventions;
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

class ModelUnion extends Model
{
    public ?int $id = null;
    public string $title = '';
    public mixed $note = null;
    public int|float $amount = 0;
    public int|string|null $code = null;
    public int|bool|null $flag = null;
    public ?\DateTimeImmutable $date = null;
    public \Countable&\ArrayAccess $both;
}

/**
 * Tests of Model that do not need the database (see ModelDatabaseTest for the others).
 */
class ModelTest extends TestCase
{
    /**
     * Runs the test with Config::$modelRequireVisible = false (all properties except the hidden ones go into JSON).
     */
    private function withoutRequiredVisible(callable $test): void
    {
        Model::configure(new DefaultConventions(), true, false);
        try {
            $test();
        } finally {
            Model::configure(new DefaultConventions(), true, true);
        }
    }

    public function testJsonWithoutVisibleIsAnError(): void
    {
        // the default: a model without the list $visible cannot be put into JSON (a new property would leak)
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('has no list of properties for JSON');
        json_encode(new ModelUser(), JSON_THROW_ON_ERROR);
    }

    public function testSensitivePropertiesAreHiddenIfVisibleIsNotRequired(): void
    {
        $this->withoutRequiredVisible(function () {
            $this->assertSame(['id' => 1, 'login' => 'admin'], (new ModelUser())->jsonSerialize());
        });
    }

    public function testVisibleIsAnAllowlist(): void
    {
        // only the listed properties, in the order of the model; a listed sensitive property is shown on purpose
        $this->assertSame(['id' => 1, 'login' => 'admin', 'apiToken' => 'token'], (new ModelUserVisible())->jsonSerialize());
    }

    public function testCustomHiddenIsAddedToDefault(): void
    {
        $this->withoutRequiredVisible(function () {
            $this->assertSame(['id' => 1], (new ModelUserHideLogin())->jsonSerialize());
        });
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
        $this->withoutRequiredVisible(function () use ($model) {
            $this->assertSame(['id' => 1, 'title' => 't'], $model->jsonSerialize());
        });
    }

    public function testFillDoesNotNeedRequest(): void
    {
        $product = new ModelProduct();
        $invalid = $product->fill(['name' => 'Pen', 'count' => '3', 'id' => '7'], ['id', 'name', 'count']);
        $this->assertSame([], $invalid);
        $this->assertSame('Pen', $product->name);
        $this->assertSame(3, $product->count);
        $this->assertNull($product->id, 'the primary key is never set');
    }

    public function testFillSetsUncheckedCheckboxToFalse(): void
    {
        // an unchecked checkbox is not sent by the browser at all
        $product = new ModelProduct();
        $product->active = true;
        $product->fill(['name' => 'Pen'], ['name', 'active']);
        $this->assertFalse($product->active);

        // a bool property that is not allowed is not changed
        $product->active = true;
        $product->fill(['name' => 'Pen'], ['name']);
        $this->assertTrue($product->active);
    }

    public function testFillRequiresAllowedFields(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('fillable');
        (new ModelProduct())->fill(['name' => 'Pen']);
    }

    public function testTextEqualToTheClassNameIsValid(): void
    {
        // fill() once marked an invalid value by the text "Framework\Core\Model", so this text was rejected
        $model = new ModelUnion();
        $this->assertSame([], $model->fill(['title' => Model::class, 'note' => Model::class], ['title', 'note']));
        $this->assertSame(Model::class, $model->title);
        $this->assertSame(Model::class, $model->note);
    }

    public function testUnionTypes(): void
    {
        $fields = ['amount', 'code', 'flag'];
        $model = new ModelUnion();
        $this->assertSame([], $model->fill(['amount' => '5', 'code' => '007', 'flag' => 'on'], $fields));
        $this->assertSame(5, $model->amount);
        $this->assertSame('007', $model->code, 'a union with string keeps the text');
        $this->assertTrue($model->flag);

        $this->assertSame([], $model->fill(['amount' => '2,5', 'code' => '', 'flag' => ''], $fields));
        $this->assertSame(2.5, $model->amount);
        $this->assertSame('', $model->code);
        $this->assertNull($model->flag, 'an empty field of a nullable union is null');

        // a value that fits no member of the union is reported, not a TypeError
        $model = new ModelUnion();
        $this->assertSame(['amount', 'flag'], $model->fill(['amount' => 'abc', 'flag' => 'abc'], $fields));
        $this->assertSame(['amount'], $model->fill(['amount' => ''], $fields));
        $this->assertSame(0, $model->amount);
    }

    public function testClassAndIntersectionTypesAreReported(): void
    {
        $model = new ModelUnion();
        $this->assertSame(['date', 'both'], $model->fill(['date' => '2026-12-05', 'both' => 'x'], ['date', 'both']));
        $this->assertNull($model->date);
    }

    public function testPrivatePropertyIsReported(): void
    {
        $model = new class extends Model {
            private ?int $id = null;
        };
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('is private');
        $model->fill([], []);
    }
}
