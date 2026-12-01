<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_c01d57a4e621';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true) || VesselRiskFeature::LIVE_ENABLED) {
    throw new RuntimeException('Dedicated local clone with V2 Live OFF required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false]);
$db->exec("SET time_zone='+07:00'");
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Unexpected database.');
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
};
$vessel = (int) $db->query("SELECT m.vessel_id FROM pps_vessel_mapping m
    JOIN pps_port_calls pc ON pc.vessel_name=m.source_vessel_name
        AND COALESCE(pc.vessel_registration_no,'')=COALESCE(m.source_registration_no,'')
    JOIN pps_import_batches b ON b.id=pc.import_batch_id
    WHERE m.verified_at IS NOT NULL AND m.verified_by IS NOT NULL AND m.vessel_id IS NOT NULL
        AND b.status='COMPLETED' AND b.completed_at IS NOT NULL AND pc.berth_date<CURRENT_DATE()
    GROUP BY m.vessel_id ORDER BY m.vessel_id LIMIT 1")->fetchColumn();
if ($vessel < 1) throw new RuntimeException('Clone needs a verified mapping with PPS candidates.');
$db->beginTransaction();
try {
    $source = new VesselRiskPpsSource($db);
    $source->capture($vessel);
    $time = VesselRiskEvaluatorV2::time((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn() . 'Z');
    $unindexed = $source->parameters($vessel, $time);
    $check($unindexed['P08']['reason_code'] === 'PPS_INDEX_UNAVAILABLE'
        && $unindexed['P09']['reason_code'] === 'PPS_INDEX_UNAVAILABLE',
        'Unindexed clone PPS remains N/A without an unbounded live lookup');
} finally {
    $db->rollBack();
}
$mapping = $db->prepare("SELECT m.mapping_id,pc.id port_call_id,b.id batch_id FROM pps_vessel_mapping m
    JOIN pps_port_calls pc ON pc.vessel_name=m.source_vessel_name
        AND COALESCE(pc.vessel_registration_no,'')=COALESCE(m.source_registration_no,'')
    JOIN pps_import_batches b ON b.id=pc.import_batch_id
    WHERE m.vessel_id=? AND m.verified_at IS NOT NULL AND m.verified_by IS NOT NULL
        AND b.status='COMPLETED' AND b.completed_at IS NOT NULL AND pc.berth_date<CURRENT_DATE()
    ORDER BY pc.id LIMIT 1");
$mapping->execute([$vessel]);
$ids = $mapping->fetch();
foreach (['pps_vessel_mapping'=>'mapping_id','pps_port_calls'=>'id','pps_import_batches'=>'id'] as $table=>$key) {
    $stage = 'pps_test_copy_' . $table;
    $db->exec("CREATE TEMPORARY TABLE `$stage` LIKE `$table`");
    $q = $db->prepare("INSERT INTO `$stage` SELECT * FROM `$table` WHERE `$key`=?");
    $q->execute([$ids[$table === 'pps_vessel_mapping' ? 'mapping_id' : ($table === 'pps_port_calls' ? 'port_call_id' : 'batch_id')]]);
    $db->exec("CREATE TEMPORARY TABLE `$table` LIKE `$stage`");
    $db->exec("INSERT INTO `$table` SELECT * FROM `$stage`");
}
$db->exec('ALTER TABLE pps_vessel_mapping ADD INDEX pps_test_vessel (vessel_id)');
$db->exec('ALTER TABLE pps_port_calls ADD INDEX pps_test_name (vessel_name)');
$token = bin2hex(random_bytes(16));
$fixtureName = 'TEST: PPS SOURCE ' . bin2hex(random_bytes(5));
$q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
    remark,vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,?,'TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,?,NOW(6))");
$q->execute([$vessel, $fixtureName, $fixtureName, $token]);
$notification = (int) $db->lastInsertId();
(new VesselRiskAssessmentV2Service($db))->startAfterCommit($notification, 1000101);
$q = $db->prepare('SELECT s.assessment_status,s.failure_code,s.request_snapshot_json,a.result_json
    FROM vessel_risk_status s LEFT JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=?');
$q->execute([$notification]);
$row = $q->fetch();
if (!$row || $row['assessment_status'] !== 'READY') throw new RuntimeException('Assessment failed: ' . ($row['failure_code'] ?? 'missing'));
$snapshot = json_decode($row['request_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
$result = json_decode($row['result_json'], true, 512, JSON_THROW_ON_ERROR);
foreach (['P07'=>'COMPLETED_VOYAGE_CONTRACT_UNCONFIRMED', 'P08'=>'DATE_PRECISION_UNCONFIRMED',
    'P09'=>'DATE_PRECISION_UNCONFIRMED'] as $code => $reason) {
    $check($snapshot['bundle']['parameters'][$code] === ['status'=>'BLOCKED','reason_code'=>$reason]
        && $result['parameters'][$code]['level'] === null && $result['parameters'][$code]['reason_code'] === $reason,
        "$code indexed temporary PPS candidate safely freezes and persists N/A");
}
$q = $db->prepare('SELECT COUNT(*) FROM vessel_risk_assessment_parameters WHERE assessment_id=(SELECT assessment_id FROM vessel_risk_status WHERE notification_id=?)');
$q->execute([$notification]);
$check((int) $q->fetchColumn() === 9, 'All nine parameter results are persisted');
$saved = $row['request_snapshot_json'];
(new VesselRiskAssessmentV2Service($db))->attempt($notification, 1000101, $token);
$q = $db->prepare('SELECT request_snapshot_json FROM vessel_risk_status WHERE notification_id=?');
$q->execute([$notification]);
$check($q->fetchColumn() === $saved, 'Retry keeps the original frozen input');

$capture = static function () use ($db, $vessel): array {
    $db->beginTransaction();
    try {
        $source = new VesselRiskPpsSource($db);
        $source->capture($vessel);
        $time = VesselRiskEvaluatorV2::time((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn() . 'Z');
        return $source->parameters($vessel, $time);
    } finally {
        $db->rollBack();
    }
};
$baseline = $capture();
$check($baseline['P08']['reason_code'] === 'DATE_PRECISION_UNCONFIRMED', 'Date-only candidate is never promoted to a precise actual arrival');
$db->exec('UPDATE pps_port_calls SET berth_date=DATE_ADD(CURRENT_DATE(),INTERVAL 1 DAY)');
$futureEvent = $capture();
$check($futureEvent['P08']['reason_code'] === 'ARRIVAL_COVERAGE_FRESHNESS_UNCONFIRMED'
    && $futureEvent['P09']['reason_code'] === 'INTERVAL_BOUNDARY_AND_ARRIVAL_CONTRACT_UNCONFIRMED',
    'Future berth dates do not change the frozen N/A reason');
$db->exec('UPDATE pps_port_calls SET berth_date=DATE_SUB(CURRENT_DATE(),INTERVAL 1 DAY)');
$db->exec('UPDATE pps_vessel_mapping SET verified_at=DATE_ADD(NOW(),INTERVAL 1 DAY)');
$futureMapping = $capture();
$check($futureMapping['P08']['reason_code'] === 'ARRIVAL_COVERAGE_FRESHNESS_UNCONFIRMED', 'Mapping verified after T is not used');
$db->exec('UPDATE pps_vessel_mapping SET verified_at=DATE_SUB(NOW(),INTERVAL 1 DAY)');
$db->exec('UPDATE pps_import_batches SET completed_at=DATE_ADD(NOW(),INTERVAL 1 DAY)');
$futureBatch = $capture();
$check($futureBatch['P08']['reason_code'] === 'ARRIVAL_COVERAGE_FRESHNESS_UNCONFIRMED', 'Batch completed after T is not used');
$db->exec('DROP TEMPORARY TABLE pps_port_calls');
$db->exec('CREATE TEMPORARY TABLE pps_port_calls (id BIGINT, vessel_name VARCHAR(255), INDEX pps_test_name (vessel_name))');
$db->beginTransaction();
try {
    $adapter = new VesselRiskSourceAdapter($db);
    $adapter->prepareCurrent($vessel);
    $time = VesselRiskEvaluatorV2::time((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn() . 'Z');
    $unavailable = $adapter->preparedBundle($vessel, $time->format('Y-m-d H:i:s.u'));
    foreach (['P07','P08','P09'] as $code) {
        $check($unavailable['parameters'][$code] === ['status'=>'BLOCKED','reason_code'=>'SOURCE_SCHEMA_UNAVAILABLE'],
            "$code PPS schema failure is explicit N/A input");
    }
    $check($unavailable['parameters']['P01']['status'] === $snapshot['bundle']['parameters']['P01']['status'],
        'PPS schema failure does not alter P01 readiness');
} finally {
    $db->rollBack();
}
echo "PASS: PPS integration uses dedicated clone only; Live remains OFF\n";
