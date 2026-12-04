<?php

namespace Framework\Auth;

use Framework\Core\App;
use Framework\Core\IAuthenticator;
use Framework\Core\IIdentity;
use Framework\Http\Session;

abstract class SessionAuthenticator implements IAuthenticator
{
    /**
     * Session key for storing the user identity.
     */
    public const IDENTITY_SESSION_KEY = 'fw.session.user.identity';

    // Application instance
    private App $app;
    // Session management instance
    private Session $session;

    /**
     * SessionAuthenticator constructor.
     *
     * @param App $app Instance of the application for accessing session and other services.
     */
    public function __construct(App $app)
    {
        $this->app = $app;
        $this->session = $this->app->getSession();
    }

    /**
     * Abstract method to authenticate a user based on provided username and password.
     * 
     * This method must be implemented by subclasses to provide the actual authentication logic.
     *
     * @param string $username User's login attempt.
     * @param string $password User's password attempt.
     * @return IIdentity|null Implementations should return an IIdentity on successful authentication, or null on failure.
     */
    protected abstract function authenticate(string $username, string $password): ?IIdentity;

    /**
     * Logs in a user with the specified credentials.
     * @inheritdoc
     */
    public function login(string $username, string $password): bool
    {
        $identity = $this->authenticate($username, $password);
        if ($identity instanceof IIdentity) {
            // A new session ID after login prevents the session fixation attack
            $this->session->regenerateId();
            // A new CSRF token for the logged-in user (a token known before the login cannot be used)
            $this->app->getCsrf()->regenerate();
            // Store the entire User object in the session
            $this->session->set(self::IDENTITY_SESSION_KEY, $identity);
            return true;
        }
        elseif ($identity !== null) {
            throw new \RuntimeException('Authenticated identity must implement IIdentity interface.');
        }
        return false;
    }

    /**
     * Logs out the user by destroying the session.
     *
     * @return void
     */
    public function logout(): void
    {
        $this->session->destroy(); // Destroy the session to log out the user
    }

    /**
     * Returns the associated app user object.
     *
     * @return AppUser The current application user.
     */
    public function getUser(): AppUser
    {
        $identity = $this->session->get(self::IDENTITY_SESSION_KEY);
        if ($identity !== null && !($identity instanceof IIdentity)) {
            throw new \RuntimeException('Stored identity must implement IIdentity interface.');
        }
        return new AppUser($identity);
    }

}