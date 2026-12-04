<?php

namespace Framework\Core;

use Framework\Auth\AppUser;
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
        Model::configure(new ($config->dbConventionsClass)(), $config->modelRequireFillable);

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
     * Runs the application, processing the incoming request and generating a response.
     *
     * This method handles routing, controller actions, authorization, and error management.
     *
     * @throws \Exception If an error occurs that is not an HttpException.
     */
    public function run(): void
    {
        ob_start();
        // The response that was sent to the client (used to decide whether the SQL log can be appended)
        $sentResponse = null;

        try {
            // Process the incoming URL to determine the appropriate controller and action.
            $this->router->processURL();

            // Inject the current application instance into the controller.
            call_user_func([$this->router->getController(), 'setApp'], $this);

            // Attempt to authorize the requested action.
            if ($this->router->getController()->authorize($this->request, $this->router->getAction())) {
                // The action may restrict the HTTP methods by the #[AllowedMethods(...)] attribute
                $this->verifyHttpMethod();

                // Requests that can change data must contain a valid CSRF token (checked after the authorization,
                // so an anonymous user with an expired session is redirected to the login page instead)
                $this->verifyCsrfToken();

                // Call the specified action method on the controller with Request as required parameter (no reflection)
                $response = call_user_func([$this->router->getController(), $this->router->getAction()], $this->request);

                // If the response is valid, send it to the client.
                if ($response instanceof Response) {
                    $sentResponse = $this->send($response);
                } else {
                    throw new \Exception("Action " . $this->router->getFullControllerName() . "." .
                        $this->router->getAction() . " didn't return an instance of Response.");
                }
            } else {
                // If authorization fails, check if the user is logged in or redirect to the login page.
                if (($this->auth?->getUser()?->isLoggedIn()) || $this->config->loginUrl === null) {
                    throw new HttpException(403); // Forbidden access
                } elseif (
                    $this->request->isAjax() || $this->request->isFetch()
                    || $this->request->wantsJson() || $this->request->isJson()
                ) {
                    // AJAX/fetch requests (e.g. after the session has expired) must not be redirected to the login
                    // page: fetch() would silently follow the redirect and receive HTML with status 200.
                    throw new HttpException(401); // Unauthorized - client should handle re-login
                } else {
                    // Remember where the user wanted to go, so the login can return there (redirectToIntended())
                    $this->rememberIntendedUrl();
                    $sentResponse = $this->send(new RedirectResponse($this->config->loginUrl));
                }
            }
        } catch (\Throwable $exception) {
            // Clear any partially rendered output.
            ob_end_clean();

            // Wrap non-HTTP exceptions in an HttpException.
            if (!($exception instanceof HttpException)) {
                $exception = HttpException::from($exception);
            }

            // Get the configured error handler and process the error.
            $errorHandler = new ($this->config->errorHandlerClass)();
            $sentResponse = $this->send($errorHandler->handleError($this, $exception));
        }

        // If SQL debugging is enabled, display executed SQL queries. Only HTML pages (and redirects, which are shown
        // as a page with a link in the debug mode) are extended, other responses (e.g. JSON) would be corrupted.
        if ($this->config->showSqlQuery
            && ($sentResponse instanceof ViewResponse || $sentResponse instanceof RedirectResponse)
        ) {
            $queries = array_map(function ($q) {
                $lines = explode("\n", $q);
                $query = "Sent ";
                foreach ($lines as $line) {
                    if (preg_match("/^Sent SQL: \[\d+]/", $line)) {
                        $query = $line;
                    } elseif (preg_match("/^Params:\s+\d+/", $line)) {
                        break;
                    } else {
                        $query .= $line . "\n";
                    }
                }
                return '<pre>' . trim($query) . '</pre>'; // Format the query for display.
            }, Connection::getQueryLog());
            echo implode(PHP_EOL . PHP_EOL, $queries);
        }
    }

    /**
     * Sends the response to the client.
     *
     * In the SQL debug mode, a redirect is not performed: a page with a link is shown instead, so the executed SQL
     * queries can be displayed below it.
     *
     * @param Response $response The response to send.
     * @return Response The sent response.
     */
    private function send(Response $response): Response
    {
        if ($this->config->showSqlQuery && $response instanceof RedirectResponse) {
            echo 'In SQL debug mode you have to <a href="'
                . htmlspecialchars($response->getRedirectUrl(), ENT_QUOTES) . '">follow redirect</a> manually.';
        } else {
            $response->send();
        }
        return $response;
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
            // Create a new session if not already created (on HTTPS with the Secure cookie)
            return $this->session = new Session($this->request->isHttps());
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
     * @return string|null A local URL (path and query, e.g. "/?c=admin&a=index"), or null if there is none.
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
        return self::isLocalUrl($intended['url']) ? $intended['url'] : null;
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
            $url = $this->localPartOfReferer();
        }

        if (is_string($url) && self::isLocalUrl($url)) {
            $this->getSession()->set(self::INTENDED_URL_KEY, ['url' => $url, 'time' => time()]);
        } else {
            // Do not keep an older target, the user now wanted to go somewhere else
            $this->getSession()->remove(self::INTENDED_URL_KEY);
        }
    }

    /**
     * Returns the path and query of the HTTP Referer, if it points to this application (the same host and port).
     *
     * @return string|null The local part of the referer (e.g. "/?c=post&a=edit&id=5"), or null.
     */
    private function localPartOfReferer(): ?string
    {
        $referer = $this->request->server('HTTP_REFERER');
        if (!is_string($referer) || $referer === '') {
            return null;
        }
        $parts = parse_url($referer);
        $host = $this->request->server('HTTP_HOST');
        if (
            $parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || !isset($parts['host']) || !is_string($host)
            || strcasecmp($parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''), $host) !== 0
        ) {
            return null;
        }
        return ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /**
     * Checks that the URL is a local absolute path (e.g. "/?c=home"), so a redirect to it cannot lead to another site.
     *
     * URLs like "//evil.example" or "/\evil.example" are treated by browsers as links to another host
     * (open redirect), and control characters could be used to inject HTTP headers.
     *
     * @param string $url The URL to check.
     * @return bool True if the URL is a safe local path.
     */
    private static function isLocalUrl(string $url): bool
    {
        return str_starts_with($url, '/')
            && !str_starts_with($url, '//')
            && !str_starts_with($url, '/\\')
            && !preg_match('/[\x00-\x1F\x7F]/', $url);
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
