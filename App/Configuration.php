<?php

namespace App;

use Framework\Auth\DummyAuthenticator;
use Framework\Core\Config;
use Framework\Core\ErrorHandler;
use Framework\DB\DefaultConventions;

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
     */
    public const LOGIN_URL = '?c=auth&a=login';

    /**
     * Directory for file uploads on the filesystem (uses OS-specific directory separators).
     * Example on Linux:  public/uploads/
     * Example on Windows: public\uploads\
     */
    public const UPLOAD_DIR = 'uploads' . DIRECTORY_SEPARATOR;

    /**
     * Public URL path prefix for uploaded files (always uses forward slashes for web URLs).
     * Example: /uploads/
     */
    public const UPLOAD_URL = '/uploads/';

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
        return new Config(
            // Class of the authenticator (must implement IAuthenticator), null if authentication is not used
            authClass: DummyAuthenticator::class,
            // Anonymous users are redirected to this page if an action requires the login
            loginUrl: self::LOGIN_URL,
            // Class of the error handler (must implement IHandleError)
            errorHandlerClass: ErrorHandler::class,
            // Database naming conventions (must implement IDbConvention)
            dbConventionsClass: DefaultConventions::class,
            // Default layout of the views: App/Views/Layouts/<rootLayout>.layout.view.php
            rootLayout: 'root',
            // Display all executed SQL queries after the page output (for debugging only)
            showSqlQuery: false,
            // Display exception details and stack traces (for development only, disable it on a public server)
            showExceptionDetails: true,
            // Require a whitelist for Model::setFromRequest(): static::$fillable in the model, or the $fields argument
            // (protection against mass assignment)
            modelRequireFillable: true,
            // Protection against the CSRF attack: every request that can change data (POST, PUT, PATCH, DELETE) must
            // contain a valid token. Insert $csrf->field() into every form; fetch() requests send the token in the
            // X-CSRF-Token header (see csrfToken() in public/js/script.js).
            csrfProtection: true,
            // Optional Content-Security-Policy header (extra protection against XSS), null = no header. Example policy
            // that allows only own scripts and the CDN used for Bootstrap (inline scripts and onclick="..." are
            // forbidden): "default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; "
            // . "style-src 'self' https://cdn.jsdelivr.net; img-src 'self' data: https:; object-src 'none'; "
            // . "base-uri 'self'"
            contentSecurityPolicy: null,
            // Send the policy above in the report-only mode: the browser does not block anything, it only reports
            // violations in the developer console. Set to false to enforce the policy.
            contentSecurityPolicyReportOnly: true,
        );
    }
}
