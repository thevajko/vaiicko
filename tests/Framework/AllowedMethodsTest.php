<?php

namespace Tests\Framework;

use Framework\Http\AllowedMethods;
use PHPUnit\Framework\TestCase;

class AllowedMethodsTest extends TestCase
{
    public function testMethodsAreUpperCase(): void
    {
        $this->assertSame(['POST', 'DELETE'], (new AllowedMethods('post', 'Delete'))->methods);
    }

    public function testGetAllowsHead(): void
    {
        $this->assertSame(['GET', 'HEAD'], (new AllowedMethods('GET'))->methods);
    }

    public function testAtLeastOneMethodIsRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AllowedMethods();
    }
}
