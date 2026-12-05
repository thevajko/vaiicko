<?php

namespace Framework\Http\Responses;

use Framework\Core\App;
use Framework\Support\View as ViewHelper;

/**
 * Class ViewResponse
 *
 * Represents an HTTP response that renders a view, typically in the context of a web application. This class is
 * responsible for generating the appropriate HTML output by combining a view file with optional layout and data.
 *
 * @package App\Core\Responses
 */
class ViewResponse extends Response
{
    /**
     * Instance of the application, used for accessing application-level services.
     *
     * @var App
     */
    private App $app;

    /**
     * The name of the view file to render.
     *
     * @var string
     */
    private string $viewName;

    /**
     * The data to be passed to the view for rendering.
     *
     * @var array
     */
    private array $data;

    /**
     * ViewResponse constructor.
     *
     * Initializes a new instance of ViewResponse with the specified application instance, view name, and data to be
     * passed to the view.
     *
     * @param App $app The application instance.
     * @param string $viewName The name of the view to render.
     * @param array $data The data to be passed to the view.
     */
    public function __construct(App $app, string $viewName, array $data)
    {
        $this->app = $app;
        $this->viewName = $viewName;
        $this->data = $data;
    }

    /**
     * Names of the variables the framework provides to every view. The data from the controller must not use them.
     */
    public const RESERVED_NAMES = ['user', 'link', 'csrf', 'flash', 'view', 'contentHTML', 'this'];

    /**
     * Generates and outputs the rendered view.
     *
     * The view is rendered first (its output is captured), then the layout, which gets the output of the view in the
     * variable $contentHTML. Both get the view helpers ($user, $link, $csrf, $flash and $view). The view also gets
     * the data from the controller. The layout does not, but the view can pass it the title of the page by
     * $view->setTitle('...').
     *
     * @return void
     * @throws \LogicException If the data from the controller use a reserved name (e.g. 'user').
     */
    protected function generate(): void
    {
        // Data with the name of a helper would be silently replaced by the helper (e.g. 'user' by the logged-in user,
        // so a page showing another user would show the logged-in one), so it is an error.
        $conflicts = array_intersect(array_keys($this->data), self::RESERVED_NAMES);
        if ($conflicts !== []) {
            throw new \LogicException('The data for the view ' . $this->viewName . ' use the reserved name(s) "'
                . implode('", "', $conflicts) . '" (the framework provides $' . implode(', $', self::RESERVED_NAMES)
                . ' to every view). Rename them, e.g. [\'profile\' => $user] instead of [\'user\' => $user].');
        }

        $this->sendSecurityPolicy();

        // Selected layout is controlled by the helper via reference; default to root layout
        $selectedLayout = $this->app->getConfig()->rootLayout;
        $view = new ViewHelper($selectedLayout);

        // View helpers available in all views and layouts
        $viewHelpers = [
            'user' => $this->app->getAppUser(),
            'link' => $this->app->getLinkGenerator(),
            'csrf' => $this->app->getCsrf(),
            'flash' => $this->app->getFlash(),
            'view' => $view,
        ];

        // Render the main view; it may call $view->setLayout('name') and $view->setTitle('...')
        ob_start();
        try {
            $this->renderView($viewHelpers + $this->data, $this->viewName . '.view.php');
        } finally {
            $contentHTML = ob_get_clean();
        }

        if ($selectedLayout !== null) {
            $this->renderView($viewHelpers + ['contentHTML' => $contentHTML], $this->getLayoutFullName($selectedLayout));
        } else {
            echo $contentHTML;
        }
    }

    /**
     * Renders the view file with the given data.
     *
     * The file is included in a separate static function, so it sees only the given data (as variables) and nothing
     * else: neither $this nor local variables of the framework.
     *
     * @param array $data The data to be made available in the view.
     * @param string $viewPath The path to the view file relative to the views directory.
     * @return void
     * @throws \RuntimeException If the view file does not exist.
     */
    private function renderView(array $data, string $viewPath): void
    {
        $file = $this->getViewsPath() . DIRECTORY_SEPARATOR . $viewPath;
        if (!is_file($file)) {
            throw new \RuntimeException("The view file $file was not found. Check the name of the directory and the "
                . "file, including the letter case (on Linux servers App/Views/Post and App/Views/post are different).");
        }
        // The function has no named variables: extract() would overwrite them, so data with the key "__file" could
        // change the file passed to require. The file and the data are read via func_get_arg(), which no key of the
        // data can change, and EXTR_SKIP never overwrites an existing variable.
        (static function (): void {
            extract(func_get_arg(1), EXTR_SKIP);
            require func_get_arg(0);
        })($file, $data);
    }

    /**
     * Returns the directory with the views (Config::$viewsPath) without the trailing separator.
     *
     * @return string The directory with the views.
     */
    private function getViewsPath(): string
    {
        return rtrim($this->app->getConfig()->viewsPath, '/\\');
    }

    /**
     * Sends the Content-Security-Policy header if it is configured (Config::$contentSecurityPolicy). Report-only mode
     * is the default unless it is explicitly disabled.
     *
     * @return void
     */
    private function sendSecurityPolicy(): void
    {
        $config = $this->app->getConfig();
        if ($config->contentSecurityPolicy === null || headers_sent()) {
            return;
        }

        $headerName = $config->contentSecurityPolicyReportOnly
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';
        header($headerName . ': ' . $config->contentSecurityPolicy);
    }

    /**
     * Determines the full path of the specified layout file.
     *
     * This method checks if the layout name ends with the expected extension, and appends it if necessary to ensure
     * the correct layout file is used.
     *
     * @param string $layoutName The base name of the layout.
     * @return string The full path of the layout file.
     */
    private function getLayoutFullName(string $layoutName): string
    {
        $file = str_ends_with($layoutName, '.layout.view.php') ? $layoutName : $layoutName . '.layout.view.php';
        return 'Layouts' . DIRECTORY_SEPARATOR . $file;
    }
}
