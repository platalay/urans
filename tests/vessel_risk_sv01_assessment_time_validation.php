<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true) || ($argv[1] ?? '') !== $name) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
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
$fixture = 'TEST: SV-01 assessment-time';
$guard = $db->prepare('SELECT COUNT(*) FROM notifications WHERE remark=?');
$guard->execute([$fixture]);
if ((int) $guard->fetchColumn() !== 0) {
    throw new RuntimeException('Assessment-time fixtures already exist; do not duplicate them.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$create = static function () use ($db, $vessel, $fixture): int {
    $db->beginTransaction();
    $q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,
        vessel_risk_revision,vessel_risk_reference_at)
        VALUES (?,'SV-01 assessment-time','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
    $q->execute([$vessel, $fixture]);
    $id = (int) $db->lastInsertId();
    $db->commit();
    return $id;
};
$get = static function (int $id) use ($db): array {
    $q = $db->prepare('SELECT n.vessel_risk_revision,n.vessel_risk_reference_at,s.assessment_status,s.failure_code,
        s.request_snapshot_json,s.request_hash,s.assessment_reference_at,s.configuration_version_id,s.assessment_id
        FROM notifications n LEFT JOIN vessel_risk_status s
        ON s.notification_id=n.id AND s.request_token=n.vessel_risk_revision WHERE n.id=?');
    $q->execute([$id]);
    return $q->fetch() ?: throw new RuntimeException('Notification missing');
};
$risk = new VesselRiskAssessmentV2Service($db);
$id = $create();
usleep(10000);
$risk->startAfterCommit($id, null);
$ready = $get($id);
$snapshot = json_decode($ready['request_snapshot_json'] ?? 'null', true, 512, JSON_THROW_ON_ERROR);
$q = $db->prepare('SELECT result_json FROM vessel_risk_assessments WHERE id=? AND notification_id=?');
$q->execute([$ready['assessment_id'], $id]);
$result = json_decode((string) $q->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
$check($ready['assessment_status'] === 'READY' && $ready['assessment_reference_at'] > $ready['vessel_risk_reference_at']
    && $ready['configuration_version_id'] !== null && $result['assessment_reference_at'] === $ready['assessment_reference_at']
    && $snapshot['bundle']['reference_at'] === $ready['assessment_reference_at']
    && $snapshot['configuration']['id'] === (int) $ready['configuration_version_id']
    && hash_equals($ready['request_hash'], hash('sha256', $ready['request_snapshot_json'])),
    'Postcommit T, configuration and frozen input are consistent');
$check($result['final_level'] === 'INSUFFICIENT_DATA' && $result['operational_eligible'] === false
    && count($snapshot['bundle']['parameters']) === 9
    && count(array_filter($snapshot['bundle']['parameters'], static fn(array $p): bool => $p['status'] === 'BLOCKED')) === 9,
    'Unconfirmed source contracts stay BLOCKED without fabricated score');
$risk->startAfterCommit($id, null);
$check($get($id) === $ready, 'Duplicate start preserves original snapshot');

$auditId = $create();
$trigger = 'sv01_audit_' . bin2hex(random_bytes(5));
$db->exec("CREATE TRIGGER `$trigger` BEFORE INSERT ON audit_logs FOR EACH ROW
    BEGIN IF NEW.action='VESSEL_RISK_V2_ASSESSED'
    AND JSON_UNQUOTE(JSON_EXTRACT(NEW.description,'$.notification_id'))='$auditId'
    THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST audit failure'; END IF; END");
try {
    $risk->startAfterCommit($auditId, null);
    $failed = $get($auditId);
    $check($failed['assessment_status'] === 'FAILED' && $failed['failure_code'] === 'ASSESSMENT_AUDIT_FAILED'
        && $failed['request_snapshot_json'] !== null, 'Assessment audit failure retains frozen input');
} finally {
    $db->exec("DROP TRIGGER `$trigger`");
}
$beforeCount = (int) $db->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
$db->beginTransaction();
$token = $risk->retryToken($auditId);
$db->commit();
$risk->attempt($auditId, null, $token);
$retried = $get($auditId);
$q = $db->prepare('SELECT COUNT(*) FROM vessel_risk_assessments WHERE notification_id=?');
$q->execute([$auditId]);
$check($retried['assessment_status'] === 'READY' && $retried['request_snapshot_json'] === $failed['request_snapshot_json']
    && $retried['request_hash'] === $failed['request_hash'] && $retried['assessment_reference_at'] === $failed['assessment_reference_at']
    && $retried['configuration_version_id'] === $failed['configuration_version_id']
    && (int) $q->fetchColumn() === 1 && (int) $db->query('SELECT COUNT(*) FROM notifications')->fetchColumn() === $beforeCount,
    'Retry retains T, configuration and input without duplicate Notification or result');
$risk->attempt($auditId, null, $token);
$q->execute([$auditId]);
$check((int) $q->fetchColumn() === 1, 'Repeated retry is idempotent');

$db->exec('CREATE TEMPORARY TABLE vessel_risk_configurations (id INT, code VARCHAR(40))');
try {
    $missingId = $create();
    $risk->startAfterCommit($missingId, null);
} finally {
    $db->exec('DROP TEMPORARY TABLE vessel_risk_configurations');
}
$missing = $get($missingId);
$check($missing['assessment_status'] === 'FAILED' && $missing['failure_code'] === 'NO_PUBLISHED_CONFIGURATION'
    && $missing['assessment_reference_at'] !== null && $missing['request_snapshot_json'] === null,
    'No configuration fails without backdated snapshot');
$risk->startAfterCommit($missingId, null);
$check($get($missingId) === $missing, 'Missing snapshot is not reconstructed by duplicate start');
$db->beginTransaction();
try {
    $risk->retryToken($missingId);
    throw new RuntimeException('Unfrozen input was accepted for retry');
} catch (DomainException $e) {
    $check(true, 'Retry rejects absent frozen input');
} finally {
    $db->rollBack();
}

$badProvider = new class implements VesselRiskInputProvider {
    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
    {
        throw new RuntimeException('TEST source preparation failure');
    }
};
$sourceId = $create();
(new VesselRiskAssessmentV2Service($db, $badProvider))->startAfterCommit($sourceId, null);
$source = $get($sourceId);
$check($source['assessment_status'] === 'FAILED' && $source['failure_code'] === 'SOURCE_PREPARATION_FAILED'
    && $source['assessment_reference_at'] !== null && $source['configuration_version_id'] !== null
    && $source['request_snapshot_json'] === null, 'Source failure retains T and configuration without reconstructing input');

$timeoutId = $create();
$locker = $connect();
$locker->beginTransaction();
$locker->query("SELECT id FROM vessel_risk_configurations WHERE code='VESSEL_WEIGHTED_V2' FOR UPDATE")->fetchColumn();
$db->exec('SET SESSION innodb_lock_wait_timeout=1');
try {
    $risk->startAfterCommit($timeoutId, null);
} finally {
    $locker->rollBack();
}
$check($get($timeoutId)['assessment_status'] === 'FAILED' && $get($timeoutId)['request_snapshot_json'] === null,
    'Configuration lock timeout leaves Notification committed and no fake snapshot');

$lostId = $create();
$lost = $connect();
$killer = $connect();
$connectionId = (int) $lost->query('SELECT CONNECTION_ID()')->fetchColumn();
if ($connectionId < 1 || $connectionId === (int) $killer->query('SELECT CONNECTION_ID()')->fetchColumn()) {
    throw new RuntimeException('Invalid test connection identity');
}
$lossProvider = new class($killer, $connectionId) implements VesselRiskInputProvider {
    public function __construct(private PDO $killer, private int $connectionId) {}
    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
    {
        $this->killer->exec('KILL CONNECTION ' . $this->connectionId);
        throw new RuntimeException('TEST connection lost during freeze');
    }
};
(new VesselRiskAssessmentV2Service($lost, $lossProvider))->startAfterCommit($lostId, null);
$lostState = $get($lostId);
$check($lostState['assessment_status'] === 'PENDING' && $lostState['request_snapshot_json'] === null,
    'Connection loss leaves durable incomplete request and committed Notification');
echo "Assessment-time fixture IDs: $id, $auditId, $missingId, $sourceId, $timeoutId, $lostId\n";
