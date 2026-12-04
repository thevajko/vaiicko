<?php

namespace Framework\Http;

/**
 * Class Request
 *
 * Represents an HTTP request. This class provides an interface for accessing various components of the request such as
 * query parameters, POST data, server variables, uploaded files, and cookies. It abstracts the access to global
 * PHP variables, allowing for easier and more organized handling of incoming requests in web applications.
 *
 * @package App\Core\Http
 */
class Request
{
    private array $get;      // Stores query parameters from the URL (e.g., ?key=value)
    private array $post;     // Stores data submitted through HTTP POST requests
    private array $server;   // Contains server and execution environment variables (e.g., headers, request method)
    private array $files;    // Stores uploaded files from the request
    private array $cookies;   // Stores cookies sent by the client
    private ?string $body = null; // Cached raw request body (php://input), loaded lazily

    /**
     * Request constructor
     *
     * Initializes the request properties with data from global PHP variables. This constructor populates the instance
     * properties with the current request's data immediately upon instantiation.
     */
    public function __construct()
    {
        $this->get = $_GET;
        $this->post = $_POST;
        $this->server = $_SERVER;
        $this->files = $_FILES;
        $this->cookies = $_COOKIE;
    }

    /**
     * Determines if the request method is GET.
     *
     * @return bool True if the request method is GET, otherwise false.
     */
    public function isGet(): bool
    {
        return $this->server('REQUEST_METHOD') === 'GET';
    }

    /**
     * Determines if the request method is POST.
     *
     * @return bool True if the request method is POST, otherwise false.
     */
    public function isPost(): bool
    {
        return $this->server('REQUEST_METHOD') === 'POST';
    }

    /**
     * Checks if the request was made using AJAX.
     *
     * This method relies on the presence of the HTTP_X_REQUESTED_WITH header which is typically set to 'xmlhttprequest'
     * in AJAX calls.
     *
     * @return bool True if the request is an AJAX request, otherwise false.
     */
    public function isAjax(): bool
    {
        return $this->server('HTTP_X_REQUESTED_WITH') !== null &&
            strtolower($this->server('HTTP_X_REQUESTED_WITH')) == 'xmlhttprequest';
    }

    /**
     * Checks if the request was sent by a script (fetch(), XMLHttpRequest) and not by a page navigation.
     *
     * Modern browsers send the Sec-Fetch-Dest header with every request: "document" for a page navigation, "empty"
     * for fetch() and XMLHttpRequest. Unlike isAjax(), it works also for fetch() without any custom headers.
     *
     * Note: browsers send the Sec-Fetch-* headers only to secure origins (HTTPS or localhost), so on plain HTTP with
     * another host name, this method returns false.
     *
     * @return bool True if the request was sent by a script, otherwise false.
     */
    public function isFetch(): bool
    {
        return strtolower((string)($this->server('HTTP_SEC_FETCH_DEST') ?? '')) === 'empty';
    }

    /**
     * Checks if the request body contains JSON data.
     *
     * Parameters of the media type are ignored, so e.g. "application/json; charset=utf-8" is also recognized.
     *
     * @return bool True if the request body has a Content-Type of "application/json", otherwise false.
     */
    public function isJson(): bool
    {
        return self::mediaTypes($this->server('CONTENT_TYPE'))[0] === 'application/json';
    }

    /**
     * Checks if the client requests a JSON formatted response.
     *
     * This method checks whether the 'Accept' header of the request lists the media type 'application/json'. The
     * header may contain more media types and parameters, e.g. "application/json, text/plain;q=0.9". The wildcard
     * media type alone (sent by browsers) does not mean that the client wants JSON.
     *
     * @return bool True if the client expects a JSON response, otherwise false.
     */
    public function wantsJson(): bool
    {
        return in_array('application/json', self::mediaTypes($this->server('HTTP_ACCEPT')), true);
    }

    /**
     * Checks if the request was sent over a secure HTTPS connection.
     *
     * Note: if the application runs behind a reverse proxy, the proxy must pass the information about HTTPS to the
     * web server (e.g. as the HTTPS server variable).
     *
     * @return bool True if the request uses HTTPS, otherwise false.
     */
    public function isHttps(): bool
    {
        $https = strtolower((string)($this->server('HTTPS') ?? ''));
        return ($https !== '' && $https !== 'off')
            || strtolower((string)($this->server('REQUEST_SCHEME') ?? '')) === 'https'
            || (string)($this->server('SERVER_PORT') ?? '') === '443';
    }

    /**
     * Returns the raw request body.
     *
     * The body is read from php://input only once and cached, so this method (and json()) can be called
     * repeatedly within a single request.
     *
     * @return string The raw request body (empty string if there is none).
     */
    public function body(): string
    {
        if ($this->body === null) {
            $this->body = (string)file_get_contents('php://input');
        }
        return $this->body;
    }

    /**
     * Reads and decodes the request body as a JSON object.
     *
     * Can be called multiple times; the raw body is cached and decoded on each call, so every call returns
     * a fresh copy of the data.
     *
     * @return mixed The decoded JSON object.
     * @throws \JsonException If the JSON cannot be decoded due to syntax errors.
     */
    public function json(): mixed
    {
        return json_decode($this->body(), flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Checks if the request contains a specific key in either POST or GET data.
     *
     * @param string $key The key to check for in the request data.
     * @return bool True if the key exists in either POST or GET data, otherwise false.
     */
    public function hasValue(string $key): bool
    {
        return isset($this->post[$key]) || isset($this->get[$key]);
    }

    /**
     * Retrieves a query parameter from the request.
     *
     * If a specific key is provided, it returns the corresponding value; if no key is specified, it returns all query
     * parameters as an array.
     *
     * @param string|null $key The key of the query parameter to retrieve, or null to retrieve all.
     * @return mixed The value of the specified parameter or an array of all parameters if key is null.
     */
    public function get(?string $key = null): mixed
    {
        return $key === null ? $this->get : ($this->get[$key] ?? null);
    }

    /**
     * Retrieves a POST parameter from the request.
     *
     * If a specific key is provided, it returns the corresponding value; if no key is specified, it returns all POST
     * parameters as an array.
     *
     * @param string|null $key The key of the POST parameter to retrieve, or null to retrieve all.
     * @return mixed The value of the specified parameter or an array of all parameters if key is null.
     */
    public function post(?string $key = null): mixed
    {
        return $key === null ? $this->post : ($this->post[$key] ?? null);
    }

    /**
     * Returns a GET parameter (from the URL) as a string.
     *
     * The contract: a missing parameter returns $default; a parameter that is not a string (e.g. an array sent as
     * ?name[]=x) ends with the error 400 Bad Request. The value is not trimmed or validated otherwise, check its length
     * and format yourself (and show an error in the form).
     *
     * @param string $key Name of the parameter.
     * @param string $default Value returned if the parameter is missing.
     * @return string The value of the parameter.
     * @throws HttpException 400 if the parameter is not a string.
     */
    public function getString(string $key, string $default = ''): string
    {
        return self::toString($this->get[$key] ?? null, $key, $default);
    }

    /**
     * Returns a POST parameter (from a form) as a string, see getString() for the contract.
     *
     * @param string $key Name of the parameter.
     * @param string $default Value returned if the parameter is missing.
     * @return string The value of the parameter.
     * @throws HttpException 400 if the parameter is not a string.
     */
    public function postString(string $key, string $default = ''): string
    {
        return self::toString($this->post[$key] ?? null, $key, $default);
    }

    /**
     * Returns a GET parameter (from the URL) as an integer, e.g. the ID of a record.
     *
     * The contract: a missing or empty parameter returns $default; a value that is not a whole number ("abc", "5abc",
     * "1.5", an array) or is out of the range $min..$max ends with the error 400 Bad Request. Unlike the cast (int),
     * which turns "5abc" into 5 and an array into 1, an invalid value never becomes another valid number.
     *
     * @param string $key Name of the parameter.
     * @param int|null $default Value returned if the parameter is missing or empty.
     * @param int|null $min The smallest allowed value (null = no limit), e.g. 1 for an ID.
     * @param int|null $max The largest allowed value (null = no limit).
     * @return int|null The value of the parameter, or $default.
     * @throws HttpException 400 if the value is not a whole number in the range.
     */
    public function getInt(string $key, ?int $default = null, ?int $min = null, ?int $max = null): ?int
    {
        return self::toInt($this->get[$key] ?? null, $key, $default, $min, $max);
    }

    /**
     * Returns a POST parameter (from a form) as an integer, see getInt() for the contract.
     *
     * @param string $key Name of the parameter.
     * @param int|null $default Value returned if the parameter is missing or empty.
     * @param int|null $min The smallest allowed value (null = no limit), e.g. 1 for an ID.
     * @param int|null $max The largest allowed value (null = no limit).
     * @return int|null The value of the parameter, or $default.
     * @throws HttpException 400 if the value is not a whole number in the range.
     */
    public function postInt(string $key, ?int $default = null, ?int $min = null, ?int $max = null): ?int
    {
        return self::toInt($this->post[$key] ?? null, $key, $default, $min, $max);
    }

    private static function toString(mixed $value, string $key, string $default): string
    {
        if ($value === null) {
            return $default;
        }
        if (!is_string($value)) {
            throw new HttpException(400, "Parameter \"$key\" must be a text.");
        }
        return $value;
    }

    private static function toInt(mixed $value, string $key, ?int $default, ?int $min, ?int $max): ?int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        $options = array_filter(['min_range' => $min, 'max_range' => $max], fn($limit) => $limit !== null);
        $int = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => $options]) : false;
        if ($int === false) {
            $range = $min !== null || $max !== null ? ' in the range ' . ($min ?? '…') . ' to ' . ($max ?? '…') : '';
            throw new HttpException(400, "Parameter \"$key\" must be a whole number$range.");
        }
        return $int;
    }

    /**
     * Retrieves a SERVER variable from the request.
     *
     * If a specific key is provided, it returns the corresponding value; if no key is specified, it returns all server
     * variables as an array.
     *
     * @param string|null $key The key of the server variable to retrieve, or null to retrieve all.
     * @return mixed The value of the specified variable or an array of all variables if key is null.
     */
    public function server(?string $key = null): mixed
    {
        return $key === null ? $this->server : ($this->server[$key] ?? null);
    }

    /**
     * Retrieves uploaded files from the request.
     *
     * If a specific key is provided, it returns the corresponding UploadedFile object; if no key is specified,
     * it returns an array of all uploaded files (indexed by the names of the form fields).
     *
     * If more files were uploaded in one form field (e.g. `<input type="file" name="photos[]" multiple>`), an array
     * of UploadedFile objects is returned for that field.
     *
     * @param string|null $key The key of the file to retrieve, or null to retrieve all.
     * @return UploadedFile|UploadedFile[]|null The UploadedFile object or an array of files, or null if not found.
     */
    public function file(?string $key = null): UploadedFile|array|null
    {
        if ($key === null) {
            return array_map(fn($file) => self::toUploadedFiles($file), $this->files);
        }
        return isset($this->files[$key]) ? self::toUploadedFiles($this->files[$key]) : null;
    }

    /**
     * Converts one item of the $_FILES array to the UploadedFile object, or to the array of UploadedFile objects, if
     * more files were uploaded in one form field (PHP then stores the names, sizes, etc. in separate arrays).
     *
     * @param array $fileData The item of the $_FILES array.
     * @return UploadedFile|UploadedFile[] The uploaded file or files.
     */
    private static function toUploadedFiles(array $fileData): UploadedFile|array
    {
        if (!is_array($fileData['name'])) {
            return new UploadedFile($fileData);
        }
        $files = [];
        foreach (array_keys($fileData['name']) as $index) {
            $files[$index] = self::toUploadedFiles(array_map(fn($values) => $values[$index], $fileData));
        }
        return $files;
    }

    /**
     * Retrieves the first value for a given key from the request data, checking POST parameters first, followed by GET
     * parameters.
     *
     * @param string $key The key to search for in the request data.
     * @return mixed|null The found value or null if not found.
     */
    public function value(string $key): mixed
    {
        return $this->post($key) ?? $this->get($key);
    }

    /**
     * Retrieves a cookie value from the request.
     *
     * If a specific key is provided, it returns the corresponding cookie value; if no key is specified, it returns all
     * cookies as an array.
     *
     * @param string|null $key The key of the cookie to retrieve, or null to retrieve all.
     * @return mixed The value of the specified cookie or an array of cookies if key is null.
     */
    public function cookie(?string $key = null): mixed
    {
        return $key === null ? $this->cookies : ($this->cookies[$key] ?? null);
    }

    /**
     * Constructs and returns the base URL of the current request.
     *
     * The base URL is derived from the SCRIPT_NAME and HTTP_HOST server variables, determining the appropriate protocol
     * (HTTP or HTTPS) using isHttps(). SCRIPT_NAME is used instead of PHP_SELF, because PHP_SELF contains also the path
     * after the script name (e.g. /index.php/anything), which is chosen by the client.
     *
     * Warning: the host comes from the Host header sent by the client. For URLs sent outside the application (e.g. a link
     * in an e-mail), set APP_URL in .env, LinkGenerator then uses it instead (see Config::$appUrl).
     *
     * @return string The full base URL, including the scheme, host, and script path.
     */
    public function getBaseUrl(): string
    {
        $path = $this->server('SCRIPT_NAME');
        $hostName = $this->server('HTTP_HOST');

        // Determine the request protocol (HTTP or HTTPS)
        $protocol = $this->isHttps() ? 'https' : 'http';

        return $protocol . '://' . $hostName . $path;
    }

    /**
     * Returns the path and query of the HTTP Referer (the page with the link or the form), if it is a page of this
     * application (the same host and port).
     *
     * The Referer header can be missing (the browser or the user may disable it), so always use a default value.
     *
     * @return string|null The local part of the referer (e.g. "/?c=post&a=edit&id=5"), or null.
     */
    public function refererPath(): ?string
    {
        $referer = $this->server('HTTP_REFERER');
        if (!is_string($referer) || $referer === '') {
            return null;
        }
        $parts = parse_url($referer);
        $host = $this->server('HTTP_HOST');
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
     * Parses a header value with media types (Content-Type, Accept) to the list of media types without parameters.
     *
     * @param mixed $headerValue The value of the header, e.g. "application/json, text/plain;q=0.9".
     * @return string[] Lowercase media types, e.g. ['application/json', 'text/plain']; [''] if the header is empty.
     */
    private static function mediaTypes(mixed $headerValue): array
    {
        return array_map(
            fn($part) => strtolower(trim(explode(';', $part)[0])),
            explode(',', (string)($headerValue ?? ''))
        );
    }
}
