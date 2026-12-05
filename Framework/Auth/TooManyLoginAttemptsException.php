<?php

namespace Framework\Auth;

use Framework\Http\HttpException;

/**
 * Thrown by SessionAuthenticator::login() when there were too many failed login attempts (see LoginThrottle).
 * As an HttpException, it ends with the error 429 Too Many Requests, unless the controller catches it and shows the
 * message in the login form (see App\Controllers\AuthController::login()).
 */
class TooManyLoginAttemptsException extends HttpException
{
    public readonly int $retryAfter;

    /**
     * @param int $retryAfter Number of seconds until the next attempt is allowed.
     */
    public function __construct(int $retryAfter)
    {
        $this->retryAfter = $retryAfter;
        // The message is shown to the user in the login form
        parent::__construct(429, "Príliš veľa neúspešných pokusov o prihlásenie. Skúste to znova o $retryAfter s.");
    }
}
