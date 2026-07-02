<?php

class User extends ActiveRecord {

  protected static string $table_name = "users";

  static protected $db_columns = [
    'id',
    'username',
    'password_hash',
    'role',
    'country_id',
    'province',
    'full_name',
    'email',
    'profile_image',
    'is_active',
    'last_login',
    'created_at',
    'updated_at'
  ];

  public $id;
  public $username;
  public $password_hash;
  public $role;
  public $country_id;
  public $province;
  public $full_name;
  public $email;
  public $profile_image;
  public $is_active;
  public $last_login;
  public $created_at;
  public $updated_at;

  public function __construct($args=[]) {
    foreach($args as $key => $value) {
      if(property_exists($this, $key)) {
        $this->$key = $value;
      }
    }
  }

  protected static function before_create(array &$data): void
  {
      $data['created_at'] = date('Y-m-d H:i:s');
      $data['updated_at'] = date('Y-m-d H:i:s');
  }

  public static function find_by_username($username) {
    $sql = "SELECT * FROM " . static::$table_name . " ";
    $sql .= "WHERE username = :username ";
    $sql .= "LIMIT 1";

    $stmt = static::$database->prepare($sql);
    $stmt->bindValue(':username', $username);
    $stmt->execute();

    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if(!$record) {
      return false;
    }

    return new static($record);
  }

  public static function find_by_email($email) {
    $sql = "SELECT * FROM " . static::$table_name . " ";
    $sql .= "WHERE email = :email ";
    $sql .= "LIMIT 1";

    $stmt = static::$database->prepare($sql);
    $stmt->bindValue(':email', $email);
    $stmt->execute();

    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if(!$record) {
      return false;
    }

    return new static($record);
  }

  public static function find_by_email_excluding_id($email, $exclude_id) {
    $sql = "SELECT * FROM " . static::$table_name . " ";
    $sql .= "WHERE email = :email AND id != :id ";
    $sql .= "LIMIT 1";

    $stmt = static::$database->prepare($sql);
    $stmt->bindValue(':email', $email);
    $stmt->bindValue(':id', $exclude_id, PDO::PARAM_INT);
    $stmt->execute();

    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if(!$record) {
      return false;
    }

    return new static($record);
  }

  public function verify_password($password) {
    return password_verify($password, $this->password_hash);
  }
}