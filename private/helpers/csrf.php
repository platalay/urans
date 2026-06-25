<?php

// Basic CSRF protection helper functions
// Requires session to be active before calling these functions.

function csrf_token() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
    }

    return $_SESSION[CSRF_TOKEN_NAME];
}

function csrf_field() {
    $name = CSRF_TOKEN_NAME;
    $value = csrf_token();

    return '<input type="hidden" name="'.htmlspecialchars($name, ENT_QUOTES, 'UTF-8').'" value="'.htmlspecialchars($value, ENT_QUOTES, 'UTF-8').'">';
}

function csrf_verify() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION[CSRF_TOKEN_NAME])) {
        return false;
    }

    $submitted = $_POST[CSRF_TOKEN_NAME] ?? null;

    if (!is_string($submitted) || $submitted === '') {
        return false;
    }

    return hash_equals($_SESSION[CSRF_TOKEN_NAME], $submitted);
}
