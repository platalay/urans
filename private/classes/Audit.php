<?php

class Audit
{
    public static function log(
        string $action,
        ?string $target_table = null,
        $record_id = null,
        ?string $description = null
    ): bool {
        return AuditLog::create([
            'user_id'     => $_SESSION['user_id'] ?? null,
            'username'    => $_SESSION['username'] ?? null,
            'role'        => $_SESSION['role'] ?? null,
            'action'      => strtoupper($action),
            'target_table'=> $target_table,
            'record_id'   => $record_id,
            'description' => $description,
            'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent'  => $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    }
}