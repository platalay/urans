<?php

/**
 * Return the CSS class used to activate the current user's role theme.
 *
 * Expected use:
 * <body class="<?= h(role_theme()); ?>">
 * or
 * <div id="wrapper" class="<?= h(role_theme()); ?>">
 */
function role_theme()
{
    global $session;

    $role = '';

    if (is_object($session) && isset($session->role)) {
        $role = (string) $session->role;
    }

    switch ($role) {
        case 'superuser':
            return 'theme-superuser';

        case 'admin':
            return 'theme-admin';

        case 'inspector':
            return 'theme-inspector';

        case 'liaison':
            return 'theme-liaison';

        case 'neighboring':
            return 'theme-neighboring';

        case 'international':
            return 'theme-international';

        case 'executive':
            return 'theme-executive';

        default:
            return 'theme-admin';
    }
}

function is_active($patterns = [], $menuGroup = false, $strict = false)
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = strtolower((string) parse_url($uri, PHP_URL_PATH));
    $path = '/' . trim($path, '/');
    $basePath = strtolower((string) parse_url(defined('WWW_ROOT') ? WWW_ROOT : '', PHP_URL_PATH));
    $basePath = '/' . trim($basePath, '/');

    if ($basePath !== '/' && ($path === $basePath || strpos($path, $basePath . '/') === 0)) {
        $path = substr($path, strlen($basePath));
        $path = $path === '' ? '/' : $path;
    }

    foreach ((array) $patterns as $pattern) {
        $pattern = strtolower((string) $pattern);
        $pattern = '/' . trim($pattern, '/');

        if ($pattern === '/' || $pattern === '') {
            continue;
        }

        if (path_matches_pattern($path, $pattern, $strict)) {
            return $menuGroup ? 'show' : 'active';
        }
    }

    return '';
}

function is_menu_expanded($patterns = [])
{
    return is_active($patterns, true) === 'show';
}

function path_matches_pattern($path, $pattern, $strict = false)
{
    if ($path === $pattern) {
        return true;
    }

    if ($strict) {
        return false;
    }

    if (strpos($path, $pattern) !== 0) {
        return false;
    }

    $suffix = substr($path, strlen($pattern));

    return $suffix === '' || $suffix === '/' || strpos($suffix, '/') === 0;
}
