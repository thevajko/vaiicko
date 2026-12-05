<?php

namespace Framework\Auth;

use Framework\Core\App;
use Framework\Core\IAuthenticator;
use Framework\Core\IIdentity;
use Framework\Http\Session;

/**
 * Class SessionAuthenticator
 *
 * Base class of authenticators that remember the logged-in user in the session. A subclass implements three simple
 * methods, the framework does the rest (verifying the password safely, limiting the login attempts, the session):
 * - findByLogin(): finds the user by the login (e.g. a User model), or returns null,
 * - getPasswordHash(): returns the password hash of the user (created by password_hash()),
 * - loadIdentity(): loads the user by its identifier (e.g. User::getOne($id)).
 *
 * A subclass that verifies the users in another way (e.g. DummyAuthenticator) overrides authenticate() instead of the
 * first two methods.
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

    /**
     * A valid password hash used for unknown logins, see authenticate().
     */
    private const DUMMY_HASH = '$2y$10$wp4tEysil4lU2i9zTYvikOrHzf7O2g2XzuhCOMByvf/TZrXEJHUmi';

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
     * Finds the user by the login (user name, e-mail...) typed in the login form.
     *
     * Compare the login exactly, e.g. User::getAll('`login` = ? COLLATE utf8mb4_bin', [$login]): the default comparison
     * of MariaDB ignores the letter case and accents ("ädmin" = "Admin"), so different spellings of one login would
     * each get their own limit of failed attempts.
     *
     * @param string $login The login from the form.
     * @return IIdentity|null The user, or null if there is no user with the login.
     * @throws \LogicException If the subclass implements neither this method nor authenticate().
     */
    protected function findByLogin(string $login): ?IIdentity
    {
        throw new \LogicException(static::class . ' must implement findByLogin() and getPasswordHash() (or override '
            . 'authenticate()).');
    }

    /**
     * Returns the password hash of the user, created by password_hash() when the password was set.
     *
     * @param IIdentity $identity The user found by findByLogin().
     * @return string|null The hash, or null if the user cannot log in by a password.
     * @throws \LogicException If the subclass implements neither this method nor authenticate().
     */
    protected function getPasswordHash(IIdentity $identity): ?string
    {
        throw new \LogicException(static::class . ' must implement findByLogin() and getPasswordHash() (or override '
            . 'authenticate()).');
    }

    /**
     * Verifies the login and the password and returns the identity of the user.
     *
     * The default implementation finds the user by findByLogin() and verifies the password by password_verify().
     * The password is verified also for an unknown login (against a dummy hash): verifying takes tens of milliseconds,
     * so without it an unknown login would be answered faster and an attacker could find out the existing logins by
     * measuring the time.
     *
     * @param string $username User's login attempt.
     * @param string $password User's password attempt. #[\SensitiveParameter] hides it in stack traces (error pages, logs),
     *                         implementations should mark the parameter the same way.
     * @return IIdentity|null The identity on successful authentication, or null on failure.
     */
    protected function authenticate(string $username, #[\SensitiveParameter] string $password): ?IIdentity
    {
        $identity = $this->findByLogin($username);
        $hash = $identity !== null ? $this->getPasswordHash($identity) : null;
        // The dummy hash gets the default cost of this PHP version (10, since PHP 8.4 12), so verifying it takes as long
        // as verifying the hashes created by password_hash()
        $dummyHash = str_replace('$2y$10$', sprintf('$2y$%02d$', PASSWORD_BCRYPT_DEFAULT_COST), self::DUMMY_HASH);
        $valid = password_verify($password, $hash ?? $dummyHash);
        if ($identity === null || $hash === null || !$valid) {
            return null;
        }
        // A hash with another cost (an older PHP version, data from an SQL script, own options) would take another time
        // to verify than the dummy hash, so the existing login could be told apart by the time. After a successful
        // login it is replaced by a hash with the default settings (the password is known only now).
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            try {
                $this->updatePasswordHash($identity, password_hash($password, PASSWORD_DEFAULT));
            } catch (\Throwable $e) {
                // the login itself succeeded, the old hash stays valid
                error_log('Vaiicko: the password hash of the user could not be updated: ' . $e->getMessage());
            }
        }
        return $identity;
    }

    /**
     * Saves a new password hash of the user (with the default settings of password_hash()). Called after a successful
     * login if the stored hash was created with other settings, e.g. a lower cost on an older PHP version.
     *
     * The default implementation does nothing (the old hash stays). DbAuthenticator saves it to the database.
     *
     * @param IIdentity $identity The user found by findByLogin().
     * @param string $hash The new hash created by password_hash($password, PASSWORD_DEFAULT).
     */
    protected function updatePasswordHash(IIdentity $identity, string $hash): void
    {
    }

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
     * Logs out the user: deletes all data of the session and gives it a new ID.
     *
     * @return void
     */
    public function logout(): void
    {
        // All data of the user are deleted and the session gets a new ID (the old one cannot be used any more). The
        // session itself is kept, so the next page can still show a flash message (e.g. "You have been logged out").
        $this->session->clear();
        $this->session->regenerateId();
        $this->app->getCsrf()->regenerate();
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
        }
        if ($identity === null && $id !== null) {
            // The user no longer exists (or the session contains data from an older version): log out
            $this->session->remove(self::IDENTITY_SESSION_KEY);
        }
        return $this->user = new AppUser($identity);
    }

}