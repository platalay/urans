<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost','127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$reason = 'TEST: AUD-03 typed assessment audit reference';
$guard = $db->prepare('SELECT COUNT(*) FROM notifications WHERE remark=?');
$guard->execute([$reason]);
if ((int) $guard->fetchColumn() !== 0) {
    throw new RuntimeException('AUD-03 fixture already exists; do not duplicate it.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$insert = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
    remark,vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'TEST: AUD-03','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
$insert->execute([$vessel,$reason]);
$id = (int) $db->lastInsertId();
(new VesselRiskAssessmentV2Service($db))->startAfterCommit($id,1000101);
$query = $db->prepare("SELECT s.assessment_status,s.assessment_id,a.id AS audit_id,r.assessment_id AS referenced_id
    FROM vessel_risk_status s JOIN audit_logs a ON a.action='VESSEL_RISK_V2_ASSESSED'
    AND JSON_UNQUOTE(JSON_EXTRACT(a.description,'$.notification_id'))=?
    JOIN vessel_risk_assessment_audit_refs r ON r.audit_log_id=a.id WHERE s.notification_id=?");
$query->execute([$id,$id]);
$rows = $query->fetchAll();
if (count($rows) !== 1 || $rows[0]['assessment_status'] !== 'READY'
    || (string) $rows[0]['assessment_id'] !== (string) $rows[0]['referenced_id']) {
    throw new RuntimeException('Real clone assessment and typed audit reference do not agree.');
}
echo "PASS: clone assessment, audit header and typed FK reference committed together; notification=$id\n";
