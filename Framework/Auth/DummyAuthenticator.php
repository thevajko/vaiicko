<?php

namespace Framework\Auth;

use Framework\Core\App;
use Framework\Core\IIdentity;

/**
 * Class DummyAuthenticator
 * A basic implementation of user authentication using hardcoded credentials.
 *
 * @package App\Auth
 */
class DummyAuthenticator extends SessionAuthenticator
{
    // Hardcoded username for authentication
    public const LOGIN = "admin";
    // Hash of the password "admin"
    public const PASSWORD_HASH = '$2y$10$GRA8D27bvZZw8b85CAwRee9NH5nj4CQA6PDFMc90pN9Wi4VAWq3yq';
    // Display name for the logged-in user
    public const USERNAME = "Admin";

    public function __construct(App $app)
    {
        parent::__construct($app);
    }

    protected function authenticate(string $username, #[\SensitiveParameter] string $password): ?IIdentity
    {
        if ($username === self::LOGIN && password_verify($password, self::PASSWORD_HASH)) {
            return new DummyUser(self::LOGIN, self::USERNAME);
        }
        return null;
    }

    protected function loadIdentity(mixed $id): ?IIdentity
    {
        return $id === self::LOGIN ? new DummyUser(self::LOGIN, self::USERNAME) : null;
    }
}
