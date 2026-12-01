<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || $name !== 'urans_test_v2_5d060dc98446' || $name === DB_NAME) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
if (!method_exists(VesselRiskAssessmentV2Service::class, 'freeze')) {
    throw new RuntimeException('Legacy pre-commit freeze test superseded by vessel_risk_sv01_assessment_time_validation.php.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$db->exec("SET time_zone='+07:00'");
if ((int) $db->query("SELECT COUNT(*) FROM notifications WHERE remark='TEST: SV-01 isolation'")->fetchColumn() !== 0) {
    throw new RuntimeException('SV-01 fixture already exists; do not create duplicate test Notifications.');
}
$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $checks++;
};
$provider = new class implements VesselRiskInputProvider {
    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
    {
        return ['vessel_id' => $vesselId, 'reference_at' => $referenceAt, 'mode' => $mode, 'parameters' => []];
    }
};
$badProvider = new class implements VesselRiskInputProvider {
    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
    {
        throw new RuntimeException('TEST source preparation failure');
    }
};
$service = new VesselRiskAssessmentV2Service($db, $provider);
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1 || !(new VesselRiskConfigurationService($db))->effectiveAt(
    (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM))) {
    throw new RuntimeException('Clone vessel and published configuration required.');
}
$newRequest = static function (VesselRiskAssessmentV2Service $risk) use ($db, $vessel): array {
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark)
            VALUES (?,'SV-01 isolation test','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00','TEST: SV-01 isolation')");
        $stmt->execute([$vessel]);
        $id = (int) $db->lastInsertId();
        $token = $risk->freeze($id);
        $db->commit();
        return [$id, $token];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
};
$state = static function (int $id) use ($db): array {
    $stmt = $db->prepare('SELECT * FROM vessel_risk_status WHERE notification_id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: throw new RuntimeException('Missing status');
};
$exists = static function (int $id) use ($db): bool {
    $stmt = $db->prepare('SELECT COUNT(*) FROM notifications WHERE id=?');
    $stmt->execute([$id]);
    return (int) $stmt->fetchColumn() === 1;
};

[$id, $token] = $newRequest($service);
$service->attempt($id, null, $token);
$check($exists($id) && $state($id)['assessment_status'] === 'READY', 'Normal Notification and assessment');

$db->exec('CREATE TEMPORARY TABLE vessel_risk_configurations (id INT, code VARCHAR(40))');
try {
    [$missingId, $missingToken] = $newRequest($service);
} finally {
    $db->exec('DROP TEMPORARY TABLE vessel_risk_configurations');
}
$missing = $state($missingId);
$check($exists($missingId) && $missing['assessment_status'] === 'FAILED'
    && $missing['failure_code'] === 'NO_PUBLISHED_CONFIGURATION' && $missing['assessment_reference_at'] !== null
    && $missing['request_snapshot_json'] === null, 'No configuration must not roll back Notification');
$service->attempt($missingId, null, $missingToken);
$check($state($missingId)['failure_code'] === 'NO_PUBLISHED_CONFIGURATION', 'Missing frozen input remains failed');
$db->beginTransaction();
try {
    $service->retryToken($missingId);
    throw new RuntimeException('Unfrozen request accepted for retry');
} catch (DomainException $e) {
    $check(true, 'Unfrozen request rejects retry');
} finally {
    $db->rollBack();
}

[$sourceId, $sourceToken] = $newRequest(new VesselRiskAssessmentV2Service($db, $badProvider));
$source = $state($sourceId);
$check($exists($sourceId) && $source['assessment_status'] === 'FAILED'
    && $source['failure_code'] === 'SOURCE_PREPARATION_FAILED' && $source['configuration_version_id'] !== null
    && $source['assessment_reference_at'] !== null && $source['request_snapshot_json'] === null,
    'Source failure preserves Notification, T and selected configuration');

foreach (['persistence', 'audit'] as $fault) {
    [$faultId, $faultToken] = $newRequest($service);
    $frozen = $state($faultId);
    $trigger = 'sv01_' . $fault . '_' . bin2hex(random_bytes(5));
    if ($fault === 'persistence') {
        $db->exec("CREATE TRIGGER `$trigger` BEFORE INSERT ON vessel_risk_assessments FOR EACH ROW
            BEGIN IF NEW.notification_id=$faultId THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST persistence failure'; END IF; END");
    } else {
        $db->exec("CREATE TRIGGER `$trigger` BEFORE INSERT ON audit_logs FOR EACH ROW
            BEGIN IF NEW.action='VESSEL_RISK_V2_ASSESSED' AND JSON_UNQUOTE(JSON_EXTRACT(NEW.description,'$.notification_id'))='$faultId'
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST audit failure'; END IF; END");
    }
    try {
        $service->attempt($faultId, null, $faultToken);
        $failed = $state($faultId);
        $check($exists($faultId) && $failed['assessment_status'] === 'FAILED'
            && $failed['failure_code'] === ($fault === 'audit' ? 'ASSESSMENT_AUDIT_FAILED' : 'ASSESSMENT_PERSISTENCE_FAILED'),
            $fault . ' failure visible');
        $check($failed['request_hash'] === $frozen['request_hash']
            && $failed['request_snapshot_json'] === $frozen['request_snapshot_json']
            && $failed['assessment_reference_at'] === $frozen['assessment_reference_at']
            && $failed['configuration_version_id'] === $frozen['configuration_version_id'],
            $fault . ' preserves frozen context');
        $q = $db->prepare('SELECT COUNT(*) FROM vessel_risk_assessments WHERE notification_id=?');
        $q->execute([$faultId]);
        $check((int) $q->fetchColumn() === 0, $fault . ' rolls back partial assessment');
    } finally {
        $db->exec("DROP TRIGGER `$trigger`");
    }
    $db->beginTransaction();
    $same = $service->retryToken($faultId);
    $db->commit();
    $check($same === $faultToken, $fault . ' retry uses same token');
    $notificationsBeforeRetry = (int) $db->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
    $service->attempt($faultId, null, $same);
    $retried = $state($faultId);
    $check($exists($faultId) && (int) $db->query('SELECT COUNT(*) FROM notifications')->fetchColumn() === $notificationsBeforeRetry
        && $retried['assessment_status'] === 'READY' && $retried['failure_code'] === null
        && $retried['request_hash'] === $frozen['request_hash']
        && $retried['assessment_reference_at'] === $frozen['assessment_reference_at']
        && $retried['configuration_version_id'] === $frozen['configuration_version_id'],
        $fault . ' retry succeeds without new Notification or input');
}
echo "SV-01 clone assertions: $checks passed\n";
