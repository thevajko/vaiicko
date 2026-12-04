<?php

namespace Tests\Framework;

use Framework\Http\Csrf;
use Framework\Http\Request;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArraySession;

class CsrfTest extends TestCase
{
    private Csrf $csrf;

    protected function setUp(): void
    {
        $this->csrf = new Csrf(new ArraySession());
    }

    protected function tearDown(): void
    {
        $_POST = [];
        unset($_SERVER['HTTP_X_CSRF_TOKEN'], $_SERVER['REQUEST_METHOD']);
    }

    private function request(string $method, array $post = [], ?string $header = null): Request
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_POST = $post;
        if ($header !== null) {
            $_SERVER['HTTP_X_CSRF_TOKEN'] = $header;
        }
        return new Request();
    }

    public function testTokenIsStableWithinSession(): void
    {
        $token = $this->csrf->token();
        $this->assertSame(64, strlen($token));
        $this->assertSame($token, $this->csrf->token());
    }

    public function testRegenerateCreatesNewToken(): void
    {
        $token = $this->csrf->token();
        $this->csrf->regenerate();
        $this->assertNotSame($token, $this->csrf->token());
    }

    public function testFieldContainsToken(): void
    {
        $this->assertStringContainsString('name="_token" value="' . $this->csrf->token() . '"', $this->csrf->field());
    }

    public function testValidTokenInFormOrHeader(): void
    {
        $token = $this->csrf->token();
        $this->assertTrue($this->csrf->isValid($this->request('POST', ['_token' => $token])));
        $this->assertTrue($this->csrf->isValid($this->request('POST', [], $token)));
    }

    public function testInvalidOrMissingToken(): void
    {
        $this->csrf->token();
        $this->assertFalse($this->csrf->isValid($this->request('POST')));
        $this->assertFalse($this->csrf->isValid($this->request('POST', ['_token' => 'wrong'])));
        $this->assertFalse($this->csrf->isValid($this->request('POST', ['_token' => ['array']])));
    }

    public function testTokenIsInvalidWithoutSessionToken(): void
    {
        $this->assertFalse($this->csrf->isValid($this->request('POST', ['_token' => ''])));
    }

    public function testProtectedMethods(): void
    {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            $this->assertTrue(Csrf::isProtectedMethod($this->request($method)), $method);
        }
        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            $this->assertFalse(Csrf::isProtectedMethod($this->request($method)), $method);
        }
    }
}
