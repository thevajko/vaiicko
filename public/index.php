<?php

// Require the class loader to enable automatic loading of classes
require __DIR__ . '/../Framework/ClassLoader.php';

use App\Configuration;
use Framework\Core\App;
use Framework\Support\Env;

try {
    // Load the environment configuration (passwords etc.) from the .env file, see .env.example
    Env::load(__DIR__ . '/../.env');
    if (!is_file(__DIR__ . '/../.env') && Env::get('MARIADB_DATABASE') === null) {
        throw new RuntimeException('The file .env is missing. Copy .env.example to .env in the project root '
            . '(cp .env.example .env) and set the values there.');
    }

    // Create an instance of the App class with the configuration of the framework
    $app = new App(Configuration::framework());

    // Run the application
    $app->run();
} catch (Throwable $e) {
    // Errors before the application could handle them (e.g. a missing .env file or a wrong configuration). Errors
    // in controllers and views are handled by the error handler of the application (see Config::$errorHandlerClass).
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'An error occurred: ' . $e->getMessage();
}
