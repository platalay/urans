<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$originalZone = date_default_timezone_get();
try {
    foreach ([['+00:00','UTC'], ['+09:00','America/New_York'], ['+07:00','Asia/Bangkok']] as [$dbZone, $phpZone]) {
        $db->exec("SET time_zone='$dbZone'");
        date_default_timezone_set($phpZone);
        $reason = 'TEST: PIT-04 clock ' . bin2hex(random_bytes(6));
        $insert = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
            remark,vessel_risk_revision,vessel_risk_reference_at)
            VALUES (?,'TEST: PIT-04','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
        $insert->execute([$vessel,$reason]);
        $id = (int) $db->lastInsertId();
        $before = new DateTimeImmutable($db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), new DateTimeZone('UTC'));
        (new VesselRiskAssessmentV2Service($db))->startAfterCommit($id, null);
        $after = new DateTimeImmutable($db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), new DateTimeZone('UTC'));
        $query = $db->prepare('SELECT s.assessment_status,s.assessment_reference_at,s.request_snapshot_json,a.result_json
            FROM vessel_risk_status s LEFT JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=?');
        $query->execute([$id]);
        $row = $query->fetch();
        if (!$row || $row['assessment_status'] !== 'READY') {
            throw new RuntimeException("PIT-04 assessment failed for $dbZone/$phpZone.");
        }
        $snapshot = json_decode($row['request_snapshot_json'], true, 512, JSON_THROW_ON_ERROR);
        $result = json_decode($row['result_json'], true, 512, JSON_THROW_ON_ERROR);
        $t = VesselRiskEvaluatorV2::time($row['assessment_reference_at']);
        $assessed = VesselRiskEvaluatorV2::time($result['assessed_at']);
        $effective = (new VesselRiskConfigurationService($db))->effectiveAt($t->format('Y-m-d\TH:i:s.uP'));
        if ($t < $before || $t > $after || $assessed < $before || $assessed > $after
            || VesselRiskEvaluatorV2::time($snapshot['bundle']['reference_at']) != $t
            || !$effective || $snapshot['configuration']['id'] !== $effective['id']) {
            throw new RuntimeException("PIT-04 clock shifted for $dbZone/$phpZone: T="
                . $t->format(DATE_ATOM) . ', assessed=' . $assessed->format(DATE_ATOM)
                . ', actual=' . $before->format(DATE_ATOM));
        }
        echo "PASS: PIT-04 DB $dbZone / PHP $phpZone preserves T, snapshot and assessed instant; fixture $id\n";
    }
} finally {
    date_default_timezone_set($originalZone);
}
