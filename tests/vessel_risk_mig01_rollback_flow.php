<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost','127.0.0.1'], true)
    || !preg_match('/\Aurans_test_mig01_recovery_[a-f0-9]{12}\z/', $name) || VesselRiskFeature::LIVE_ENABLED) {
    throw new RuntimeException('Live-off isolated recovery database required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Unexpected database.');
$risk = new VesselRiskAssessmentV2Service($db);
$q = $db->query('SELECT request_snapshot_json,assessment_reference_at,configuration_version_id
    FROM vessel_risk_status WHERE notification_id=11639');
$original = $q->fetch();
if (!$original || !$original['request_snapshot_json']) throw new RuntimeException('Frozen W-08 fixture missing.');
$frozen = json_decode($original['request_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
$vessel = (int) $frozen['bundle']['vessel_id'];
$q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
    remark,vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'TEST: MIG-01 in-flight','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
$q->execute([$vessel,'TEST: MIG-01 in-flight retry']);
$id = (int) $db->lastInsertId();
$q = $db->prepare('SELECT vessel_risk_revision FROM notifications WHERE id=?');
$q->execute([$id]);
$token = $q->fetchColumn();
$frozen['notification']['id'] = $id;
$frozen['request_token'] = $token;
$json = json_encode($frozen, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$hash = hash('sha256', $json);
$q = $db->prepare("INSERT INTO vessel_risk_status
    (notification_id,request_token,assessment_status,assessment_reference_at,configuration_version_id,engine_version,
     request_snapshot_json,request_hash,updated_at)
    VALUES (?,?,'FAILED',?,?,?,?,?,NOW())");
$q->execute([$id,$token,$original['assessment_reference_at'],$original['configuration_version_id'],
    VesselRiskConfiguration::ENGINE,$json,$hash]);
$db->beginTransaction();
try {
    $retry = $risk->retryToken($id);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    throw $e;
}
$risk->attempt($id,1000101,$retry);
$q = $db->prepare("SELECT s.assessment_status,s.request_hash,s.request_snapshot_json,s.configuration_version_id,
    s.assessment_reference_at,a.assessment_version,a.overall_score,a.final_level
    FROM vessel_risk_status s JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=?");
$q->execute([$id]);
$result = $q->fetch();
if (!$result || $result['assessment_status'] !== 'READY' || $result['request_hash'] !== $hash
    || $result['request_snapshot_json'] !== $json || $result['configuration_version_id'] !== $original['configuration_version_id']
    || $result['assessment_reference_at'] !== $original['assessment_reference_at']
    || $result['assessment_version'] !== VesselRiskConfiguration::ENGINE
    || abs((float)$result['overall_score'] - 49.999999) > 0.00000000001 || $result['final_level'] !== 'MEDIUM') {
    throw new RuntimeException('In-flight retry changed the frozen V2 context or engine.');
}
echo "PASS: live-off frozen retry preserves V2 engine, T, configuration, input and result\n";

foreach (['vessel_risk_configurations','vessel_risk_config_versions','vessel_risk_parameter_configs',
    'vessel_risk_config_audit_details','audit_logs'] as $i=>$table) {
    $stage = 'mig01_schedule_' . $i;
    $db->exec("CREATE TEMPORARY TABLE `$stage` LIKE `$table`");
    $db->exec("INSERT INTO `$stage` SELECT * FROM `$table`");
    $db->exec("CREATE TEMPORARY TABLE `$table` LIKE `$stage`");
    $db->exec("INSERT INTO `$table` SELECT * FROM `$stage`");
}
$service = new VesselRiskConfigurationService($db);
$now = gmdate('Y-m-d\TH:i:s\Z');
$current = $service->effectiveAt($now);
if (!$current) throw new RuntimeException('Current configuration missing.');
$futureTime = (new DateTimeImmutable('+1 year', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
$futurePayload = $current['payload'];
$futurePayload['baseline_date'] = $futurePayload['baseline_date'] ?? '2020-01-01';
$draftId = $service->createDraft($futurePayload,1000101,'TEST: MIG-01 future schedule');
$draft = $service->getVersion($draftId);
$service->publish($draftId,$draft['revision'],$futureTime,1000101,'TEST: MIG-01 future schedule');
$future = $service->effectiveAt($futureTime);
if (!$future || $future['id'] !== $draftId || $future['hash'] !== VesselRiskConfiguration::hash($futurePayload)) {
    throw new RuntimeException('Test future schedule was not selected.');
}
$service->archive($draftId,1000101,'TEST: MIG-01 explicit future withdrawal');
$withdrawn = $service->getVersion($draftId);
$after = $service->effectiveAt($futureTime);
$audit = $db->prepare("SELECT COUNT(*) FROM audit_logs WHERE action='VR_SCHEDULE_WITHDRAWN' AND record_id=?");
$audit->execute([$draftId]);
if ($withdrawn['status'] !== 'ARCHIVED' || empty($withdrawn['withdrawn_at'])
    || !$after || $after['id'] !== $current['id'] || $after['hash'] !== $current['hash']
    || (int)$audit->fetchColumn() !== 1) {
    throw new RuntimeException('Future withdrawal did not restore the previous schedule with audit.');
}
echo "PASS: explicit future withdrawal restores prior schedule and records audit in temporary tables\n";
echo json_encode(['database'=>$name,'retry_notification'=>$id,'test_future_version'=>$draftId],JSON_THROW_ON_ERROR),"\n";
