<?php

namespace App\Auth;

use App\Models\User;
use Framework\Auth\SessionAuthenticator;
use Framework\Core\IIdentity;

/**
 * Class DbAuthenticator
 *
 * Authenticates users stored in the database table `users` (model App\Models\User). The parent SessionAuthenticator
 * does the rest: it creates a new session ID after the login, stores the ID of the user in the session and logs the
 * user out.
 *
 * @package App\Auth
 */
class DbAuthenticator extends SessionAuthenticator
{
    /**
     * A hash of a random password, verified instead of the hash of a user who does not exist. It must have the same
     * algorithm and cost as the stored hashes (password_hash() with PASSWORD_DEFAULT in PHP 8.3: bcrypt, cost 10).
     * PHP 8.4+ uses cost 12 by default: there, generate a new one by
     * php -r "echo password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);"
     */
    private const DUMMY_HASH = '$2y$10$wp4tEysil4lU2i9zTYvikOrHzf7O2g2XzuhCOMByvf/TZrXEJHUmi';

    /**
     * Verifies the login and the password. Returns the same result (null) for an unknown login and a wrong password,
     * and it takes the same time in both cases, so an attacker cannot find out which logins exist.
     */
    protected function authenticate(string $username, #[\SensitiveParameter] string $password): ?IIdentity
    {
        // The login is sent as a parameter (?), never concatenated into the SQL (SQL injection). It is compared exactly,
        // only the letter case is ignored: the default comparison of the database ignores also accents and the width
        // of characters ("ädmin" = "admin"), so different spellings would log in to one account, each with its own
        // counter of failed attempts, and the limit of attempts (LoginThrottle) could be bypassed.
        $user = User::getAll('LOWER(`login`) = ? COLLATE utf8mb4_bin', [mb_strtolower($username)])[0] ?? null;
        // The password is verified also for an unknown login (against DUMMY_HASH). Verifying a hash takes tens of
        // milliseconds, so without it the answer for an unknown login would be faster and the attacker could tell
        // the existing logins by measuring the time.
        $valid = password_verify($password, $user?->getPassword() ?? self::DUMMY_HASH);
        return $user !== null && $valid ? $user : null;
    }

    /**
     * Loads the logged-in user in every request by the ID stored in the session, so changes of the user (e.g. a new
     * role) apply immediately. A deleted user is logged out (null).
     */
    protected function loadIdentity(mixed $id): ?IIdentity
    {
        return User::getOne($id);
    }
}
