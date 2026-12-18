<?php
/**
 * Read configuration from environment variables first, then from the optional
 * git-ignored file config/local.php (copy config/local.example.php to create it).
 */
function appConfig(string $key, $default = null)
{
    static $local = null;

    if ($local === null) {
        $file   = __DIR__ . '/../config/local.php';
        $loaded = is_file($file) ? require $file : [];
        $local  = is_array($loaded) ? $loaded : [];
    }

    $env = getenv($key);
    if ($env !== false && $env !== '') {
        return $env;
    }

    return $local[$key] ?? $default;
}
