<?php

namespace Tests\Framework;

use Framework\Support\Url;
use PHPUnit\Framework\TestCase;

class UrlTest extends TestCase
{
    public function testLocalUrls(): void
    {
        foreach (['/?c=admin', '/sub/dir/?c=post&a=edit&id=5', '?c=post&a=index', '/'] as $url) {
            $this->assertTrue(Url::isLocal($url), $url);
        }
    }

    public function testOpenRedirectIsRejected(): void
    {
        foreach (['//evil.example/', '/\\evil.example', 'https://evil.example', 'javascript:alert(1)', 'evil.example',
                  "/a\r\nSet-Cookie: x=1", "?a\nb", ''] as $url) {
            $this->assertFalse(Url::isLocal($url), json_encode($url));
        }
    }
}
