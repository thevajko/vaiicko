<?php

namespace Framework\Core;

use Framework\DB\DefaultConventions;
use Framework\DB\IDbConvention;

/**
 * Class Config
 *
 * The configuration of the framework. The application creates it (see App\Configuration::framework()) and passes it
 * to the App constructor in public/index.php, so the framework does not depend on any class of the application.
 *
 * All settings have default values, so only the ones that differ have to be set, using named arguments:
 *
 *     new Config(authClass: DummyAuthenticator::class, loginUrl: '?c=auth&a=login', showExceptionDetails: true)
 *
 * Passwords and other secrets do not belong here, they are read from the environment (see .env.example and
 * Framework\Support\Env).
 */
final class Config
{
    /**
     * @param string|null $authClass Class of the authenticator (must implement IAuthenticator), or null if the
     *                               application does not use authentication.
     * @param string|null $loginUrl URL of the login page. An anonymous user is redirected there if an action requires
     *                              the login. If null, the error 403 is returned instead.
     * @param string $errorHandlerClass Class of the error handler (must implement IHandleError).
     * @param string $dbConventionsClass Class of the database naming conventions (must implement IDbConvention).
     * @param string $rootLayout Default layout of the views: the file <rootLayout>.layout.view.php in Views/Layouts.
     * @param bool $showSqlQuery Display all executed SQL queries after the page output (for debugging only).
     * @param bool $showExceptionDetails Display exception details and stack traces on the error page. Intended for
     *                                   development only, it must be disabled on a public server.
     * @param bool $modelRequireFillable Require a whitelist of properties for Model::fill() (protection
     *                                   against mass assignment): static::$fillable or the $fields argument.
     * @param bool $modelRequireVisible Require the list of properties put into JSON (Model::$visible): without it,
     *                                  converting a model to JSON (e.g. $this->json($post)) ends with an error.
     *                                  If false, all properties except the sensitive ones and $hidden are put into JSON.
     * @param bool $csrfProtection Protection against the CSRF attack: every request that can change data (POST, PUT,
     *                             PATCH, DELETE) must contain a valid token, otherwise it ends with the error 403.
     * @param string|null $contentSecurityPolicy Content-Security-Policy header sent with HTML (view) responses as an
     *                                           extra protection against XSS, or null to send no header.
     * @param bool $contentSecurityPolicyReportOnly Send the policy in the report-only mode: the browser does not
     *                                              block anything, it only reports violations in the console.
     * @param string $controllerNamespace Namespace of the controller classes.
     * @param string $viewsPath Directory with the views (and the Layouts subdirectory).
     * @param int $sessionIdleTimeout Seconds of inactivity after which the session expires and the user is logged out
     *                                (0 = no limit, PHP then deletes old sessions by its own rules).
     * @param int $loginMaxAttempts Number of login attempts per login and IP address within $loginLockoutSeconds after
     *                              which the login is blocked (0 = no limit). Protection against guessing passwords.
     * @param int $loginLockoutSeconds Time window of the attempts and length of the lockout in seconds.
     * @param int $loginMaxAttemptsPerIp Number of login attempts from one IP address (to any accounts) within the window
     *                                   (0 = no limit). Protection against trying many accounts from one computer.
     *                                   Users behind one IP address (e.g. a classroom) share it, so it is higher.
     * @param int $loginMaxAttemptsPerAccount Number of login attempts to one account (from any IP addresses) within the
     *                                        window (0 = no limit). Protection against guessing from many computers, but
     *                                        anybody can then block the login of a user, so it is disabled by default.
     * @param string|null $appUrl Public URL of the application (the directory with index.php), e.g.
     *                            "https://www.example.com", used for absolute URLs ($link->url(..., absolute: true)).
     *                            If null, the host from the request (the Host header from the client) is used.
     */
    public function __construct(
        public readonly ?string $authClass = null,
        public readonly ?string $loginUrl = null,
        public readonly string $errorHandlerClass = ErrorHandler::class,
        public readonly string $dbConventionsClass = DefaultConventions::class,
        public readonly string $rootLayout = 'root',
        public readonly bool $showSqlQuery = false,
        public readonly bool $showExceptionDetails = false,
        public readonly bool $modelRequireFillable = true,
        public readonly bool $modelRequireVisible = true,
        public readonly bool $csrfProtection = true,
        public readonly ?string $contentSecurityPolicy = null,
        public readonly bool $contentSecurityPolicyReportOnly = true,
        public readonly string $controllerNamespace = 'App\\Controllers',
        public readonly string $viewsPath = __DIR__ . '/../../App/Views',
        public readonly ?string $appUrl = null,
        public readonly int $sessionIdleTimeout = 3600,
        public readonly int $loginMaxAttempts = 5,
        public readonly int $loginLockoutSeconds = 300,
        public readonly int $loginMaxAttemptsPerIp = 50,
        public readonly int $loginMaxAttemptsPerAccount = 0,
    ) {
        if ($loginMaxAttempts < 0 || $loginMaxAttemptsPerIp < 0 || $loginMaxAttemptsPerAccount < 0 || $loginLockoutSeconds < 1) {
            throw new \InvalidArgumentException('Configuration loginMaxAttempts, loginMaxAttemptsPerIp and '
                . 'loginMaxAttemptsPerAccount must be 0 or more, loginLockoutSeconds at least 1.');
        }
        if ($sessionIdleTimeout < 0) {
            throw new \InvalidArgumentException('Configuration sessionIdleTimeout must be 0 (no limit) or a number of seconds.');
        }
        if ($appUrl !== null && !preg_match('~^https?://[^/\s]+(/\S*)?$~i', $appUrl)) {
            throw new \InvalidArgumentException(
                "Configuration appUrl: \"$appUrl\" is not a URL, use e.g. https://www.example.com (APP_URL in .env)."
            );
        }
        if ($authClass !== null) {
            self::checkClass('authClass', $authClass, IAuthenticator::class);
        }
        self::checkClass('errorHandlerClass', $errorHandlerClass, IHandleError::class);
        self::checkClass('dbConventionsClass', $dbConventionsClass, IDbConvention::class);
    }

    /**
     * Checks that the configured class exists and implements the required interface, so a mistake in the
     * configuration is reported immediately with a clear message.
     *
     * @param string $setting Name of the setting (for the error message).
     * @param string $class The configured class.
     * @param string $interface The interface the class must implement.
     * @throws \InvalidArgumentException If the class does not exist or does not implement the interface.
     */
    private static function checkClass(string $setting, string $class, string $interface): void
    {
        if (!\ClassLoader::classExists($class) || !is_subclass_of($class, $interface)) {
            throw new \InvalidArgumentException(
                "Configuration $setting: class $class does not exist or does not implement $interface."
            );
        }
    }
}
