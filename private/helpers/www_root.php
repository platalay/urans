<?php

$configured_www_root = $_ENV['WWW_ROOT'] ?? getenv('WWW_ROOT');

if (is_string($configured_www_root) && trim($configured_www_root) !== '') {
    define('WWW_ROOT', rtrim(trim($configured_www_root), '/'));
} else {
    $script_name = $_SERVER['SCRIPT_NAME'] ?? '';
    $public_end = strpos($script_name, '/public');

    if ($public_end !== false) {
        $doc_root = substr($script_name, 0, $public_end);
        define('WWW_ROOT', $doc_root);
    } else {
        define('WWW_ROOT', '/URANS');
    }
}
