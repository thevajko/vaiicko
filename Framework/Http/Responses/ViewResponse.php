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
     * Generates and outputs the rendered view.
     *
     * This method captures the output of the view rendering process and handles the inclusion of layout files if
     * specified. It creates view helpers based on the application instance, which can be used within the views.
     *
     * @return void
     */
    protected function generate(): void
    {
        $this->sendSecurityPolicy();

        // View helpers available in all views
        $viewHelpers = [
            'user' => $this->app->getAppUser(),
            'link' => $this->app->getLinkGenerator(),
            'csrf' => $this->app->getCsrf(),
            'flash' => $this->app->getFlash(),
        ];

        // Selected layout is controlled by the helper via reference; default to root layout
        $selectedLayout = $this->app->getConfig()->rootLayout;
        $view = new ViewHelper($selectedLayout);

        // Render the main view; it may call $view->setLayout('name')
        // Helpers first: data from the controller cannot override them (the + operator keeps the existing keys)
        $dataVars = $viewHelpers + ['view' => $view] + $this->data;
        extract($dataVars, EXTR_SKIP);

        ob_start();
        require $this->getViewsPath() . DIRECTORY_SEPARATOR . $this->viewName . '.view.php';
        $contentHTML = ob_get_clean();

        if ($selectedLayout !== null) {
            $layoutData = $viewHelpers + ['contentHTML' => $contentHTML];
            $this->renderView($layoutData, $this->getLayoutFullName($selectedLayout));
        } else {
            echo $contentHTML;
        }
    }

    /**
     * Renders the specified view file with the given data.
     *
     * This method extracts the provided data as variables for use within the view and
     * includes the view file, making it part of the current output.
     *
     * @param array $data The data to be made available in the view.
     * @param string $viewPath The path to the view file to render.
     *
     * @return void
     */
    private function renderView(array $data, string $viewPath): void
    {
        // Extract variables from the provided data array.
        extract($data, EXTR_SKIP);

        // Include the specified view file, which will be rendered.
        require $this->getViewsPath() . DIRECTORY_SEPARATOR . $viewPath;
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
