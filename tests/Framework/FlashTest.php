<?php

namespace Tests\Framework;

use Framework\Http\Flash;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArraySession;

class FlashTest extends TestCase
{
    public function testMessagesArePulledOnce(): void
    {
        $flash = new Flash(new ArraySession());
        $this->assertFalse($flash->has());

        $flash->add('success', 'Saved.');
        $flash->add('danger', 'Second.');
        $this->assertTrue($flash->has());

        $this->assertSame([['success', 'Saved.'], ['danger', 'Second.']], $flash->pull());
        $this->assertSame([], $flash->pull());
        $this->assertFalse($flash->has());
    }

    public function testMessagesSurviveInSession(): void
    {
        $session = new ArraySession();
        (new Flash($session))->add('info', 'From the previous request.');
        // A new Flash object in the next request reads the same session
        $this->assertSame([['info', 'From the previous request.']], (new Flash($session))->pull());
    }
}
