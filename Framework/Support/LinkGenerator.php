<?php

namespace Framework\Support;

use Exception;
use Framework\Core\Router;
use Framework\Http\Request;

/**
 * Class LinkGenerator
 *
 * A helper class that facilitates the generation of URL links for different controllers and actions within
 * the application. This class leverages the current request context to create URLs that are appropriate for the current
 * routing setup.
 *
 * The LinkGenerator can construct both relative and absolute URLs and allows for the inclusion of parameters
 * in the generated URLs.
 *
 * @package App\Core
 */
class LinkGenerator
{
    private Request $request;
    private Router $router;
    private ?string $appUrl;

    /**
     * LinkGenerator constructor.
     *
     * Initializes the LinkGenerator with the current Request and Router instances.
     *
     * @param Request $request The current HTTP request object, used to retrieve base URL and query parameters.
     * @param Router $router The router instance, used to resolve controller and action names.
     */
    public function __construct(Request $request, Router $router, ?string $appUrl = null)
    {
        $this->request = $request;
        $this->router = $router;
        $this->appUrl = $appUrl === null ? null : rtrim($appUrl, '/');
    }

    /**
     * Generates a URL to a specific controller/action.
     *
     * This method allows the creation of URLs based on the application's routing configuration. The destination can be
     * specified as a string in the format "controller.action" or as an associative array of parameters. The method can
     * also return either a relative or absolute URL depending on the provided parameters.
     *
     * Examples:
     * - url("home.index")                                    // URL for HomeController's index action
     * - url("index")                                         // URL for the current controller's index action
     * - url("home.index", ["param1" => 1, "param2" => true]) // URL with parameters for HomeController's index action
     * - url("index", ["param1" => 1, "param2" => true])      // URL with parameters for the current controller and
     *                                                           index action
     * - url(["param1" => 1, "param2" => true])               // URL for current controller and action with parameters
     * - url("home.index", ["param1" => 1], true)             // Absolute url HomeController's index action
     *                                                           with parameters
     *
     * @param string|array $destination The controller and action (format: "controller.action") or an associative array
     *                                  of parameters.
     * @param array $parameters Optional parameters to include in the URL.
     * @param bool $absolute If true, returns the URL as an absolute URL (including the domain name).
     * @param bool $appendParameters If true, appends current request GET parameters to the generated URL.
     * @return string The generated URL.
     * @throws Exception If the parameters are incorrectly combined.
     */
    public function url(
        string|array $destination,
        array $parameters = [],
        bool $absolute = false,
        bool $appendParameters = false
    ): string {
        // If destination is an array, set parameters accordingly
        if (is_array($destination)) {
            if ($parameters != []) {
                $caller = debug_backtrace()[0];
                throw new Exception(
                    "Wrong parameters combination in url() call at {$caller['file']}:{$caller['line']}"
                );
            }

            $parameters = $destination;
            $destination = "{$this->router->getControllerName()}.{$this->router->getAction()}";
        }

        // If destination does not specify a controller, assume current controller
        if (!str_contains($destination, ".")) {
            $destination = "{$this->router->getControllerName()}.{$destination}";
        }

        // Split the destination into controller and action
        list($controller, $action) = explode(".", $destination);

        // Build query arguments
        $args = $appendParameters ? $this->request->get() : [];
        $args = ["c" => lcfirst($controller), "a" => $action != "index" ? $action : null] + $parameters + $args;

        // Determine the base URL (APP_URL if it is configured, the Host header from the client is not trusted)
        $basePath = "";
        if ($absolute) {
            $basePath = $this->appUrl !== null
                ? $this->appUrl . '/' . basename($this->scriptPath())
                : $this->request->getBaseUrl();
        }

        // Construct and return the final URL
        return self::encodeUnsafeCharacters($basePath . "?" . http_build_query($args));
    }

    /**
     * Tells whether the destination is the current page, e.g. to highlight the active item of the menu:
     * `<a class="nav-link <?= $link->isCurrent('home.contact') ? 'active' : '' ?>" ...>`.
     *
     * @param string $destination "controller.action", "controller.*" (any action of the controller), or "action" (an
     *                            action of the current controller). The letter case of the controller does not matter.
     * @return bool True if the current request is handled by the destination.
     */
    public function isCurrent(string $destination): bool
    {
        if (!str_contains($destination, '.')) {
            $destination = $this->router->getControllerName() . '.' . $destination;
        }
        [$controller, $action] = explode('.', $destination, 2);
        return strcasecmp($controller, $this->router->getControllerName()) === 0
            && ($action === '*' || $action === $this->router->getAction());
    }

    /**
     * Generates a URL to a static asset under the public web root.
     *
     * Examples:
     * - asset('css/styl.css')               // relative to app base path
     * - asset('/css/styl.css')              // leading slash is normalized
     * - asset('favicons/favicon-32x32.png') // favicon path
     * - asset('js/app.js', true)            // absolute URL with scheme and host
     *
     * Characters that are not allowed in a URL (e.g. a space, quotes, < and >) are percent-encoded, so the URL can be
     * printed into an HTML attribute also if the path contains data from a user (e.g. a file name).
     */
    public function asset(string $path, bool $absolute = false): string
    {
        $dir = rtrim(str_replace('\\', '/', dirname($this->scriptPath())), '/');
        $assetPath = '/' . ltrim($path, '/');

        if ($absolute && $this->appUrl !== null) {
            return self::encodeUnsafeCharacters($this->appUrl . $assetPath);
        }
        if ($absolute) {
            $protocol = $this->request->isHttps() ? 'https' : 'http';
            $host = $this->request->server('HTTP_HOST') ?? '';
            return self::encodeUnsafeCharacters($protocol . '://' . $host . $dir . $assetPath);
        }

        return self::encodeUnsafeCharacters(($dir ?: '') . $assetPath);
    }

    /**
     * Percent-encodes the characters that are not allowed in a URL (RFC 3986) and the apostrophe. The result contains
     * no HTML special characters except "&" (harmless in an attribute), so it is safe to print it into a quoted HTML
     * attribute (href="...", src='...') without escaping. Characters with a meaning in a URL (/ ? # & = % ...) are kept.
     *
     * @param string $url The URL.
     * @return string The URL with the unsafe characters encoded.
     */
    private static function encodeUnsafeCharacters(string $url): string
    {
        return preg_replace_callback(
            "~[^A-Za-z0-9\\-._\\~!$&()*+,;=:@/?#%\\[\\]]~",
            fn(array $match) => rawurlencode($match[0]),
            $url
        );
    }

    /**
     * Returns the URL path of the entry script (e.g. /index.php or /~student/project/public/index.php).
     *
     * SCRIPT_NAME is used, not PHP_SELF: PHP_SELF contains also the path after the script name chosen by the client
     * (/index.php/"><img onerror=...>), which would be printed into every link of the page (cross-site scripting).
     *
     * @return string The path of the entry script.
     */
    private function scriptPath(): string
    {
        $path = $this->request->server('SCRIPT_NAME');
        return is_string($path) && $path !== '' ? $path : '/index.php';
    }
}
