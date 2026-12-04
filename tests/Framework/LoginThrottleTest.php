<?php

namespace Tests\Framework;

use Framework\Auth\LoginThrottle;
use PHPUnit\Framework\TestCase;

class LoginThrottleTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/vaiicko-throttle-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/*') ?: []);
        @rmdir($this->directory);
    }

    public function testBlocksAfterMaxAttempts(): void
    {
        $throttle = new LoginThrottle(3, 300, $this->directory);
        $key = LoginThrottle::key('admin', '10.0.0.1');
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(0, $throttle->availableIn($key), "attempt $i");
            $throttle->hit($key);
        }
        $wait = $throttle->availableIn($key);
        $this->assertTrue($wait > 0 && $wait <= 300, "wait $wait");
    }

    public function testSuccessfulLoginClearsCounter(): void
    {
        $throttle = new LoginThrottle(1, 300, $this->directory);
        $key = LoginThrottle::key('admin', '10.0.0.1');
        $throttle->hit($key);
        $this->assertTrue($throttle->availableIn($key) > 0);
        $throttle->clear($key);
        $this->assertSame(0, $throttle->availableIn($key));
    }

    public function testKeyDependsOnLoginAndIp(): void
    {
        $this->assertSame(LoginThrottle::key(' Admin ', '10.0.0.1'), LoginThrottle::key('admin', '10.0.0.1'));
        $this->assertNotSame(LoginThrottle::key('admin', '10.0.0.1'), LoginThrottle::key('admin', '10.0.0.2'));
        $this->assertNotSame(LoginThrottle::key('admin', '10.0.0.1'), LoginThrottle::key('user', '10.0.0.1'));
    }

    public function testExpiredWindowIsReset(): void
    {
        $throttle = new LoginThrottle(1, 300, $this->directory);
        $key = LoginThrottle::key('admin', '10.0.0.1');
        $throttle->hit($key);
        // Move the first failed attempt to the past
        $file = glob($this->directory . '/*.json')[0];
        file_put_contents($file, json_encode(['count' => 5, 'first' => time() - 301]));
        $this->assertSame(0, $throttle->availableIn($key));
    }
}
