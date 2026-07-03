<?php

function current_lang() {
    return $_SESSION['lang'] ?? 'th';
}

function t($group, $key) {
    static $loaded = [];

    $lang = current_lang();

    if (!isset($loaded[$lang])) {
        $loaded[$lang] = [];
    }

    if (!isset($loaded[$lang][$group])) {
        $path = PRIVATE_PATH . '/lang/' . $lang . '/' . $group . '.php';

        if (file_exists($path)) {
            $loaded[$lang][$group] = require $path;
        } else {
            $loaded[$lang][$group] = [];
        }
    }

    return $loaded[$lang][$group][$key] ?? $key;
}