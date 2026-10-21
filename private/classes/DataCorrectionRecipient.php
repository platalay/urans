<?php

class DataCorrectionRecipient
{
    public const ROLES = ['superuser', 'admin', 'inspector', 'liaison', 'neighboring'];

    public static function options(string $senderRole): array
    {
        if (!in_array($senderRole, self::ROLES, true)) {
            return [];
        }

        return $senderRole === 'superuser' ? self::ROLES : array_slice(self::ROLES, 1);
    }

    public static function isAllowed(string $senderRole, $recipientRole): bool
    {
        return is_string($recipientRole) && in_array($recipientRole, self::options($senderRole), true);
    }

    public static function effectiveRole(?string $recipientRole): string
    {
        if ($recipientRole === null) {
            return 'admin';
        }
        if (!in_array($recipientRole, self::ROLES, true)) {
            throw new UnexpectedValueException('Invalid data correction recipient role.');
        }

        return $recipientRole;
    }

    public static function label(?string $recipientRole): string
    {
        $role = self::effectiveRole($recipientRole);
        return t('users', $role === 'neighboring' ? 'neighboring_user' : 'role_' . $role);
    }

    public static function canManage(string $role, int $actorId, ?string $recipientRole): bool
    {
        return $actorId > 0 && in_array($role, self::ROLES, true)
            && $role === self::effectiveRole($recipientRole);
    }

    public static function canRead(string $role, int $actorId, int $senderId, ?string $recipientRole): bool
    {
        return $actorId > 0 && in_array($role, self::ROLES, true)
            && ($actorId === $senderId || self::canManage($role, $actorId, $recipientRole));
    }
}
