<?php

// Require the class loader to enable automatic loading of classes
require __DIR__ . '/../Framework/ClassLoader.php';

use Framework\Core\App;
use Framework\Support\Env;

try {
    // Load the environment configuration (passwords etc.) from the .env file, see .env.example
    Env::load(__DIR__ . '/../.env');

    // Create an instance of the App class
    $app = new App();

    // Run the application
    $app->run();
} catch (Exception $e) {
    // Handle any exceptions that occur during the application run
    die('An error occurred: ' . $e->getMessage());
}
