<?php
/**
 * Lightweight .env loader for projects without Composer/phpdotenv.
 */
class EnvHelper {
    private static ?array $cache = null;

    /**
     * Load key-value pairs from Homestay/.env once per request.
     */
    public static function load(?string $envPath = null): array {
        if (self::$cache !== null && $envPath === null) {
            return self::$cache;
        }

        $targetPath = $envPath ?? (__DIR__ . '/../../.env');
        $values = [];

        if (is_file($targetPath) && is_readable($targetPath)) {
            $lines = file($targetPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                        continue;
                    }

                    if (str_starts_with($trimmed, 'export ')) {
                        $trimmed = trim(substr($trimmed, 7));
                    }

                    $eqPos = strpos($trimmed, '=');
                    if ($eqPos === false) {
                        continue;
                    }

                    $key = trim(substr($trimmed, 0, $eqPos));
                    $rawVal = trim(substr($trimmed, $eqPos + 1));
                    if ($key === '') {
                        continue;
                    }

                    $val = self::parseValue($rawVal);
                    $values[$key] = $val;

                    if (!array_key_exists($key, $_ENV)) {
                        $_ENV[$key] = $val;
                    }
                }
            }
        }

        if ($envPath === null) {
            self::$cache = $values;
        }

        return $values;
    }

    /**
     * Get an environment value from .env or process environment.
     */
    public static function get(string $key, ?string $default = null): ?string {
        $loaded = self::load();
        if (array_key_exists($key, $loaded)) {
            return $loaded[$key];
        }

        if (array_key_exists($key, $_ENV)) {
            return (string)$_ENV[$key];
        }

        $envVal = getenv($key);
        if ($envVal !== false) {
            return (string)$envVal;
        }

        return $default;
    }

    /**
     * Strip matching surrounding quotes or inline comments on unquoted values.
     */
    private static function parseValue(string $rawVal): string {
        $len = strlen($rawVal);
        if ($len >= 2) {
            $first = $rawVal[0];
            $last = $rawVal[$len - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                return substr($rawVal, 1, -1);
            }
        }

        $hashPos = strpos($rawVal, ' #');
        if ($hashPos !== false) {
            return trim(substr($rawVal, 0, $hashPos));
        }

        return $rawVal;
    }
}
