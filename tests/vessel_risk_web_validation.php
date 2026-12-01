<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('Local CLI only.');
}
$directory = realpath($argv[1] ?? '');
if (!$directory || !preg_match('/\Aurans_test_status_[a-f0-9]{12}\z/', basename($directory))) {
    throw new RuntimeException('Unsafe fixture directory.');
}
$manifest = json_decode(file_get_contents($directory . '/fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if ($manifest['database'] !== basename($directory)) {
    throw new RuntimeException('Fixture database mismatch.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $manifest['database'] . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$check = static function (bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
$cookie = $directory . '/vessel-risk-cookies.txt';
$request = static function (string $path, ?array $post = null, bool $expectedSqlFailure = false) use ($manifest, $cookie, $check): array {
    $curl = curl_init('http://localhost:' . $manifest['port'] . '/URANS' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => $cookie, CURLOPT_COOKIEJAR => $cookie, CURLOPT_TIMEOUT => 20]);
    if ($post !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $response = curl_exec($curl);
    if ($response === false) { throw new RuntimeException(curl_error($curl)); }
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    $body = substr($response, $headerSize);
    $check(!preg_match('/Fatal error|Uncaught |Warning:|Notice:/', $body), 'PHP error in HTTP response: ' . $path);
    $check($expectedSqlFailure || !str_contains($body, 'SQLSTATE['), 'SQL error in HTTP response: ' . $path);
    return ['status' => $status, 'header' => substr($response, 0, $headerSize), 'body' => $body];
};
$csrf = static function (string $html) use ($check): array {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $token = (new DOMXPath($dom))->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
    $check($token !== null, 'CSRF missing.');
    return [$token->getAttribute('name') => $token->getAttribute('value')];
};
$fingerprint = static fn(string $table): string => hash('sha256', json_encode($db->query('SELECT * FROM `' . $table . '` ORDER BY 1')->fetchAll(), JSON_THROW_ON_ERROR));
$protected = [];
foreach (array_merge($db->query("SHOW TABLES LIKE 'ml\\_%'")->fetchAll(PDO::FETCH_COLUMN), ['notification_port', 'notification_preliminary_weight', 'transhipment_controls']) as $table) {
    $protected[$table] = $fingerprint($table);
}
try {
    $login = $request('/login.php');
    $response = $request('/login.php', $csrf($login['body']) + ['username' => 'status_fixture_inspector', 'password' => 'Isolated-status-fixture-only-2026!']);
    $check($response['status'] === 302, 'Inspector login failed.');
    $historyId = (int) $manifest['history_notification_id'];
    $beforeCount = $db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn();
    $response = $request('/inspector/notification/view.php?id=' . $historyId);
    $check($response['status'] === 200 && str_contains($response['body'], 'Historical status fixture') && str_contains($response['body'], 'id="vessel-risk"'), 'Historical view failed.');
    $check($beforeCount === $db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn(), 'History GET wrote assessment.');
    $form = $request('/inspector/notification/add.php');
    $post = $csrf($form['body']) + [
        'vessel_master_id' => 1000001, 'vessel_name' => 'Status fixture 1', 'registry_no' => 'STATUS-REG-1',
        'activity_type' => 'TRANSSHIPMENT', 'notification_date' => date('Y-m-d'), 'notification_time' => '12:00',
        'remark' => 'Isolated immediate Vessel Risk test',
    ];
    $response = $request('/inspector/notification/add.php', $post);
    $check($response['status'] === 302 && preg_match('#Location: .*view\\.php\\?id=(\\d+)\\#vessel-risk#i', $response['header'], $match) === 1, 'Successful save did not redirect to immediate Vessel Risk.');
    $id = (int) $match[1];
    $row = $db->query('SELECT * FROM notifications WHERE id=' . $id)->fetch();
    $snapshot = $db->query('SELECT * FROM vessel_risk_assessments WHERE notification_id=' . $id . ' ORDER BY id DESC LIMIT 1')->fetch();
    $check($snapshot !== false && $row['risk_status'] === 'PENDING' && $row['risk_assessed_at'] === null, 'Save did not persist separate risk or changed old risk.');
    $result = json_decode($snapshot['result_json'], true, 512, JSON_THROW_ON_ERROR);
    $response = $request('/inspector/notification/view.php?id=' . $id);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
    $xpath = new DOMXPath($dom);
    $check($response['status'] === 200 && $xpath->query('//*[@id="vessel-risk"]//li[@data-parameter]')->length === 9, 'Result does not display nine parameter bullets.');
    $check(str_contains($xpath->query('//*[@id="vessel-risk"]')->item(0)->textContent, 'ประเมิน Vessel Risk สำเร็จ')
        && $xpath->query('//*[@id="vessel-risk"]//button[@type="submit"]')->length === 1, 'Ready status or retry button missing.');
    foreach ($result['parameters'] as $parameter) {
        $node = $xpath->query('//*[@id="vessel-risk"]//li[@data-parameter="' . $parameter['code'] . '"]')->item(0);
        $source = $node === null ? null : $xpath->query('.//small', $node)->item(0);
        $check($source !== null
            && (str_contains($source->textContent, 'แหล่งข้อมูล:') || str_contains($source->textContent, 'Source:'))
            && str_contains($source->textContent, $parameter['source'] ?? 'N/A'), 'Parameter source not displayed: ' . $parameter['code']);
    }
    $check(str_contains($xpath->query('//*[@id="vessel-risk"]')->item(0)->textContent, $result['final_level']), 'Displayed level differs from DB.');
    $list = $request('/inspector/notification/data.php', ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => 'Status fixture 1']]);
    $data = json_decode($list['body'], true, 512, JSON_THROW_ON_ERROR);
    $check($list['status'] === 200 && count($data['data']) > 0 && str_contains(json_encode($data['data']), 'vessel_risk_html'), 'List JSON lacks separate Vessel Risk.');
    $edit = $request('/inspector/notification/edit.php?id=' . $id);
    $response = $request('/inspector/notification/edit.php?id=' . $id, $csrf($edit['body']) + array_diff_key($post, [CSRF_TOKEN_NAME => true]));
    $check($response['status'] === 302 && str_contains($response['header'], '#vessel-risk'), 'Edit did not show updated Vessel Risk.');
    $check((int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments WHERE notification_id=' . $id)->fetchColumn() === 2, 'Edit overwrote old snapshot.');
    $check($snapshot === $db->query('SELECT * FROM vessel_risk_assessments WHERE id=' . (int) $snapshot['id'])->fetch(), 'Edit changed assessment history.');
    $snapshotCount = (int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments WHERE notification_id=' . $id)->fetchColumn();
    $db->exec("CREATE TRIGGER vr_web_failure BEFORE INSERT ON vessel_risk_assessments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Isolated risk save failure'");
    try {
        $edit = $request('/inspector/notification/edit.php?id=' . $id);
        $editPost = $csrf($edit['body']) + array_diff_key($post, [CSRF_TOKEN_NAME => true]);
        $editPost['remark'] = 'Edited despite isolated risk save failure';
        $response = $request('/inspector/notification/edit.php?id=' . $id, $editPost);
        $check($response['status'] === 302, 'Failed assessment blocked Notification edit.');
        $check($db->query('SELECT remark FROM notifications WHERE id=' . $id)->fetchColumn() === $editPost['remark'], 'Failed assessment rolled back Notification edit.');
        $check((int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments WHERE notification_id=' . $id)->fetchColumn() === $snapshotCount, 'Failed edit stored a snapshot.');
        $check($db->query('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=' . $id)->fetchColumn() === 'FAILED', 'Failed edit status not recorded.');
        $view = $request('/inspector/notification/view.php?id=' . $id);
        $check(str_contains($view['body'], 'ประเมิน Vessel Risk ไม่สำเร็จ') && !str_contains($view['body'], 'data-parameter='), 'Failed edit displayed a stale result or hid the warning.');
        $list = $request('/inspector/notification/data.php', ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => 'Status fixture 1']]);
        $data = json_decode($list['body'], true, 512, JSON_THROW_ON_ERROR);
        $listRow = array_values(array_filter($data['data'], static fn(array $row): bool => $row['DT_RowId'] === 'row-' . $id));
        $check(count($listRow) === 1 && str_contains($listRow[0]['vessel_risk_html'], 'ประเมิน Vessel Risk ไม่สำเร็จ'), 'List displayed stale risk after failed edit.');
        $response = $request('/inspector/notification/view.php?id=' . $id, ['action' => 'retry_vessel_risk']);
        $check($response['status'] === 400 && $db->query('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=' . $id)->fetchColumn() === 'FAILED', 'Retry without CSRF changed status.');

        $response = $request('/inspector/notification/add.php', $post);
        $check($response['status'] === 302 && preg_match('#Location: .*view\\.php\\?id=(\\d+)\\#vessel-risk#i', $response['header'], $match) === 1, 'Failed assessment blocked Notification creation.');
        $failedSaveId = (int) $match[1];
        $check($db->query('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=' . $failedSaveId)->fetchColumn() === 'FAILED', 'Failed creation status not recorded.');
        $check((int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments WHERE notification_id=' . $failedSaveId)->fetchColumn() === 0, 'Failed creation stored a snapshot.');
    } finally {
        $db->exec('DROP TRIGGER vr_web_failure');
    }
    foreach ([$id, $failedSaveId] as $retryId) {
        $view = $request('/inspector/notification/view.php?id=' . $retryId);
        $response = $request('/inspector/notification/view.php?id=' . $retryId, $csrf($view['body']) + ['action' => 'retry_vessel_risk']);
        $check($response['status'] === 302 && $db->query('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=' . $retryId)->fetchColumn() === 'READY', 'Reassessment after save failure failed.');
        $check(str_contains($request('/inspector/notification/view.php?id=' . $retryId)['body'], 'data-parameter='), 'Reassessment result is not displayed.');
    }
    $check($snapshot === $db->query('SELECT * FROM vessel_risk_assessments WHERE id=' . (int) $snapshot['id'])->fetch(), 'Failure or retry modified assessment history.');

    $model = $db->query('SELECT id,artifact_path FROM ml_models WHERE is_active=1')->fetch();
    $modelDirectory = $directory . '/invalid-vessel-risk-model';
    mkdir($modelDirectory);
    file_put_contents($modelDirectory . '/model_metadata.json', '{invalid');
    $changeModel = $db->prepare('UPDATE ml_models SET artifact_path=? WHERE id=?');
    try {
        $changeModel->execute([$modelDirectory, $model['id']]);
        $response = $request('/inspector/notification/add.php', $post);
        $check($response['status'] === 302 && preg_match('#Location: .*view\\.php\\?id=(\\d+)\\#vessel-risk#i', $response['header'], $match) === 1, 'Calculation failure blocked Notification creation.');
        $failedCalculationId = (int) $match[1];
        $check($db->query('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=' . $failedCalculationId)->fetchColumn() === 'FAILED', 'Calculation failure status not recorded.');
        $edit = $request('/inspector/notification/edit.php?id=' . $id);
        $editPost = $csrf($edit['body']) + array_diff_key($post, [CSRF_TOKEN_NAME => true]);
        $editPost['remark'] = 'Edited despite isolated calculation failure';
        $response = $request('/inspector/notification/edit.php?id=' . $id, $editPost);
        $check($response['status'] === 302 && $db->query('SELECT remark FROM notifications WHERE id=' . $id)->fetchColumn() === $editPost['remark'], 'Calculation failure blocked Notification edit.');
        $check($db->query('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=' . $id)->fetchColumn() === 'FAILED'
            && !str_contains($request('/inspector/notification/view.php?id=' . $id)['body'], 'data-parameter='), 'Calculation failure exposed old edit result.');
    } finally {
        $changeModel->execute([$model['artifact_path'], $model['id']]);
        unlink($modelDirectory . '/model_metadata.json');
        rmdir($modelDirectory);
    }
    foreach ([$id, $failedCalculationId] as $retryId) {
        $view = $request('/inspector/notification/view.php?id=' . $retryId);
        $response = $request('/inspector/notification/view.php?id=' . $retryId, $csrf($view['body']) + ['action' => 'retry_vessel_risk']);
        $check($response['status'] === 302 && $db->query('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=' . $retryId)->fetchColumn() === 'READY', 'Reassessment after calculation failure failed.');
    }
    $db->exec("CREATE TRIGGER vr_status_failure BEFORE INSERT ON vessel_risk_status FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Isolated risk status failure'");
    try {
        $edit = $request('/inspector/notification/edit.php?id=' . $id);
        $editPost = $csrf($edit['body']) + array_diff_key($post, [CSRF_TOKEN_NAME => true]);
        $editPost['remark'] = 'Edited despite isolated status failure';
        $response = $request('/inspector/notification/edit.php?id=' . $id, $editPost);
        $check($response['status'] === 302 && $db->query('SELECT remark FROM notifications WHERE id=' . $id)->fetchColumn() === $editPost['remark'], 'Status failure blocked Notification edit.');
        $view = $request('/inspector/notification/view.php?id=' . $id);
        $check(str_contains($view['body'], 'การประเมิน Vessel Risk ยังไม่เสร็จ') && !str_contains($view['body'], 'data-parameter='), 'Status failure exposed stale edit result.');
        $list = $request('/inspector/notification/data.php', ['draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => 'Status fixture 1']]);
        $data = json_decode($list['body'], true, 512, JSON_THROW_ON_ERROR);
        $listRow = array_values(array_filter($data['data'], static fn(array $row): bool => $row['DT_RowId'] === 'row-' . $id));
        $check(count($listRow) === 1 && str_contains($listRow[0]['vessel_risk_html'], 'การประเมิน Vessel Risk ยังไม่เสร็จ'), 'Status failure exposed stale list result.');
        $response = $request('/inspector/notification/add.php', $post);
        $check($response['status'] === 302 && preg_match('#Location: .*view\\.php\\?id=(\\d+)\\#vessel-risk#i', $response['header'], $match) === 1, 'Status failure blocked Notification creation.');
        $failedStatusId = (int) $match[1];
        $check(str_contains($request('/inspector/notification/view.php?id=' . $failedStatusId)['body'], 'การประเมิน Vessel Risk ยังไม่เสร็จ'), 'Status failure did not display pending warning.');
    } finally {
        $db->exec('DROP TRIGGER vr_status_failure');
    }
    foreach ([$id, $failedStatusId] as $retryId) {
        $view = $request('/inspector/notification/view.php?id=' . $retryId);
        $response = $request('/inspector/notification/view.php?id=' . $retryId, $csrf($view['body']) + ['action' => 'retry_vessel_risk']);
        $check($response['status'] === 302 && $db->query('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=' . $retryId)->fetchColumn() === 'READY', 'Reassessment after status failure failed.');
    }
    foreach ($protected as $table => $hash) {
        $check($hash === $fingerprint($table), 'Protected Transshipment/ML table changed: ' . $table);
    }
    echo "PASS: strict HTTP creation/edit, calculation, result and status failures, saved notifications, stale-result suppression, CSRF, history, retries, and protected Transshipment/ML tables\n";
    echo 'WEB_NOTIFICATION ', $id, "\n";
} finally {
    if (is_file($cookie)) { unlink($cookie); }
}
