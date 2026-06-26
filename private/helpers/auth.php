<?php

function require_roles(array $roles) {
    global $session;

    if (!$session->is_logged_in()) {
        redirect_to(url_for('/login.php'));
    }

    if (!in_array($session->role, $roles, true)) {
        set_flash_message('Unauthorized access.');
        redirect_to(url_for('/index.php'));
    }
}
