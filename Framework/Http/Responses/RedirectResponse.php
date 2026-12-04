<?php

namespace Framework\Http\Responses;

/**
 * Class RedirectResponse
 *
 * Represents an HTTP response that redirects the client to a specified URL.
 * This class is typically used in web applications to guide users to a
 * different page or endpoint, often after a form submission or an action
 * that requires a change in the user's location.
 *
 * @package App\Core\Responses
 */
class RedirectResponse extends Response
{
    /**
     * The URL to which the response should redirect the client.
     *
     * @var string
     */
    private string $redirectUrl;

    /**
     * RedirectResponse constructor.
     *
     * Initializes a new instance of RedirectResponse with the specified URL.
     * The HTTP status code is set to 302 (Found) by default. It is a temporary redirect, which the browser does not
     * remember (unlike 301 Moved Permanently), and after a form submission the browser loads the new URL using the
     * GET method. If needed, the status code can be changed using setStatusCode(), e.g. to 303 (See Other).
     *
     * @param string $redirectUrl The URL to which the client should be redirected.
     */
    public function __construct(string $redirectUrl)
    {
        $this->redirectUrl = $redirectUrl;
        $this->setStatusCode(302);
    }

    /**
     * Returns the URL to which the client is redirected.
     *
     * @return string The redirect URL.
     */
    public function getRedirectUrl(): string
    {
        return $this->redirectUrl;
    }

    /**
     * Generates the redirect response.
     *
     * This method sets the HTTP Location header to the specified redirect URL, prompting the client to navigate to
     * that URL. (In the SQL debug mode, the application shows a link instead, see App::send().)
     *
     * @return void
     */
    protected function generate(): void
    {
        header('Location: ' . $this->redirectUrl);
    }
}
