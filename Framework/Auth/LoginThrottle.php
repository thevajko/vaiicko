<?php

namespace Framework\Auth;

/**
 * Class LoginThrottle
 *
 * Limits the number of failed login attempts (protection against guessing passwords). After $maxAttempts failed
 * attempts within $lockoutSeconds, further attempts are refused until $lockoutSeconds from the first failed attempt
 * pass. A successful login clears the counter.
 *
 * The counter is kept per login and IP address of the client, so students behind one classroom IP address do not block
 * each other, and an attacker from another IP address cannot block the account of a user. The counters are stored in
 * small files in a temporary directory, no database is needed.
 */
class LoginThrottle
{
    private string $directory;
    private int $maxAttempts;
    private int $lockoutSeconds;

    /**
     * @param int $maxAttempts Number of failed attempts allowed within $lockoutSeconds.
     * @param int $lockoutSeconds Length of the time window (and of the lockout) in seconds.
     * @param string|null $directory Directory for the counters (default: a subdirectory of the system temp directory).
     */
    public function __construct(int $maxAttempts, int $lockoutSeconds, ?string $directory = null)
    {
        $this->maxAttempts = $maxAttempts;
        $this->lockoutSeconds = $lockoutSeconds;
        $this->directory = $directory ?? sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vaiicko-login-throttle';
    }

    /**
     * Creates the key of the counter from the login and the IP address of the client.
     */
    public static function key(string $login, ?string $ip): string
    {
        return mb_strtolower(trim($login)) . '|' . ($ip ?? 'unknown');
    }

    /**
     * Returns the number of seconds until the next attempt is allowed (0 if it is allowed now).
     */
    public function availableIn(string $key): int
    {
        $record = $this->read($key);
        if ($record === null || $record['count'] < $this->maxAttempts) {
            return 0;
        }
        return max(0, $record['first'] + $this->lockoutSeconds - time());
    }

    /**
     * Records a failed attempt.
     */
    public function hit(string $key): void
    {
        $record = $this->read($key) ?? ['count' => 0, 'first' => time()];
        $record['count']++;
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0700, true);
        }
        @file_put_contents($this->file($key), json_encode($record), LOCK_EX);
    }

    /**
     * Clears the counter (after a successful login).
     */
    public function clear(string $key): void
    {
        @unlink($this->file($key));
    }

    /**
     * Reads the counter, or returns null if there is none or its time window has passed.
     *
     * @return array{count: int, first: int}|null
     */
    private function read(string $key): ?array
    {
        $file = $this->file($key);
        $data = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
        if (!is_array($data) || !isset($data['count'], $data['first'])) {
            return null;
        }
        if (time() - $data['first'] >= $this->lockoutSeconds) {
            $this->clear($key);
            return null;
        }
        return ['count' => (int)$data['count'], 'first' => (int)$data['first']];
    }

    private function file(string $key): string
    {
        // The key contains the login from the user, it is never used directly as a file name
        return $this->directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }
}
