<?php

namespace Tests\Framework;

use Framework\Http\HttpException;
use PHPUnit\Framework\TestCase;

class HttpExceptionTest extends TestCase
{
    public function testStandardMessage(): void
    {
        $exception = new HttpException(404);
        $this->assertSame(404, $exception->getCode());
        $this->assertSame('Not Found', $exception->getMessage());
    }

    public function testCustomMessage(): void
    {
        $this->assertSame('The post does not exist.', (new HttpException(404, 'The post does not exist.'))->getMessage());
    }

    public function testUnknownStatusCode(): void
    {
        $this->assertSame('HTTP Error 499', (new HttpException(499))->getMessage());
    }

    public function testFromWrapsException(): void
    {
        $previous = new \RuntimeException('detail');
        $exception = HttpException::from($previous);
        $this->assertSame(500, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
    }
}
