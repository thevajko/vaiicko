<?php

namespace App\Auth;

use App\Models\User;
use Framework\Auth\SessionAuthenticator;
use Framework\Core\IIdentity;

/**
 * Class DbAuthenticator
 *
 * Logs in the users from the database table `users` (model App\Models\User). It only finds the user and returns the
 * password hash, the framework (SessionAuthenticator) verifies the password safely, limits the failed attempts and
 * remembers the user in the session.
 *
 * @package App\Auth
 */
class DbAuthenticator extends SessionAuthenticator
{
    /**
     * Finds the user by the login typed in the login form.
     *
     * @param string $login The login from the form.
     * @return IIdentity|null The user, or null if there is no such user.
     */
    protected function findByLogin(string $login): ?IIdentity
    {
        // The login is a parameter (?), never a part of the SQL (SQL injection). COLLATE utf8mb4_bin compares it
        // exactly: the default comparison ignores the letter case and accents ("ädmin" = "Admin"), so different
        // spellings would log in to one account, each with its own limit of failed attempts.
        return User::getAll('`login` = ? COLLATE utf8mb4_bin', [$login])[0] ?? null;
    }

    /**
     * Returns the password hash of the user.
     *
     * @param IIdentity $identity The user found by findByLogin().
     * @return string|null The hash created by password_hash().
     */
    protected function getPasswordHash(IIdentity $identity): ?string
    {
        /** @var User $identity */
        return $identity->getPassword();
    }

    /**
     * Saves the new password hash after a successful login if the stored one used other settings (e.g. a lower cost
     * from an older PHP version or from docker/sql/02-data.sql).
     *
     * @param IIdentity $identity The logged-in user.
     * @param string $hash The new hash created by password_hash().
     */
    protected function updatePasswordHash(IIdentity $identity, string $hash): void
    {
        /** @var User $identity */
        $identity->setPassword($hash);
        $identity->save();
    }

    /**
     * Loads the logged-in user by the ID stored in the session (in every request).
     *
     * @param mixed $id The ID of the user.
     * @return IIdentity|null The user, or null if the user no longer exists.
     */
    protected function loadIdentity(mixed $id): ?IIdentity
    {
        return User::getOne($id);
    }
}
