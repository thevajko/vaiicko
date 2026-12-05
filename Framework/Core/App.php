<?php

namespace Framework\Core;

use Framework\Auth\AppUser;
use Framework\Auth\SessionAuthenticator;
use Framework\DB\Connection;
use Framework\Http\Csrf;
use Framework\Http\Flash;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Responses\RedirectResponse;
use Framework\Http\Responses\Response;
use Framework\Http\Responses\ViewResponse;
use Framework\Http\Session;
use Framework\Support\LinkGenerator;
use Framework\Support\Url;

/**
 * Class App
 *
 * The main application class that serves as the core of the framework. This class is responsible for initializing and
 * managing various components of the application, including routing, request handling, authentication, and response
 * generation.
 *
 * The App class functions as the entry point for processing incoming HTTP requests. It orchestrates the flow of data
 * between different parts of the application by coordinating the router, managing the request object, handling user
 * authentication, and generating responses. It is designed to be flexible, allowing for easy integration of additional
 * features or modifications to existing behaviors.
 * *
 * @package App
 */
class App
{
    /**
     * Version of the framework.
     */
    public const VERSION = '4.0.0-beta';

    /**
     * @var Config The configuration of the framework.
     */
    private Config $config;

    /**
     * @var Router The router responsible for mapping URLs to controller actions.
     */
    private Router $router;

    /**
     * @var Request The HTTP request object that contains request data and methods.
     */
    private Request $request;

    /**
     * @var LinkGenerator The link generator used to create URLs for application routes.
     */
    private LinkGenerator $linkGenerator;

    /**
     * @var IAuthenticator|null The authenticator instance for handling user authentication, or null if authentication
     *                          is not configured.
     */
    private ?IAuthenticator $auth;

    /**
     * @var \Framework\Http\Session|null The session instance for managing session data, or null if not yet created.
     */
    private ?Session $session;

    /**
     * @var \Framework\Http\Csrf|null The CSRF protection (created lazily, it needs the session).
     */
    private ?Csrf $csrf = null;

    /**
     * @var \Framework\Http\Flash|null One-time messages for the user (created lazily, they need the session).
     */
    private ?Flash $flash = null;

    /**
     * Session key of the URL the anonymous user wanted to visit before being redirected to the login page.
     */
    private const INTENDED_URL_KEY = '__intended_url';

    /**
     * How long (in seconds) the remembered URL is valid. An older one is ignored, so a user who abandoned the login
     * and logs in much later (e.g. from the "Log in" link) is not unexpectedly redirected to a long-forgotten page.
     */
    private const INTENDED_URL_TTL = 1800;

    /**
     * App constructor.
     *
     * Initializes the application by creating instances of the router, request, and link generator. If authentication
     * is configured, it initializes the authenticator.
     *
     * @param Config $config The configuration of the framework (see App\Configuration::framework()).
     */
    public function __construct(Config $config)
    {
        $this->config = $config;
        Model::configure(new ($config->dbConventionsClass)(), $config->modelRequireFillable, $config->modelRequireVisible);
        // SQL queries are recorded only if they are displayed, they may contain data of the users
        Connection::enableQueryLog($config->showSqlQuery);

        $this->router = new Router($config->controllerNamespace);
        $this->request = new Request();
        $this->linkGenerator = new LinkGenerator($this->request, $this->router, $config->appUrl);

        // Register error and shutdown handlers for unified error processing
        $this->registerErrorHandler();
        $this->registerShutdownHandler();

        // Create the authenticator, if it is configured
        $this->auth = $config->authClass !== null ? new ($config->authClass)($this) : null;
    }


    /**
     * Runs the application: processes the request and sends the response to the client.
     *
     * The processing itself is in handleRequest(). Any error (an exception) is turned into an error page (or JSON) by
     * the configured error handler (Config::$errorHandlerClass).
     */
    public function run(): void
    {
        ob_start();
        try {
            $response = $this->handleRequest();
            // A view is rendered only now (when sent), so errors in views are handled below too
            $this->send($response);
        } catch (\Throwable $exception) {
            // Clear any partially rendered output.
            ob_end_clean();
            $response = $this->handleError($exception);
            $this->send($response);
        }
        $this->printSqlLog($response);
    }

    /**
     * Processes the request: the life cycle of the request in the MVC architecture.
     *
     * 1. The router determines the controller and the action from the URL (?c=post&a=edit -> PostController::edit()).
     * 2. The controller decides whether the current user may run the action (authorize()).
     * 3. The framework checks the HTTP method (#[AllowedMethods]) and the CSRF token of requests that change data.
     * 4. The action runs: it works with the models and returns a response (a view, JSON, a redirect...).
     *
     * @return Response The response of the action (or a redirect to the login page).
     * @throws \Throwable Any error, it is handled by the error handler in run().
     */
    private function handleRequest(): Response
    {
        // 1. Routing
        $this->router->processURL();
        $controller = $this->router->getController();
        $action = $this->router->getAction();
        $controller->setApp($this);

        // 2. Authorization
        if (!$controller->authorize($this->request, $action)) {
            return $this->denyAccess();
        }

        // 3. Security checks (the CSRF check is after the authorization, so an anonymous user with an expired session
        //    is redirected to the login page instead of getting the error 403)
        $this->verifyHttpMethod();
        $this->verifyCsrfToken();

        // 4. The action
        $response = $controller->$action($this->request);
        if (!$response instanceof Response) {
            throw new \Exception("Action " . $this->router->getFullControllerName() . "::$action() didn't return "
                . "an instance of Response.");
        }
        return $response;
    }

    /**
     * Handles the request the user is not authorized for.
     *
     * - A logged-in user (or any user, if there is no login page) gets the error 403 Forbidden.
     * - An AJAX/fetch request gets the error 401: it must not be redirected to the login page, fetch() would silently
     *   follow the redirect and receive the HTML of the login page with the status 200.
     * - An anonymous user is redirected to the login page, and the requested page is remembered, so the login can
     *   return there (redirectToIntended()).
     *
     * @return Response The redirect to the login page.
     * @throws HttpException 403 or 401.
     */
    private function denyAccess(): Response
    {
        if ($this->auth?->getUser()?->isLoggedIn() || $this->config->loginUrl === null) {
            throw new HttpException(403);
        }
        if ($this->request->isAjax() || $this->request->isFetch() || $this->request->wantsJson()
            || $this->request->isJson()) {
            throw new HttpException(401);
        }
        $this->rememberIntendedUrl();
        return new RedirectResponse($this->config->loginUrl);
    }

    /**
     * Turns an error into a response by the configured error handler.
     *
     * @param \Throwable $exception The error.
     * @return Response The error page (or JSON).
     */
    private function handleError(\Throwable $exception): Response
    {
        // Wrap non-HTTP exceptions in an HttpException (500, or 404 for ModelNotFoundException).
        if (!($exception instanceof HttpException)) {
            $exception = HttpException::from($exception);
        }

        // Server errors are written to the server log, so they can be found also if the details are not displayed
        // (showExceptionDetails is off on a public server). Client errors (404, 403...) are not logged.
        if ($exception->getCode() >= 500) {
            error_log('Vaiicko: ' . ($exception->getPrevious() ?? $exception));
        }

        return (new ($this->config->errorHandlerClass)())->handleError($this, $exception);
    }

    /**
     * Displays the executed SQL queries after the page, if it is enabled (Config::$showSqlQuery). Only HTML pages
     * (and redirects, which are shown as a page with a link in this mode) are extended, other responses (e.g. JSON)
     * would be corrupted.
     *
     * @param Response $response The response sent to the client.
     */
    private function printSqlLog(Response $response): void
    {
        if (!$this->config->showSqlQuery
            || !($response instanceof ViewResponse || $response instanceof RedirectResponse)) {
            return;
        }
        // The queries contain values from the users, so they are escaped like any other output
        $queries = array_map(
            fn(string $query) => '<pre>' . htmlspecialchars($query, ENT_QUOTES, 'UTF-8') . '</pre>',
            Connection::getQueryLog()
        );
        echo implode(PHP_EOL . PHP_EOL, $queries);
    }

    /**
     * Sends the response to the client.
     *
     * In the SQL debug mode, a redirect is not performed: a page with a link is shown instead, so the executed SQL
     * queries can be displayed below it.
     *
     * @param Response $response The response to send.
     */
    private function send(Response $response): void
    {
        if ($this->config->showSqlQuery && $response instanceof RedirectResponse) {
            echo 'In SQL debug mode you have to <a href="'
                . htmlspecialchars($response->getRedirectUrl(), ENT_QUOTES) . '">follow redirect</a> manually.';
        } else {
            $response->send();
        }
    }

    /**
     * Gets the configuration of the framework.
     *
     * @return Config The configuration.
     */
    public function getConfig(): Config
    {
        return $this->config;
    }

    /**
     * Gets the router instance.
     *
     * @return Router The router instance.
     */
    public function getRouter(): Router
    {
        return $this->router;
    }

    /**
     * Gets the HTTP request instance.
     *
     * @return Request The current request object.
     */
    public function getRequest(): Request
    {
        return $this->request;
    }

    /**
     * Gets the current authenticator instance.
     *
     * @return IAuthenticator|null The authenticator instance, or null if not set.
     */
    public function getAuthenticator(): ?IAuthenticator
    {
        return $this->auth;
    }

    /**
     * Gets the instance of LinkGenerator.
     *
     * @return LinkGenerator The link generator instance.
     */
    public function getLinkGenerator(): LinkGenerator
    {
        return $this->linkGenerator;
    }

    /**
     * Gets the session instance, creating a new session if it doesn't exist.
     *
     * @return \Framework\Http\Session The current session instance.
     */
    public function getSession(): Session
    {
        if (!isset($this->session)) {
            // Create a new session if not already created (on HTTPS with the Secure cookie). The cookie is limited to the
            // directory of the application, so other applications on the same server do not get it.
            $scriptName = $this->request->server('SCRIPT_NAME');
            $cookiePath = rtrim(dirname(str_replace('\\', '/', is_string($scriptName) ? $scriptName : '/index.php')), '/');
            $cookiePath = str_starts_with($cookiePath, '/') ? $cookiePath : '/';
            $this->session = new Session($this->request->isHttps(), $this->config->sessionIdleTimeout, $cookiePath);
            // A logged-in user whose session expired because of inactivity gets a message on the next page
            if (isset($this->session->getExpiredData()[SessionAuthenticator::IDENTITY_SESSION_KEY])) {
                $this->getFlash()->add('warning', 'Boli ste odhlásení po '
                    . intdiv($this->config->sessionIdleTimeout, 60) . ' minútach nečinnosti. Prihláste sa znova.');
            }
            return $this->session;
        } else {
            return $this->session; // Return the existing session.
        }
    }

    /**
     * Gets the CSRF protection (token generation and verification).
     *
     * @return Csrf The CSRF protection instance.
     */
    public function getCsrf(): Csrf
    {
        return $this->csrf ??= new Csrf($this->getSession());
    }

    /**
     * Gets the one-time messages for the user (flash messages shown after a redirect).
     *
     * @return Flash The flash messages.
     */
    public function getFlash(): Flash
    {
        return $this->flash ??= new Flash($this->getSession());
    }

    /**
     * Returns (and forgets) the URL the user wanted to visit before being redirected to the login page.
     *
     * Typically used after a successful login, see BaseController::redirectToIntended(). The URL is returned only
     * once and only if it is not older than INTENDED_URL_TTL.
     *
     * @return string|null A local URL (path and query, e.g. "/?c=dashboard&a=index"), or null if there is none.
     */
    public function pullIntendedUrl(): ?string
    {
        $intended = $this->getSession()->pull(self::INTENDED_URL_KEY);
        if (
            !is_array($intended) || !is_string($intended['url'] ?? null)
            || time() - ($intended['time'] ?? 0) > self::INTENDED_URL_TTL
        ) {
            return null;
        }
        return Url::isLocal($intended['url']) ? $intended['url'] : null;
    }

    /**
     * Remembers the URL the anonymous user wanted to visit, before redirecting them to the login page.
     *
     * For GET requests it is the requested URL. Other requests (e.g. a form submitted after the session has expired)
     * cannot be repeated by a redirect, so the page with the form (HTTP Referer) is remembered instead, but only if it
     * belongs to this application. Only the path and query are stored, so the redirect always stays on this site.
     */
    private function rememberIntendedUrl(): void
    {
        if ($this->request->isGet()) {
            $url = $this->request->server('REQUEST_URI');
        } else {
            $url = $this->request->refererPath();
        }

        if (is_string($url) && Url::isLocal($url)) {
            $this->getSession()->set(self::INTENDED_URL_KEY, ['url' => $url, 'time' => time()]);
        } else {
            // Do not keep an older target, the user now wanted to go somewhere else
            $this->getSession()->remove(self::INTENDED_URL_KEY);
        }
    }

    /**
     * Checks the CSRF token of the current request, if the CSRF protection is enabled and the request can change data
     * (POST, PUT, PATCH, DELETE). The controller can disable the check for some actions, see
     * BaseController::requiresCsrfToken().
     *
     * @return void
     * @throws HttpException 403 if the token is missing or invalid, 413 if the request body was discarded by PHP
     *                       because it exceeded post_max_size (the token is then missing too).
     */
    private function verifyCsrfToken(): void
    {
        if (!$this->config->csrfProtection
            || !Csrf::isProtectedMethod($this->request)
            || !$this->router->getController()->requiresCsrfToken($this->router->getAction())
            || $this->getCsrf()->isValid($this->request)
        ) {
            return;
        }

        // PHP discards the whole POST body (including the token) if it is larger than post_max_size
        $contentLength = (int)($this->request->server('CONTENT_LENGTH') ?? 0);
        $postMaxSize = self::iniSizeToBytes((string)ini_get('post_max_size'));
        if ($postMaxSize > 0 && $contentLength > $postMaxSize) {
            throw new HttpException(413, "The request is larger than the PHP limit post_max_size ("
                . ini_get('post_max_size') . "), so all submitted data was discarded.");
        }

        throw new HttpException(403, "Invalid or missing CSRF token. Insert <?= \$csrf->field() ?> into the form, "
            . "or send the token in the " . Csrf::HEADER_NAME . " header. The page may also have been open too long "
            . "(the session expired) - reload it and try again.");
    }

    /**
     * Checks that the action accepts the HTTP method of the request (attribute #[AllowedMethods(...)] of the action).
     *
     * @return void
     * @throws HttpException 405 if the method is not allowed (the Allow header lists the allowed methods).
     */
    private function verifyHttpMethod(): void
    {
        $allowed = $this->router->getAllowedMethods();
        $method = strtoupper((string)($this->request->server('REQUEST_METHOD') ?? 'GET'));
        if ($allowed === null || in_array($method, $allowed, true)) {
            return;
        }
        header('Allow: ' . implode(', ', $allowed));
        throw new HttpException(405, "Action {$this->router->getAction()} accepts only the "
            . implode(', ', $allowed) . " method, not $method. Actions that change data must be called by a form "
            . "with method=\"post\" (or by fetch() with the method POST), not by a link.");
    }

    /**
     * Converts a size from php.ini (e.g. "8M", "512K", "1G") to bytes.
     *
     * @param string $size The size from php.ini.
     * @return int The size in bytes (0 means unlimited).
     */
    private static function iniSizeToBytes(string $size): int
    {
        $size = trim($size);
        $value = (int)$size;
        return match (strtolower(substr($size, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
    }

    /**
     * Gets the current application user.
     *
     * @return AppUser The current application user.
     */
    public function getAppUser(): AppUser
    {
        return $this->auth?->getUser() ?? new AppUser();
    }

    /**
     * Register a global PHP error handler that throws ErrorException for all non-suppressed errors.
     */
    private function registerErrorHandler(): void
    {
        set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0) {
            // Respect error suppression and current error_reporting level
            if (!(error_reporting() & $severity)) {
                return false; // allow normal PHP error handling (e.g., for @ operator)
            }

            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
    }

    /**
     * Register a shutdown handler to convert fatal errors into HttpException processed by the framework.
     */
    private function registerShutdownHandler(): void
    {
        $app = $this;
        register_shutdown_function(static function () use ($app) {
            $last = error_get_last();
            if ($last === null) {
                return;
            }

            $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
            if (!in_array($last['type'], $fatalTypes, true)) {
                return;
            }

            // Try to clean any partial output to avoid mixing with error page
            $prevLevel = ob_get_level();
            while ($prevLevel > 0) {
                ob_end_clean();
                $currLevel = ob_get_level();
                if ($currLevel >= $prevLevel) {
                    // Buffer level did not decrease, break to avoid infinite loop
                    break;
                }
                $prevLevel = $currLevel;
            }

            $errorEx = new \ErrorException($last['message'] ?? 'Fatal error', 0, $last['type'] ?? E_ERROR, $last['file'] ?? 'unknown', $last['line'] ?? 0);
            $httpEx = HttpException::from($errorEx, 500);

            try {
                $handler = new ($app->getConfig()->errorHandlerClass)();
                $handler->handleError($app, $httpEx)->send();
            } catch (\Throwable $e) {
                // Last-resort fallback if even the handler fails
                if (!headers_sent()) {
                    http_response_code(500);
                    header('Content-Type: text/plain; charset=utf-8');
                }
                echo 'Internal Server Error';
            }
        });
    }
}
