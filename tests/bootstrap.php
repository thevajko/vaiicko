<?php

/**
 * Bootstrap of the tests (see phpunit.xml).
 *
 * The framework's autoloader throws an exception for a missing class file, but PHPUnit checks the existence of
 * optional classes, so the tests use their own autoloader, which only loads existing files.
 */

use Framework\Support\Env;

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    $prefixes = ['Framework\\' => 'Framework/', 'App\\' => 'App/', 'Tests\\' => 'tests/'];
    foreach ($prefixes as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $root . '/' . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

// ClassLoader.php registers the framework's autoloader and loads the helper functions (e()). The framework's autoloader
// is unregistered again, the static methods ClassLoader::classExists() and getClassFile() used by Router stay available.
require $root . '/Framework/ClassLoader.php';
foreach (spl_autoload_functions() as $loader) {
    if ($loader instanceof Closure && (new ReflectionFunction($loader))->getClosureScopeClass()?->getName() === 'ClassLoader') {
        spl_autoload_unregister($loader);
    }
}

// Database tests use the same variables as the application (.env locally, environment variables in CI)
Env::load($root . '/.env');
