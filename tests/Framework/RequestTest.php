<?php

namespace Tests\Framework;

use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class RequestTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_FILES = [];
        $_GET = [];
        $_POST = [];
    }

    /** Asserts that the callable ends with the error 400. */
    private function assertBadRequest(callable $call, string $message): void
    {
        try {
            $call();
            $this->fail("No error 400: $message");
        } catch (HttpException $e) {
            $this->assertSame(400, $e->getCode(), $message);
        }
    }

    public function testTypedStrings(): void
    {
        $_GET = ['q' => 'php', 'tags' => ['a', 'b']];
        $_POST = ['text' => ' Ahoj ', 'empty' => ''];
        $request = new Request();
        $this->assertSame('php', $request->getString('q'));
        $this->assertSame(' Ahoj ', $request->postString('text'));
        $this->assertSame('', $request->postString('empty', 'default'));
        $this->assertSame('', $request->postString('missing'));
        $this->assertSame('default', $request->getString('missing', 'default'));
        $this->assertBadRequest(fn() => $request->getString('tags'), 'an array instead of a string');
        $this->assertSame('', $request->postString('q'), 'GET is not read by postString()');
    }

    public function testTypedIntegers(): void
    {
        $_GET = ['id' => '5', 'page' => '', 'neg' => '-3', 'big' => '99999999999999999999', 'arr' => ['1'],
                 'mixed' => '5abc', 'float' => '1.5', 'exp' => '1e3', 'word' => 'abc'];
        $request = new Request();
        $this->assertSame(5, $request->getInt('id', min: 1));
        $this->assertSame(1, $request->getInt('page', 1), 'an empty value returns the default');
        $this->assertSame(1, $request->getInt('missing', 1));
        $this->assertNull($request->getInt('missing'));
        $this->assertSame(-3, $request->getInt('neg'));
        $this->assertBadRequest(fn() => $request->getInt('neg', min: 1), 'below the minimum');
        $this->assertBadRequest(fn() => $request->getInt('id', max: 4), 'above the maximum');
        foreach (['big', 'arr', 'mixed', 'float', 'exp', 'word'] as $key) {
            $this->assertBadRequest(fn() => $request->getInt($key), $key);
        }
        $_POST = ['id' => '7'];
        $this->assertSame(7, (new Request())->postInt('id', min: 1));
    }

    public function testJsonMediaTypes(): void
    {
        $_SERVER['HTTP_ACCEPT'] = 'text/html, application/json;q=0.9';
        $_SERVER['CONTENT_TYPE'] = 'application/json; charset=utf-8';
        $request = new Request();
        $this->assertTrue($request->wantsJson());
        $this->assertTrue($request->isJson());

        $_SERVER['HTTP_ACCEPT'] = 'text/html,*/*;q=0.8';
        $this->assertFalse((new Request())->wantsJson());
    }

    public function testFetchAndAjax(): void
    {
        $_SERVER['HTTP_SEC_FETCH_DEST'] = 'empty';
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        $request = new Request();
        $this->assertTrue($request->isFetch());
        $this->assertTrue($request->isAjax());

        $_SERVER['HTTP_SEC_FETCH_DEST'] = 'document';
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        $request = new Request();
        $this->assertFalse($request->isFetch());
        $this->assertFalse($request->isAjax());
    }

    public function testHttps(): void
    {
        $_SERVER['HTTPS'] = 'on';
        $this->assertTrue((new Request())->isHttps());
        $_SERVER['HTTPS'] = 'off';
        unset($_SERVER['REQUEST_SCHEME'], $_SERVER['SERVER_PORT']);
        $this->assertFalse((new Request())->isHttps());
    }

    public function testRefererPath(): void
    {
        $_SERVER['HTTP_HOST'] = 'localhost:8000';
        $_SERVER['HTTP_REFERER'] = 'http://localhost:8000/sub/index.php?c=post&a=edit&id=5';
        $this->assertSame('/sub/index.php?c=post&a=edit&id=5', (new Request())->refererPath());

        foreach (['https://evil.example/?c=post', 'http://localhost/?c=post', 'javascript:alert(1)', ''] as $referer) {
            $_SERVER['HTTP_REFERER'] = $referer;
            $this->assertNull((new Request())->refererPath(), $referer);
        }
        unset($_SERVER['HTTP_REFERER']);
        $this->assertNull((new Request())->refererPath());
    }

    public function testMultipleFiles(): void
    {
        $_FILES = ['photos' => [
            'name' => ['a.png', 'b.png'], 'type' => ['image/png', 'image/png'], 'size' => [1, 2],
            'tmp_name' => ['/tmp/a', '/tmp/b'], 'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE],
        ]];
        $files = (new Request())->file('photos');
        $this->assertCount(2, $files);
        $this->assertInstanceOf(UploadedFile::class, $files[0]);
        $this->assertSame('b.png', $files[1]->getName());
        $this->assertSame(UPLOAD_ERR_NO_FILE, $files[1]->getError());
    }
}
