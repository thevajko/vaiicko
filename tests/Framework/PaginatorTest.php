<?php

namespace Tests\Framework;

use Framework\Support\Paginator;
use PHPUnit\Framework\TestCase;

class PaginatorTest extends TestCase
{
    public function testPages(): void
    {
        $paginator = new Paginator(25, 10, 2);
        $this->assertSame(3, $paginator->pageCount());
        $this->assertSame(10, $paginator->limit());
        $this->assertSame(10, $paginator->offset());
        $this->assertTrue($paginator->hasPrevious());
        $this->assertTrue($paginator->hasNext());
        $this->assertSame([1, 2, 3], $paginator->pages());
    }

    public function testPageOutOfRangeAndEmptyList(): void
    {
        $this->assertSame(3, (new Paginator(25, 10, 99))->page());
        $this->assertSame(1, (new Paginator(25, 10, null))->page());
        $empty = new Paginator(0, 10, 5);
        $this->assertSame(1, $empty->pageCount());
        $this->assertSame(0, $empty->offset());
        $this->assertFalse($empty->hasNext());
    }

    public function testWindowOfPages(): void
    {
        $this->assertSame([3, 4, 5, 6, 7], (new Paginator(100, 10, 5))->pages());
    }
}
