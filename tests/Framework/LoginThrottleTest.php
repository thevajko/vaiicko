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
        $throttle = new LoginThrottle(300, $this->directory);
        $limits = [LoginThrottle::key('login-ip', 'admin', '10.0.0.1') => 3];
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(0, $throttle->attempt($limits), "attempt $i");
        }
        $wait = $throttle->attempt($limits);
        $this->assertTrue($wait > 0 && $wait <= 300, "wait $wait");
    }

    public function testSuccessfulLoginIsForgiven(): void
    {
        $throttle = new LoginThrottle(300, $this->directory);
        $own = LoginThrottle::key('login-ip', 'admin', '10.0.0.1');
        $ip = LoginThrottle::key('ip', '10.0.0.1');
        $limits = [$own => 5, $ip => 3];
        $this->assertSame(0, $throttle->attempt($limits), 'a failed attempt');
        $this->assertSame(0, $throttle->attempt($limits), 'a successful attempt');

        // The successful attempt is taken back: the own counter is cleared, the IP counter keeps the failed attempt
        $throttle->forgive(array_keys($limits), [$own]);
        $this->assertSame(0, $throttle->attempt($limits));
        $this->assertSame(0, $throttle->attempt($limits));
        $this->assertTrue($throttle->attempt($limits) > 0, 'blocked by the IP counter: 1 failed + 2 attempts');
    }

    public function testIpLimitBlocksOtherAccounts(): void
    {
        $throttle = new LoginThrottle(300, $this->directory);
        $ip = LoginThrottle::key('ip', '10.0.0.1');
        foreach (['a', 'b', 'c'] as $login) {
            $this->assertSame(0, $throttle->attempt([LoginThrottle::key('login-ip', $login, '10.0.0.1') => 5, $ip => 3]));
        }
        $this->assertTrue($throttle->attempt([LoginThrottle::key('login-ip', 'd', '10.0.0.1') => 5, $ip => 3]) > 0);
        $this->assertSame(0, $throttle->attempt([LoginThrottle::key('ip', '10.0.0.2') => 3]), 'another IP address');
    }

    public function testKeyDependsOnTypeAndValues(): void
    {
        $this->assertSame(LoginThrottle::key('login-ip', ' Admin ', '10.0.0.1'), LoginThrottle::key('login-ip', 'admin', '10.0.0.1'));
        $this->assertNotSame(LoginThrottle::key('login-ip', 'admin', '10.0.0.1'), LoginThrottle::key('login-ip', 'admin', '10.0.0.2'));
        $this->assertNotSame(LoginThrottle::key('login', '10.0.0.1'), LoginThrottle::key('ip', '10.0.0.1'));
    }

    public function testExpiredWindowIsReset(): void
    {
        $throttle = new LoginThrottle(300, $this->directory);
        $limits = [LoginThrottle::key('login-ip', 'admin', '10.0.0.1') => 1];
        $throttle->attempt($limits);
        // Move the first attempt to the past
        $file = glob($this->directory . '/*.json')[0];
        file_put_contents($file, json_encode(['count' => 5, 'first' => time() - 301]));
        $this->assertSame(0, $throttle->attempt($limits));
    }

    public function testParallelAttemptsAreNotLost(): void
    {
        // 20 processes try to log in at the same time, only 5 attempts may pass
        $code = 'require ' . var_export(dirname(__DIR__, 2) . '/Framework/Auth/LoginThrottle.php', true) . ';'
            . 'echo (new Framework\Auth\LoginThrottle(300, ' . var_export($this->directory, true) . '))'
            . '->attempt(["login-ip:admin|10.0.0.1" => 5]) === 0 ? "allowed" : "blocked";';
        $processes = [];
        for ($i = 0; $i < 20; $i++) {
            $processes[] = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $outputs[] = $pipes[1];
        }
        $results = array_map(fn($pipe) => stream_get_contents($pipe), $outputs);
        array_map('proc_close', $processes);
        $this->assertSame(5, count(array_keys($results, 'allowed')), implode(',', $results));
        $this->assertSame(15, count(array_keys($results, 'blocked')), implode(',', $results));
    }

    public function testStorageFailureDoesNotBlockLoginAndIsLogged(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'not-a-directory');
        $log = tempnam(sys_get_temp_dir(), 'log');
        $previousLog = ini_set('error_log', $log);
        try {
            $throttle = new LoginThrottle(300, $file . '/counters');
            $this->assertSame(0, $throttle->attempt(['login-ip:admin|10.0.0.1' => 1]));
            $this->assertSame(0, $throttle->attempt(['login-ip:admin|10.0.0.1' => 1]));
            $this->assertStringContainsString('LoginThrottle cannot create the directory', file_get_contents($log));
        } finally {
            ini_set('error_log', $previousLog);
            unlink($file);
            unlink($log);
        }
    }

    public function testExpiredFilesAreDeleted(): void
    {
        $throttle = new LoginThrottle(300, $this->directory);
        $throttle->attempt(['login-ip:old|10.0.0.1' => 5]);
        $old = glob($this->directory . '/*.json')[0];
        touch($old, time() - 301);
        // The cleanup runs at random, so it is called directly
        (new \ReflectionMethod($throttle, 'deleteExpired'))->invoke($throttle);
        $this->assertFalse(is_file($old));
    }
}
