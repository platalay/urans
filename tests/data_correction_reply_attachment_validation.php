<?php

function run_data_correction_reply_attachment_validation(PDO $database, string $address, string $storage): void
{
    $assert = static function (bool $condition, string $message): void {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    };
    $send = static function (string $role, array $fields, array $files = [], int $userId = 0, bool $csrf = true) use ($address): array {
        $boundary = 'REPLYTEST' . bin2hex(random_bytes(8));
        if ($csrf) {
            $fields['test_token'] = 'valid-test-token';
        }
        $body = '';
        foreach ($fields as $name => $value) {
            $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        foreach ($files as $file) {
            $field = $file['field'] ?? 'reply_files';
            $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"{$field}[]\"; filename=\""
                . $file['name'] . "\"\r\nContent-Type: application/octet-stream\r\n\r\n" . $file['bytes'] . "\r\n";
        }
        $body .= '--' . $boundary . "--\r\n";
        $context = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "X-Test-Role: $role\r\nX-Test-User-ID: $userId\r\nContent-Type: multipart/form-data; boundary=$boundary",
            'content' => $body, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30
        ]]);
        $response = file_get_contents('http://' . $address . '/data_correction_message/process.php', false, $context);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $status);
        return ['status' => (int)($status[1] ?? 0), 'json' => json_decode((string)$response, true), 'body' => $response];
    };
    $state = static function () use ($database, $storage): string {
        $result = [];
        foreach (['data_correction_messages', 'data_correction_message_attachments', 'audit_logs',
            'system_notifications', 'system_notification_reads', 'system_notification_events', 'system_notification_event_roles'] as $table) {
            $result[$table] = $database->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetchAll();
        }
        foreach (glob($storage . '/*') ?: [] as $file) {
            $result['files'][basename($file)] = hash_file('sha256', $file);
        }
        return hash('sha256', serialize($result));
    };
    vessel_db_seed($database, 'users', ['id' => 40, 'username' => 'synthetic_reply_inspector', 'role' => 'inspector',
        'full_name' => 'Synthetic second reviewer', 'email' => 'reply-inspector@example.invalid',
        'password_hash' => password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT), 'country_id' => 1, 'is_active' => 1]);
    $base = ['action' => 'create', 'subject' => 'Reply attachment test', 'category_code' => '06',
        'recipient_role' => 'inspector', 'data_type' => 'Synthetic document', 'current_data_detail' => 'Reported data'];
    $image = imagecreatetruecolor(2, 2);
    ob_start();
    imagejpeg($image);
    $jpeg = ob_get_clean();
    imagedestroy($image);
    $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=');
    $files = [['name' => 'reply.pdf', 'bytes' => $pdf], ['name' => 'reply.png', 'bytes' => $png],
        ['name' => 'reply.jpg', 'bytes' => $jpeg], ['name' => 'reply.jpeg', 'bytes' => $jpeg]];
    $create = $send('liaison', $base, [['name' => 'sender.pdf', 'bytes' => $pdf, 'field' => 'evidence_files']]);
    $assert($create['status'] === 200, 'Sender evidence regression: ' . $create['body']);
    $id = (int)$create['json']['id'];
    $update = ['action' => 'admin_update', 'id' => $id, 'status' => 'IN_PROGRESS', 'admin_reply' => 'Review reply', 'reply_file_count' => '4'];
    $beforeNotice = (int)$database->query('SELECT COALESCE(MAX(id),0) FROM system_notifications')->fetchColumn();
    $reply = $send('inspector', $update, $files, 40);
    $assert($reply['status'] === 200, 'Recipient reply upload failed: ' . $reply['body']);
    $rows = $database->query('SELECT * FROM data_correction_message_attachments WHERE data_correction_message_id=' . $id . ' ORDER BY id')->fetchAll();
    $assert(count($rows) === 5 && $rows[0]['attachment_type'] === 'REQUEST' && (int)$rows[0]['uploaded_by'] === 3, 'Request evidence classification changed.');
    foreach (array_slice($rows, 1) as $index => $row) {
        $assert($row['attachment_type'] === 'REPLY' && (int)$row['uploaded_by'] === 40
            && $row['sha256'] === hash('sha256', $files[$index]['bytes'])
            && hash_file('sha256', $storage . '/' . $row['stored_file_name']) === $row['sha256'], 'Reply metadata/file/hash/actor mismatch.');
    }
    foreach (['liaison' => 3, 'inspector' => 5] as $role => $actor) {
        $detail = $send($role, ['action' => 'fetch', 'id' => $id]);
        $data = $detail['json']['data'];
        $assert($detail['status'] === 200 && count($data['attachments']) === 1 && count($data['reply_attachments']) === 4
            && $data['category_code'] === '06' && $data['recipient_role'] === 'inspector' && $data['status'] === 'IN_PROGRESS'
            && $data['responded_by'] === 40, 'Reply/request detail grouping or existing fields changed.');
    }
    foreach (array_slice($rows, 1) as $index => $row) {
        foreach (['liaison' => 3, 'inspector' => 5, 'inspector_second' => 40, 'admin' => 1, 'superuser' => 2,
            'neighboring' => 4, 'international' => 7, 'executive' => 6, 'guest' => 0] as $reader => $actorId) {
            $role = $reader === 'inspector_second' ? 'inspector' : $reader;
            $allowed = in_array($reader, ['liaison', 'inspector', 'inspector_second'], true);
            foreach (['preview', 'download'] as $mode) {
                $context = stream_context_create(['http' => ['header' => "X-Test-Role: $role\r\nX-Test-User-ID: $actorId",
                    'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
                $body = file_get_contents('http://' . $address . '/data_correction_message/attachment.php?id=' . $row['id'] . '&mode=' . $mode, false, $context);
                preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $status);
                $assert((int)($status[1] ?? 0) === ($allowed ? 200 : ($reader === 'guest' ? 302 : 403)), 'Reply preview/download permission mismatch: ' . $reader);
                if ($allowed) {
                    $headers = implode("\n", $http_response_header);
                    $assert($body === $files[$index]['bytes'] && strpos($headers, 'Content-Disposition: ' . ($mode === 'preview' ? 'inline' : 'attachment')) !== false
                        && strpos($headers, 'X-Content-Type-Options: nosniff') !== false, 'Reply preview/download bytes or protected headers changed.');
                }
            }
        }
    }
    $audit = $database->query("SELECT user_id,description FROM audit_logs WHERE action='DATA_CORRECTION_STATUS_UPDATE' AND record_id=" . $id . ' ORDER BY id DESC LIMIT 1')->fetch();
    $after = json_decode(explode(' | after=', $audit['description'], 2)[1], true);
    $assert((int)$audit['user_id'] === 40 && $after['responded_by'] === 40 && count($after['reply_attachments']) === 4
        && $after['reply_attachments'][0]['sha256'] === hash('sha256', $pdf), 'Existing Audit did not record reply file metadata/actor.');
    $notices = $database->query('SELECT id,event_code FROM system_notifications WHERE id>' . $beforeNotice . ' ORDER BY id')->fetchAll();
    $assert(array_column($notices, 'event_code') === ['DATA_CORRECTION_REPLY', 'DATA_CORRECTION_STATUS_CHANGE'], 'Reply created new notification event or lost existing events.');
    $expectedRecipients = array_map('intval', $database->query("SELECT id FROM users WHERE is_active=1 AND (role='inspector' OR id=3) ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
    foreach ($notices as $notice) {
        $recipients = $database->query('SELECT user_id FROM system_notification_reads WHERE system_notification_id=' . (int)$notice['id'] . ' ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
        $assert(array_map('intval', $recipients) === $expectedRecipients, 'Reply Notification did not use sender + recipient-role policy.');
    }
    echo "PASS: recipient reply JPG/JPEG/PNG/PDF stores with real actor; sender evidence separated; sender/shared-role protected Preview/Download exact bytes; existing Audit and Notification events/recipients\n";

    foreach (['liaison', 'admin', 'superuser', 'neighboring', 'international', 'executive', 'guest'] as $role) {
        $before = $state();
        $result = $send($role, $update, $files);
        $assert($result['status'] === (in_array($role, ['international', 'executive', 'guest'], true) ? 401 : 403)
            && $state() === $before, 'Unauthorized reply upload changed request/files/Audit/Inbox: ' . $role);
    }
    $before = $state();
    $assert($send('inspector', $update, $files, 0, false)['status'] === 419 && $state() === $before, 'Reply upload bypassed CSRF.');
    foreach ([['name' => 'spoof.pdf', 'bytes' => $png], ['name' => 'bad.gif', 'bytes' => $png],
        ['name' => 'empty.pdf', 'bytes' => ''], ['name' => 'too-big.pdf', 'bytes' => $pdf . str_repeat(' ', 10485761 - strlen($pdf))]] as $invalid) {
        $before = $state();
        $result = $send('inspector', array_replace($update, ['reply_file_count' => '1']), [$invalid]);
        $assert($result['status'] === 422 && $state() === $before, 'Invalid reply file changed state: ' . $invalid['name']);
    }
    $before = $state();
    $assert($send('inspector', $update)['status'] === 422 && $state() === $before, 'Missing reply upload count accepted.');
    $assert($send('inspector', array_replace($update, ['reply_file_count' => '1']), [['name' => 'wrong.pdf', 'bytes' => $pdf, 'field' => 'evidence_files']])['status'] === 422
        && $state() === $before, 'Recipient can upload into sender evidence.');
    $assert($send('liaison', $base, [$files[0]])['status'] === 422 && $state() === $before, 'Create misclassifies reply file.');
    echo "PASS: sender/unrelated Admin/Superuser/excluded roles denied reply uploads; CSRF, spoof/MIME/empty/>10MiB/count and cross-form-field rejection without side effects\n";

    $limit = ['name' => 'limit.pdf', 'bytes' => $pdf . str_repeat(' ', 10485760 - strlen($pdf))];
    $result = $send('inspector', array_replace($update, ['reply_file_count' => '1']), [$limit]);
    $assert($result['status'] === 200, 'Reply exactly 10MiB rejected: ' . $result['body']);
    unset($limit);
    $beforeNotice = (int)$database->query('SELECT MAX(id) FROM system_notifications')->fetchColumn();
    $result = $send('inspector', array_replace($update, ['reply_file_count' => '1']), [$files[0]]);
    $assert($result['status'] === 200, 'File-only update with unchanged reply/status failed.');
    $events = $database->query('SELECT event_code FROM system_notifications WHERE id>' . $beforeNotice . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $assert($events === ['DATA_CORRECTION_REPLY'], 'File-only update did not dispatch existing REPLY exactly once.');
    $oldFileCount = (int)$database->query('SELECT COUNT(*) FROM data_correction_message_attachments WHERE data_correction_message_id=' . $id)->fetchColumn();
    $result = $send('inspector', array_replace($update, ['reply_file_count' => '0', 'status' => 'RESOLVED', 'admin_reply' => 'Closed without more files']));
    $assert($result['status'] === 200 && (int)$database->query('SELECT COUNT(*) FROM data_correction_message_attachments WHERE data_correction_message_id=' . $id)->fetchColumn() === $oldFileCount,
        'No-file close regressed or deleted older files.');
    echo "PASS: reply exact10MiB accepted; unchanged-text file-only reply emits original REPLY event; no-file close retains every prior attachment\n";

    foreach (['data_correction_message_attachments', 'audit_logs', 'system_notifications', 'system_notification_reads'] as $index => $table) {
        $before = $state();
        $trigger = 'reply_attachment_failure_' . $index;
        $database->exec('CREATE TRIGGER ' . $trigger . ' BEFORE INSERT ON ' . $table . " FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic reply attachment failure'");
        try {
            $result = $send('inspector', array_replace($update, ['reply_file_count' => '1']), [$files[0]]);
            $assert($result['status'] === 500 && $state() === $before, 'Reply failure left changed status/reply/metadata/Audit/Inbox/orphan file: ' . $table);
        } finally {
            $database->exec('DROP TRIGGER ' . $trigger);
        }
    }
    echo "PASS: reply metadata/Audit/Notification/Inbox failures roll back request status/reply, all metadata and new files while preserving prior attachments\n";

    $self = $send('liaison', array_replace($base, ['subject' => 'Self-role request', 'recipient_role' => 'liaison']),
        [['name' => 'self-original.pdf', 'bytes' => $pdf, 'field' => 'evidence_files']]);
    $selfId = (int)$self['json']['id'];
    $result = $send('liaison', ['action' => 'admin_update', 'id' => $selfId, 'status' => 'NEW',
        'admin_reply' => 'Same user in recipient role', 'reply_file_count' => '1'], [$files[0]]);
    $detail = $send('liaison', ['action' => 'fetch', 'id' => $selfId]);
    $assert($result['status'] === 200 && count($detail['json']['data']['attachments']) === 1
        && count($detail['json']['data']['reply_attachments']) === 1, 'Same sender/recipient user misclassified attachments.');
    $legacy = $send('admin', ['action' => 'admin_update', 'id' => 800001, 'status' => 'IN_PROGRESS',
        'admin_reply' => 'Legacy recipient Admin', 'reply_file_count' => '1'], [$files[0]]);
    $assert($legacy['status'] === 200, 'Legacy NULL recipient lost reply attachment support.');
    echo "PASS: same-user self-role request separates REQUEST/REPLY explicitly; legacy NULL recipient Admin can attach reply without category/routing changes\n";

    foreach (['superuser', 'admin', 'inspector', 'liaison', 'neighboring'] as $role) {
        $created = $send('superuser', array_replace($base, ['recipient_role' => $role]));
        $assert($created['status'] === 200, 'Cannot create recipient role reply fixture: ' . $role);
        $roleId = (int)$created['json']['id'];
        $result = $send($role, ['action' => 'admin_update', 'id' => $roleId, 'status' => 'RESOLVED',
            'admin_reply' => 'Recipient role reply', 'reply_file_count' => '1'], [$files[0]]);
        $detail = $send('superuser', ['action' => 'fetch', 'id' => $roleId]);
        $assert($result['status'] === 200 && count($detail['json']['data']['reply_attachments']) === 1,
            'Authorized recipient role cannot attach reply or sender cannot read: ' . $role);
    }
    echo "PASS: all five recipient roles can attach a reply and close through existing workflow; sender can read each role's reply evidence\n";

    foreach (['th', 'en'] as $language) {
        $context = stream_context_create(['http' => ['header' => "X-Test-Role: inspector\r\nX-Test-Lang: $language", 'timeout' => 10]]);
        $page = file_get_contents('http://' . $address . '/data_correction_message/index.php', false, $context);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $page);
        $xpath = new DOMXPath($dom);
        $assert($xpath->query('//form[@id="dcmManageForm"][@enctype="multipart/form-data"]//input[@id="replyFiles"][@name="reply_files[]"][@multiple][@disabled]')->length === 1,
            'Reply form/input does not use existing multipart pattern.');
        $assert($xpath->query('//*[@id="viewEvidenceFiles"]')->length === 1 && $xpath->query('//*[@id="viewReplyFiles"]')->length === 1,
            'Sender and recipient files do not have separate display groups.');
        $strings = require dirname(__DIR__) . '/private/lang/' . $language . '/data_correction_message.php';
        $assert(strpos($page, $strings['reply_files']) !== false, 'Reply attachments label not localized.');
    }
    echo "PASS: TH/EN rendered reply multipart form uses disabled-until-authorized multi-file control and separate sender/reply attachment lists\n";

    $fixture = 'dcm_reply_migration_fixture';
    $database->exec('CREATE TABLE ' . $fixture . ' LIKE data_correction_message_attachments');
    try {
        $database->exec('ALTER TABLE ' . $fixture . ' DROP COLUMN attachment_type');
        $original = $rows[0];
        unset($original['attachment_type']);
        vessel_db_seed($database, $fixture, $original);
        $before = $database->query('SELECT * FROM ' . $fixture)->fetch();
        $migration = file_get_contents(dirname(__DIR__) . '/private/database/migrations/20261021_data_correction_reply_attachments.sql');
        $database->exec(str_replace('data_correction_message_attachments', $fixture, $migration));
        $after = $database->query('SELECT * FROM ' . $fixture)->fetch();
        $assert($after['attachment_type'] === 'REQUEST', 'Existing attachment not classified as original request evidence.');
        unset($after['attachment_type']);
        $assert($after === $before, 'Reply attachment migration changed original metadata.');
    } finally {
        $database->exec('DROP TABLE ' . $fixture);
    }
    echo "PASS: additive migration on populated pre-change attachment schema preserves every original field and classifies existing files as REQUEST\n";

    $sandbox = dirname($storage);
    $withServer = static function (array $environment, array $ini, callable $check) use ($sandbox, $assert): void {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $assert(is_resource($socket), 'Cannot allocate reply upload test port.');
        $variantAddress = stream_socket_get_name($socket, false);
        fclose($socket);
        $log = $sandbox . '/reply_limits_' . bin2hex(random_bytes(4)) . '.log';
        $command = [PHP_BINARY, '-d', 'log_errors=1', '-d', 'error_log=' . $log];
        foreach ($ini as $key => $value) {
            array_push($command, '-d', $key . '=' . $value);
        }
        array_push($command, '-S', $variantAddress, '-t', $sandbox . '/public');
        $pipes = [];
        $server = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log . '.http', 'a'], 2 => ['file', $log . '.http', 'a']],
            $pipes, null, array_merge(getenv(), $environment));
        $assert(is_resource($server), 'Cannot start reply limits server.');
        fclose($pipes[0]);
        try {
            $ready = false;
            $deadline = microtime(true) + 5;
            do {
                $probe = @stream_socket_client('tcp://' . $variantAddress, $errno, $error, 0.2);
                if ($probe) {
                    fclose($probe);
                    $ready = true;
                }
            } while (!$ready && microtime(true) < $deadline);
            $assert($ready, 'Reply limits server not ready.');
            $check($variantAddress);
        } finally {
            proc_terminate($server);
            proc_close($server);
            foreach ([$log, $log . '.http'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    };
    $variantPost = static function (string $host, array $fields, array $files) use ($id): int {
        $fields += ['test_token' => 'valid-test-token', 'action' => 'admin_update', 'id' => $id,
            'status' => 'IN_PROGRESS', 'admin_reply' => 'Variant reply', 'reply_file_count' => (string)count($files)];
        $boundary = 'REPLYLIMIT' . bin2hex(random_bytes(6));
        $body = '';
        foreach ($fields as $name => $value) {
            $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        foreach ($files as $file) {
            $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"reply_files[]\"; filename=\"" . $file['name']
                . "\"\r\nContent-Type: application/octet-stream\r\n\r\n" . $file['bytes'] . "\r\n";
        }
        $body .= '--' . $boundary . "--\r\n";
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => "X-Test-Role: inspector\r\nContent-Type: multipart/form-data; boundary=$boundary",
            'content' => $body, 'ignore_errors' => true, 'timeout' => 30]]);
        file_get_contents('http://' . $host . '/data_correction_message/process.php', false, $context);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $status);
        return (int)($status[1] ?? 0);
    };
    foreach ([['URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED' => '0'], ['URANS_DATA_CORRECTION_ATTACHMENT_ROOT' => $storage . '/missing']] as $environment) {
        $withServer($environment, [], static function (string $host) use ($variantPost, $files, $state, $assert): void {
            $before = $state();
            $assert($variantPost($host, [], [$files[0]]) === 503 && $state() === $before, 'Unready reply upload mutated data.');
            $assert($variantPost($host, [], []) === 200, 'Unready storage blocked a no-file reply.');
            $context = stream_context_create(['http' => ['header' => "X-Test-Role: inspector", 'timeout' => 10]]);
            $html = file_get_contents('http://' . $host . '/data_correction_message/index.php', false, $context);
            $assert(strpos($html, 'id="replyFiles"') === false, 'Unready reply upload control visible.');
        });
    }
    $withServer([], ['post_max_size' => '1M'], static function (string $host) use ($variantPost, $pdf, $state, $assert): void {
        $before = $state();
        $assert($variantPost($host, [], [['name' => 'post-limit.pdf', 'bytes' => $pdf . str_repeat(' ', 1048576)]]) === 413
            && $state() === $before, 'Reply multipart POST limit left changes.');
    });
    $withServer([], ['max_file_uploads' => '1'], static function (string $host) use ($variantPost, $files, $state, $assert): void {
        $before = $state();
        $assert($variantPost($host, [], [$files[0], $files[1]]) === 422 && $state() === $before, 'PHP-truncated reply file count left partial changes.');
    });
    echo "PASS: disabled/missing reply storage hides upload and rejects files without mutation but permits no-file reply; multipart POST413 and PHP file-count422 enforced\n";
}
