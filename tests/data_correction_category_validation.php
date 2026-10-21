<?php

function run_data_correction_category_validation(PDO $database, string $address, string $storage): void
{
    $assert = static function (bool $condition, string $message): void {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    };
    $request = static function (string $role, array $fields, string $language = 'en', bool $csrf = true, string $endpoint = 'process.php', int $userId = 0) use ($address): array {
        if ($csrf) {
            $fields['test_token'] = 'valid-test-token';
        }
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "X-Test-Role: $role\r\nX-Test-Lang: $language\r\nX-Test-User-ID: $userId\r\nContent-Type: application/x-www-form-urlencoded",
            'content' => http_build_query($fields), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15
        ]]);
        $body = file_get_contents('http://' . $address . '/data_correction_message/' . $endpoint, false, $context);
        preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $status);
        return ['status' => (int)($status[1] ?? 0), 'json' => json_decode((string)$body, true), 'body' => $body];
    };
    $state = static function () use ($database, $storage): string {
        $rows = [];
        foreach (['data_correction_messages', 'data_correction_message_attachments', 'audit_logs', 'system_notifications',
            'system_notification_reads', 'system_notification_events', 'system_notification_event_roles'] as $table) {
            $rows[$table] = $database->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetchAll();
        }
        foreach (glob($storage . '/*') ?: [] as $file) {
            $rows['files'][basename($file)] = hash_file('sha256', $file);
        }
        return hash('sha256', serialize($rows));
    };
    $base = ['action' => 'create', 'subject' => 'Category validation', 'category_code' => '01', 'recipient_role' => 'admin', 'data_type' => 'Any module',
        'current_data_detail' => 'Reported issue, not a confirmed error', 'requested_data_detail' => '', 'note' => ''];
    $codes = ['01', '02', '03', '04', '05', '06', '07'];
    $labels = [
        'en' => ['Incorrect Data', 'Outdated Data', 'Missing Data', 'Duplicate Data', 'Conflicting Data', 'Data Verification', 'Other'],
        'th' => ['ข้อมูลไม่ถูกต้อง', 'ข้อมูลล้าสมัย', 'ข้อมูลขาดหาย', 'ข้อมูลซ้ำซ้อน', 'ข้อมูลขัดแย้งกัน', 'ขอให้ตรวจสอบข้อมูล', 'อื่น ๆ']
    ];
    $ids = [];
    $eventBefore = serialize($database->query('SELECT * FROM system_notification_events ORDER BY id')->fetchAll())
        . serialize($database->query('SELECT * FROM system_notification_event_roles ORDER BY id')->fetchAll());
    $notificationBefore = (int)$database->query('SELECT MAX(id) FROM system_notifications')->fetchColumn();
    $column = $database->query("SHOW COLUMNS FROM data_correction_messages LIKE 'category_code'")->fetch();
    $assert($column && $column['Type'] === 'char(2)' && $column['Null'] === 'YES' && $column['Default'] === null, 'Category schema must preserve two-digit string codes and legacy NULL.');
    foreach ($labels as $language => $names) {
        foreach ($codes as $index => $code) {
            $subject = 'Category ' . $language . ' ' . $code;
            $result = $request('liaison', array_replace($base, ['subject' => $subject, 'category_code' => $code]), $language);
            $assert($result['status'] === 200 && !empty($result['json']['success']), 'Create category failed: ' . $code . ' ' . $result['body']);
            $id = (int)$result['json']['id'];
            $ids[] = $id;
            $row = $database->query('SELECT * FROM data_correction_messages WHERE id=' . $id)->fetch();
            $assert($row['category_code'] === $code && $row['status'] === 'NEW' && (int)$row['sender_user_id'] === 3, 'Code/leading zero/status/owner changed.');
            foreach ($labels as $readLanguage => $readNames) {
                $detail = $request('liaison', ['action' => 'fetch', 'id' => $id], $readLanguage);
                $assert($detail['status'] === 200 && $detail['json']['data']['category_code'] === $code
                    && $detail['json']['data']['category_label'] === $code . ' - ' . $readNames[$index], 'Localized detail mismatch.');
                $list = $request('liaison', ['draw' => 4, 'length' => 10, 'search' => ['value' => $subject]], $readLanguage, true, 'datatables.php');
                $assert($list['status'] === 200 && $list['json']['recordsFiltered'] === 1
                    && $list['json']['data'][0]['id'] === $id
                    && strpos($list['json']['data'][0]['subject'], $code . ' - ' . $readNames[$index]) !== false, 'Localized list mismatch.');
                $assert(array_keys($list['json']['data'][0]) === ['id', 'subject', 'data_type', 'reference_value', 'sender_name', 'status', 'created_at', 'updated_at', 'actions'], 'DataTables column contract changed.');
            }
            $audit = $database->query("SELECT description FROM audit_logs WHERE action='DATA_CORRECTION_CREATE' AND record_id=" . $id . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
            $auditValues = json_decode(explode(' | values=', (string)$audit, 2)[1] ?? '', true);
            $assert(($auditValues['category_code'] ?? null) === $code && ($auditValues['subject'] ?? null) === $subject, 'Category absent from existing create Audit values.');
        }
    }
    echo "PASS: 14 real creates cover all seven string codes; TH/EN detail/list labels, leading zeros, unchanged DataTables keys and existing create Audit values\n";

    foreach ($labels as $language => $names) {
        $context = stream_context_create(['http' => ['header' => "X-Test-Role: liaison\r\nX-Test-Lang: $language", 'timeout' => 10]]);
        $html = file_get_contents('http://' . $address . '/data_correction_message/index.php', false, $context);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new DOMXPath($dom);
        $select = $xpath->query('//select[@name="category_code"]')->item(0);
        $assert($select !== null && $select->hasAttribute('required') && !$select->hasAttribute('multiple'), 'Category is not a required single-select.');
        $options = $xpath->query('//select[@name="category_code"]/option');
        $assert($options->length === 8 && $options->item(0)->getAttribute('value') === '', 'Dropdown missing empty placeholder or standard options.');
        foreach ($codes as $index => $code) {
            $option = $options->item($index + 1);
            $assert($option->getAttribute('value') === $code && trim($option->textContent) === $code . ' - ' . $names[$index], 'Dropdown differs from standard labels.');
        }
        $strings = require dirname(__DIR__) . '/private/lang/' . $language . '/data_correction_message.php';
        $assert(strpos($html, $strings['category_help']) !== false && $xpath->query('//*[@id="viewCategory"]')->length === 1, 'Category disclaimer/detail missing.');
        $assert($xpath->query('//table[@id="dcmTable"][@data-actions-column="8"][@data-internal-id-column="0"]//th')->length === 9, 'Table header/index mapping changed.');
    }
    echo "PASS: required single-select has exactly seven bilingual options, no default classification, disclaimer and unchanged nine-column DataTables metadata\n";

    $beforeInvalid = $state();
    $missing = $base;
    unset($missing['category_code']);
    $invalid = [$missing];
    foreach (['', '00', '08', '1', '001', '01 ', ' 01', '01,02', '<script>alert(1)</script>', ['01', '02'], ['nested' => '01']] as $value) {
        $invalid[] = array_replace($base, ['category_code' => $value]);
    }
    foreach (['th', 'en'] as $language) {
        $strings = require dirname(__DIR__) . '/private/lang/' . $language . '/data_correction_message.php';
        foreach ($invalid as $payload) {
            $result = $request('liaison', $payload, $language);
            $assert($result['status'] === 422 && $result['json']['success'] === false
                && $result['json']['message'] === $strings['category_required'], 'Invalid/missing category not rejected with localized HTTP 422.');
            $assert($state() === $beforeInvalid, 'Invalid category changed request/Audit/Notification/evidence state.');
        }
    }
    $assert($request('liaison', $base, 'en', false)['status'] === 419 && $state() === $beforeInvalid, 'Category bypasses existing CSRF.');
    echo "PASS: missing/blank/unknown/noncanonical/multiple/array/XSS categories rejected by PHP in TH/EN with HTTP 422 and no side effects; existing CSRF enforced\n";

    foreach (['th' => 'ไม่ระบุ', 'en' => 'Not specified'] as $language => $unspecified) {
        foreach (['liaison', 'admin'] as $role) {
            $legacy = $request($role, ['action' => 'fetch', 'id' => 800001], $language);
            $assert($legacy['status'] === 200 && $legacy['json']['data']['category_code'] === null
                && $legacy['json']['data']['category_label'] === $unspecified, 'Legacy detail unavailable or reclassified.');
        }
        $legacyList = $request('liaison', ['draw' => 1, 'search' => ['value' => 'Legacy request without category']], $language, true, 'datatables.php');
        $assert($legacyList['status'] === 200 && $legacyList['json']['recordsFiltered'] === 1
            && strpos($legacyList['json']['data'][0]['subject'], $unspecified) !== false, 'Legacy list unavailable or reclassified.');
    }
    $assert($request('liaison', ['action' => 'fetch', 'id' => 800001], 'en', true, 'process.php', 8)['status'] === 403, 'Other Liaison reads legacy request.');
    foreach ([800001, $ids[0]] as $id) {
        foreach (['admin'] as $role) {
            $result = $request($role, ['action' => 'admin_update', 'id' => $id, 'status' => 'IN_PROGRESS', 'admin_reply' => 'Original review workflow', 'category_code' => '07']);
            $assert($result['status'] === 200 && !empty($result['json']['success']), 'Existing review failed.');
            $category = $database->query('SELECT category_code FROM data_correction_messages WHERE id=' . $id)->fetchColumn();
            $assert($category === ($id === 800001 ? null : '01'), 'Review reclassified existing request.');
            $audit = $database->query("SELECT description FROM audit_logs WHERE action='DATA_CORRECTION_STATUS_UPDATE' AND record_id=" . $id . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
            $parts = explode(' | after=', explode(' | before=', (string)$audit, 2)[1] ?? '', 2);
            $beforeReview = json_decode($parts[0] ?? '', true);
            $afterReview = json_decode($parts[1] ?? '', true);
            $assert(is_array($beforeReview) && is_array($afterReview)
                && array_key_exists('category_code', $beforeReview) && array_key_exists('category_code', $afterReview)
                && $beforeReview['category_code'] === $category && $afterReview['category_code'] === $category, 'Existing status Audit must retain exact category/NULL in before and after values.');
        }
    }
    echo "PASS: legacy NULL requests display without backfill; recipient Admin review leaves NULL/selected category unchanged and preserves original status workflow\n";

    foreach (['inspector', 'liaison', 'neighboring', 'admin', 'superuser'] as $role) {
        $result = $request($role, array_replace($base, ['subject' => 'Category role ' . $role, 'category_code' => '07']));
        $assert($result['status'] === 200, 'Original submitter cannot create: ' . $role);
        $id = (int)$result['json']['id'];
        foreach (['inspector', 'liaison', 'neighboring', 'international', 'executive', 'admin', 'superuser', 'guest', 'port'] as $reader) {
            $detail = $request($reader, ['action' => 'fetch', 'id' => $id]);
            $expected = in_array($reader, [$role, 'admin'], true) ? 200 : (in_array($reader, ['international', 'executive', 'guest', 'port'], true) ? 401 : 403);
            $assert($detail['status'] === $expected, 'Category changed detail access: ' . $role . '/' . $reader);
            $list = $request($reader, ['draw' => 1, 'search' => ['value' => 'Category role ' . $role]], 'en', true, 'datatables.php');
            if (in_array($reader, ['international', 'executive', 'guest', 'port'], true)) {
                $assert($list['status'] === 401, 'Category list accepts unauthorized role.');
            } else {
                $assert($list['status'] === 200 && $list['json']['recordsFiltered'] === ($expected === 200 ? 1 : 0), 'Category changed list visibility.');
            }
        }
        $before = $state();
        $denied = $request($role, ['action' => 'admin_update', 'id' => $id, 'status' => 'RESOLVED', 'admin_reply' => 'Not permitted']);
        $assert($role === 'admin' ? $denied['status'] === 200 : ($denied['status'] === 403 && $state() === $before), 'Review permission must follow recipient role.');
    }
    foreach (['international' => 401, 'executive' => 401, 'guest' => 401, 'port' => 401] as $role => $status) {
        $before = $state();
        $assert($request($role, $base)['status'] === $status && $state() === $before, 'Category changed create permissions.');
    }
    echo "PASS: five sender roles with recipient-only review; sender/shared-recipient list/detail and excluded-role/unauthorized review isolation\n";

    $notices = $database->query('SELECT * FROM system_notifications WHERE id>' . $notificationBefore . ' ORDER BY id')->fetchAll();
    $assert(count($notices) > 0, 'Category requests lost notifications.');
    foreach ($notices as $notice) {
        $assert(in_array($notice['event_code'], ['DATA_CORRECTION_CREATE', 'DATA_CORRECTION_REPLY', 'DATA_CORRECTION_STATUS_CHANGE'], true), 'New notification event introduced.');
        $recipients = $database->query('SELECT user_id FROM system_notification_reads WHERE system_notification_id=' . (int)$notice['id'] . ' ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
        $senderId = (int)$notice['actor_id'];
        if ($notice['event_code'] !== 'DATA_CORRECTION_CREATE') {
            $senderId = strpos($notice['message'], 'Category role admin') !== false ? 1 : 3;
        }
        $expectedRecipients = array_values(array_unique([1, $senderId]));
        sort($expectedRecipients);
        $assert(array_map('intval', $recipients) === $expectedRecipients, 'Notification did not reach sender and recipient role.');
    }
    $assert($eventBefore === serialize($database->query('SELECT * FROM system_notification_events ORDER BY id')->fetchAll())
        . serialize($database->query('SELECT * FROM system_notification_event_roles ORDER BY id')->fetchAll()), 'Event Matrix changed.');
    $xss = $request('liaison', array_replace($base, ['subject' => '<script>category_xss</script>']));
    $assert($xss['status'] === 200, 'Subject regression create failed.');
    $list = $request('liaison', ['search' => ['value' => 'category_xss']], 'en', true, 'datatables.php');
    $assert(strpos($list['json']['data'][0]['subject'], '<script>') === false
        && strpos($list['json']['data'][0]['subject'], '&lt;script&gt;') !== false, 'Inline Category list regressed subject escaping.');
    echo "PASS: original Audit/Notification events, Event Matrix and recipient policies retained; subject escaping remains safe with inline Category\n";
}
