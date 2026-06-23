<?php

class Session {

  private $user_id;
  public $username;
  public $role;
  public $country_id;
  public $full_name;
  private $last_login;

  public const MAX_LOGIN_AGE = 86400; // 1 วัน

  public function __construct() {
    // Configure session cookie parameters before starting the session
    $secure = (defined('APP_ENV') && APP_ENV !== 'development'); // secure cookie only outside development

    // Use configured session name if available
    if (defined('SESSION_NAME') && SESSION_NAME) {
        session_name(SESSION_NAME);
    }

    // PHP 7.3+ supports array options
    $cookieParams = [
        'lifetime' => 0,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'] ?? '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ];

    session_set_cookie_params($cookieParams);
    session_start();

    $this->check_stored_login();
  }

  // =========================
  // Login
  // =========================
  public function login($user) {
    if($user) {
      session_regenerate_id(true);

      $_SESSION['user_id'] = $user->id;
      $_SESSION['username'] = $user->username;
      $_SESSION['role'] = $user->role;
      $_SESSION['country_id'] = $user->country_id;
      $_SESSION['full_name'] = $user->full_name;
      $_SESSION['last_login'] = time();
      // Track last activity time for inactive session timeout
      $_SESSION['last_activity'] = time();

      $this->user_id = $user->id;
      $this->username = $user->username;
      $this->role = $user->role;
      $this->country_id = $user->country_id;
      $this->full_name = $user->full_name;
      $this->last_login = $_SESSION['last_login'];
    }
    return true;
  }

  // =========================
  // Logout
  // =========================
  public function logout() {
    unset($_SESSION['user_id']);
    unset($_SESSION['username']);
    unset($_SESSION['role']);
    unset($_SESSION['country_id']);
    unset($_SESSION['full_name']);
    unset($_SESSION['last_login']);

    unset($this->user_id);
    unset($this->username);
    unset($this->role);
    unset($this->country_id);
    unset($this->full_name);
    unset($this->last_login);

    return true;
  }

  // =========================
  // Check login
  // =========================
  public function is_logged_in() {
    return isset($this->user_id);
  }

  // =========================
  // Restore session
  // =========================
  private function check_stored_login() {
    if(isset($_SESSION['user_id'])) {
      $this->user_id = $_SESSION['user_id'];
      $this->username = $_SESSION['username'] ?? '';
      $this->role = $_SESSION['role'] ?? '';
      $this->country_id = $_SESSION['country_id'] ?? null;
      $this->full_name = $_SESSION['full_name'] ?? '';
      $this->last_login = $_SESSION['last_login'] ?? 0;

      if(!$this->last_login_is_recent()) {
        $this->logout();
      }
    }
  }

  // =========================
  // Session timeout
  // =========================
  private function last_login_is_recent() {
    if(!isset($this->last_login)) {
      return false;
    } elseif(($this->last_login + self::MAX_LOGIN_AGE) < time()) {
      return false;
    } else {
      return true;
    }
  }

  public function get_user_id() {
      return $this->user_id;
  }

  // Enforce inactivity timeout. If inactive longer than $timeout_seconds,
  // destroy session and redirect to login with timeout flag.
  public function enforce_inactive_timeout($timeout_seconds = 1800) {
    // If there's no session started, nothing to do
    if (session_status() !== PHP_SESSION_ACTIVE) {
      return;
    }

    $last = $_SESSION['last_activity'] ?? null;

    if ($last !== null && (time() - $last) > $timeout_seconds) {
      // timeout: clear session and redirect to login with timeout flag
      session_unset();
      session_destroy();
      // clear session cookie if present
      if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 42000, '/');
      }
      $login_url = url_for('/login.php') . '?timeout=1';
      redirect_to($login_url);
      exit;
    }

    // update last activity timestamp
    $_SESSION['last_activity'] = time();
  }

}