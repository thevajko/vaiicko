<?php

namespace Tests\Framework;

use Framework\Core\Router;
use Framework\Http\Request;
use Framework\Support\LinkGenerator;
use PHPUnit\Framework\TestCase;

class LinkGeneratorTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $_GET = ['c' => 'post'];
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['HTTP_HOST'] = 'evil.example';
        unset($_SERVER['HTTPS'], $_SERVER['REQUEST_SCHEME'], $_SERVER['SERVER_PORT']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
        $_GET = [];
    }

    private function link(?string $appUrl = null): LinkGenerator
    {
        return new LinkGenerator(new Request(), new Router(), $appUrl);
    }

    public function testRelativeUrls(): void
    {
        $this->assertSame('?c=post&a=edit&id=5', $this->link()->url('post.edit', ['id' => 5]));
        $this->assertSame('?c=home', $this->link()->url('home.index'));
        $this->assertSame('/css/styl.css', $this->link()->asset('css/styl.css'));
    }

    public function testAssetEncodesHtmlSpecialCharacters(): void
    {
        $this->assertSame(
            '/uploads/a%22%3E%3Cscript%3Ex%3C/script%3E%27%20b.png',
            $this->link()->asset('uploads/a"><script>x</script>\' b.png')
        );
        $this->assertSame('/css/styl.css?v=2&x=1#top', $this->link()->asset('css/styl.css?v=2&x=1#top'));
        $this->assertSame('/uploads/%C5%BEaba.png', $this->link()->asset('uploads/žaba.png'));
    }

    public function testPathInfoFromClientIsNotUsed(): void
    {
        // PHP_SELF contains the path after index.php chosen by the client (cross-site scripting in every link)
        $_SERVER['PHP_SELF'] = '/index.php/"><img src=x onerror=alert(1)>';
        $this->assertSame('/css/styl.css', $this->link()->asset('css/styl.css'));
        $this->assertStringNotContainsString('onerror', $this->link()->url('home.index', absolute: true));
    }

    public function testApplicationInSubdirectory(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/~student/project/public/index.php';
        $this->assertSame('/~student/project/public/css/styl.css', $this->link()->asset('css/styl.css'));
    }

    public function testAbsoluteUrlsWithoutAppUrlUseHostHeader(): void
    {
        $this->assertSame('http://evil.example/index.php?c=home', $this->link()->url('home.index', absolute: true));
    }

    public function testAbsoluteUrlsUseAppUrl(): void
    {
        $link = $this->link('https://app.example.com/');
        $this->assertSame('https://app.example.com/index.php?c=post&a=edit&id=5', $link->url('post.edit', ['id' => 5], true));
        $this->assertSame('https://app.example.com/css/styl.css', $link->asset('css/styl.css', true));
    }

    public function testIsCurrent(): void
    {
        $_GET = ['c' => 'post', 'a' => 'edit'];
        $link = $this->link();
        $this->assertTrue($link->isCurrent('post.edit'));
        $this->assertTrue($link->isCurrent('Post.edit'), 'the letter case of the controller does not matter');
        $this->assertTrue($link->isCurrent('edit'), 'an action of the current controller');
        $this->assertTrue($link->isCurrent('post.*'));
        $this->assertFalse($link->isCurrent('post.index'));
        $this->assertFalse($link->isCurrent('home.*'));
    }
}
