<?php

/**
 * Lists the actions of the application: every method of a controller that can be called from the URL, with its URL and
 * the allowed HTTP methods. It shows the public interface of the application in one place, so you can check that it
 * contains only what you want.
 *
 * Usage (in the project root):   php tools/routes.php [directory] [namespace]
 *                                (default: App/Controllers and App\Controllers)
 *
 * An action is a public method of a controller with the return type Response (the same rule as the framework uses,
 * see Framework\Core\Router::isAction()). The HTTP methods come from the attribute #[AllowedMethods(...)], "any" means
 * that the action has no such attribute and accepts every method.
 *
 * The mark "!" warns about an action that accepts GET although its name suggests that it changes data (save, delete,
 * ...). Such an action can be triggered by a link or an image on a foreign page, add #[AllowedMethods('POST')] to it.
 * The warning is only a hint based on the name, it does not stop the script (the exit code is 0). An #[AllowedMethods] attribute without its "use" line is an error: it is listed under ERRORS and the exit code is 1.
 *
 * The script does not show whether an action requires login: that is decided by the code of authorize() at run time.
 */

use Framework\Core\BaseController;
use Framework\Core\Router;

require __DIR__ . '/../Framework/ClassLoader.php';

$directory = realpath($argv[1] ?? __DIR__ . '/../App/Controllers');
$namespace = trim($argv[2] ?? 'App\\Controllers', '\\');
if ($directory === false || !is_dir($directory)) {
    fwrite(STDERR, "Directory " . ($argv[1] ?? 'App/Controllers') . " does not exist.\n");
    exit(2);
}

/** Names of actions that usually change data and should not accept GET. */
const CHANGING_NAMES = '/^(save|store|update|delete|remove|destroy|logout|upload|send|vote|like|toggle)/i';

$rows = [];
$errors = [];
$files = glob($directory . DIRECTORY_SEPARATOR . '*Controller.php') ?: [];
sort($files);
foreach ($files as $file) {
    $class = $namespace . '\\' . basename($file, '.php');
    require_once $file;
    if (!class_exists($class, false) || !is_subclass_of($class, BaseController::class)
        || (new ReflectionClass($class))->isAbstract()) {
        continue;
    }
    $controller = lcfirst(substr(basename($file, '.php'), 0, -strlen('Controller')));
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!Router::isAction($class, $method->getName())) {
            continue;
        }
        $action = $method->getName();
        try {
            $methods = Router::allowedMethodsOf($class, $action);
        } catch (LogicException $e) {
            // #[AllowedMethods] without "use Framework\Http\AllowedMethods;" - the restriction would be ignored
            $errors[] = basename($file) . ": " . $e->getMessage();
            $methods = null;
        }
        $acceptsGet = $methods === null || in_array('GET', $methods, true);
        $rows[] = [
            '?c=' . $controller . ($action === 'index' ? '' : '&a=' . $action),
            basename($file, '.php') . '::' . $action . '()',
            $methods === null ? 'any' : implode(', ', $methods),
            $acceptsGet && preg_match(CHANGING_NAMES, $action) ? '!' : '',
        ];
    }
}

if ($rows === []) {
    echo "No actions found in $directory.\n";
    exit(0);
}

$header = ['URL', 'Action', 'HTTP methods', ''];
$widths = [];
foreach ([$header, ...$rows] as $row) {
    foreach ($row as $i => $cell) {
        $widths[$i] = max($widths[$i] ?? 0, strlen($cell));
    }
}
foreach ([$header, ...$rows] as $row) {
    $line = '';
    foreach ($row as $i => $cell) {
        $line .= str_pad($cell, $widths[$i] + 2);
    }
    echo rtrim($line) . "\n";
}

$warnings = count(array_filter($rows, fn($row) => $row[3] === '!'));
echo "\n" . count($rows) . " action(s).";
if ($warnings > 0) {
    echo " $warnings marked by \"!\" accept GET, although the name suggests that they change data."
        . "\nIf they do, add #[AllowedMethods('POST')] to them (see the chapter about security).";
}
echo "\n";
if ($errors !== []) {
    fwrite(STDERR, "\nERRORS:\n - " . implode("\n - ", $errors) . "\n");
    exit(1);
}
