<?php

class NotificationService
{
    /**
     * Dispatch notification from Event Matrix.
     */
    public static function dispatch($event_code, $context = [])
    {
        $event = self::find_event($event_code);

        if (!$event) {
            return false;
        }

        if ((int)$event['is_active'] !== 1) {
            return false;
        }

        if ((int)$event['send_web'] !== 1) {
            return false;
        }

        $actor_id = $context['actor_id'] ?? null;

        $recipients = self::resolve_recipients($event, $context);

        if (empty($recipients)) {
            return false;
        }

        $routedCorrection = in_array($event_code, ['DATA_CORRECTION_CREATE', 'DATA_CORRECTION_REPLY', 'DATA_CORRECTION_STATUS_CHANGE'], true)
            && array_key_exists('recipient_role', $context);
        if (!$routedCorrection && (int)$event['exclude_actor'] === 1 && !empty($actor_id)) {
            $recipients = array_filter($recipients, function ($user_id) use ($actor_id) {
                return (int)$user_id !== (int)$actor_id;
            });
        }

        $recipients = array_values(array_unique(array_map('intval', $recipients)));

        if (empty($recipients)) {
            return false;
        }

        return self::create([
            'event_code' => $event_code,
            'title'      => $context['title'] ?? $event['title'],
            'message'    => $context['message'] ?? $event['message'],
            'actor_id'   => $actor_id,
            'recipients' => $recipients
        ]);
    }

    /**
     * Find notification event policy by event code.
     */
    private static function find_event($event_code)
    {
        global $database;

        $sql = "SELECT *
                FROM system_notification_events
                WHERE event_code = ?
                LIMIT 1";

        $stmt = $database->prepare($sql);
        $stmt->execute([$event_code]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Resolve recipients from event policy.
     */
    private static function resolve_recipients($event, $context = [])
    {
        if (in_array($event['event_code'], ['DATA_CORRECTION_CREATE', 'DATA_CORRECTION_REPLY', 'DATA_CORRECTION_STATUS_CHANGE'], true)
            && array_key_exists('recipient_role', $context)) {
            global $database;
            $role = $context['recipient_role'];
            $senderId = $context['sender_user_id'] ?? null;
            if (!is_string($role) || !in_array($role, DataCorrectionRecipient::ROLES, true)
                || !is_int($senderId) || $senderId <= 0) {
                throw new InvalidArgumentException('Invalid data correction notification recipients.');
            }
            $statement = $database->prepare('SELECT id FROM users WHERE is_active = 1 AND (role = :role OR id = :sender_id) ORDER BY id');
            $statement->execute([':role' => $role, ':sender_id' => $senderId]);
            return $statement->fetchAll(PDO::FETCH_COLUMN);
        }

        $recipient_type = $event['recipient_type'] ?? 'roles';

        if ($recipient_type === 'actor') {
            return !empty($context['actor_id']) ? [(int)$context['actor_id']] : [];
        }

        if ($recipient_type === 'users') {
            if (!empty($context['recipients']) && is_array($context['recipients'])) {
                return $context['recipients'];
            }

            if (!empty($context['recipient_user_ids']) && is_array($context['recipient_user_ids'])) {
                return $context['recipient_user_ids'];
            }

            if (!empty($context['recipient_user_id'])) {
                return [(int)$context['recipient_user_id']];
            }

            return [];
        }

        if ($recipient_type === 'roles') {
            return self::users_by_event_id((int)$event['id']);
        }

        return [];
    }

    /**
     * Get active users from roles defined for event.
     */
    private static function users_by_event_id($event_id)
    {
        global $database;

        $sql = "SELECT u.id
                FROM system_notification_event_roles r
                INNER JOIN users u
                    ON u.role = r.role
                WHERE r.event_id = ?
                  AND u.is_active = 1";

        $stmt = $database->prepare($sql);
        $stmt->execute([(int)$event_id]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(function ($row) {
            return (int)$row['id'];
        }, $rows);
    }

    /**
     * Create System Notification instance.
     */
    public static function create($args = [])
    {
        global $database;

        $title      = trim($args['title'] ?? '');
        $message    = trim($args['message'] ?? '');
        $event_code = $args['event_code'] ?? null;
        $actor_id   = $args['actor_id'] ?? null;
        $recipients = $args['recipients'] ?? [];

        if ($title === '' || empty($recipients)) {
            return false;
        }

        $sql = "INSERT INTO system_notifications
                    (event_code, title, message, actor_id, created_at)
                VALUES
                    (?, ?, ?, ?, NOW())";

        $stmt = $database->prepare($sql);

        $result = $stmt->execute([
            $event_code,
            $title,
            $message,
            $actor_id
        ]);

        if (!$result) {
            return false;
        }

        $system_notification_id = $database->lastInsertId();

        if (!self::notify($system_notification_id, $recipients)) {
            error_log('[NOTIFICATION_CREATE] Failed to create notification recipients | notification_id=' . $system_notification_id . ' | event_code=' . (string)$event_code);
        }

        return $system_notification_id;
    }

    /**
     * Send notification to users.
     */
    public static function notify($system_notification_id, $recipient_user_ids = [])
    {
        global $database;

        if (empty($system_notification_id) || empty($recipient_user_ids)) {
            return false;
        }

        $sql = "INSERT INTO system_notification_reads
                    (system_notification_id, user_id, is_read, read_at, created_at)
                VALUES
                    (?, ?, 0, NULL, NOW())";

        $stmt = $database->prepare($sql);
        $all_ok = true;

        foreach ($recipient_user_ids as $user_id) {
            if (!$stmt->execute([
                (int)$system_notification_id,
                (int)$user_id
            ])) {
                $all_ok = false;
            }
        }

        return $all_ok;
    }

    /**
     * Unread notification count.
     */
    public static function unread_count($user_id)
    {
        global $database;

        $sql = "SELECT COUNT(*) total
                FROM system_notification_reads
                WHERE user_id = ?
                  AND is_read = 0";

        $stmt = $database->prepare($sql);
        $stmt->execute([(int)$user_id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return (int)($row['total'] ?? 0);
    }

    /**
     * Latest notifications.
     */
    public static function latest($user_id, $limit = 5)
    {
        global $database;

        $sql = "SELECT
                    n.*,
                    r.is_read,
                    r.read_at
                FROM system_notification_reads r
                INNER JOIN system_notifications n
                    ON n.id = r.system_notification_id
                WHERE r.user_id = ?
                  AND r.is_read = 0
                ORDER BY n.created_at DESC
                LIMIT ?";

        $stmt = $database->prepare($sql);
        $stmt->bindValue(1, (int)$user_id, PDO::PARAM_INT);
        $stmt->bindValue(2, (int)$limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mark notification as read.
     */
    public static function mark_as_read($system_notification_id, $user_id)
    {
        global $database;

        $sql = "UPDATE system_notification_reads
                SET is_read = 1,
                    read_at = NOW()
                WHERE system_notification_id = ?
                  AND user_id = ?";

        $stmt = $database->prepare($sql);

        return $stmt->execute([
            (int)$system_notification_id,
            (int)$user_id
        ]);
    }

    /**
     * Mark all notifications as read.
     */
    public static function mark_all_as_read($user_id)
    {
        global $database;

        $sql = "UPDATE system_notification_reads
                SET is_read = 1,
                    read_at = NOW()
                WHERE user_id = ?
                  AND is_read = 0";

        $stmt = $database->prepare($sql);
        $stmt->execute([(int)$user_id]);

        return (int)$stmt->rowCount();
    }
}