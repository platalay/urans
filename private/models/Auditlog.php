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
  
}