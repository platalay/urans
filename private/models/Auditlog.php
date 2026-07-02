<?php

class AuditLog extends  ActiveRecord
{
    protected static string $table_name = 'audit_logs';

    protected static $db_columns = [
        'id',
        'created_at',
        'user_id',
        'username',
        'role',
        'action',
        'target_table',
        'record_id',
        'description',
        'ip_address',
        'user_agent'
    ];

    public $id;
    public $created_at;
    public $user_id;
    public $username;
    public $role;
    public $action;
    public $target_table;
    public $record_id;
    public $description;
    public $ip_address;
    public $user_agent;

    public function __construct($args = [])
    {
        $this->created_at  = $args['created_at'] ?? null;
        $this->user_id     = $args['user_id'] ?? null;
        $this->username    = $args['username'] ?? null;
        $this->role        = $args['role'] ?? null;
        $this->action      = $args['action'] ?? '';
        $this->target_table  = $args['target_table'] ?? null;
        $this->record_id   = $args['record_id'] ?? null;
        $this->description = $args['description'] ?? null;
        $this->ip_address  = $args['ip_address'] ?? null;
        $this->user_agent  = $args['user_agent'] ?? null;
    }

    protected function validate()
    {
        $this->errors = [];

        if (is_blank($this->action)) {
            $this->errors[] = "Action cannot be blank.";
        }

        if (strlen($this->action) > 100) {
            $this->errors[] = "Action must be 100 characters or less.";
        }

        return $this->errors;
    }

    public static function search($filters = []) {
        $sql = "SELECT * FROM " . static::$table_name . " WHERE 1=1";
        $params = [];

        if (!empty($filters['q'])) {
            $sql .= " AND (
            username LIKE ? OR
            action LIKE ? OR
            target_table LIKE ? OR
            description LIKE ? OR
            ip_address LIKE ?
            )";
            $q = '%' . $filters['q'] . '%';
            array_push($params, $q, $q, $q, $q, $q);
        }

        if (!empty($filters['user_id'])) {
            $sql .= " AND user_id = ?";
            $params[] = $filters['user_id'];
        }

        if (!empty($filters['action'])) {
            $sql .= " AND action = ?";
            $params[] = $filters['action'];
        }

        if (!empty($filters['module'])) {
            $sql .= " AND target_table = ?";
            $params[] = $filters['module'];
        }

        if (!empty($filters['date_from'])) {
            $sql .= " AND DATE(created_at) >= ?";
            $params[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $sql .= " AND DATE(created_at) <= ?";
            $params[] = $filters['date_to'];
        }

        $sql .= " ORDER BY created_at DESC LIMIT 1000";

        return static::find_by_sql($sql, $params);
        }

        public static function distinct_users() {
        $sql = "SELECT DISTINCT user_id, username FROM " . static::$table_name . "
                WHERE user_id IS NOT NULL
                ORDER BY username ASC";
        return static::find_by_sql($sql);
        }

        public static function distinct_actions() {
        $sql = "SELECT DISTINCT action FROM " . static::$table_name . "
                WHERE action IS NOT NULL
                ORDER BY action ASC";
        return static::find_by_sql($sql);
        }

        public static function distinct_modules() {
        $sql = "SELECT DISTINCT target_table FROM " . static::$table_name . "
                WHERE target_table IS NOT NULL
                ORDER BY target_table ASC";
        return static::find_by_sql($sql);
        }
  
}