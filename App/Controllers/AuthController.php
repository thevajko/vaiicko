<?php

namespace App\Controllers;

use Framework\Auth\TooManyLoginAttemptsException;
use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

/**
 * Class AuthController
 *
 * Login and logout of the users. The users are verified by the authenticator from the configuration
 * (App\Configuration::framework(), authClass), here App\Auth\DbAuthenticator.
 *
 * @package App\Controllers
 */
class AuthController extends BaseController
{
    /**
     * The login and the logout are available to everybody.
     */
    public function authorize(Request $request, string $action): bool
    {
        return true;
    }

    /**
     * The default action shows the login form.
     */
    public function index(Request $request): Response
    {
        return $this->redirect($this->url('auth.login'));
    }

    /**
     * Shows the login form (GET) and logs the user in (POST).
     */
    #[AllowedMethods('GET', 'POST')]
    public function login(Request $request): Response
    {
        $message = null;
        // Only a form sent by POST can log in, the password must never be a part of the URL (GET)
        if ($request->isPost()) {
            $username = $request->postString('username');
            $password = $request->postString('password');
            try {
                if ($this->app->getAuthenticator()->login($username, $password)) {
                    // Back to the page that required the login, or to the dashboard
                    return $this->redirectToIntended($this->url('dashboard.index'));
                }
                $message = 'Nesprávne prihlasovacie meno alebo heslo.';
            } catch (TooManyLoginAttemptsException $e) {
                // Too many failed attempts: the message in the form, the status 429 Too Many Requests
                return $this->html(['message' => $e->getMessage()])->setStatusCode(429);
            }
        }
        return $this->html(['message' => $message]);
    }

    /**
     * Logs the user out. It changes the state, so it accepts only POST (a form with the CSRF token, not a link), and
     * then it redirects (Post/Redirect/Get), so reloading the page does not send the form again.
     */
    #[AllowedMethods('POST')]
    public function logout(Request $request): Response
    {
        $this->app->getAuthenticator()->logout();
        $this->flash('success', 'Boli ste odhlásení.');
        return $this->redirect($this->url('home.index'));
    }
}
