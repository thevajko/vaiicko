<?php

namespace App;

use App\Auth\DbAuthenticator;
use Framework\Core\Config;
use Framework\Core\ErrorHandler;
use Framework\DB\DefaultConventions;
use Framework\Support\Env;

/**
 * Class Configuration
 *
 * The configuration of the application: its own settings (constants below) and the settings of the framework
 * (method framework()).
 *
 * Passwords and other secrets are not stored here, so they are not committed to git. They are read from the
 * environment: copy .env.example to .env in the project root and set the values there.
 *
 * @package App
 */
class Configuration
{
    /**
     * Application name.
     */
    public const APP_NAME = 'Vaííčko MVC FW';

    /**
     * URL for the login page. Users will be redirected here if authentication is required for an action.
     *
     * It is written by hand, because the configuration is created before the URLs can be generated. In views and
     * controllers always use $link->url('auth.login') / $this->url('auth.login').
     */
    public const LOGIN_URL = '?c=auth&a=login';

    /**
     * Directory for file uploads on the filesystem (uses OS-specific directory separators).
     * Example on Linux:  public/uploads/
     * Example on Windows: public\uploads\
     */
    public const UPLOAD_DIR = 'uploads' . DIRECTORY_SEPARATOR;

    /**
     * Path of the uploaded files relative to public/ (always uses forward slashes for web URLs). Create the URL by
     * $link->asset(Configuration::UPLOAD_URL . $fileName), which works also if the application is in a subdirectory.
     */
    public const UPLOAD_URL = 'uploads/';

    /**
     * Creates the configuration of the framework. It is passed to the App constructor in public/index.php.
     *
     * All settings have default values (see Framework\Core\Config), only the ones that differ have to be set.
     * The settings below are listed with their meaning, so they are easy to change.
     *
     * @return Config The configuration of the framework.
     */
    public static function framework(): Config
    {
        // Development mode from the .env file (APP_DEBUG=true), on a public server it must be false
        $debug = Env::getBool('APP_DEBUG');

        return new Config(
            // Class of the authenticator (must implement IAuthenticator), null if authentication is not used
            authClass: DbAuthenticator::class,
            // Anonymous users are redirected to this page if an action requires the login
            loginUrl: self::LOGIN_URL,
            // Class of the error handler (must implement IHandleError)
            errorHandlerClass: ErrorHandler::class,
            // Database naming conventions (must implement IDbConvention)
            dbConventionsClass: DefaultConventions::class,
            // Default layout of the views: App/Views/Layouts/<rootLayout>.layout.view.php
            rootLayout: 'root',
            // Display all executed SQL queries after the page output (for debugging only, e.g. "showSqlQuery: $debug")
            showSqlQuery: false,
            // Display exception details and stack traces (development only), set by APP_DEBUG in .env
            showExceptionDetails: $debug,
            // Require a whitelist for Model::fill(): static::$fillable in the model, or the $fields argument
            // (protection against mass assignment)
            modelRequireFillable: true,
            // Require the list of properties for JSON: $this->json($model) needs static::$visible in the model
            // (a property added later, e.g. an e-mail, does not get into an API response by mistake)
            modelRequireVisible: true,
            // Protection against the CSRF attack: every request that can change data (POST, PUT, PATCH, DELETE) must
            // contain a valid token. Insert $csrf->field() into every form; fetch() requests send the token in the
            // X-CSRF-Token header (see csrfToken() in public/js/script.js).
            csrfProtection: true,
            // Content-Security-Policy header (extra protection against XSS), null = no header. The policy allows only own
            // scripts and styles and Bootstrap from the CDN - only its path, the CDN serves also files of anybody. Inline
            // scripts (<script>...</script>) and event attributes (onclick="...") are forbidden. If you use another
            // CDN or embed another page (iframe), add its address (as exact as possible).
            contentSecurityPolicy: "default-src 'self'; "
                . "script-src 'self' https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/; "
                . "style-src 'self' https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/; "
                . "font-src 'self'; "
                . "img-src 'self' data: https:; "
                . "frame-src https://www.openstreetmap.org; "
                . "object-src 'none'; base-uri 'self'; form-action 'self'",
            // The policy is enforced from the start, so a violation (e.g. an inline script) shows up immediately and
            // not only before the deployment. The browser reports what it blocked in the developer console (F12).
            // true = report-only mode (nothing is blocked), only for finding violations in an older application.
            contentSecurityPolicyReportOnly: false,
            // Public URL of the application for absolute links (e.g. in e-mails), from APP_URL in .env. If it is not
            // set, the host from the request is used, which the client can change (Host header).
            appUrl: Env::get('APP_URL') ?: null,
            // Log the user out after this number of seconds of inactivity (0 = no limit)
            sessionIdleTimeout: 3600,
            // Protection against guessing passwords: after 5 failed attempts (per login and IP address) the login is
            // blocked for 300 seconds (0 = no limit). At most 50 failed attempts from one IP address to any accounts.
            // A limit per account (from any IP address) is off, because anybody could then block the login of a user.
            loginMaxAttempts: 5,
            loginLockoutSeconds: 300,
            loginMaxAttemptsPerIp: 50,
            loginMaxAttemptsPerAccount: 0,
        );
    }
}
