<?php

/**
 * File-based temporary password store (no database schema or data modifications).
 */
class TempPasswordHelper {
    private const STORAGE_FILE = __DIR__ . '/../storage/temp_passwords.json';

    /**
     * Store a hashed temporary password for an email with a TTL (default 15 minutes).
     */
    public static function store(string $email, string $plainTempPassword, int $ttlSeconds = 900): bool {
        $key = strtolower(trim($email));
        if ($key === '' || $plainTempPassword === '') {
            return false;
        }

        $dir = dirname(self::STORAGE_FILE);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }

        $data = self::readAll();
        $now = time();

        // Prune expired entries
        foreach ($data as $k => $entry) {
            if (!is_array($entry) || ($entry['expires_at'] ?? 0) <= $now) {
                unset($data[$k]);
            }
        }

        $data[$key] = [
            'hash' => password_hash($plainTempPassword, PASSWORD_DEFAULT),
            'expires_at' => $now + max(60, $ttlSeconds),
            'created_at' => $now,
        ];

        return self::writeAll($data);
    }

    /**
     * Verify a temporary password for an email and consume it (one-time use) if valid.
     */
    public static function verifyAndConsume(string $email, string $plainPassword): bool {
        $key = strtolower(trim($email));
        if ($key === '' || $plainPassword === '') {
            return false;
        }

        $data = self::readAll();
        if (!isset($data[$key]) || !is_array($data[$key])) {
            return false;
        }

        $entry = $data[$key];
        $now = time();
        if (($entry['expires_at'] ?? 0) <= $now) {
            unset($data[$key]);
            self::writeAll($data);
            return false;
        }

        if (!password_verify($plainPassword, (string)($entry['hash'] ?? ''))) {
            return false;
        }

        unset($data[$key]);
        self::writeAll($data);
        return true;
    }

    private static function readAll(): array {
        if (!is_file(self::STORAGE_FILE)) {
            return [];
        }
        $raw = file_get_contents(self::STORAGE_FILE);
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function writeAll(array $data): bool {
        $json = json_encode($data, JSON_PRETTY_PRINT);
        if ($json === false) {
            return false;
        }
        return file_put_contents(self::STORAGE_FILE, $json, LOCK_EX) !== false;
    }
}
