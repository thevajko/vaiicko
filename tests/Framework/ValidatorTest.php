<?php

namespace Tests\Framework;

use Framework\Support\Validator;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    public function testValidDataPass(): void
    {
        $validator = (new Validator(['title' => 'Hello', 'price' => '12,50', 'count' => '3', 'mail' => 'a@b.sk',
            'web' => 'https://fri.uniza.sk', 'date' => '2026-12-05', 'color' => 'red', 'p' => 'x', 'p2' => 'x']))
            ->required('title')->minLength('title', 2)->maxLength('title', 5)
            ->number('price', min: 0)->integer('count', 1, 10)->email('mail')->url('web')->date('date')
            ->in('color', ['red', 'blue'])->pattern('title', '/^[A-Za-z]+$/')->same('p2', 'p');
        $this->assertTrue($validator->passes());
        $this->assertSame([], $validator->errors());
    }

    public function testErrorsPerFieldWithLabels(): void
    {
        $validator = (new Validator(['title' => '  ', 'count' => '11'], ['title' => 'Nadpis']))
            ->required('title')->maxLength('title', 1)
            ->integer('count', max: 10);
        $this->assertTrue($validator->fails());
        $this->assertSame([
            'title' => ['Pole „Nadpis“ je povinné.'],           // only the first error of a field
            'count' => ['Pole „count“ musí byť celé číslo najviac 10.'],
        ], $validator->errors());
    }

    public function testEmptyOptionalFieldIsValid(): void
    {
        $validator = (new Validator(['mail' => '']))->email('mail')->integer('missing');
        $this->assertTrue($validator->passes());
    }

    public function testDangerousOrInvalidValues(): void
    {
        $validator = (new Validator(['web' => 'javascript:alert(1)', 'date' => '2026-02-30', 'title' => ['x'],
            'color' => 'green']))
            ->url('web')->date('date')->maxLength('title', 10)->in('color', ['red']);
        $this->assertSame(['web', 'date', 'title', 'color'], array_keys($validator->errors()));
    }

    public function testDateWithNullByteFailsTheRule(): void
    {
        // DateTimeImmutable::createFromFormat() throws ValueError for a null byte, the rule must fail instead
        $validator = (new Validator(['date' => "2026-12-05\0"]))->date('date');
        $this->assertSame(['date'], array_keys($validator->errors()));
    }

    public function testAddInvalidFromFill(): void
    {
        // the fields returned by Model::fill() (value does not fit the type) are errors, one per field
        $labels = ['title' => 'Nadpis', 'published' => 'Zverejnený'];
        $validator = (new Validator(['title' => '', 'published' => 'abc'], $labels))
            ->required('title')
            ->addInvalid(['title', 'published']);
        $this->assertSame([
            'title' => ['Pole „Nadpis“ je povinné.'],
            'published' => ['Pole „Zverejnený“ má neplatnú hodnotu.'],
        ], $validator->errors());
    }

    public function testCheckAndCustomMessage(): void
    {
        $validator = (new Validator([]))->check('login', false, 'Meno už existuje (100 %).')
            ->required('name', 'Zadajte %s.');
        $this->assertSame(['login' => ['Meno už existuje (100 %).'], 'name' => ['Zadajte name.']], $validator->errors());
    }
}
