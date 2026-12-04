<?php

namespace App\Controllers;

use App\Configuration;
use Exception;
use Framework\Core\BaseController;
use Framework\Auth\TooManyLoginAttemptsException;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;
use Framework\Http\Responses\ViewResponse;

/**
 * Class AuthController
 *
 * This controller handles authentication actions such as login, logout, and redirection to the login page. It manages
 * user sessions and interactions with the authentication system.
 *
 * @package App\Controllers
 */
class AuthController extends BaseController
{
    /**
     * Authorizes controller actions.
     *
     * All actions are public: the login page must be accessible to anonymous users (otherwise the redirect to the
     * login page would loop), and logout is harmless also for a user who is not logged in.
     *
     * @param Request $request The current HTTP request.
     * @param string $action The action name to authorize.
     * @return bool Returns true, allowing all actions.
     */
    public function authorize(Request $request, string $action): bool
    {
        return true;
    }

    /**
     * Redirects to the login page.
     *
     * This action serves as the default landing point for the authentication section of the application, directing
     * users to the login URL specified in the configuration.
     *
     * @return Response The response object for the redirection to the login page.
     */
    public function index(Request $request): Response
    {
        return $this->redirect(Configuration::LOGIN_URL);
    }

    /**
     * Authenticates a user and processes the login request.
     *
     * This action handles user login attempts. If the login form is submitted, it attempts to authenticate the user
     * with the provided credentials. Upon successful login, the user is redirected to the page that required the
     * login (if any), otherwise to the admin dashboard.
     * If authentication fails, an error message is displayed on the login page.
     *
     * @return Response The response object which can either redirect on success or render the login view with
     *                  an error message on failure.
     * @throws Exception If the parameter for the URL generator is invalid throws an exception.
     */
    public function login(Request $request): Response
    {
        $logged = null;
        // Only a POST request (form submission) can log in, the credentials must not be sent in the URL (GET)
        if ($request->isPost() && $request->hasValue('submit')) {
            // postString(): a missing field is '', a value that is not a text (e.g. username[]=x) ends with 400
            $username = $request->postString('username');
            $password = $request->postString('password');
            try {
                $logged = $this->app->getAuthenticator()->login($username, $password);
            } catch (TooManyLoginAttemptsException $e) {
                // Too many failed attempts: show the message in the form (status 429 Too Many Requests)
                return $this->html(['message' => $e->getMessage()])->setStatusCode(429);
            }
            if ($logged) {
                // The initial user (docker/sql/02-data.sql) has the password equal to the login: admin / admin.
                // Such an account must not stay on a public server, anybody could guess the password.
                if (strcasecmp($username, $password) === 0) {
                    $this->flash('warning', 'Your password is the same as your login. Change it (or delete the initial '
                        . 'user from docker/sql/02-data.sql) before you deploy the application to a public server.');
                }
                // Return to the page that required the login, or go to the admin dashboard
                return $this->redirectToIntended($this->url("admin.index"));
            }
        }

        $message = $logged === false ? 'Bad username or password' : null;
        return $this->html(compact("message"));
    }

    /**
     * Logs out the current user.
     *
     * This action terminates the user's session and redirects them to a view. It effectively clears any authentication
     * tokens or session data associated with the user.
     *
     * Logout changes the state of the application, so it is allowed only using the POST method (a form with
     * the CSRF token). Otherwise, any foreign website could log the user out, e.g. using <img src="...logout">.
     *
     * The attribute #[AllowedMethods('POST')] makes the framework reject other methods with the error 405.
     *
     * @return ViewResponse The response object that renders the logout view.
     */
    #[AllowedMethods('POST')]
    public function logout(Request $request): Response
    {
        $this->app->getAuthenticator()->logout();
        return $this->html();
    }
}
