<?php

namespace Tests\Framework;

use Framework\Core\App;
use Framework\Http\Responses\ViewResponse;
use PHPUnit\Framework\TestCase;

class ViewResponseTest extends TestCase
{
    public function testReservedNameInDataIsAnError(): void
    {
        // ['user' => ...] would be silently replaced by the logged-in user, so it is an error
        $app = (new \ReflectionClass(App::class))->newInstanceWithoutConstructor();
        $response = new ViewResponse($app, 'Home/index', ['user' => 'someone else']);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"user"');
        (new \ReflectionMethod($response, 'generate'))->invoke($response);
    }
}
