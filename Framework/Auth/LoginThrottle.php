<?php

namespace Framework\Auth;

/**
 * Class LoginThrottle
 *
 * Limits the number of login attempts (protection against guessing passwords). Every attempt is counted in one or more
 * counters, e.g. per login and IP address, per IP address and per account (see SessionAuthenticator::loginLimits()).
 * If any counter reaches its limit within $windowSeconds, further attempts are refused until $windowSeconds from the
 * first counted attempt pass.
 *
 * An attempt is counted before the password is checked (attempt()), so many parallel requests cannot all pass the
 * check before the first failure is recorded. A successful login takes its attempt back (forgive()).
 *
 * The counters are stored in small files in a temporary directory, no database is needed. Every counter is read,
 * changed and written while the file is locked (flock), so parallel requests do not lose attempts. Expired files are
 * deleted from time to time. If the counters cannot be stored (e.g. the directory is not writable), the login still
 * works, but the problem is written to the server log.
 */
class LoginThrottle
{
    /** Probability (1 : N) that an attempt also deletes the expired counters. */
    private const CLEANUP_CHANCE = 50;

    private string $directory;
    private int $windowSeconds;

    /**
     * @param int $windowSeconds Length of the time window (and of the lockout) in seconds.
     * @param string|null $directory Directory for the counters (default: a subdirectory of the system temp directory).
     */
    public function __construct(int $windowSeconds, ?string $directory = null)
    {
        $this->windowSeconds = $windowSeconds;
        $this->directory = $directory ?? sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vaiicko-login-throttle';
    }

    /**
     * Creates the key of a counter from its type and values, e.g. key('login-ip', 'admin', '10.0.0.1').
     */
    public static function key(string $type, string ...$values): string
    {
        return $type . ':' . implode('|', array_map(fn($value) => mb_strtolower(trim($value)), $values));
    }

    /**
     * Counts a login attempt in all the counters, if none of them has reached its limit.
     *
     * @param array<string, int> $limits Maximum number of attempts within the window for every counter (key => limit).
     * @return int 0 if the attempt is allowed (and counted), otherwise the number of seconds to wait (nothing is counted).
     */
    public function attempt(array $limits): int
    {
        if (random_int(1, self::CLEANUP_CHANCE) === 1) {
            $this->deleteExpired();
        }
        return $this->update(array_keys($limits), function (array $records) use ($limits): array {
            $wait = 0;
            foreach ($records as $key => $record) {
                if ($record['count'] >= $limits[$key]) {
                    $wait = max($wait, $record['first'] + $this->windowSeconds - time(), 1);
                }
            }
            if ($wait > 0) {
                return [$records, $wait];
            }
            foreach ($records as $key => $record) {
                $records[$key]['count']++;
            }
            return [$records, 0];
        });
    }

    /**
     * Takes one attempt back in the counters (after a successful login), and clears the counters in $clear completely.
     *
     * @param string[] $keys Keys of the counters to decrease by one.
     * @param string[] $clear Keys of the counters to clear.
     */
    public function forgive(array $keys, array $clear = []): void
    {
        $this->update(array_unique([...$keys, ...$clear]), function (array $records) use ($keys, $clear): array {
            foreach ($records as $key => $record) {
                if (in_array($key, $clear, true)) {
                    $records[$key]['count'] = 0;
                } elseif (in_array($key, $keys, true)) {
                    $records[$key]['count'] = max(0, $record['count'] - 1);
                }
            }
            return [$records, 0];
        });
    }

    /**
     * Opens and locks the files of the counters, passes the records to $change and writes the changed records.
     *
     * @param string[] $keys Keys of the counters.
     * @param callable $change function(array $records): array{0: array $records, 1: int $result}
     * @return int The result returned by $change.
     */
    private function update(array $keys, callable $change): int
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            return $this->storageFailed("cannot create the directory {$this->directory}");
        }
        // The files are locked always in the same order, so two requests cannot wait for each other (deadlock)
        $files = [];
        foreach ($keys as $key) {
            $files[$key] = $this->file($key);
        }
        asort($files);

        $handles = [];
        try {
            $records = [];
            foreach ($files as $key => $file) {
                $handle = @fopen($file, 'c+');
                if ($handle === false || !flock($handle, LOCK_EX)) {
                    return $this->storageFailed("cannot open or lock the file $file");
                }
                $handles[$key] = $handle;
                $records[$key] = $this->read($handle);
            }

            [$records, $result] = $change($records);

            foreach ($records as $key => $record) {
                $handle = $handles[$key];
                $data = $record['count'] > 0 ? json_encode($record) : '';
                if (!ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $data) !== strlen($data)) {
                    $this->storageFailed("cannot write the file {$files[$key]}");
                }
                fflush($handle);
            }
            return $result;
        } finally {
            foreach ($handles as $handle) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }

    /**
     * Reads a counter from a locked file. A counter whose time window has passed starts again from zero.
     *
     * @return array{count: int, first: int}
     */
    private function read($handle): array
    {
        $data = json_decode((string)stream_get_contents($handle), true);
        if (!is_array($data) || !isset($data['count'], $data['first']) || time() - $data['first'] >= $this->windowSeconds) {
            return ['count' => 0, 'first' => time()];
        }
        return ['count' => (int)$data['count'], 'first' => (int)$data['first']];
    }

    /**
     * Deletes the counters not changed for longer than the time window (they have expired).
     *
     * Known limitation: the file is deleted without the lock. If another request starts a new window in the same file
     * at the same moment, its first attempt may be lost (the request writes into the deleted file). Only expired
     * counters are deleted, so at most the first attempt of a new window is not counted, the limit stays effective.
     */
    private function deleteExpired(): void
    {
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
            if (@filemtime($file) < time() - $this->windowSeconds) {
                @unlink($file);
            }
        }
    }

    /**
     * Writes a storage problem to the server log. The login is not blocked, it would block all users.
     *
     * @return int 0 (the attempt is allowed).
     */
    private function storageFailed(string $problem): int
    {
        error_log("Vaiicko: LoginThrottle $problem, failed logins are not limited.");
        return 0;
    }

    private function file(string $key): string
    {
        // The key contains the login from the user, it is never used directly as a file name
        return $this->directory . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
    }
}
