<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
$fixture = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost','127.0.0.1'], true) || !$fixture || !is_file($fixture . '\\fixture.json')
    || VesselRiskFeature::LIVE_ENABLED) {
    throw new RuntimeException('Live-off isolated clone fixture required.');
}
$manifest = json_decode(file_get_contents($fixture . '\\fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? '') !== $name || ($manifest['port'] ?? 0) !== 18764) {
    throw new RuntimeException('Unexpected fixture.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Unexpected database.');
$guard = $db->query("SELECT COUNT(*) FROM notifications WHERE remark LIKE 'TEST: REG-04 attempt%'")->fetchColumn();
if ((int) $guard !== 0) throw new RuntimeException('REG-04 fixtures already exist; do not duplicate them.');
$vessel = $db->query("SELECT v.id,v.vessel_name,v.registry_id FROM vessel_master v
    JOIN vessel_licenses l ON l.vessel_id=v.id WHERE v.deleted_at IS NULL AND v.flag_country='MYANMAR'
    AND v.is_active=1 AND v.manual_deactivated=0 AND l.is_active=1 AND l.manual_deactivated=0
    AND l.expiry_date>=CURRENT_DATE() ORDER BY v.id LIMIT 1")->fetch();
if (!$vessel) throw new RuntimeException('Eligible clone vessel required.');
$cookie = $fixture . '\\reg04-lifecycle-cookie.txt';
if (file_exists($cookie)) throw new RuntimeException('Test cookie exists.');
$request = static function (string $path, ?array $post=null) use ($cookie): array {
    $curl = curl_init('http://127.0.0.1:18764/URANS' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>60,
        CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie]);
    if ($post !== null) curl_setopt($curl,CURLOPT_POSTFIELDS,http_build_query($post));
    $response = curl_exec($curl);
    if ($response === false) throw new RuntimeException(curl_error($curl));
    $status = curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
    $body = substr($response,curl_getinfo($curl,CURLINFO_HEADER_SIZE));
    curl_close($curl);
    if (preg_match('/Fatal error|Uncaught |Warning:|Notice:/',$body)) throw new RuntimeException('PHP error in clone response.');
    return [$status,$body];
};
$csrf = static function (string $body): array {
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">' . $body);
    $token = (new DOMXPath($dom))->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
    if (!$token) throw new RuntimeException('CSRF token missing.');
    return [CSRF_TOKEN_NAME=>$token->getAttribute('value')];
};
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
};
$trigger = null;
try {
    $login = $request('/login.php');
    $check($request('/login.php', $csrf($login[1]) + [
        'username'=>'v2_fixture_inspector','password'=>'Isolated-V2-fixture-only-2026!'])[0] === 302,
        'Inspector login to clone');
    $payload = ['vessel_master_id'=>$vessel['id'],'vessel_name'=>$vessel['vessel_name'],
        'registry_no'=>$vessel['registry_id'],'activity_type'=>'TRANSSHIPMENT',
        'notification_date'=>date('Y-m-d'),'notification_time'=>'12:00'];
    $ids = [];
    foreach (['cancel','complete'] as $kind) {
        $page = $request('/inspector/notification/add.php');
        $remark = 'TEST: REG-04 attempt ' . $kind;
        $response = $request('/inspector/notification/add.php', $csrf($page[1]) + $payload + ['remark'=>$remark]);
        $q = $db->prepare('SELECT id FROM notifications WHERE remark=?');
        $q->execute([$remark]);
        $rows = $q->fetchAll(PDO::FETCH_COLUMN);
        $check($response[0] === 302 && count($rows) === 1, "Save $kind creates one Notification");
        $ids[$kind] = (int) $rows[0];
    }
    $page = $request('/inspector/notification/edit.php?id=' . $ids['cancel']);
    $edited = $request('/inspector/notification/edit.php?id=' . $ids['cancel'], $csrf($page[1]) + $payload
        + ['remark'=>'TEST: REG-04 attempt cancel edited']);
    $q = $db->prepare('SELECT COUNT(*) FROM notifications WHERE id=? AND remark=?');
    $q->execute([$ids['cancel'],'TEST: REG-04 attempt cancel edited']);
    $check($edited[0] === 302 && (int) $q->fetchColumn() === 1, 'Edit updates the same Notification');
    $trigger = 'reg04_audit_' . bin2hex(random_bytes(5));
    $db->exec("CREATE TRIGGER `$trigger` BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.action='VESSEL_RISK_V2_ASSESSED'
        AND JSON_UNQUOTE(JSON_EXTRACT(NEW.description,'$.notification_id')) IN ('{$ids['cancel']}','{$ids['complete']}')
        THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST: REG-04 assessment audit failure'; END IF; END");
    foreach ($ids as $kind=>$id) {
        $q = $db->prepare("UPDATE notifications SET vessel_risk_revision=REPLACE(UUID(),'-',''),
            vessel_risk_reference_at=NOW(6) WHERE id=?");
        $q->execute([$id]);
        (new VesselRiskAssessmentV2Service($db))->startAfterCommit($id,1000103);
        $q = $db->prepare("SELECT assessment_status,failure_code,request_snapshot_json FROM vessel_risk_status WHERE notification_id=?");
        $q->execute([$id]);
        $status = $q->fetch();
        $check($status && $status['assessment_status'] === 'FAILED'
            && $status['failure_code'] === 'ASSESSMENT_AUDIT_FAILED' && $status['request_snapshot_json'] !== null,
            "$kind simulated V2 attempt failure is durable");
    }
    $page = $request('/inspector/notification/add.php');
    $actionToken = $csrf($page[1]);
    $cancel = $request('/inspector/notification/delete.php', $actionToken + [
        'id'=>$ids['cancel'],'operation'=>'cancel']);
    $q = $db->prepare("SELECT notification_status FROM notifications WHERE id=?");
    $q->execute([$ids['cancel']]);
    $check($cancel[0] === 302 && $q->fetchColumn() === 'CANCELLED', 'Cancel succeeds after V2 failure');
    $db->prepare('INSERT INTO notification_preliminary_weight(notification_id,remark) VALUES (?,?)')
        ->execute([$ids['complete'],'TEST: REG-04 attempt']);
    $db->prepare('INSERT INTO notification_port(notification_id,port_order,remark) VALUES (?,1,?)')
        ->execute([$ids['complete'],'TEST: REG-04 attempt']);
    $complete = $request('/inspector/notification/complete.php', $actionToken + ['id'=>$ids['complete']]);
    $q->execute([$ids['complete']]);
    $check($complete[0] === 302 && $q->fetchColumn() === 'COMPLETED', 'Complete succeeds after V2 failure');
    foreach ($ids as $kind=>$id) {
        $page = $request('/inspector/notification/edit.php?id=' . $id);
        $check($page[0] === 302, "$kind terminal Notification cannot be edited");
        $q = $db->prepare("SELECT COUNT(*) FROM notifications n JOIN vessel_risk_status s ON s.notification_id=n.id
            WHERE n.id=? AND s.assessment_status='FAILED' AND s.failure_code='ASSESSMENT_AUDIT_FAILED'");
        $q->execute([$id]);
        $check((int) $q->fetchColumn() === 1, "$kind preserves one Notification and failed V2 status");
    }
    echo json_encode(['cancel_notification'=>$ids['cancel'],'complete_notification'=>$ids['complete'],
        'live_enabled'=>false,'failure'=>'injected audit failure in post-commit V2 attempt'],JSON_THROW_ON_ERROR),"\n";
} finally {
    if ($trigger !== null) $db->exec("DROP TRIGGER IF EXISTS `$trigger`");
    if (is_file($cookie)) unlink($cookie);
}
