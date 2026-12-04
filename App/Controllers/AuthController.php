<?php

namespace App\Controllers;

use App\Configuration;
use Exception;
use Framework\Core\BaseController;
use Framework\Http\HttpException;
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
            $logged = $this->app->getAuthenticator()->login($request->value('username'), $request->value('password'));
            if ($logged) {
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
     * @return ViewResponse The response object that renders the logout view.
     * @throws HttpException 405 if the request does not use the POST method.
     */
    public function logout(Request $request): Response
    {
        if (!$request->isPost()) {
            throw new HttpException(405, 'Logout is allowed only using the POST method (a form with the CSRF token).');
        }
        $this->app->getAuthenticator()->logout();
        return $this->html();
    }
}
