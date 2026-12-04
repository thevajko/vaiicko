<?php

namespace Tests\Framework;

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
