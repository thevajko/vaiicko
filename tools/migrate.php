<?php

/**
 * Applies the changes of the database schema (migrations) that have not been applied yet.
 *
 * A migration is an SQL file in the directory migrations/ in the project root, e.g.
 * migrations/2026-12-05-01-add-posts-image.sql with "ALTER TABLE `posts` ADD `image` VARCHAR(255) NULL;". The files
 * are applied in the order of their names (so start the names with the date), each only once: the names of the
 * applied files are stored in the table `migrations`. Never change a file that has been applied (by you or by your
 * teammates), add a new one instead.
 *
 * Usage (in the project root):
 *     docker compose -f docker/docker-compose.yml exec web php tools/migrate.php            apply the new migrations
 *     docker compose -f docker/docker-compose.yml exec web php tools/migrate.php --status   only list them
 * (or "cd docker" and "docker compose exec web php tools/migrate.php"). Without Docker: php tools/migrate.php.
 *
 * The scripts in docker/sql create the initial database when the database container is started for the first time
 * (also after "docker compose down -v"). Then run this tool to apply the migrations to it.
 *
 * Exit code: 0 = OK, 1 = a migration failed (the following ones are not applied), 2 = wrong usage.
 */

use Framework\DB\Connection;
use Framework\Support\Env;

require __DIR__ . '/../Framework/ClassLoader.php';

$statusOnly = in_array('--status', $argv, true);
$unknown = array_diff(array_slice($argv, 1), ['--status']);
if ($unknown !== []) {
    fwrite(STDERR, "Unknown argument: " . implode(' ', $unknown) . "\nUsage: php tools/migrate.php [--status]\n");
    exit(2);
}

Env::load(__DIR__ . '/../.env');
$directory = __DIR__ . '/../migrations';
$files = is_dir($directory) ? glob($directory . '/*.sql') : [];
sort($files);

try {
    $db = Connection::getInstance();
    $db->exec('CREATE TABLE IF NOT EXISTS `migrations` (
        `name` VARCHAR(255) NOT NULL PRIMARY KEY,
        `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');
    $applied = array_column($db->query('SELECT `name` FROM `migrations`')->fetchAll(PDO::FETCH_ASSOC), 'name');
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot connect to the database: " . $e->getMessage() . "\n"
        . "Run the tool in the web container (docker compose exec web php tools/migrate.php), check .env.\n");
    exit(1);
}

$pending = array_values(array_filter($files, fn($file) => !in_array(basename($file), $applied, true)));

if ($statusOnly) {
    foreach ($files as $file) {
        echo (in_array(basename($file), $applied, true) ? '[applied] ' : '[pending] ') . basename($file) . "\n";
    }
    echo count($files) . " migration(s), " . count($pending) . " pending.\n";
    exit(0);
}

if ($pending === []) {
    echo "The database is up to date (" . count($files) . " migration(s) applied).\n";
    exit(0);
}

foreach ($pending as $file) {
    $name = basename($file);
    echo "Applying $name ... ";
    try {
        // A file may contain more SQL statements separated by semicolons. MariaDB commits every change of the schema
        // (CREATE, ALTER, DROP) immediately, so a failed migration may be applied partially: fix the file (it has not
        // been recorded as applied) and run the tool again, or fix the database by hand (Adminer).
        $db->exec((string)file_get_contents($file));
        $db->prepare('INSERT INTO `migrations` (`name`) VALUES (?)')->execute([$name]);
        echo "OK\n";
    } catch (Throwable $e) {
        echo "FAILED\n";
        fwrite(STDERR, $e->getMessage() . "\nThe following migrations were not applied.\n");
        exit(1);
    }
}
echo count($pending) . " migration(s) applied.\n";
