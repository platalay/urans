<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || $name !== 'urans_test_v2_5d060dc98446' || $name === DB_NAME) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
if (!method_exists(VesselRiskAssessmentV2Service::class, 'recordUnavailableAfterCommit')) {
    throw new RuntimeException('Legacy postcommit test superseded by vessel_risk_sv01_assessment_time_validation.php.');
}
$connect = static function () use ($name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected database.');
    }
    $db->exec("SET time_zone='+07:00'");
    return $db;
};
$db = $connect();
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};
$fixture = 'TEST: SV-01 postcommit';
if ((int) $db->query("SELECT COUNT(*) FROM notifications WHERE remark='TEST: SV-01 postcommit'")->fetchColumn() !== 0) {
    throw new RuntimeException('Postcommit fixtures already exist; do not duplicate them.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$newNotification = static function () use ($db, $vessel, $fixture): int {
    $db->beginTransaction();
    $stmt = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,
        vessel_risk_revision,vessel_risk_reference_at)
        VALUES (?,'SV-01 postcommit','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
    $stmt->execute([$vessel, $fixture]);
    $id = (int) $db->lastInsertId();
    $db->commit();
    return $id;
};
$state = static function (int $id) use ($db): array {
    $q = $db->prepare('SELECT n.vessel_risk_revision,n.vessel_risk_reference_at,s.assessment_status,s.failure_code,
        s.request_snapshot_json,s.assessment_reference_at
        FROM notifications n LEFT JOIN vessel_risk_status s
        ON s.notification_id=n.id AND s.request_token=n.vessel_risk_revision WHERE n.id=?');
    $q->execute([$id]);
    return $q->fetch() ?: throw new RuntimeException('Notification missing');
};
$id = $newNotification();
$before = $state($id);
$risk = new VesselRiskAssessmentV2Service($db);
$risk->recordUnavailableAfterCommit($id);
$after = $state($id);
$check($after['assessment_status'] === 'FAILED' && $after['failure_code'] === 'FROZEN_CONTEXT_UNAVAILABLE'
    && $after['request_snapshot_json'] === null && $after['assessment_reference_at'] === $before['vessel_risk_reference_at']
    && $after['vessel_risk_revision'] === $before['vessel_risk_revision'], 'Fail closed with original committed T and revision');
$risk->recordUnavailableAfterCommit($id);
$check($state($id) === $after, 'Repeated processing is idempotent');
$db->beginTransaction();
try {
    $risk->retryToken($id);
    throw new RuntimeException('Unfrozen input was accepted for retry');
} catch (DomainException $e) {
    $check(true, 'Retry rejects unavailable frozen input');
} finally {
    $db->rollBack();
}

$failureId = $newNotification();
$trigger = 'sv01_status_' . bin2hex(random_bytes(5));
$db->exec("CREATE TRIGGER `$trigger` BEFORE INSERT ON vessel_risk_status FOR EACH ROW
    BEGIN IF NEW.notification_id=$failureId THEN SIGNAL SQLSTATE '40001' SET MESSAGE_TEXT='TEST transaction abort'; END IF; END");
try {
    $risk->recordUnavailableAfterCommit($failureId);
    $row = $state($failureId);
    $check($row['assessment_status'] === null && $row['vessel_risk_revision'] !== null
        && $row['vessel_risk_reference_at'] !== null, 'Status transaction error leaves committed Notification detectable');
} finally {
    $db->exec("DROP TRIGGER `$trigger`");
}

$timeoutId = $newNotification();
$locker = $connect();
$locker->beginTransaction();
$q = $locker->prepare('SELECT id FROM notifications WHERE id=? FOR UPDATE');
$q->execute([$timeoutId]);
$db->exec('SET SESSION innodb_lock_wait_timeout=1');
try {
    $risk->recordUnavailableAfterCommit($timeoutId);
} finally {
    $locker->rollBack();
}
$check($state($timeoutId)['assessment_status'] === null, 'Risk lock timeout leaves Notification committed and detectable');

$lostId = $newNotification();
$lost = $connect();
$connectionId = (int) $lost->query('SELECT CONNECTION_ID()')->fetchColumn();
if ($connectionId < 1 || $connectionId === (int) $db->query('SELECT CONNECTION_ID()')->fetchColumn()) {
    throw new RuntimeException('Invalid test connection identity');
}
$db->exec('KILL CONNECTION ' . $connectionId);
(new VesselRiskAssessmentV2Service($lost))->recordUnavailableAfterCommit($lostId);
$check($state($lostId)['assessment_status'] === null, 'Risk connection loss leaves Notification committed and detectable');
echo "Postcommit fixture IDs: $id, $failureId, $timeoutId, $lostId\n";
