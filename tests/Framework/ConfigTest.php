<?php

namespace Tests\Framework;

use Framework\Auth\DummyAuthenticator;
use Framework\Core\Config;
use Framework\Core\ErrorHandler;
use Framework\Core\Router;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    public function testSecureDefaults(): void
    {
        $config = new Config();
        $this->assertFalse($config->showExceptionDetails);
        $this->assertFalse($config->showSqlQuery);
        $this->assertTrue($config->csrfProtection);
        $this->assertTrue($config->modelRequireFillable);
        $this->assertNull($config->authClass);
        $this->assertSame(ErrorHandler::class, $config->errorHandlerClass);
    }

    public function testNamedArguments(): void
    {
        $config = new Config(authClass: DummyAuthenticator::class, loginUrl: '?c=auth&a=login');
        $this->assertSame(DummyAuthenticator::class, $config->authClass);
        $this->assertSame('?c=auth&a=login', $config->loginUrl);
    }

    public function testClassMustImplementInterface(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('authClass');
        new Config(authClass: Router::class);
    }

    public function testAppUrlMustBeUrl(): void
    {
        $this->assertSame('https://www.example.com', (new Config(appUrl: 'https://www.example.com'))->appUrl);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('appUrl');
        new Config(appUrl: 'www.example.com');
    }

    public function testSessionIdleTimeout(): void
    {
        $this->assertSame(3600, (new Config())->sessionIdleTimeout);
        $this->assertSame(0, (new Config(sessionIdleTimeout: 0))->sessionIdleTimeout);
        $this->expectException(\InvalidArgumentException::class);
        new Config(sessionIdleTimeout: -1);
    }

    public function testLoginThrottleSettings(): void
    {
        $config = new Config();
        $this->assertSame(5, $config->loginMaxAttempts);
        $this->assertSame(300, $config->loginLockoutSeconds);
        $this->assertSame(50, $config->loginMaxAttemptsPerIp);
        $this->assertSame(0, $config->loginMaxAttemptsPerAccount);
        $this->expectException(\InvalidArgumentException::class);
        new Config(loginLockoutSeconds: 0);
    }

    public function testClassMustExist(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('errorHandlerClass');
        new Config(errorHandlerClass: 'App\\DoesNotExist');
    }
}
