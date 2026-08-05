<?php

class CompliancePermissionService
{
    private const VIEW_ROLES = [
        'superuser',
        'admin',
        'inspector',
        'liaison',
        'executive',
        'international',
        'neighboring'
    ];

    private const CREATE_ROLES = [
        'superuser',
        'admin',
        'inspector',
        'liaison'
    ];

    private const READ_ONLY_ROLES = [
        'executive',
        'international',
        'neighboring'
    ];

    private const MANAGE_ALL_ROLES = [
        'superuser',
        'admin'
    ];

    public static function canView($role): bool
    {
        return in_array((string)$role, self::VIEW_ROLES, true);
    }

    public static function canCreate($role): bool
    {
        return in_array((string)$role, self::CREATE_ROLES, true);
    }

    public static function canManageTypes($role): bool
    {
        return self::canManageAll($role);
    }

    public static function canVerify($role): bool
    {
        return in_array((string)$role, ['superuser', 'admin', 'inspector'], true);
    }

    public static function canManageAll($role): bool
    {
        return in_array((string)$role, self::MANAGE_ALL_ROLES, true);
    }

    public static function canEditRecord($role, array $record, int $current_user_id): bool
    {
        $role = (string)$role;

        if (self::canManageAll($role)) {
            return (string)($record['record_status'] ?? '') !== 'DELETED';
        }

        if (!in_array($role, ['inspector', 'liaison'], true)) {
            return false;
        }

        return (int)($record['created_by'] ?? 0) === $current_user_id
            && (string)($record['verification_status'] ?? '') === 'UNVERIFIED'
            && (string)($record['record_status'] ?? '') === 'ACTIVE';
    }

    public static function canCancelRecord($role, array $record, int $current_user_id): bool
    {
        $role = (string)$role;

        if (self::canManageAll($role)) {
            return (string)($record['record_status'] ?? '') === 'ACTIVE';
        }

        if (!in_array($role, ['inspector', 'liaison'], true)) {
            return false;
        }

        return (int)($record['created_by'] ?? 0) === $current_user_id
            && (string)($record['verification_status'] ?? '') === 'UNVERIFIED'
            && (string)($record['record_status'] ?? '') === 'ACTIVE';
    }

    public static function canDeleteRecord($role): bool
    {
        return self::canManageAll($role);
    }

    public static function requiresEditReason($role, array $record, int $current_user_id): bool
    {
        return self::canManageAll($role)
            && (int)($record['created_by'] ?? 0) > 0
            && (int)($record['created_by'] ?? 0) !== $current_user_id;
    }

    public static function isReadOnly($role): bool
    {
        return in_array((string)$role, self::READ_ONLY_ROLES, true);
    }

    public static function createRoles(): array
    {
        return self::CREATE_ROLES;
    }

    public static function viewRoles(): array
    {
        return self::VIEW_ROLES;
    }

    public static function readOnlyRoles(): array
    {
        return self::READ_ONLY_ROLES;
    }

    public static function manageAllRoles(): array
    {
        return self::MANAGE_ALL_ROLES;
    }
}
