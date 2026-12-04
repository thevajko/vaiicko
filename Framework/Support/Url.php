<?php

namespace Framework\Support;

/**
 * Class Url
 *
 * Helpers for URLs.
 */
final class Url
{
    /**
     * Checks that the URL leads to this application, so a redirect to it cannot lead to another site (open redirect).
     *
     * Allowed are a local absolute path ("/?c=home", "/sub/dir/index.php?c=post") and a relative URL with only the query
     * string ("?c=post&a=index", as created by $link->url()). Not allowed are absolute URLs ("https://evil.example"),
     * protocol-relative URLs ("//evil.example", "/\evil.example", which browsers treat as another host) and URLs with
     * control characters (they could inject HTTP headers).
     *
     * @param string $url The URL to check.
     * @return bool True if the URL is a safe local URL.
     */
    public static function isLocal(string $url): bool
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }
        if (str_starts_with($url, '?')) {
            return true;
        }
        return str_starts_with($url, '/')
            && !str_starts_with($url, '//')
            && !str_starts_with($url, '/\\');
    }
}
