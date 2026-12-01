<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$connect = static function () use ($name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected database.');
    }
    $db->exec("SET time_zone='+07:00'");
    return $db;
};
$db = $connect();
$writer = $connect();
$later = $connect();
$table = 'sv_pit03_' . bin2hex(random_bytes(6));
$created = false;
try {
    $db->exec("CREATE TABLE `$table` (id INT NOT NULL PRIMARY KEY, evidence VARCHAR(40) NOT NULL) ENGINE=InnoDB");
    $created = true;
    $writer->beginTransaction();
    $writer->exec("INSERT INTO `$table` VALUES (1,'TEST:UNCOMMITTED')");
    $later->exec("INSERT INTO `$table` VALUES (2,'TEST:COMMITTED')");
    $rows = $db->query("SELECT id,evidence FROM `$table` ORDER BY id")->fetchAll();
    if (count($rows) !== 1 || (int) $rows[0]['id'] !== 2
        || (int) $db->query("SELECT MAX(id) FROM `$table`")->fetchColumn() !== 2) {
        throw new RuntimeException('PIT-03 requires a visible higher ID and uncommitted lower ID.');
    }
    $vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
    if ($vessel < 1) {
        throw new RuntimeException('Clone vessel required.');
    }
    $remark = 'TEST: PIT-03 ' . $table;
    $insert = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
        remark,vessel_risk_revision,vessel_risk_reference_at)
        VALUES (?,'TEST: PIT-03','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
    $insert->execute([$vessel,$remark]);
    $notification = (int) $db->lastInsertId();
    (new VesselRiskAssessmentV2Service($db))->startAfterCommit($notification, null);
    $query = $db->prepare('SELECT assessment_status,assessment_reference_at,request_snapshot_json,request_hash
        FROM vessel_risk_status WHERE notification_id=?');
    $query->execute([$notification]);
    $before = $query->fetch();
    if (!$before || $before['assessment_status'] !== 'READY' || !$before['request_snapshot_json']
        || !hash_equals($before['request_hash'], hash('sha256', $before['request_snapshot_json']))) {
        throw new RuntimeException('A valid frozen strict snapshot is required.');
    }
    $snapshot = json_decode($before['request_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
    foreach ($snapshot['bundle']['parameters'] as $parameter) {
        $keys = array_keys($parameter);
        sort($keys);
        if ($keys !== ['reason_code','status'] || $parameter['status'] !== 'BLOCKED') {
            throw new RuntimeException('Unexpected source data in strict frozen snapshot.');
        }
    }
    $writer->commit();
    $query->execute([$notification]);
    $after = $query->fetch();
    if ($after['request_snapshot_json'] !== $before['request_snapshot_json']
        || $after['request_hash'] !== $before['request_hash']
        || $after['assessment_reference_at'] !== $before['assessment_reference_at']) {
        throw new RuntimeException('Committed later row changed the frozen input.');
    }
    echo "PASS: PIT-03 synthetic low ID is uncommitted at T while higher ID is visible\n";
    echo "PASS: strict snapshot contains only BLOCKED parameters and remains unchanged after commit\n";
    echo "Clone fixture notification: $notification\n";
} finally {
    if ($writer->inTransaction()) {
        $writer->rollBack();
    }
    if ($created) {
        $db->exec("DROP TABLE `$table`");
    }
}
