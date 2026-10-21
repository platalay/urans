<?php

function run_data_correction_recipient_validation(PDO $database, string $address, string $storage): void
{
    $assert = static function (bool $condition, string $message): void {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    };
    $roles = ['superuser' => 2, 'admin' => 1, 'inspector' => 5, 'liaison' => 3, 'neighboring' => 4];
    $others = [];
    foreach (array_keys($roles) as $index => $role) {
        $id = 20 + $index;
        $others[$role] = $id;
        vessel_db_seed($database, 'users', ['id' => $id, 'username' => 'synthetic_recipient_' . $role,
            'full_name' => 'Synthetic second ' . $role, 'email' => $role . '-second@example.invalid',
            'password_hash' => password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
            'role' => $role, 'country_id' => 1, 'is_active' => 1]);
    }
    vessel_db_seed($database, 'users', ['id' => 30, 'username' => 'synthetic_inactive_liaison',
        'email' => 'inactive@example.invalid', 'password_hash' => password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),
        'role' => 'liaison', 'country_id' => 1, 'is_active' => 0]);
    $request = static function (string $role, array $fields = [], string $endpoint = 'process.php', int $userId = 0, string $language = 'en', bool $csrf = true) use ($address): array {
        if ($csrf) {
            $fields['test_token'] = 'valid-test-token';
        }
        $get = in_array($endpoint, ['index.php', '../notifications/fetch.php'], true);
        $context = stream_context_create(['http' => [
            'method' => $get ? 'GET' : 'POST',
            'header' => "X-Test-Role: $role\r\nX-Test-User-ID: $userId\r\nX-Test-Lang: $language\r\nContent-Type: application/x-www-form-urlencoded",
            'content' => $get ? '' : http_build_query($fields), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15
        ]]);
        $body = file_get_contents('http://' . $address . '/data_correction_message/' . $endpoint, false, $context);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $status);
        return ['status' => (int)($status[1] ?? 0), 'body' => $body, 'json' => json_decode((string)$body, true)];
    };
    $state = static function () use ($database, $storage): string {
        $snapshot = [];
        foreach (['data_correction_messages', 'data_correction_message_attachments', 'audit_logs',
            'system_notifications', 'system_notification_reads', 'system_notification_events', 'system_notification_event_roles'] as $table) {
            $snapshot[$table] = $database->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetchAll();
        }
        foreach (glob($storage . '/*') ?: [] as $file) {
            $snapshot['files'][basename($file)] = hash_file('sha256', $file);
        }
        return hash('sha256', serialize($snapshot));
    };
    $base = ['action' => 'create', 'subject' => 'Recipient matrix', 'category_code' => '06',
        'recipient_role' => 'liaison', 'data_type' => 'Synthetic', 'current_data_detail' => 'Reported only'];
    $created = [];
    foreach ($roles as $senderRole => $senderId) {
        foreach ($roles as $recipientRole => $recipientId) {
            $before = $state();
            $subject = 'Matrix ' . $senderRole . ' to ' . $recipientRole;
            $result = $request($senderRole, array_replace($base, ['subject' => $subject, 'recipient_role' => $recipientRole]));
            $allowed = $senderRole === 'superuser' || $recipientRole !== 'superuser';
            $assert($result['status'] === ($allowed ? 200 : 422), 'Matrix failed: ' . $subject . ' ' . $result['body']);
            if (!$allowed) {
                $assert($before === $state(), 'Forbidden Matrix submission had side effects.');
                continue;
            }
            $id = (int)$result['json']['id'];
            $created[$senderRole][$recipientRole] = $id;
            $row = $database->query('SELECT * FROM data_correction_messages WHERE id=' . $id)->fetch();
            $assert($row['recipient_role'] === $recipientRole && $row['category_code'] === '06'
                && (int)$row['sender_user_id'] === $senderId && $row['status'] === 'NEW', 'Stored Matrix values mismatch.');
            foreach ($roles as $readerRole => $readerId) {
                foreach ([$readerId, $others[$readerRole]] as $userId) {
                    $canRead = $userId === $senderId || $readerRole === $recipientRole;
                    $detail = $request($readerRole, ['action' => 'fetch', 'id' => $id], 'process.php', $userId);
                    $assert($detail['status'] === ($canRead ? 200 : 403), 'Detail leakage: ' . $subject . '/' . $readerRole . '/' . $userId);
                    if ($canRead) {
                        $assert($detail['json']['data']['can_manage'] === ($readerRole === $recipientRole), 'Sender gained review rights or recipient lost rights.');
                    }
                    $list = $request($readerRole, ['draw' => 1, 'length' => 10, 'search' => ['value' => $subject]], 'datatables.php', $userId);
                    $assert($list['status'] === 200 && $list['json']['recordsFiltered'] === ($canRead ? 1 : 0), 'List leakage: ' . $subject . '/' . $readerRole);
                    $count = $database->prepare('SELECT COUNT(*) FROM data_correction_messages WHERE sender_user_id=? OR COALESCE(recipient_role,?)=?');
                    $count->execute([$userId, 'admin', $readerRole]);
                    $assert($list['json']['recordsTotal'] === (int)$count->fetchColumn(), 'Total count discloses unrelated requests.');
                }
            }
            $notice = $database->query("SELECT id FROM system_notifications WHERE event_code='DATA_CORRECTION_CREATE' ORDER BY id DESC LIMIT 1")->fetchColumn();
            $users = $database->prepare('SELECT id FROM users WHERE is_active=1 AND (role=? OR id=?) ORDER BY id');
            $users->execute([$recipientRole, $senderId]);
            $reads = $database->query('SELECT user_id FROM system_notification_reads WHERE system_notification_id=' . (int)$notice . ' ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
            $assert(array_map('intval', $reads) === array_map('intval', $users->fetchAll(PDO::FETCH_COLUMN)), 'Create notification lost sender/active role member or included unrelated user.');
            $audit = $database->query("SELECT user_id,description FROM audit_logs WHERE action='DATA_CORRECTION_CREATE' AND record_id=" . $id . ' ORDER BY id DESC LIMIT 1')->fetch();
            $values = json_decode(explode(' | values=', $audit['description'], 2)[1], true);
            $assert((int)$audit['user_id'] === $senderId && $values['recipient_role'] === $recipientRole
                && $values['sender_user_id'] === $senderId, 'Create Audit missing real sender or recipient.');
        }
    }
    echo "PASS: all 25 Matrix combinations (21 allowed, 4 denied), shared List/Detail for every role member, unrelated Admin/Superuser isolation, scoped counts and exact active-member/sender notifications\n";

    foreach ([null, '', 'executive', 'international', 'SUPERUSER', ' admin', 'admin ', 'root', ['admin'], '1'] as $invalid) {
        $payload = array_replace($base, ['recipient_role' => $invalid]);
        if ($invalid === null) {
            unset($payload['recipient_role']);
        }
        $before = $state();
        $assert($request('liaison', $payload)['status'] === 422 && $before === $state(), 'Invalid recipient was not rejected without writes.');
    }
    foreach (['international', 'executive', 'port', 'guest'] as $excluded) {
        $before = $state();
        foreach ([['action' => 'create'] + $base, ['action' => 'fetch', 'id' => 800001],
            ['action' => 'admin_update', 'id' => 800001, 'status' => 'RESOLVED']] as $fields) {
            $assert($request($excluded, $fields)['status'] === 401, 'Excluded role accesses API.');
        }
        $assert($request($excluded, [], 'datatables.php')['status'] === 401, 'Excluded role accesses List.');
        $assert($request($excluded, [], 'index.php')['status'] === 302, 'Excluded role accesses page.');
        $assert($state() === $before, 'Excluded role changed state.');
    }
    $before = $state();
    $assert($request('liaison', $base, 'process.php', 0, 'en', false)['status'] === 419 && $before === $state(), 'Recipient routing bypasses CSRF.');
    foreach (['executive', 'international'] as $role) {
        $sidebar = file_get_contents(dirname(__DIR__) . '/private/shared/sidebars/sidebar_' . $role . '.php');
        $assert(strpos($sidebar, '/data_correction_message') === false, 'Excluded sidebar still links module.');
    }
    echo "PASS: invalid/missing/array recipient HTTP422, original CSRF, excluded Executive/International URL/API/List and menu removal\n";

    foreach ($roles as $recipientRole => $recipientId) {
        $senderRole = 'superuser';
        $id = $created[$senderRole][$recipientRole];
        foreach (['IN_PROGRESS', 'RESOLVED', 'NEW', 'REJECTED'] as $index => $status) {
            $actorId = $index % 2 === 0 ? $recipientId : $others[$recipientRole];
            $result = $request($recipientRole, ['action' => 'admin_update', 'id' => $id, 'status' => $status,
                'admin_reply' => 'Shared reply ' . $status, 'recipient_role' => 'admin', 'category_code' => '07'], 'process.php', $actorId);
            $assert($result['status'] === 200, 'Role member cannot reply/close under existing workflow: ' . $result['body']);
            $senderView = $request($senderRole, ['action' => 'fetch', 'id' => $id]);
            $sharedView = $request($recipientRole, ['action' => 'fetch', 'id' => $id], 'process.php', $others[$recipientRole]);
            $assert($senderView['json']['data']['status'] === $status && $sharedView['json']['data']['status'] === $status
                && $sharedView['json']['data']['responded_by'] === $actorId
                && $sharedView['json']['data']['recipient_role'] === $recipientRole
                && $sharedView['json']['data']['category_code'] === '06', 'Shared state/actor/category/routing mutated.');
            $audit = $database->query("SELECT user_id,description FROM audit_logs WHERE action='DATA_CORRECTION_STATUS_UPDATE' AND record_id=" . $id . ' ORDER BY id DESC LIMIT 1')->fetch();
            $parts = explode(' | after=', explode(' | before=', $audit['description'], 2)[1], 2);
            $beforeValues = json_decode($parts[0], true);
            $afterValues = json_decode($parts[1], true);
            $assert((int)$audit['user_id'] === $actorId && $afterValues['responded_by'] === $actorId
                && $beforeValues['recipient_role'] === $recipientRole && $afterValues['recipient_role'] === $recipientRole
                && $afterValues['sender_user_id'] === 2, 'Update Audit lost real actor/sender/role.');
            $users = $database->prepare('SELECT id FROM users WHERE is_active=1 AND (role=? OR id=?) ORDER BY id');
            $users->execute([$recipientRole, 2]);
            $expectedRecipients = array_map('intval', $users->fetchAll(PDO::FETCH_COLUMN));
            $notices = $database->query("SELECT id,event_code FROM system_notifications WHERE event_code IN ('DATA_CORRECTION_REPLY','DATA_CORRECTION_STATUS_CHANGE') ORDER BY id DESC LIMIT 2")->fetchAll();
            $assert(count($notices) === 2 && count(array_unique(array_column($notices, 'event_code'))) === 2, 'Existing reply/status events lost.');
            foreach ($notices as $notice) {
                $reads = $database->query('SELECT user_id FROM system_notification_reads WHERE system_notification_id=' . (int)$notice['id'] . ' ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
                $assert(array_map('intval', $reads) === $expectedRecipients, 'Reply/close notification missed sender or active recipient member.');
            }
        }
        foreach ($roles as $unrelatedRole => $userId) {
            if ($unrelatedRole === $recipientRole) {
                continue;
            }
            $before = $state();
            $result = $request($unrelatedRole, ['action' => 'admin_update', 'id' => $id, 'status' => 'RESOLVED', 'admin_reply' => 'Denied']);
            $assert($result['status'] === 403 && $state() === $before, 'Non-recipient gained review permission.');
        }
    }
    $legacy = $request('admin', ['action' => 'fetch', 'id' => 800001]);
    $assert($legacy['json']['data']['recipient_role'] === null && $legacy['json']['data']['can_manage'] === true, 'Legacy NULL did not route to Admin.');
    $assert($request('superuser', ['action' => 'fetch', 'id' => 800001])['status'] === 403, 'Unrelated Superuser reads legacy request.');
    echo "PASS: all five recipient roles and second members reply/close with original four statuses, sender read-only, exact real actor Audit, immutable category/recipient and NULL legacy -> Admin\n";

    $sharedId = $created['superuser']['liaison'];
    $template = $database->query('SELECT * FROM data_correction_message_attachments ORDER BY id LIMIT 1')->fetch();
    $assert(is_array($template), 'Existing attachment regression did not provide a fixture.');
    unset($template['id']);
    $template['data_correction_message_id'] = $sharedId;
    $template['uploaded_by'] = 2;
    $oldPath = $storage . '/' . $template['stored_file_name'];
    $template['stored_file_name'] = bin2hex(random_bytes(24)) . '.' . pathinfo($template['stored_file_name'], PATHINFO_EXTENSION);
    $assert(copy($oldPath, $storage . '/' . $template['stored_file_name']), 'Cannot copy synthetic attachment fixture.');
    vessel_db_seed($database, 'data_correction_message_attachments', $template);
    $attachmentId = (int)$database->lastInsertId();
    foreach ($roles as $role => $userId) {
        foreach ([$userId, $others[$role]] as $actorId) {
            $allowed = $actorId === 2 || $role === 'liaison';
            foreach (['preview', 'download'] as $mode) {
                $context = stream_context_create(['http' => [
                    'header' => "X-Test-Role: $role\r\nX-Test-User-ID: $actorId", 'ignore_errors' => true, 'timeout' => 10
                ]]);
                $body = file_get_contents('http://' . $address . '/data_correction_message/attachment.php?id=' . $attachmentId . '&mode=' . $mode, false, $context);
                preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $status);
                $assert((int)($status[1] ?? 0) === ($allowed ? 200 : 403), 'Shared attachment role isolation failed.');
                if ($allowed) {
                    $assert(hash('sha256', $body) === $template['sha256'], 'Shared attachment bytes differ.');
                }
            }
            $detail = $request($role, ['action' => 'fetch', 'id' => $sharedId], 'process.php', $actorId);
            $assert($allowed ? count($detail['json']['data']['attachments']) === 1 : $detail['status'] === 403, 'Shared attachment metadata isolation failed.');
        }
    }
    $noticeId = (int)$database->query("SELECT MAX(id) FROM system_notifications WHERE event_code='DATA_CORRECTION_STATUS_CHANGE'")->fetchColumn();
    // Keep this synthetic event in the five-item Inbox despite same-second fixture timestamps.
    $database->exec('UPDATE system_notifications SET created_at=DATE_ADD(NOW(), INTERVAL 1 SECOND) WHERE id=' . $noticeId);
    $recipientRole = 'neighboring';
    foreach ([$roles[$recipientRole], $others[$recipientRole], 2] as $actorId) {
        $role = $actorId === 2 ? 'superuser' : $recipientRole;
        $inbox = $request($role, [], '../notifications/fetch.php', $actorId);
        $assert($inbox['status'] === 200 && in_array($noticeId, array_map('intval', array_column($inbox['json']['items'], 'id')), true), 'Role member/sender missing notification in actual Inbox endpoint.');
    }
    $readFields = ['system_notification_id' => $noticeId];
    $read = $request('neighboring', $readFields, '../notifications/mark_read.php', $others['neighboring']);
    $assert($read['status'] === 200, 'Second role member cannot mark notification read.');
    $assert((int)$database->query('SELECT is_read FROM system_notification_reads WHERE system_notification_id=' . $noticeId . ' AND user_id=4')->fetchColumn() === 0, 'One role member marked another member notification read.');
    echo "PASS: shared recipient Attachment metadata/preview/download exact hashes; unrelated Admin and same-role sender peers denied; actual sender/shared-member Notification Inbox and independent read states\n";

    foreach (['audit_logs' => 'audit', 'system_notifications' => 'notice', 'system_notification_reads' => 'inbox'] as $table => $suffix) {
        $before = $state();
        $trigger = 'recipient_failure_' . $suffix;
        $database->exec('CREATE TRIGGER ' . $trigger . ' BEFORE INSERT ON ' . $table . " FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic recipient transaction failure'");
        try {
            $create = $request('superuser', array_replace($base, ['subject' => 'Synthetic no-file rollback']));
            $assert($create['status'] === 500 && $state() === $before, 'No-file create left partial Audit/Notification/request state.');
            $update = $request('liaison', ['action' => 'admin_update', 'id' => $sharedId, 'status' => 'RESOLVED', 'admin_reply' => 'Synthetic rollback reply']);
            $assert($update['status'] === 500 && $state() === $before, 'Role review left partial Audit/Notification/request state.');
        } finally {
            $database->exec('DROP TRIGGER ' . $trigger);
        }
    }
    echo "PASS: no-file create and shared-role review roll back on existing Audit, Notification or Inbox insert failure without changing requests or files\n";

    foreach (['th', 'en'] as $language) {
        foreach (array_keys($roles) as $role) {
            $page = $request($role, [], 'index.php', 0, $language);
            $assert($page['status'] === 200, 'Allowed sender page inaccessible.');
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $page['body']);
            $xpath = new DOMXPath($dom);
            $select = $xpath->query('//select[@name="recipient_role"][@required]')->item(0);
            $assert($select !== null && !$select->hasAttribute('multiple'), 'Required single recipient dropdown missing.');
            $options = [];
            foreach ($xpath->query('//select[@name="recipient_role"]/option[@value!=""]') as $option) {
                $options[] = $option->getAttribute('value');
                $assert(strpos($option->textContent, 'role_') === false, 'Recipient label was not translated.');
            }
            $assert($options === ($role === 'superuser' ? array_keys($roles) : array_slice(array_keys($roles), 1)), 'UI Matrix differs from server.');
            $assert($xpath->query('//table[@id="dcmTable"][@data-actions-column="8"][@data-internal-id-column="0"]//th')->length === 9
                && strpos($page['body'], 'pageLength: 10') !== false, 'DataTables mapping/default changed.');
        }
    }
    echo "PASS: TH/EN required recipient dropdown for all five roles matches Matrix, existing nine-column DataTables mapping and default10 retained\n";
}
