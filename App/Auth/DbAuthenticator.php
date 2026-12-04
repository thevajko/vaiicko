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
     * Verifies the login and the password. Returns the same result (null) for an unknown login and a wrong password,
     * so an attacker cannot find out which logins exist.
     */
    protected function authenticate(string $username, #[\SensitiveParameter] string $password): ?IIdentity
    {
        // The login is sent as a parameter (?), never concatenated into the SQL (SQL injection)
        $user = User::getAll('`login` = ?', [$username])[0] ?? null;
        if ($user !== null && password_verify($password, $user->getPassword())) {
            return $user;
        }
        return null;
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
