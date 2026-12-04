<?php

namespace Framework\DB;

use Exception;
use Framework\Support\Env;
use PDO;
use PDOException;

/**
 * Class Connection
 *
 * The Connection class manages the database connection for a MySQL (or MariaDB) database. It implements the Singleton
 * pattern to ensure that only one instance of the database connection is created and used throughout the application,
 * promoting resource efficiency and consistency.
 *
 * This class provides methods to establish the database connection, prepare SQL statements, log executed queries for
 * debugging purposes, and access the underlying PDO object for executing raw database operations.
 *
 * @package App\Core\DB
 */
class Connection
{
    private static ?Connection $instance = null;
    private static array $log = [];
    private static bool $logEnabled = false;
    private PDO $db;

    /**
     * Connection constructor.
     * Initializes the database connection with a PDO instance.
     *
     * @param PDO $db The PDO instance representing the database connection.
     */
    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Retrieves the singleton instance of the Connection class. Creates a new database connection if one does not
     * already exist.
     *
     * The connection settings are read from the environment (the ".env" file in the project root, see .env.example),
     * so the passwords are not stored in the source code:
     * DB_HOST (default "localhost"), MARIADB_DATABASE, MARIADB_USER and MARIADB_PASSWORD.
     *
     * @return Connection The instance of the Connection class.
     * @throws Exception If the connection fails to be established.
     * @throws \RuntimeException If a required environment variable is not set.
     */
    public static function getInstance(): Connection
    {
        try {
            if (self::$instance == null) {
                $db = new PDO(
                    'mysql:dbname=' . Env::require('MARIADB_DATABASE') . ';host=' . Env::get('DB_HOST', 'localhost')
                    . ';charset=utf8mb4',
                    Env::require('MARIADB_USER'),
                    Env::require('MARIADB_PASSWORD')
                );
                $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
                self::$instance = new self($db);
            }
            return self::$instance;
        } catch (PDOException $e) {
            throw new Exception('Connection failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Turns the recording of executed SQL queries on or off. The application turns it on only if the queries are
     * displayed (Config::$showSqlQuery), because the logged queries contain the values of the parameters.
     *
     * @param bool $enabled True to record the queries.
     */
    public static function enableQueryLog(bool $enabled = true): void
    {
        self::$logEnabled = $enabled;
        if (!$enabled) {
            self::$log = [];
        }
    }

    /**
     * Tells whether the executed SQL queries are recorded.
     *
     * @return bool True if the query log is enabled.
     */
    public static function isQueryLogEnabled(): bool
    {
        return self::$logEnabled;
    }

    /**
     * Appends a new SQL command to the query log for debugging purposes. Nothing is recorded if the log is disabled.
     *
     * @param string $query The SQL query to log.
     * @return void
     */
    public static function appendQueryLog(string $query): void
    {
        if (self::$logEnabled) {
            self::$log[] = $query;
        }
    }

    /**
     * Retrieves the log of executed SQL queries (only if the log is enabled, see enableQueryLog()).
     *
     * @return string[] The executed SQL queries with the values of the parameters filled in (sensitive values masked).
     */
    public static function getQueryLog(): array
    {
        return self::$log;
    }

    /**
     * Prepares an SQL statement for execution, returning a DebugStatement object. This method provides enhanced
     * debugging by wrapping the PDO statement preparation.
     *
     * @param string $sql The SQL query to prepare.
     * @return DebugStatement The prepared statement wrapped for debugging.
     * @throws Exception If the statement preparation fails.
     */
    public function prepare(string $sql): DebugStatement
    {
        try {
            return new DebugStatement($this->db->prepare($sql));
        } catch (PDOException $e) {
            throw new Exception('Prepare failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Magic method that allows calls to undefined methods on the Connection class. This forwards the method call
     * to the underlying PDO instance.
     *
     * @param string $name The name of the method to call.
     * @param array $arguments The arguments to pass to the method.
     * @return mixed The return value from the invoked PDO method.
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->db->{$name}(...$arguments);
    }
}
