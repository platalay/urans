<?php

// =========================
// Output Escaping
// =========================
function h($string = '') {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

function u($string = '') {
    return urlencode($string ?? '');
}

// =========================
// URL Helper
// =========================
function url_for($path = '') {
    if ($path === '') {
        return WWW_ROOT;
    }

    if ($path[0] !== '/') {
        $path = '/' . $path;
    }

    return WWW_ROOT . $path;
}

// =========================
// Redirect
// =========================
function redirect_to($location) {
    header("Location: " . $location);
    exit;
}

// =========================
// Request Method
// =========================
function is_post_request() {
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function is_get_request() {
    return $_SERVER['REQUEST_METHOD'] === 'GET';
}

// =========================
// Flash Message
// =========================
function set_flash_message($msg) {
    $_SESSION['flash'] = $msg;
}

function get_flash_message() {
    if(isset($_SESSION['flash'])) {
        $msg = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $msg;
    }
    return '';
}

// =========================
// Error Display
// =========================
function display_errors($errors = []) {
    if(empty($errors)) {
        return '';
    }

    $output = "<div class=\"alert alert-danger\">";
    foreach($errors as $error) {
        $output .= "<div>" . h($error) . "</div>";
    }
    $output .= "</div>";

    return $output;
}

// =========================
// Login Required
// =========================
function require_login() {
    global $session;

    if(!$session->is_logged_in()) {
        redirect_to(url_for('/login.php'));
    }
}

// =========================
// Role Check
// =========================
function require_role($roles = []) {
    global $session;

    if(!$session->is_logged_in()) {
        redirect_to(url_for('/login.php'));
    }

    if(!in_array($session->role, $roles)) {
        redirect_to(url_for('/index.php'));
    }
}

function is_operational_records_read_only(): bool {
    global $session;
    return ($session->role ?? '') === 'admin';
}

function require_operational_records_write_access(): void {
    if (is_operational_records_read_only()) {
        http_response_code(403);
        echo h(t('operational_records', 'read_only_denied'));
        exit;
    }
}

function require_operational_records_read_request(bool $allowDataPost = false): void {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'HEAD'], true) && !($allowDataPost && $method === 'POST')) {
        require_operational_records_write_access();
    }
}

// =========================
// Role Redirect
// =========================
function redirect_by_role($role) {
  if($role === 'superuser') {
    redirect_to(url_for('/superuser/index.php'));
  } elseif($role === 'admin') {
    redirect_to(url_for('/admin/index.php'));
  } elseif($role === 'inspector') {
    redirect_to(url_for('/inspector/index.php'));
  } elseif($role === 'liaison') {
    redirect_to(url_for('/liaison/index.php'));
  } elseif($role === 'neighboring') {
    redirect_to(url_for('/neighboring/index.php'));
  } elseif($role === 'international') {
    redirect_to(url_for('/international/index.php'));
  } elseif($role === 'executive') {
    redirect_to(url_for('/executive/index.php'));
  } else {
    redirect_to(url_for('/index.php'));
  }
}

// =========================
// Debug Helper
// =========================
function dd($data) {
    echo '<pre>';
    print_r($data);
    echo '</pre>';
    exit;
}