<?php

namespace Framework\DB;

use Framework\Core\Model;
use PDOStatement as PDOStatementAlias;

/**
 * Class DebugStatement
 *
 * The DebugStatement class wraps a PDOStatement and records every executed SQL query in the query log of the
 * Connection class (if the log is enabled, see Connection::enableQueryLog()), so the queries can be displayed for
 * debugging.
 *
 * The recorded query has the values of the parameters filled in, so it can be copied and run e.g. in Adminer. Values
 * of the named parameters with a sensitive name (Model::SENSITIVE_NAME_PATTERN: password, heslo, token...) are replaced by '***', so e.g.
 * a password hash is not displayed.
 *
 * @package App\Core
 */
class DebugStatement
{
    /** Placeholder shown instead of a sensitive value. */
    public const MASK = '***';

    private PDOStatementAlias $stmt;

    /**
     * DebugStatement constructor.
     *
     * @param PDOStatementAlias $stmt The PDOStatement instance to wrap.
     */
    public function __construct($stmt)
    {
        $this->stmt = $stmt;
    }

    /**
     * Executes the prepared statement with the provided parameters and logs the query.
     *
     * @param array|null $params Optional parameters to bind to the statement.
     * @return bool Returns true on success or false on failure.
     */
    public function execute(?array $params = null): bool
    {
        try {
            if ($params === null || $params === []) {
                return $this->stmt->execute();
            }
            // Each value is bound with the type of its PHP value. PDO::execute($params) would send every value as
            // a string, so e.g. "LIMIT ?" with the number 10 would become "LIMIT '10'", which is an SQL error.
            if (array_filter(array_keys($params), 'is_string') === []) {
                $params = array_values($params); // positional parameters (?) are numbered from 1
            }
            foreach ($params as $key => $value) {
                $this->stmt->bindValue(is_int($key) ? $key + 1 : $key, $value, match (true) {
                    $value === null => \PDO::PARAM_NULL,
                    is_bool($value) => \PDO::PARAM_BOOL,
                    is_int($value) => \PDO::PARAM_INT,
                    default => \PDO::PARAM_STR,
                });
            }
            return $this->stmt->execute();
        } finally {
            // The query is logged also if it failed, so the failing query can be seen in the SQL debug output
            if (Connection::isQueryLogEnabled()) {
                Connection::appendQueryLog(self::interpolate($this->stmt->queryString, $params ?? []));
            }
        }
    }

    /**
     * Fills the values of the parameters into the SQL query, for display only (the query sent to the database is not
     * affected). Placeholders inside string literals and quoted identifiers are left as they are. Values of the named
     * parameters with a sensitive name (Model::SENSITIVE_NAME_PATTERN) are masked.
     *
     * @param string $sql The SQL query with placeholders (? or :name).
     * @param array $params The values of the parameters (a list for ?, an associative array for :name).
     * @return string The SQL query with the values filled in.
     */
    public static function interpolate(string $sql, array $params): string
    {
        if ($params === []) {
            return $sql;
        }
        $position = 0;
        return preg_replace_callback(
            '/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"|`[^`]*`|\?|(?<!:):([A-Za-z_]\w*)/s',
            function (array $match) use ($params, &$position) {
                if ($match[0] === '?') {
                    $key = $position++;
                    return array_key_exists($key, $params) ? self::quote($params[$key]) : '?';
                }
                if (isset($match[1]) && $match[1] !== '') {
                    $name = $match[1];
                    $key = array_key_exists($name, $params) ? $name : ':' . $name;
                    if (!array_key_exists($key, $params)) {
                        return $match[0];
                    }
                    return preg_match(Model::SENSITIVE_NAME_PATTERN, $name) === 1
                        ? "'" . self::MASK . "'"
                        : self::quote($params[$key]);
                }
                return $match[0]; // a string literal or a quoted identifier
            },
            $sql
        );
    }

    /**
     * Formats a value as an SQL literal for display.
     *
     * @param mixed $value The value.
     * @return string The SQL literal.
     */
    private static function quote(mixed $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_bool($value) => $value ? '1' : '0',
            is_int($value), is_float($value) => (string)$value,
            default => "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], (string)$value) . "'",
        };
    }

    /**
     * Magic method to dynamically call methods on the underlying PDOStatement.
     *
     * @param string $name The name of the method to call on the PDOStatement.
     * @param array $arguments The arguments to pass to the method.
     * @return mixed The return value from the invoked method on the PDOStatement.
     */
    public function __call(string $name, array $arguments): mixed
    {
        return $this->stmt->{$name}(...$arguments);
    }
}
