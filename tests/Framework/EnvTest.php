<?php

namespace Tests\Framework;

use Framework\Support\Env;
use PHPUnit\Framework\TestCase;

class EnvTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'env');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
        foreach (['T_PLAIN', 'T_EXPORTED', 'T_DOUBLE', 'T_SINGLE', 'T_COMMENT', 'T_EMPTY', 'T_HASH', 'T_EXISTING', 'T_BOOL'] as $key) {
            putenv($key);
            unset($_ENV[$key]);
        }
    }

    public function testLoadParsesValues(): void
    {
        file_put_contents($this->file, implode("\n", [
            '# comment',
            'T_PLAIN=plain',
            'export T_EXPORTED=exported',
            'T_DOUBLE="double \"quoted\""',
            "T_SINGLE='single \\n raw'",
            'T_COMMENT=value # inline comment',
            'T_EMPTY=',
            'T_HASH=a#b',
        ]));
        Env::load($this->file);

        $this->assertSame('plain', Env::get('T_PLAIN'));
        $this->assertSame('exported', Env::get('T_EXPORTED'));
        $this->assertSame('double "quoted"', Env::get('T_DOUBLE'));
        $this->assertSame('single \\n raw', Env::get('T_SINGLE'));
        $this->assertSame('value', Env::get('T_COMMENT'));
        $this->assertSame('', Env::get('T_EMPTY'));
        $this->assertSame('a#b', Env::get('T_HASH'));
    }

    public function testEnvironmentTakesPrecedenceOverFile(): void
    {
        putenv('T_EXISTING=from-environment');
        file_put_contents($this->file, 'T_EXISTING=from-file');
        Env::load($this->file);

        $this->assertSame('from-environment', Env::get('T_EXISTING'));
    }

    public function testMissingFileIsIgnored(): void
    {
        Env::load('/nonexistent/.env');
        $this->assertNull(Env::get('T_NOT_SET'));
        $this->assertSame('default', Env::get('T_NOT_SET', 'default'));
    }

    public function testInvalidLineThrows(): void
    {
        file_put_contents($this->file, "T_PLAIN=1\nthis is wrong\n");
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid line 2');
        Env::load($this->file);
    }

    public function testRequireThrowsWithHint(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Copy the file .env.example to .env');
        Env::require('T_NOT_SET');
    }

    public function testGetBool(): void
    {
        foreach (['true' => true, '1' => true, 'yes' => true, 'on' => true, 'false' => false, '0' => false, 'off' => false, '' => false] as $value => $expected) {
            putenv("T_BOOL=$value");
            $this->assertSame($expected, Env::getBool('T_BOOL'), "value \"$value\"");
        }
        putenv('T_BOOL');
        $this->assertTrue(Env::getBool('T_BOOL', true));
    }

    public function testGetBoolRejectsTypo(): void
    {
        putenv('T_BOOL=ture');
        $this->expectException(\RuntimeException::class);
        Env::getBool('T_BOOL');
    }
}
