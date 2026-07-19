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

function is_active($patterns = [])
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = strtolower((string) parse_url($uri, PHP_URL_PATH));

    foreach ((array) $patterns as $pattern) {
        $pattern = strtolower((string) $pattern);

        if ($pattern !== '' && strpos($path, $pattern) !== false) {
            return 'active';
        }
    }

    return '';
}
