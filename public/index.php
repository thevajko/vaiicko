<?php

// PHP itself does not display errors, the application decides by APP_DEBUG (below). Errors are always written to the
// server log (in Docker: docker compose logs web).
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Require the class loader to enable automatic loading of classes
require __DIR__ . '/../Framework/ClassLoader.php';

use App\Configuration;
use Framework\Core\App;
use Framework\Support\Env;

// Development mode (APP_DEBUG=true in .env): error details are displayed. Until the .env file is loaded, or if the
// value is not valid, the application runs in the safe (production) mode.
$debug = false;

try {
    // Load the environment configuration (passwords etc.) from the .env file, see .env.example
    Env::load(__DIR__ . '/../.env');
    if (!is_file(__DIR__ . '/../.env') && Env::get('MARIADB_DATABASE') === null) {
        // Nothing is configured yet (a new copy of the project). The hint contains no internal information.
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'The file .env is missing. Copy .env.example to .env in the project root (cp .env.example .env) '
            . 'and set the values there.';
        exit;
    }
    $debug = Env::getBool('APP_DEBUG');
    // Also errors PHP cannot turn into exceptions (e.g. a syntax error in a class) are displayed only in debug mode
    ini_set('display_errors', $debug ? '1' : '0');

    // Create an instance of the App class with the configuration of the framework
    $app = new App(Configuration::framework());

    // Run the application
    $app->run();
} catch (Throwable $e) {
    // Errors the error handler of the application could not handle: errors before the application started (e.g.
    // a wrong configuration) or an error in the error handler itself. Errors in controllers and views are handled by
    // the error handler (see Config::$errorHandlerClass). The details may contain paths and other internal
    // information, so they are displayed only in debug mode and always written to the server log.
    error_log('Vaiicko: ' . $e);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo $debug
        ? 'An error occurred: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
        : 'Internal Server Error. The details are in the server log.';
}
