<?php
/**
 * Tiny zero-dependency .env file loader (no Composer).
 * Reads KEY=VALUE lines, ignores blank lines and # comments, trims matching quotes,
 * casts "true"/"false"/"null" strings, and stores values in memory.
 */

namespace App\Core;

class Env
{
    /** @var array<string, mixed> */
    private static array $values = [];
    private static bool $loaded = false;

    /**
     * Load environment variables from a .env file.
     * Returns true if the file existed and was read, false otherwise.
     */
    public static function load(string $path): bool
    {
        if (!is_file($path) || !is_readable($path)) {
            return false;
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return false;
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $eqPos = strpos($line, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            if ($key === '') {
                continue;
            }

            $rawValue = trim(substr($line, $eqPos + 1));
            self::$values[$key] = self::parseValue($rawValue);
        }

        self::$loaded = true;
        return true;
    }

    /**
     * Retrieve a loaded environment variable, or $default if not present.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, self::$values)) {
            return self::$values[$key];
        }
        return $default;
    }

    /**
     * Return true if a .env file has been loaded.
     */
    public static function isLoaded(): bool
    {
        return self::$loaded;
    }

    /**
     * Reset loaded state (useful in automated tests).
     */
    public static function reset(): void
    {
        self::$values = [];
        self::$loaded = false;
    }

    /**
     * Trim matching surrounding quotes and cast "true"/"false"/"null" literals.
     */
    private static function parseValue(string $value): mixed
    {
        if ($value === '') {
            return '';
        }

        $len = strlen($value);
        if (
            $len >= 2
            && (
                ($value[0] === '"' && $value[$len - 1] === '"')
                || ($value[0] === "'" && $value[$len - 1] === "'")
            )
        ) {
            $unquoted = substr($value, 1, -1);
            return self::castScalar($unquoted);
        }

        return self::castScalar($value);
    }

    private static function castScalar(string $val): mixed
    {
        $lower = strtolower($val);
        if ($lower === 'true') {
            return true;
        }
        if ($lower === 'false') {
            return false;
        }
        if ($lower === 'null') {
            return null;
        }
        return $val;
    }
}
