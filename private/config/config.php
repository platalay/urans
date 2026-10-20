<?php

// Load .env file from project root if present (simple loader)
$project_root = dirname(__DIR__, 2);
$env_file = $project_root . '/.env';
if (file_exists($env_file)) {
    $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue; // skip comments
        if (!str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        // remove surrounding quotes
        $value = preg_replace('/^\'(.*)\'$|^\"(.*)\"$/', '$1$2', $value);
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

// Prefer the loaded request snapshot: putenv/getenv can race across Apache threads.
$environment_value = static function (string $key) {
    return $_ENV[$key] ?? getenv($key);
};

// Application environment
define('APP_ENV', $environment_value('APP_ENV') ?: 'development');

// Database configuration (read from environment)
define('DB_HOST', $environment_value('DB_HOST') ?: 'localhost');
define('DB_NAME', $environment_value('DB_NAME') ?: 'urans');
define('DB_USER', $environment_value('DB_USER') ?: 'root');
define('DB_PASS', $environment_value('DB_PASS') ?: '');
define('DB_CHARSET', $environment_value('DB_CHARSET') ?: 'utf8mb4');

// Session and CSRF
define('SESSION_NAME', $environment_value('SESSION_NAME') ?: 'URANS_SESSION');
define('CSRF_TOKEN_NAME', $environment_value('CSRF_TOKEN_NAME') ?: 'csrf_token');

// Error reporting based on environment
if (APP_ENV === 'development') {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}