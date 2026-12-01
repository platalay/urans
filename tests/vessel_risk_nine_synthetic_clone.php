<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function t(string $group, string $key): string { return $GLOBALS['nineStrings'][$key] ?? $key; }

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || VesselRiskFeature::LIVE_ENABLED) {
    throw new RuntimeException('Explicit local live-off clone required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$configuration = (new VesselRiskConfigurationService($db))->getVersion(8);
if ($configuration['status'] !== 'PUBLISHED') throw new RuntimeException('Published clone configuration required.');
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) throw new RuntimeException('Clone vessel required.');
foreach (['notifications', 'vessel_risk_status', 'vessel_risk_assessments',
    'vessel_risk_assessment_parameters', 'vessel_risk_assessment_audit_refs', 'audit_logs'] as $i => $table) {
    $stage = 'nine_synthetic_stage_' . $i;
    $db->exec("CREATE TEMPORARY TABLE `$stage` LIKE `$table`");
    $db->exec("CREATE TEMPORARY TABLE `$table` LIKE `$stage`");
}
$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) throw new RuntimeException($message);
    $checks++;
    echo "PASS: $message\n";
};
$time = VesselRiskEvaluatorV2::time((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn() . 'Z');
$reference = $time->format('Y-m-d H:i:s.u');
$format = static fn(DateTimeImmutable $date): string => $date->format('Y-m-d H:i:s.u');
$known = $format($time->modify('-1 day'));
$configuration['payload']['baseline_date'] = $time->modify('-2 months')->format('Y-m-d');
$configuration['hash'] = VesselRiskConfiguration::hash($configuration['payload']);
$ready = ['status' => 'READY', 'contract_confirmed' => true, 'events' => [],
    'history_check' => ['completed' => true, 'scope' => 'ALL_RECORDED_HISTORY',
        'reference_at' => $reference, 'current_state_checked' => true]];
$parameters = [];
foreach (['P01', 'P02', 'P03', 'P04', 'P05', 'P06'] as $code) $parameters[$code] = $ready;
$event = static fn(string $id, string $group, array $types, DateTimeImmutable $at): array => [
    'id' => $id, 'vessel_id' => $vessel, 'event_at' => $format($at), 'known_at' => $known,
    'source_revision' => 'TEST:revision', 'record_status' => 'ACTIVE', 'verified' => true,
    'group' => $group, 'event_types' => $types,
];
$denial = $event('TEST:denial', 'ADMINISTRATIVE_ACTION', ['PORT_ENTRY_DENIED'], $time->modify('-1 month'));
$parameters['P02']['events'] = [$denial];
$parameters['P03']['events'] = [$denial];
$parameters['P06']['events'] = [$event('TEST:abnormal', 'ABNORMAL_EVENT', [], $time->modify('-8 months'))];
foreach (['P04' => 'DETAINED', 'P05' => 'REVOKED_NO_VALID_REPLACEMENT'] as $code => $status) {
    $parameters[$code]['state'] = ['verified' => true, 'confirmed_current' => true, 'vessel_id' => $vessel,
        'evidence_id' => 'TEST:state', 'source_id' => 'TEST:order', 'source_revision' => 'TEST:revision',
        'known_at' => $known, 'valid_from' => $format($time->modify('-2 years')),
        'valid_to' => $format($time->modify('+1 year')), 'status' => $status];
}
$coverage = ['confirmed' => true, 'evidence_id' => 'TEST:coverage',
    'known_at' => $known, 'from' => $format($time->modify('-2 years')), 'to' => $format($time->modify('+1 day'))];
$voyages = [];
for ($i = 0; $i < 10; $i++) {
    $start = $time->modify('-' . (20 + 15 * $i) . ' days');
    $voyages[] = ['id' => 'TEST:voyage' . $i, 'vessel_id' => $vessel, 'source_revision' => 'TEST:revision',
        'start_at' => $format($start), 'completed_at' => $format($start->modify('+1 day')),
        'known_at' => $known, 'completed' => true, 'quantity_confirmed' => true, 'quantity_kg' => 100];
}
$start = $time->modify('-4 days');
$voyages[] = ['id' => 'TEST:target', 'vessel_id' => $vessel, 'source_revision' => 'TEST:revision',
    'start_at' => $format($start), 'completed_at' => $format($start->modify('+1 day')),
    'known_at' => $known, 'completed' => true, 'quantity_confirmed' => true, 'quantity_kg' => 100];
$parameters['P07'] = ['status' => 'READY', 'contract_confirmed' => true, 'coverage' => $coverage, 'voyages' => $voyages];
$entries = [];
for ($days = 370; $days >= 10; $days -= 10) {
    $entries[] = ['id' => 'TEST:entry' . $days, 'vessel_id' => $vessel, 'source_revision' => 'TEST:revision',
        'actual' => true, 'cancelled' => false, 'event_at' => $format($time->modify("-$days days")),
        'known_at' => $known, 'precision' => 'SECOND'];
}
foreach (['P08', 'P09'] as $code) {
    $parameters[$code] = ['status' => 'READY', 'contract_confirmed' => true, 'coverage' => $coverage, 'entries' => $entries];
}
$bundle = ['vessel_id' => $vessel, 'reference_at' => $reference, 'mode' => 'STRICT_PIT',
    'parameters' => $parameters, 'limitations' => ['TEST_SYNTHETIC_INPUT_NOT_SOURCE_VERIFICATION']];
$save = static function (array $input) use ($db, $vessel, $reference, $configuration): array {
    $token = bin2hex(random_bytes(16));
    $q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
        remark,vessel_risk_revision,vessel_risk_reference_at)
        VALUES (?,'TEST: nine synthetic','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00','TEST: temporary only',?,NOW(6))");
    $q->execute([$vessel, $token]);
    $id = (int) $db->lastInsertId();
    $snapshot = ['notification' => ['id' => $id, 'vessel_master_id' => $vessel], 'request_token' => $token,
        'configuration' => $configuration, 'bundle' => $input];
    $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $q = $db->prepare("INSERT INTO vessel_risk_status(notification_id,request_token,assessment_status,assessment_reference_at,
        configuration_version_id,engine_version,request_snapshot_json,request_hash,updated_at)
        VALUES (?,?,'PENDING',?,?,?,?,?,NOW())");
    $q->execute([$id, $token, $reference, $configuration['id'], VesselRiskConfiguration::ENGINE, $json, hash('sha256', $json)]);
    $result = (new VesselRiskAssessmentV2Service($db))->assessAndStore($id, null, $token);
    if ($result === null) throw new RuntimeException('Synthetic assessment was not stored.');
    $q = $db->prepare('SELECT id,result_json FROM vessel_risk_assessments WHERE notification_id=?');
    $q->execute([$id]);
    return [$q->fetch(), $result];
};
[$stored, $result] = $save($bundle);
$expected = ['P01' => 'LOW', 'P02' => 'LOW', 'P03' => 'HIGH', 'P04' => 'HIGH', 'P05' => 'HIGH',
    'P06' => 'MEDIUM', 'P07' => 'LOW', 'P08' => 'LOW', 'P09' => 'LOW'];
foreach ($expected as $code => $level) {
    $check($result['parameters'][$code]['level'] === $level, "$code synthetic result is $level");
}
$check($result['parameters']['P01']['reason_code'] === 'NO_RECORDED_HISTORY'
    && $result['parameters']['P02']['history_count'] === 0 && $result['parameters']['P03']['history_count'] === 1,
    'Empty confirmed history is LOW and the shared denial is excluded from P02');
$check($result['final_level'] === 'HIGH' && count($result['override_reasons']) === 2,
    'Both synthetic mandatory overrides are retained');
$q = $db->prepare('SELECT COUNT(*) FROM vessel_risk_assessment_parameters WHERE assessment_id=?');
$q->execute([$stored['id']]);
$check((int) $q->fetchColumn() === 9
    && json_decode($stored['result_json'], true, 512, JSON_THROW_ON_ERROR)['parameters']
        === json_decode(json_encode($result['parameters'], JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR),
    'All nine synthetic results are persisted in the temporary clone tables');
foreach (['th', 'en'] as $lang) {
    $GLOBALS['nineStrings'] = require dirname(__DIR__) . '\\private\\lang\\' . $lang . '\\vessel_risk_configuration.php';
    $vessel_risk = $result;
    ob_start();
    require dirname(__DIR__) . '\\private\\shared\\vessel_risk_v2_panel.php';
    $html = ob_get_clean();
    foreach (array_keys($expected) as $code) {
        if (!str_contains($html, $code . ' — ' . $GLOBALS['nineStrings'][strtolower($code)])) {
            throw new RuntimeException("$lang missing $code");
        }
    }
    $check(str_contains($html, $GLOBALS['nineStrings']['reason_no_recorded_history'])
        && str_contains($html, $GLOBALS['nineStrings']['low_warning'])
        && str_contains($html, $configuration['payload']['baseline_date']),
        "$lang result panel shows all nine parameters, baseline, no-history reason and warning");
}
$updated = $bundle;
$updated['parameters']['P01']['events'] = [$event('TEST:legal', 'LEGAL_VIOLATION', [], $time->modify('-1 month'))];
[, $later] = $save($updated);
$q = $db->prepare('SELECT result_json FROM vessel_risk_assessments WHERE id=?');
$q->execute([$stored['id']]);
$check($later['parameters']['P01']['level'] === 'HIGH' && $q->fetchColumn() === $stored['result_json'],
    'A later synthetic assessment leaves the previous persisted result unchanged');
$normal = (new VesselRiskSourceAdapter($db))->bundle($vessel, $reference);
$check($normal['parameters']['P01']['reason_code'] === 'EVENT_ADMISSIBILITY_UNCONFIRMED'
    && $normal['parameters']['P05']['reason_code'] === 'LICENSE_LIFECYCLE_UNCONFIRMED',
    'Readable schema alone does not make real sources READY');
$db->exec('CREATE TEMPORARY TABLE vessel_compliance_records (id BIGINT)');
try {
    $unreadable = (new VesselRiskSourceAdapter($db))->bundle($vessel, $reference);
    foreach (['P01', 'P02', 'P03', 'P04', 'P05', 'P06'] as $code) {
        $check($unreadable['parameters'][$code] === ['status' => 'BLOCKED', 'reason_code' => 'SOURCE_SCHEMA_UNAVAILABLE'],
            "$code reports unavailable compliance schema as N/A input");
    }
    $check($unreadable['parameters']['P07'] === $normal['parameters']['P07'],
        'Compliance schema failure does not alter P07 source readiness');
    $q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
        remark,vessel_risk_revision,vessel_risk_reference_at)
        VALUES (?,'TEST: unavailable schema','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00','TEST: temporary only',?,NOW(6))");
    $q->execute([$vessel, bin2hex(random_bytes(16))]);
    $id = (int) $db->lastInsertId();
    (new VesselRiskAssessmentV2Service($db))->startAfterCommit($id, null);
    $q = $db->prepare('SELECT s.assessment_status,a.result_json FROM vessel_risk_status s
        JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    $unavailableResult = json_decode($row['result_json'] ?? 'null', true, 512, JSON_THROW_ON_ERROR);
    $check($row && $row['assessment_status'] === 'READY'
        && $unavailableResult['parameters']['P01']['level'] === null
        && $unavailableResult['parameters']['P01']['reason_code'] === 'SOURCE_SCHEMA_UNAVAILABLE'
        && $unavailableResult['final_level'] === 'INSUFFICIENT_DATA',
        'Schema failure persists an explicit N/A result when assessment storage remains available');
} finally {
    $db->exec('DROP TEMPORARY TABLE vessel_compliance_records');
}
$db->exec('CREATE TEMPORARY TABLE vessel_licenses (id BIGINT)');
try {
    $unreadable = (new VesselRiskSourceAdapter($db))->bundle($vessel, $reference);
    $check($unreadable['parameters']['P05'] === ['status' => 'BLOCKED', 'reason_code' => 'SOURCE_SCHEMA_UNAVAILABLE']
        && $unreadable['parameters']['P01'] === $normal['parameters']['P01'],
        'License schema failure is reported for P05 without changing P01');
} finally {
    $db->exec('DROP TEMPORARY TABLE vessel_licenses');
}
foreach (['th', 'en'] as $lang) {
    $GLOBALS['nineStrings'] = require dirname(__DIR__) . '\\private\\lang\\' . $lang . '\\vessel_risk_configuration.php';
    $check(vessel_risk_reason_label('SOURCE_SCHEMA_UNAVAILABLE') === $GLOBALS['nineStrings']['reason_source_schema_unavailable'],
        "$lang source schema error is localized");
    $vessel_risk = $unavailableResult;
    ob_start();
    require dirname(__DIR__) . '\\private\\shared\\vessel_risk_v2_panel.php';
    $html = ob_get_clean();
    $check(str_contains($html, $GLOBALS['nineStrings']['reason_source_schema_unavailable'])
        && !str_contains($html, 'SOURCE_SCHEMA_UNAVAILABLE'),
        "$lang persisted source schema failure renders as localized N/A");
}
$provider = new class implements VesselRiskInputProvider {
    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
    {
        $parameters = [];
        foreach (VesselRiskConfiguration::CODES as $code) {
            $parameters[$code] = ['status' => 'BLOCKED', 'reason_code' => 'SOURCE_CONTRACT_UNCONFIRMED'];
        }
        $parameters['P01'] = ['status' => 'READY', 'contract_confirmed' => true, 'events' => [],
            'history_check' => ['completed' => true, 'scope' => 'ALL_RECORDED_HISTORY', 'reference_at' => $referenceAt]];
        return ['vessel_id' => $vesselId, 'reference_at' => $referenceAt, 'mode' => $mode,
            'parameters' => $parameters, 'limitations' => ['TEST_SYNTHETIC_INPUT_NOT_SOURCE_VERIFICATION']];
    }
};
$q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
    remark,vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'TEST: ready gate','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00','TEST: temporary only',?,NOW(6))");
$q->execute([$vessel, bin2hex(random_bytes(16))]);
$id = (int) $db->lastInsertId();
(new VesselRiskAssessmentV2Service($db, $provider))->startAfterCommit($id, null);
$q = $db->prepare('SELECT assessment_status,failure_code,request_snapshot_json FROM vessel_risk_status WHERE notification_id=?');
$q->execute([$id]);
$row = $q->fetch();
$check($row && $row['assessment_status'] === 'FAILED' && $row['failure_code'] === 'SOURCE_SNAPSHOT_UNCONFIRMED'
    && $row['request_snapshot_json'] === null, 'Current production gate still rejects even synthetic READY input');
echo "PASS: synthetic frozen fixture bypassed the production freeze gate; source readiness was not tested\n";
