<?php

namespace Framework\Auth;

use Framework\Core\App;
use Framework\Core\IAuthenticator;
use Framework\Core\IIdentity;
use Framework\Http\Session;

/**
 * Class SessionAuthenticator
 *
 * Base class of authenticators that remember the logged-in user in the session. A subclass implements two steps:
 * - authenticate(): verifies the login and the password and returns the identity of the user (e.g. a User model),
 * - loadIdentity(): loads the identity by its identifier (e.g. User::getOne($id)).
 *
 * Only the identifier of the user (IIdentity::getId()) is stored in the session, not the whole object. The identity is
 * loaded again in every request, so changes of the user (e.g. a new role, a deleted account) apply immediately, and
 * the session does not contain a copy of user data (e.g. the password hash).
 */
abstract class SessionAuthenticator implements IAuthenticator
{
    /**
     * Session key for storing the identifier of the logged-in user.
     */
    public const IDENTITY_SESSION_KEY = 'fw.session.user.identity';

    // The current user, loaded once per request (null = not loaded yet)
    private ?AppUser $user = null;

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
     * @param string $password User's password attempt. #[\SensitiveParameter] hides it in stack traces (error pages, logs),
     *                         implementations should mark the parameter the same way.
     * @return IIdentity|null Implementations should return an IIdentity on successful authentication, or null on failure.
     */
    protected abstract function authenticate(string $username, #[\SensitiveParameter] string $password): ?IIdentity;

    /**
     * Abstract method to load the identity of the logged-in user by its identifier stored in the session.
     *
     * It is called once in every request of a logged-in user. Return null if the user no longer exists (e.g. the
     * account was deleted), the user is then logged out.
     *
     * @param mixed $id The identifier returned by IIdentity::getId() when the user logged in.
     * @return IIdentity|null The identity of the user, or null if the user does not exist.
     */
    protected abstract function loadIdentity(mixed $id): ?IIdentity;

    /**
     * Logs in a user with the specified credentials.
     * @inheritdoc
     */
    public function login(string $username, #[\SensitiveParameter] string $password): bool
    {
        // Protection against guessing passwords: the attempt is counted before the password is checked, too many
        // attempts block further attempts for a while
        $throttle = $this->loginThrottle();
        $ip = (string)($this->app->getRequest()->server('REMOTE_ADDR') ?? 'unknown');
        $limits = $this->loginLimits($username, $ip);
        if ($throttle !== null && ($wait = $throttle->attempt($limits)) > 0) {
            throw new TooManyLoginAttemptsException($wait);
        }

        $identity = $this->authenticate($username, $password);
        if ($identity instanceof IIdentity) {
            // A successful login is not counted, and the own mistakes of the user (this login and IP) are forgiven
            $throttle?->forgive(array_keys($limits), [LoginThrottle::key('login-ip', $username, $ip)]);
            // A new session ID after login prevents the session fixation attack
            $this->session->regenerateId();
            // A new CSRF token for the logged-in user (a token known before the login cannot be used)
            $this->app->getCsrf()->regenerate();
            // Only the identifier is stored in the session, the identity is loaded in every request
            $id = $identity->getId();
            if (!is_int($id) && !is_string($id)) {
                throw new \RuntimeException('IIdentity::getId() must return an int or a string, the user must be saved first.');
            }
            $this->session->set(self::IDENTITY_SESSION_KEY, $id);
            $this->user = new AppUser($identity);
            return true;
        }
        elseif ($identity !== null) {
            throw new \RuntimeException('Authenticated identity must implement IIdentity interface.');
        }
        return false;
    }

    /**
     * Returns the limiter of login attempts, or null if all limits are disabled (set to 0 in Config).
     *
     * @return LoginThrottle|null The limiter.
     */
    protected function loginThrottle(): ?LoginThrottle
    {
        $config = $this->app->getConfig();
        return $config->loginMaxAttempts > 0 || $config->loginMaxAttemptsPerIp > 0 || $config->loginMaxAttemptsPerAccount > 0
            ? new LoginThrottle($config->loginLockoutSeconds)
            : null;
    }

    /**
     * Returns the counters of login attempts and their limits (see Config::$loginMaxAttempts and the next settings):
     * - per login and IP address: guessing the password of one account from one computer,
     * - per IP address: trying many accounts from one computer,
     * - per account: guessing the password of one account from many computers (disabled by default, because anybody
     *   could then block the login of any user by entering a wrong password).
     *
     * The counters use the login in lower case. authenticate() must therefore accept only the logins that give the
     * same key, i.e. compare the login exactly except for the letter case. If it accepted also other spellings (e.g.
     * "ädmin" for "admin", as the default comparison of MariaDB does), each spelling would have its own counter.
     *
     * @param string $username The login entered by the user.
     * @param string $ip IP address of the client.
     * @return array<string, int> Keys of the counters and their limits.
     */
    protected function loginLimits(string $username, string $ip): array
    {
        $config = $this->app->getConfig();
        return array_filter([
            LoginThrottle::key('login-ip', $username, $ip) => $config->loginMaxAttempts,
            LoginThrottle::key('ip', $ip) => $config->loginMaxAttemptsPerIp,
            LoginThrottle::key('login', $username) => $config->loginMaxAttemptsPerAccount,
        ], fn(int $limit) => $limit > 0);
    }

    /**
     * Logs out the user by destroying the session.
     *
     * @return void
     */
    public function logout(): void
    {
        $this->session->destroy(); // Destroy the session to log out the user
        $this->user = new AppUser();
    }

    /**
     * Returns the associated app user object.
     *
     * @return AppUser The current application user.
     */
    public function getUser(): AppUser
    {
        if ($this->user !== null) {
            return $this->user;
        }
        $id = $this->session->get(self::IDENTITY_SESSION_KEY);
        $identity = null;
        if (is_int($id) || is_string($id)) {
            $identity = $this->loadIdentity($id);
            if ($identity !== null && !($identity instanceof IIdentity)) {
                throw new \RuntimeException('Loaded identity must implement IIdentity interface.');
            }
        }
        if ($identity === null && $id !== null) {
            // The user no longer exists (or the session contains data from an older version): log out
            $this->session->remove(self::IDENTITY_SESSION_KEY);
        }
        return $this->user = new AppUser($identity);
    }

}