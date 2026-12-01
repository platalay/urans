<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

function h($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function t(string $group, string $key): string { return $GLOBALS['coldStartStrings'][$key] ?? $key; }

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost','127.0.0.1'], true)
    || VesselRiskFeature::LIVE_ENABLED) {
    throw new RuntimeException('Explicit local live-off clone required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Unexpected database.');
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
};
$service = new VesselRiskConfigurationService($db);
$existing = $service->getVersion(8);
$originalResult = $db->query('SELECT result_json FROM vessel_risk_assessments WHERE notification_id=11639')->fetchColumn();
if ($existing['status'] !== 'PUBLISHED' || !is_string($originalResult)) {
    throw new RuntimeException('Published configuration and historical snapshot required.');
}
$tables = ['vessel_risk_configurations','vessel_risk_config_versions','vessel_risk_parameter_configs',
    'vessel_risk_config_audit_details','audit_logs','ml_models','notifications','vessel_risk_status',
    'vessel_risk_assessments','vessel_risk_assessment_parameters','vessel_risk_assessment_audit_refs'];
foreach ($tables as $i=>$table) {
    $stage = 'cold_start_stage_' . $i;
    $db->exec("CREATE TEMPORARY TABLE `$stage` LIKE `$table`");
    $db->exec("INSERT INTO `$stage` SELECT * FROM `$table`");
    $db->exec("CREATE TEMPORARY TABLE `$table` LIKE `$stage`");
    $db->exec("INSERT INTO `$table` SELECT * FROM `$stage`");
}
$now = new DateTimeImmutable((string)$db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), new DateTimeZone('UTC'));
$effective = $now->modify('+10 minutes');
$start = $effective->format('Y-m-d\TH:i:s.u\Z');
$today = $effective->setTimezone(new DateTimeZone('Asia/Bangkok'));
$baseline = $today->modify('-20 days')->format('Y-m-d');
$changedBaseline = $today->modify('-40 days')->format('Y-m-d');
$futureBaseline = $today->modify('+1 day')->format('Y-m-d');
$id = $service->cloneDraft(8, 1000101, 'TEST: cold start draft');
$draft = $service->getVersion($id);
try {
    $service->publish($id, $draft['revision'], $start, 1000101, 'TEST: missing baseline');
    throw new LogicException('Missing baseline was published.');
} catch (InvalidArgumentException $e) {
    if ($e->getMessage() !== 'Vessel Risk baseline date is required') throw $e;
}
echo "PASS: publishing without a baseline is rejected\n";
$payload = $draft['payload'];
$payload['baseline_date'] = $futureBaseline;
$service->saveDraft($id, $draft['revision'], $payload, 1000101, 'TEST: future baseline');
$draft = $service->getVersion($id);
try {
    $service->publish($id, $draft['revision'], $start, 1000101, 'TEST: future baseline rejected');
    throw new LogicException('Baseline after effective date was published.');
} catch (InvalidArgumentException $e) {
    if ($e->getMessage() !== 'Vessel Risk baseline date cannot follow effective date') throw $e;
}
echo "PASS: baseline later than Bangkok effective date is rejected\n";
$payload['baseline_date'] = $baseline;
$service->saveDraft($id, $draft['revision'], $payload, 1000101, 'TEST: backdated baseline');
$draft = $service->getVersion($id);
$payload['baseline_date'] = $changedBaseline;
$service->saveDraft($id, $draft['revision'], $payload, 1000101, 'TEST: change baseline');
$draft = $service->getVersion($id);
$check($draft['payload']['baseline_date'] === $changedBaseline
    && $draft['hash'] === VesselRiskConfiguration::hash($payload), 'Draft stores changed backdated baseline in canonical hash');
$history = $service->history($id);
$foundAudit = false;
foreach ($history as $row) {
    if ($row['field_path'] === 'payload.baseline_date'
        && json_decode($row['old_json'], true) === $baseline
        && json_decode($row['new_json'], true) === $changedBaseline
        && (int)$row['actor_id'] === 1000101 && $row['change_reason'] === 'TEST: change baseline'
        && $row['action'] === 'VR_DRAFT_UPDATED') $foundAudit = true;
}
$check($foundAudit, 'Baseline change includes actor, old/new values and audit action');
$service->publish($id, $draft['revision'], $start, 1000101, 'TEST: cold start publish');
$before = $service->effectiveAt($now->format('Y-m-d\TH:i:s.u\Z'));
$after = $service->effectiveAt($effective->modify('+1 second')->format('Y-m-d\TH:i:s.u\Z'));
$check($before['id'] === 8 && $after['id'] === $id && $after['payload']['baseline_date'] === $changedBaseline,
    'Published baseline takes effect only at scheduled effective time');
$utcBoundary = $now->modify('+2 days')->setTime(20, 0);
$bangkokDate = $utcBoundary->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d');
$nextPayload = $after['payload'];
$nextPayload['baseline_date'] = $bangkokDate;
$next = $service->createDraft($nextPayload, 1000101, 'TEST: Bangkok effective date');
$nextDraft = $service->getVersion($next);
$service->publish($next, $nextDraft['revision'], $utcBoundary->format('Y-m-d\TH:i:s\Z'),
    1000101, 'TEST: Bangkok effective date');
$check($bangkokDate !== $utcBoundary->format('Y-m-d')
    && $service->effectiveAt($utcBoundary->format('Y-m-d\TH:i:s\Z'))['id'] === $next,
    'Effective-date validation uses Bangkok calendar date across UTC midnight');

$reference = $effective->modify('+1 second')->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d H:i:s.u');
$vessel = (int)$db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
$bundle = ['vessel_id'=>$vessel, 'reference_at'=>$reference, 'mode'=>'STRICT_PIT', 'parameters'=>[]];
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $bundle['parameters'][$code] = ['status'=>'READY','contract_confirmed'=>true,'events'=>[],
        'history_check'=>['completed'=>true,'scope'=>'ALL_RECORDED_HISTORY',
            'reference_at'=>$reference,'current_state_checked'=>true]];
}
$models = $db->query('SELECT id FROM ml_models ORDER BY is_active DESC,id LIMIT 2')->fetchAll(PDO::FETCH_COLUMN);
if (count($models) < 2) throw new RuntimeException('Two clone ML models are required.');
$store = static function (string $label) use ($db,$vessel,$reference,$after,$bundle): array {
    $token = bin2hex(random_bytes(16));
    $q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,vessel_risk_revision,vessel_risk_reference_at)
        VALUES (?,'TEST: Cold Start','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,?,NOW(6))");
    $q->execute([$vessel,'TEST: cold start ' . $label,$token]);
    $id = (int)$db->lastInsertId();
    $snapshot = ['notification'=>['id'=>$id,'vessel_master_id'=>$vessel], 'request_token'=>$token,
        'configuration'=>$after,'bundle'=>$bundle];
    $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $q = $db->prepare("INSERT INTO vessel_risk_status(notification_id,request_token,assessment_status,assessment_reference_at,
        configuration_version_id,engine_version,request_snapshot_json,request_hash,updated_at)
        VALUES (?,?,'PENDING',?,?,?,?,?,NOW())");
    $q->execute([$id,$token,$reference,$after['id'],VesselRiskConfiguration::ENGINE,$json,hash('sha256',$json)]);
    $result = (new VesselRiskAssessmentV2Service($db))->assessAndStore($id, 1000101, $token);
    if (!$result) throw new RuntimeException('Synthetic assessment was not stored.');
    $q = $db->prepare('SELECT result_json FROM vessel_risk_assessments WHERE notification_id=?');
    $q->execute([$id]);
    $saved = json_decode((string)$q->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
    if (($saved['configuration']['payload']['baseline_date'] ?? null) !== $after['payload']['baseline_date']
        || ($saved['parameters']['P01']['reason_code'] ?? null) !== 'NO_RECORDED_HISTORY') {
        throw new RuntimeException('Saved snapshot did not retain baseline and reason.');
    }
    unset($result['notification_id'],$result['request_token'],$result['input_manifest_sha256'],$result['assessed_at']);
    return $result;
};
$first = $store('original model');
$db->exec('UPDATE ml_models SET is_active=0');
$db->prepare('UPDATE ml_models SET is_active=1 WHERE id=?')->execute([$models[1]]);
$second = $store('other model');
$db->exec('UPDATE ml_models SET is_active=0');
$none = $store('no model');
$check($first === $second && $first === $none && $first['final_level'] === 'LOW'
    && $first['parameters']['P01']['reason_code'] === 'NO_RECORDED_HISTORY',
    'Stored synthetic cold-start results are independent of active model or no model');
foreach (['th','en'] as $lang) {
    $GLOBALS['coldStartStrings'] = require dirname(__DIR__) . '\\private\\lang\\' . $lang . '\\vessel_risk_configuration.php';
    $vessel_risk = $first;
    ob_start();
    require dirname(__DIR__) . '\\private\\shared\\vessel_risk_v2_panel.php';
    $html = ob_get_clean();
    $strings = $GLOBALS['coldStartStrings'];
    $check(str_contains($html, $changedBaseline) && str_contains($html, $strings['baseline_date'])
        && str_contains($html, $strings['reason_no_recorded_history']) && str_contains($html, $strings['low_warning'])
        && !str_contains($html, 'NO_RECORDED_HISTORY'),
        "$lang result panel shows saved baseline, no-record reason and LOW warning");
}
$check($db->query('SELECT result_json FROM vessel_risk_assessments WHERE notification_id=11639')->fetchColumn() === $originalResult,
    'Historical assessment snapshot remains byte-for-byte unchanged');
$oldStatus = $db->query('SELECT request_token,request_snapshot_json,request_hash FROM vessel_risk_status WHERE notification_id=11639')->fetch();
if (!$oldStatus || !$oldStatus['request_snapshot_json']) throw new RuntimeException('Historical frozen input required.');
$db->exec("UPDATE vessel_risk_status SET assessment_status='FAILED',assessment_id=NULL WHERE notification_id=11639");
$risk = new VesselRiskAssessmentV2Service($db);
$db->beginTransaction();
$retryToken = $risk->retryToken(11639);
$db->commit();
$risk->attempt(11639, 1000101, $retryToken);
$q = $db->query("SELECT s.assessment_status,s.request_hash,s.request_snapshot_json,a.result_json
    FROM vessel_risk_status s JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=11639");
$retried = $q->fetch();
$oldResult = json_decode($originalResult, true, 512, JSON_THROW_ON_ERROR);
$newResult = json_decode($retried['result_json'] ?? 'null', true, 512, JSON_THROW_ON_ERROR);
$check($retried && $retried['assessment_status'] === 'READY'
    && $retried['request_hash'] === $oldStatus['request_hash']
    && $retried['request_snapshot_json'] === $oldStatus['request_snapshot_json']
    && $newResult['overall_score'] === $oldResult['overall_score']
    && $newResult['final_level'] === $oldResult['final_level']
    && $newResult['configuration']['hash'] === $oldResult['configuration']['hash'],
    'Legacy frozen retry retains old input, configuration and classification after baseline publication');
$simulatedStart = $now->modify('-1 minute')->format('Y-m-d H:i:s.u');
$db->prepare('UPDATE vessel_risk_config_versions SET effective_to=? WHERE id=8')->execute([$simulatedStart]);
$db->prepare('UPDATE vessel_risk_config_versions SET effective_from=?,published_at=? WHERE id=?')
    ->execute([$simulatedStart,$simulatedStart,$id]);
$token = bin2hex(random_bytes(16));
$q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
    remark,vessel_risk_revision,vessel_risk_reference_at)
    VALUES (NULL,'TEST: unidentified','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00','TEST: cold start identity',?,NOW(6))");
$q->execute([$token]);
$unknownId = (int)$db->lastInsertId();
(new VesselRiskAssessmentV2Service($db))->startAfterCommit($unknownId, 1000101);
$q = $db->prepare('SELECT s.assessment_status,a.vessel_master_id,a.result_json FROM vessel_risk_status s
    JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=?');
$q->execute([$unknownId]);
$unknown = $q->fetch();
$unknownResult = json_decode($unknown['result_json'] ?? 'null', true, 512, JSON_THROW_ON_ERROR);
$check($unknown && $unknown['assessment_status'] === 'READY' && $unknown['vessel_master_id'] === null
    && $unknownResult['final_level'] === 'INSUFFICIENT_DATA'
    && $unknownResult['parameters']['P01']['reason_code'] === 'VESSEL_IDENTITY_UNCONFIRMED'
    && $unknownResult['parameters']['P06']['level'] === null,
    'Unidentified vessel produces persisted N/A reasons and no fabricated identity');
$adapter = new VesselRiskSourceAdapter($db);
$blocked = $adapter->bundle($vessel, $reference);
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $check($blocked['parameters'][$code]['status'] === 'BLOCKED', "$code real source remains BLOCKED");
}
echo "PASS: configuration, model and assessment writes were isolated to temporary clone tables\n";
