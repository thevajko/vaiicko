<?php

namespace Tests\Support;

use Framework\Http\Session;

/**
 * A session that keeps the data in memory and does not call session_start() (it cannot be used after PHPUnit has
 * printed some output). The inherited methods get(), set(), pull(), remove() and hasKey() work as usual.
 */
class ArraySession extends Session
{
    public function __construct()
    {
        // Intentionally no parent::__construct(): no PHP session is started
    }
}
