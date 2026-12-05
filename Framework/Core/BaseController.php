<?php

namespace Framework\Core;

use Exception;
use Framework\Auth\AppUser;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Responses\JsonResponse;
use Framework\Http\Responses\RedirectResponse;
use Framework\Http\Responses\Response;
use Framework\Http\Responses\ViewResponse;
use Framework\Support\Url;

/**
 * Class ControllerBase
 *
 * This abstract class serves as the foundation for all controller classes within the application.
 * It provides a set of common methods and properties that all controllers can leverage, ensuring
 * a consistent interface and reducing code duplication.
 *
 * Provides access to the application instance, allowing controllers to interact with core functionalities such as
 * request handling, routing, and session management.
 *
 * Contains utility methods for generating responses in various
 * formats (HTML, JSON, redirects), streamlining the response construction process.
 *
 * Facilitates the retrieval of controller and action names, aiding in dynamic view rendering and URL generation.
 *
 * Implements a default authorization method for controller actions, which can be overridden in derived classes to
 * enforce specific access control rules.
 *
 * Each controller extending this class is required to implement the `index` method, establishing
 * a standard entry point for handling requests. This ensures that every controller has a
 * well-defined default action.
 *
 * By using this base class, derived controllers benefit from a robust and organized structure,
 * simplifying the development of new features and the maintenance of existing code.
 *
 * @package App\Core
 */
abstract class BaseController
{
    /**
     * Reference to the application instance.
     *
     * This property allows access to the application's core components and services, enabling controllers to perform
     * actions such as managing sessions, routing, and handling requests.
     *
     * @var App
     */
    protected App $app;

    /**
     * Reference to the current user.
     *
     * This property provides access to the user context, allowing controllers to retrieve information about the
     * authenticated user and perform user-specific operations.
     *
     * @var AppUser
     */
    protected AppUser $user;

    /**
     * Returns the name of the controller, excluding the "Controller" suffix.
     *
     * This method is useful for dynamically determining the controller's name, which can be helpful in view rendering
     * and URL generation.
     *
     * @return string The name of the controller.
     */
    public function getName(): string
    {
        return str_replace("Controller", "", $this->getClassName());
    }

    /**
     * Retrieves the full class name of the controller.
     *
     * This method provides the complete namespace-qualified name of the controller, which may be useful for debugging
     * or logging purposes.
     *
     * @return string The fully qualified class name.
     */
    public function getClassName(): string
    {
        $arr = explode("\\", get_class($this));
        return end($arr);
    }

    /**
     * Injects the application instance into the controller.
     *
     * This method sets the `app` property to the provided instance, allowing the controller to access application-level
     * functionalities and services.
     *
     * @param App $app The application instance to inject.
     */
    public function setApp(App $app): void
    {
        $this->app = $app;
        $this->user = $app->getAppUser(); // Initialize the user property
    }

    /**
     * Authorizes an action for the controller.
     *
     * This method determines whether the specified action is allowed to be executed. The default implementation
     * allows the actions only to logged-in users (secure by default: a controller that forgets to override this
     * method is not public by accident). Public controllers or actions must be allowed explicitly by overriding this
     * method in derived classes, e.g. `return true;` for the whole controller, or
     * `return $action === 'index' || $this->user->isLoggedIn();` for some actions only.
     *
     * If the action is not authorized, an anonymous user is redirected to the login page (Config::$loginUrl),
     * AJAX/JSON requests get 401, and a logged-in user gets 403. The requested page is remembered, so the login can
     * return there (see redirectToIntended()).
     *
     * @param Request $request The current HTTP request.
     * @param string $action The name of the action to authorize.
     * @return bool True if the action is authorized; false otherwise.
     */
    public function authorize(Request $request, string $action): bool
    {
        return $this->user->isLoggedIn();
    }

    /**
     * Determines whether the action requires a valid CSRF token.
     *
     * If the CSRF protection is enabled (Config::$csrfProtection), every request that can change data (POST,
     * PUT, PATCH, DELETE) must contain a valid token, otherwise it ends with the error 403. The default implementation
     * requires the token for all actions. Override it only for actions that are called by other applications and not
     * from the pages of this application (e.g. a webhook), and which are protected in another way.
     *
     * @param string $action The name of the action.
     * @return bool True if the token is required; false otherwise.
     */
    public function requiresCsrfToken(string $action): bool
    {
        return true;
    }

    /**
     * Ends the action with an HTTP error unless the condition holds.
     *
     * Typical use is the check of the owner of a record, which cannot be done in authorize(), because the record
     * must be loaded first:
     *
     *     $post = Post::getOneOrFail($request->getInt('id', min: 1));      // 404 if it does not exist
     *     $this->abortUnless($post->getUserId() === $this->user->getId()); // 403 if it is not mine
     *
     * @param bool $condition The condition that must hold.
     * @param int $statusCode The HTTP status code of the error (403 Forbidden by default).
     * @param string|null $message Optional message for the error page (null = the standard text, e.g. "Forbidden").
     * @return void
     * @throws HttpException If the condition does not hold.
     */
    protected function abortUnless(bool $condition, int $statusCode = 403, ?string $message = null): void
    {
        if (!$condition) {
            throw new HttpException($statusCode, $message);
        }
    }

    /**
     * Handles the default index action for the controller.
     *
     * Each controller must implement this method to define its default action. It should return a `Response` object
     * representing the result of the action.
     *
     * @return \Framework\Http\Responses\Response The response generated by the index action.
     */
    abstract public function index(Request $request): Response;

    /**
     * Creates a ViewResponse for rendering a view.
     *
     * This helper method constructs a `ViewResponse` object, allowing the controller to return a view with associated
     * data. If a view name is not provided, the method infers it from the current controller and action.
     *
     * @param array $data Associative array containing data to be passed to the view.
     * @param string|array|null $viewName The name of the view to render (from the views of the current controller),
     *                                    an array [controller, view] to render a view of another controller
     *                                    (e.g. ['Post', 'form'] renders App/Views/Post/form.view.php), or null to infer
     *                                    the view from the current action.
     * @return ViewResponse The constructed ViewResponse object.
     * @throws Exception If the array form of the view name does not contain exactly two items.
     */
    protected function html(array $data = [], string|array|null $viewName = null): ViewResponse
    {
        if ($viewName === null) {
            $viewName = $this->app->getRouter()->getControllerName() . DIRECTORY_SEPARATOR .
                $this->app->getRouter()->getAction();
        } elseif (is_string($viewName)) {
            $viewName = $this->app->getRouter()->getControllerName() . DIRECTORY_SEPARATOR . $viewName;
        } else {
            if (count($viewName) !== 2) {
                throw new Exception('The view name must be given as an array [controller, view].');
            }
            [$controllerName, $view] = array_values($viewName);
            $viewName = ucfirst($controllerName) . DIRECTORY_SEPARATOR . $view;
        }
        return new ViewResponse($this->app, $viewName, $data);
    }

    /**
     * Creates a JsonResponse for returning JSON data.
     *
     * This helper method constructs a `JsonResponse` object, allowing the controller to send JSON formatted data back
     * to the client.
     *
     * @param mixed $data The data to be returned as JSON.
     * @return JsonResponse The constructed JsonResponse object.
     */
    protected function json(mixed $data): JsonResponse
    {
        return new JsonResponse($data);
    }

    /**
     * Generates a redirect response to a specified URL.
     *
     * This helper method constructs a `RedirectResponse` object, which instructs the client to navigate to
     * a different URL.
     *
     * @param string $redirectUrl The URL to redirect to.
     * @return RedirectResponse The constructed RedirectResponse object.
     */
    protected function redirect(string $redirectUrl): RedirectResponse
    {
        return new RedirectResponse($redirectUrl);
    }

    /**
     * Adds a one-time message for the user, shown on the next page (typically after a redirect).
     *
     * Example: `$this->flash('success', 'The post was saved.'); return $this->redirect($this->url('post.index'));`
     * The layout shows the messages using the $flash variable (see Framework\Http\Flash).
     *
     * @param string $type Type of the message: 'success', 'danger', 'warning' or 'info' (Bootstrap alert classes).
     * @param string $message Text of the message.
     * @return void
     */
    protected function flash(string $type, string $message): void
    {
        $this->app->getFlash()->add($type, $message);
    }

    /**
     * Redirects back to the previous page of the application (HTTP Referer), e.g. after deleting a post from the list
     * or from its detail. If the previous page is unknown or belongs to another website, it redirects to the default URL.
     *
     * @param string $defaultUrl The URL used if the previous page is unknown.
     * @return RedirectResponse The constructed RedirectResponse object.
     */
    protected function redirectBack(string $defaultUrl): RedirectResponse
    {
        $referer = $this->app->getRequest()->refererPath();
        return $this->redirect($referer !== null && Url::isLocal($referer) ? $referer : $defaultUrl);
    }

    /**
     * Redirects to a URL from the user (e.g. a hidden form field "back" or a URL parameter), but only if it leads to
     * this application. Otherwise it redirects to the default URL.
     *
     * Never use redirect($request->get('back')): an attacker could send a link to your application which redirects
     * the user to a fake login page on another website (open redirect).
     *
     * @param mixed $url The URL from the user (e.g. $request->get('back')).
     * @param string $defaultUrl The URL used if $url is missing or leads to another website.
     * @return RedirectResponse The constructed RedirectResponse object.
     */
    protected function redirectLocal(mixed $url, string $defaultUrl): RedirectResponse
    {
        return $this->redirect(is_string($url) && Url::isLocal($url) ? $url : $defaultUrl);
    }

    /**
     * Redirects to the page the user wanted to visit before being redirected to the login page.
     *
     * Use it after a successful login. If the user came to the login page directly (or the remembered URL has
     * expired), the user is redirected to the default URL.
     *
     * @param string $defaultUrl The URL to redirect to if there is no remembered page.
     * @return RedirectResponse The constructed RedirectResponse object.
     */
    protected function redirectToIntended(string $defaultUrl): RedirectResponse
    {
        return $this->redirect($this->app->pullIntendedUrl() ?? $defaultUrl);
    }

    /**
     * Generates a URL based on routing parameters.
     *
     * This helper method utilizes the LinkGenerator to create a URL based on the specified destination and parameters.
     * It offers options for generating absolute URLs and appending existing request parameters.
     *
     * @param string|array $destination The target controller and action or parameters.
     * @param array $parameters Additional parameters to include in the URL query string.
     * @param bool $absolute Whether to return an absolute URL (including domain).
     * @param bool $appendParameters Whether to append existing parameters from the current request.
     * @return string The generated URL.
     * @throws Exception If the parameters are invalid for the specified destination.
     */
    protected function url(
        string|array $destination,
        array $parameters = [],
        bool $absolute = false,
        bool $appendParameters = false
    ): string {
        return $this->app->getLinkGenerator()->url($destination, $parameters, $absolute, $appendParameters);
    }
}
