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

}