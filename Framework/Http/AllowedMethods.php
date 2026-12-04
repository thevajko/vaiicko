<?php

namespace Framework\Http;

/**
 * Attribute AllowedMethods
 *
 * Restricts the HTTP methods an action accepts. It is written right above the action in the controller:
 *
 *     #[AllowedMethods('POST')]
 *     public function delete(Request $request): Response { ... }
 *
 * A request with another method ends with the error 405 Method Not Allowed (with the Allow header). Actions that change
 * data (save, delete, logout, ...) should accept only POST: a GET request can be sent by a plain link or by an image
 * on a foreign website (<img src="...">), and the CSRF token is checked only for POST, PUT, PATCH and DELETE.
 *
 * An action without this attribute accepts any method. If GET is allowed, HEAD is allowed too (it is a GET without
 * the body, e.g. used by browsers and search engines to check a page).
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class AllowedMethods
{
    /**
     * @var string[] Allowed HTTP methods in upper case, e.g. ['POST'].
     */
    public readonly array $methods;

    /**
     * @param string ...$methods Allowed HTTP methods, e.g. 'POST', or 'GET', 'POST'.
     */
    public function __construct(string ...$methods)
    {
        if ($methods === []) {
            throw new \InvalidArgumentException('AllowedMethods requires at least one HTTP method, e.g. #[AllowedMethods(\'POST\')].');
        }
        $methods = array_map('strtoupper', $methods);
        if (in_array('GET', $methods, true) && !in_array('HEAD', $methods, true)) {
            $methods[] = 'HEAD';
        }
        $this->methods = array_values(array_unique($methods));
    }
}
