<?php

namespace Tests\Framework;

use Framework\Core\Router;
use Framework\Http\HttpException;
use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase
{
    protected function tearDown(): void
    {
        $_GET = [];
    }

    public function testDefaultControllerAndAction(): void
    {
        $_GET = [];
        $router = new Router();
        $this->assertSame('Home', $router->getControllerName());
        $this->assertSame('index', $router->getAction());
        $this->assertSame('App\\Controllers\\HomeController', $router->getFullControllerName());
    }

    public function testControllerNamespace(): void
    {
        $_GET = ['c' => 'post'];
        $this->assertSame('My\\Controllers\\PostController', (new Router('My\\Controllers\\'))->getFullControllerName());
    }

    public function testInvalidNamesEndWith404(): void
    {
        foreach ([['c' => '../etc'], ['c' => 'home', 'a' => 'index;x'], ['c' => ['array']]] as $get) {
            $_GET = $get;
            try {
                (new Router())->processURL();
                $this->fail('No exception for ' . json_encode($get));
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getCode(), json_encode($get));
            }
        }
    }

    public function testMissingControllerEndsWith404(): void
    {
        $_GET = ['c' => 'doesNotExist'];
        $this->expectException(HttpException::class);
        $this->expectExceptionCode(404);
        (new Router())->processURL();
    }
}
