<?php

namespace Tests\Framework;

use Framework\Core\App;
use PHPUnit\Framework\TestCase;

class AppTest extends TestCase
{
    private static function isLocalUrl(string $url): bool
    {
        $method = new \ReflectionMethod(App::class, 'isLocalUrl');
        return $method->invoke(null, $url);
    }

    public function testLocalUrls(): void
    {
        $this->assertTrue(self::isLocalUrl('/?c=admin'));
        $this->assertTrue(self::isLocalUrl('/sub/dir/?c=post&a=edit&id=5'));
    }

    public function testOpenRedirectIsRejected(): void
    {
        foreach (['//evil.example/', '/\\evil.example', 'https://evil.example', '?c=admin', "/a\r\nSet-Cookie: x=1", ''] as $url) {
            $this->assertFalse(self::isLocalUrl($url), json_encode($url));
        }
    }
}
