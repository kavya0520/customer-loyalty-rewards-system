<?php
/**
 * Tiny .env loader (no external dependency).
 *
 * Reads KEY=VALUE lines from the project's .env file, if it exists.
 * Real environment variables take priority. Use env('KEY', 'default').
 * The .env file is private and must never be committed (see .gitignore);
 * copy .env.example to .env and fill in your own values.
 */

if (!function_exists('env')) {

    function env(string $key, ?string $default = null): ?string
    {
        static $values = null;

        if ($values === null) {
            $values = [];
            $file = dirname(__DIR__) . '/.env';

            if (is_file($file) && is_readable($file)) {
                foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                    $line = trim($line);
                    if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                        continue;
                    }
                    [$k, $v] = explode('=', $line, 2);
                    $v = trim($v);
                    // Allow optional surrounding quotes.
                    if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) {
                        $v = substr($v, 1, -1);
                    }
                    $values[trim($k)] = $v;
                }
            }
        }

        $real = getenv($key);
        if ($real !== false && $real !== '') {
            return $real;
        }

        return array_key_exists($key, $values) ? $values[$key] : $default;
    }
}
