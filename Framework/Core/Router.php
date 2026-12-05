<?php

namespace Framework\Core;

use Framework\Http\HttpException;
use Framework\Http\Responses\Response;

/**
 * Class Router
 *
 * The Router class is responsible for handling URL routing in the application. It processes incoming requests,
 * determines the appropriate controller and action to invoke, and creates an instance of the specified controller.
 * By default, it routes to a "Home" controller and "index" action when no specific controller or action is provided
 * in the URL.
 *
 * @package App\Core
 */
class Router
{
    private string $controllerNamespace;
    private BaseController $controller;
    private string $controllerName;
    private string $action;

    /**
     * Router constructor.
     *
     * @param string $controllerNamespace Namespace of the controller classes (Config::$controllerNamespace).
     */
    public function __construct(string $controllerNamespace = 'App\\Controllers')
    {
        $this->controllerNamespace = trim($controllerNamespace, '\\');
    }

    /**
     * Processes the current URL to determine the controller and action to run. This method initializes the controller
     * instance based on the parsed controller name and sets the action to be executed.
     *
     * @return void
     */
    public function processURL(): void
    {
        // Allow only valid PHP identifiers, so user input never gets into class/method names
        foreach (['controller' => $this->getControllerName(), 'action' => $this->getAction()] as $type => $name) {
            if (!self::isValidName($name)) {
                throw self::notFound("Invalid {$type} name \"{$name}\" in the URL (allowed: letters, digits, _).");
            }
        }

        // The details are passed as a previous exception, so they are shown only if exception details are enabled
        $fullControllerName = $this->getFullControllerName();
        if (!\ClassLoader::classExists($fullControllerName)) {
            throw self::notFound("Controller class {$fullControllerName} was not found (expected in file "
                . \ClassLoader::getClassFile($fullControllerName) . ").");
        }
        if (!is_subclass_of($fullControllerName, BaseController::class)) {
            throw self::notFound("Class {$fullControllerName} is not a controller (it must extend "
                . BaseController::class . ").");
        }
        // PHP ignores the letter case of class names and Windows ignores it in file names, so "?c=blogpost" would find
        // BlogPostController.php on Windows, but not on a Linux server. The same error is therefore reported everywhere.
        $declaredName = (new \ReflectionClass($fullControllerName))->getName();
        if ($declaredName !== $fullControllerName) {
            throw self::notFound("Controller {$fullControllerName} was not found, the class is named {$declaredName}. "
                . "The letter case must match (on a Linux server the file would not be found at all), "
                . "use \$link->url() to create the URLs.");
        }
        $this->controller = new $fullControllerName();

        // The action must be a public method of the controller (not of the framework's BaseController) that declares
        // the return type Response, so a public helper method cannot be called from the URL by mistake
        if (!self::isAction($this->controller, $this->getAction())) {
            $detail = "Action {$this->getAction()} was not found in controller {$fullControllerName}.";
            if (method_exists($this->controller, $this->getAction())
                && (new \ReflectionMethod($this->controller, $this->getAction()))->isPublic()) {
                $detail .= " The public method {$this->getAction()}() is not an action, because it does not declare the"
                    . " return type Response (public function {$this->getAction()}(Request \$request): Response).";
            }
            throw self::notFound($detail);
        }

        $this->controllerName = $this->getControllerName();
        $this->action = $this->getAction();
    }

    /**
     * Constructs and returns the fully qualified name of the controller by appending the namespace to the controller
     * name obtained from the URL. Defaults to the "HomeController" if no controller is specified in the URL.
     *
     * @return string The full controller name including namespace.
     */
    public function getFullControllerName(): string
    {
        return $this->controllerNamespace . '\\' . $this->getControllerName() . "Controller";
    }

    /**
     * Retrieves the controller name from the URL parameters. If no controller is specified, it defaults to "Home".
     *
     * @return string The name of the controller.
     */
    public function getControllerName(): string
    {
        $name = $_GET['c'] ?? null;
        if ($name === null || (is_string($name) && trim($name) === "")) {
            return "Home";
        }
        // An array (e.g. ?c[]=x) is not a valid name, the empty string is rejected in processURL()
        return is_string($name) ? ucfirst(trim($name)) : "";
    }

    /**
     * Retrieves the action name from the URL parameters. If no action is specified, it defaults to "index".
     *
     * @return string The name of the action to be executed.
     */
    public function getAction(): string
    {
        $name = $_GET['a'] ?? null;
        if ($name === null || (is_string($name) && trim($name) === "")) {
            return "index";
        }
        // An array (e.g. ?a[]=x) is not a valid name, the empty string is rejected in processURL()
        return is_string($name) ? $name : "";
    }

    /**
     * Checks whether the name of the controller or the action from the URL is a valid identifier.
     *
     * @param string $name The name to check.
     * @return bool True if the name contains only letters, digits and underscores and does not start with a digit.
     */
    private static function isValidName(string $name): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1;
    }

    /**
     * Returns the HTTP methods allowed for the current action by the #[AllowedMethods(...)] attribute.
     *
     * @return string[]|null Allowed methods (e.g. ['POST']), or null if the action has no attribute (any method).
     * @throws \LogicException If the action has an attribute named AllowedMethods that is not the framework's class.
     */
    public function getAllowedMethods(): ?array
    {
        return self::allowedMethodsOf($this->controller, $this->action);
    }

    /**
     * Returns the HTTP methods allowed for the action by the #[AllowedMethods(...)] attribute.
     *
     * PHP does not check the class of an attribute until it is instantiated. Without the line
     * "use Framework\Http\AllowedMethods;" the attribute #[AllowedMethods('POST')] would mean the class
     * App\Controllers\AllowedMethods, which does not exist, and the restriction would be silently ignored (the action
     * would accept GET, which is not protected by the CSRF token). Such an attribute is therefore an error.
     *
     * @param object|string $controller The controller or its class name.
     * @param string $action Name of the action.
     * @return string[]|null Allowed methods, or null if the action has no attribute (any method).
     * @throws \LogicException If the action has an attribute named AllowedMethods that is not the framework's class.
     */
    public static function allowedMethodsOf(object|string $controller, string $action): ?array
    {
        foreach ((new \ReflectionMethod($controller, $action))->getAttributes() as $attribute) {
            $name = $attribute->getName();
            if ($name === \Framework\Http\AllowedMethods::class) {
                return $attribute->newInstance()->methods;
            }
            $shortName = substr($name, (int)strrpos('\\' . $name, '\\'));
            if (strcasecmp($shortName, 'AllowedMethods') === 0) {
                throw new \LogicException("The attribute #[$shortName] of the action $action() means the class $name, "
                    . "which does not exist. Add the line \"use Framework\\Http\\AllowedMethods;\" at the beginning of "
                    . "the controller, otherwise the restriction of the HTTP method would be ignored.");
            }
        }
        return null;
    }

    /**
     * Tells whether the method of the controller is an action, i.e. it can be called from the URL: a public, not static
     * method of the controller (not of the framework's BaseController) that declares the return type Response.
     * The same rule is used by tools/routes.php to list the actions of the application.
     *
     * @param object|string $controller The controller or its class name.
     * @param string $action Name of the method.
     * @return bool True if the method is an action.
     */
    public static function isAction(object|string $controller, string $action): bool
    {
        if (!method_exists($controller, $action)) {
            return false;
        }
        $method = new \ReflectionMethod($controller, $action);
        return $method->getName() === $action
            && $method->isPublic()
            && !$method->isStatic()
            && !$method->isConstructor()
            && !str_starts_with($action, '__')
            && (!method_exists(BaseController::class, $action)
                || (new \ReflectionMethod(BaseController::class, $action))->isAbstract())
            && self::returnsResponse($method);
    }

    /**
     * Tells whether the method declares the return type Response (or its subclass, e.g. ViewResponse). Only such
     * a method is an action, other public methods of a controller cannot be called from the URL.
     *
     * @param \ReflectionMethod $method The method.
     * @return bool True if the declared return type is Response or its subclass.
     */
    private static function returnsResponse(\ReflectionMethod $method): bool
    {
        $type = $method->getReturnType();
        $types = $type instanceof \ReflectionUnionType ? $type->getTypes() : [$type];
        foreach ($types as $type) {
            if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()
                || !is_a($type->getName(), Response::class, true)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Creates a 404 exception with the detailed reason for developers.
     *
     * @param string $detail Description of the problem (shown only if exception details are enabled).
     * @return HttpException The exception to throw.
     */
    private static function notFound(string $detail): HttpException
    {
        return new HttpException(404, null, new \Exception($detail));
    }

    /**
     * Returns the instance of the controller determined from the URL. This instance can be used to invoke the
     * specified action.
     *
     * @return BaseController The instantiated controller.
     */
    public function getController(): BaseController
    {
        return $this->controller;
    }
}
