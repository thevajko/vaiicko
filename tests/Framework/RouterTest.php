<?php

namespace Tests\Framework;

use Framework\Core\BaseController;
use Framework\Core\Router;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Responses\Response;
use Framework\Http\Responses\ViewResponse;
use PHPUnit\Framework\TestCase;

/** A controller for the tests of the actions. */
class RouterFixtureController extends BaseController
{
    public function index(Request $request): Response
    {
        throw new \LogicException('not called');
    }

    public function show(Request $request): ViewResponse
    {
        throw new \LogicException('not called');
    }

    public function helper(): string
    {
        return 'not an action';
    }

    public function untyped(Request $request)
    {
        return null;
    }
}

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

    public function testOnlyMethodsReturningResponseAreActions(): void
    {
        foreach (['index' => true, 'show' => true, 'helper' => false, 'untyped' => false, 'authorize' => false] as $action => $isAction) {
            $_GET = ['c' => 'routerFixture', 'a' => $action];
            try {
                (new Router('Tests\\Framework\\'))->processURL();
                $this->assertTrue($isAction, "$action must not be an action");
            } catch (HttpException $e) {
                $this->assertFalse($isAction, "$action must be an action");
                $this->assertSame(404, $e->getCode());
            }
        }
    }

    public function testAllowedMethodsAttribute(): void
    {
        $this->assertSame(['POST'], Router::allowedMethodsOf(\Tests\Framework\Fixtures\WithImportController::class, 'delete'));
        $this->assertNull(Router::allowedMethodsOf(\Tests\Framework\Fixtures\WithImportController::class, 'index'));
    }

    public function testAllowedMethodsWithoutImportIsAnError(): void
    {
        // Without "use Framework\Http\AllowedMethods;" the restriction would be silently ignored (GET without CSRF)
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('use Framework\Http\AllowedMethods;');
        Router::allowedMethodsOf(\Tests\Framework\Fixtures\NoImportController::class, 'delete');
    }

    public function testWrongLetterCaseOfControllerEndsWith404(): void
    {
        // PHP and Windows ignore the letter case, a Linux server does not: the same 404 everywhere
        $_GET = ['c' => 'routerfixture'];
        try {
            (new Router('Tests\\Framework\\'))->processURL();
            $this->fail('No exception for a wrong letter case');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getCode());
            $this->assertStringContainsString('RouterFixtureController', $e->getPrevious()->getMessage());
        }
    }
}
