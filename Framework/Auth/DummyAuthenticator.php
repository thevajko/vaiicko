<?php

namespace Framework\Auth;

use Framework\Core\IIdentity;

/**
 * Class DummyAuthenticator
 *
 * A basic authenticator with one hard-coded user (login "admin", password "admin"), so the login can be tried before
 * the application has a database. It implements the same three methods as an authenticator with a database (see
 * App\Auth\DbAuthenticator), the framework does the rest.
 *
 * @package Framework\Auth
 */
class DummyAuthenticator extends SessionAuthenticator
{
    // Hardcoded username for authentication
    public const LOGIN = "admin";
    // Hash of the password "admin"
    public const PASSWORD_HASH = '$2y$10$GRA8D27bvZZw8b85CAwRee9NH5nj4CQA6PDFMc90pN9Wi4VAWq3yq';
    // Display name for the logged-in user
    public const USERNAME = "Admin";

    protected function findByLogin(string $login): ?IIdentity
    {
        return $login === self::LOGIN ? new DummyUser(self::LOGIN, self::USERNAME) : null;
    }

    protected function getPasswordHash(IIdentity $identity): ?string
    {
        return self::PASSWORD_HASH;
    }

    protected function loadIdentity(mixed $id): ?IIdentity
    {
        return $id === self::LOGIN ? new DummyUser(self::LOGIN, self::USERNAME) : null;
    }
}
