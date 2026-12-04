<?php

namespace Framework\Support;

/**
 * Class Env
 *
 * Access to the environment variables of the application, e.g. database credentials. Secrets must not be stored in the
 * source code (and in the git repository): they are set in the environment (e.g. by Docker Compose, env_file), or in
 * the ".env" file in the project root, which is ignored by git. The committed template is ".env.example".
 *
 * The ".env" file has a simple format:
 *
 *     # comment
 *     KEY=value
 *     QUOTED="value with spaces"
 *
 * Variables that are already set in the environment are never overwritten by the file.
 */
class Env
{
    /**
     * Loads variables from the given ".env" file into the environment, if the file exists.
     *
     * A missing file is not an error: the variables may be set by the environment itself (Docker, web server).
     *
     * @param string $path Path to the ".env" file.
     * @return void
     * @throws \RuntimeException If the file exists but cannot be read or contains an invalid line.
     */
    public static function load(string $path): void
    {
        if (!is_file($path)) {
            return;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new \RuntimeException("Environment file '$path' cannot be read.");
        }

        foreach ($lines as $number => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $matches)) {
                throw new \RuntimeException("Invalid line " . ($number + 1) . " in environment file '$path'.");
            }
            [, $key, $value] = $matches;

            // The real environment (Docker, web server, CLI) takes precedence over the file
            if (self::get($key) !== null) {
                continue;
            }

            $value = self::parseValue($value);
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }

    /**
     * Returns the value of an environment variable.
     *
     * @param string $key Name of the variable.
     * @param string|null $default Value returned if the variable is not set.
     * @return string|null The value of the variable, or the default value.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? getenv($key);
        return is_string($value) ? $value : $default;
    }

    /**
     * Returns the value of an environment variable as a boolean ("true", "1", "yes", "on" are true; "false", "0",
     * "no", "off" and an empty value are false).
     *
     * @param string $key Name of the variable.
     * @param bool $default Value returned if the variable is not set.
     * @return bool The value of the variable, or the default value.
     * @throws \RuntimeException If the value is not a boolean (e.g. a typo like "ture").
     */
    public static function getBool(string $key, bool $default = false): bool
    {
        $value = self::get($key);
        if ($value === null) {
            return $default;
        }
        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($bool === null) {
            throw new \RuntimeException("Environment variable $key must be true or false, \"$value\" given.");
        }
        return $bool;
    }

    /**
     * Returns the value of an environment variable, which must be set (e.g. a password).
     *
     * @param string $key Name of the variable.
     * @return string The value of the variable.
     * @throws \RuntimeException If the variable is not set, with a hint how to fix it.
     */
    public static function require(string $key): string
    {
        $value = self::get($key);
        if ($value === null) {
            throw new \RuntimeException(
                "Environment variable $key is not set. Copy the file .env.example to .env in the project root " .
                "and set the value there."
            );
        }
        return $value;
    }

    /**
     * Parses a value from the ".env" file: removes quotes, or an inline comment of an unquoted value.
     *
     * @param string $value The raw value (after "=").
     * @return string The parsed value.
     */
    private static function parseValue(string $value): string
    {
        $value = trim($value);
        $quote = $value[0] ?? '';
        if (strlen($value) >= 2 && ($quote === '"' || $quote === "'") && str_ends_with($value, $quote)) {
            $value = substr($value, 1, -1);
            // Double-quoted values support escaped quotes, backslashes and new lines, single-quoted are literal
            return $quote === '"' ? strtr($value, ['\\"' => '"', '\\\\' => '\\', '\\n' => "\n"]) : $value;
        }
        // Unquoted value: " #" starts a comment
        $commentPos = strpos($value, ' #');
        return $commentPos === false ? $value : rtrim(substr($value, 0, $commentPos));
    }
}
