<?php

namespace Framework\Http;

/**
 * Class Csrf
 *
 * Protection against the Cross-Site Request Forgery (CSRF) attack. A CSRF attack is a request (e.g. a form submission)
 * that a foreign website sends from the browser of a logged-in user. The browser attaches the session cookie, so
 * without protection the application cannot distinguish it from a request sent by the user.
 *
 * The protection uses a secret token stored in the session. Every form that changes data must send the token back,
 * which a foreign website cannot do, because it cannot read it. The framework checks the token automatically for all
 * requests that can change data (POST, PUT, PATCH, DELETE), see App::run() and Configuration::CSRF_PROTECTION.
 *
 * Usage in views (the helper is available as $csrf):
 *
 *   <form method="post" action="...">
 *       <?= $csrf->field() ?>
 *       ...
 *   </form>
 *
 * Usage with fetch(): the token is in the <meta name="csrf-token"> tag of the layout and it is sent in the
 * X-CSRF-Token header, e.g. using the csrfToken() helper from public/js/script.js:
 *
 *   fetch(url, {method: 'POST', headers: {'X-CSRF-Token': csrfToken()}, body: ...})
 *
 * One token is used for the whole session (not one per form), so the Back button and more open tabs work.
 *
 * @package Framework\Http
 */
class Csrf
{
    /**
     * Name of the form field with the token.
     */
    public const FIELD_NAME = '_token';

    /**
     * Name of the HTTP header with the token (for fetch() and AJAX requests).
     */
    public const HEADER_NAME = 'X-CSRF-Token';

    /**
     * Session key for storing the token.
     */
    public const SESSION_KEY = 'fw.session.csrf.token';

    /**
     * HTTP methods that do not change data and therefore are not checked.
     */
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    /**
     * @var Session The session in which the token is stored.
     */
    private Session $session;

    /**
     * Csrf constructor.
     *
     * @param Session $session The session in which the token is stored.
     */
    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    /**
     * Returns the CSRF token of the current session, a new token is generated if there is none.
     *
     * @return string The token (64 hexadecimal characters).
     */
    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }
        return $token;
    }

    /**
     * Returns the HTML of a hidden form field with the token. Insert it into every form that uses the POST method.
     *
     * @return string The HTML code, e.g. <input type="hidden" name="_token" value="...">.
     */
    public function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD_NAME . '" value="' . $this->token() . '">';
    }

    /**
     * Returns the HTML of a meta tag with the token. It is inserted into the layout, so JavaScript can read the token
     * and send it in the X-CSRF-Token header with fetch() requests.
     *
     * @return string The HTML code, e.g. <meta name="csrf-token" content="...">.
     */
    public function meta(): string
    {
        return '<meta name="csrf-token" content="' . $this->token() . '">';
    }

    /**
     * Discards the current token, a new one is generated when it is needed next time. It should be called when the
     * privileges of the user change (typically after a successful login).
     *
     * @return void
     */
    public function regenerate(): void
    {
        $this->session->remove(self::SESSION_KEY);
    }

    /**
     * Checks whether the request has to contain the token, i.e. whether its HTTP method can change data.
     *
     * @param Request $request The HTTP request.
     * @return bool True for POST, PUT, PATCH, DELETE and other non-safe methods, otherwise false.
     */
    public static function isProtectedMethod(Request $request): bool
    {
        $method = strtoupper((string)($request->server('REQUEST_METHOD') ?? 'GET'));
        return !in_array($method, self::SAFE_METHODS, true);
    }

    /**
     * Checks whether the request contains the valid token, either in the form field _token or in the X-CSRF-Token
     * header.
     *
     * @param Request $request The HTTP request.
     * @return bool True if the token is valid, otherwise false.
     */
    public function isValid(Request $request): bool
    {
        $expected = $this->session->get(self::SESSION_KEY);
        $sent = $request->post(self::FIELD_NAME) ?? $request->server('HTTP_X_CSRF_TOKEN');

        return is_string($expected) && $expected !== ''
            && is_string($sent)
            && hash_equals($expected, $sent); // Constant-time comparison (protection against timing attacks)
    }
}
