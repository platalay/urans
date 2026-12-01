<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost','127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$connect = static function () use ($name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected database.');
    }
    return $db;
};
$db = $connect();
$observer = $connect();
$find = $db->prepare('SELECT n.id,s.request_token,s.assessment_id FROM notifications n
    JOIN vessel_risk_status s ON s.notification_id=n.id WHERE n.remark=? AND s.assessment_status=\'READY\'');
$find->execute(['TEST: W-08 approved vector 20261201']);
$fixture = $find->fetch();
if (!$fixture) {
    throw new RuntimeException('Existing W-08 frozen fixture required.');
}
$id = (int) $fixture['id'];
$db->exec('CREATE TEMPORARY TABLE sv_aud03_status LIKE vessel_risk_status');
$copy = $db->prepare('INSERT INTO sv_aud03_status SELECT * FROM vessel_risk_status WHERE notification_id=?');
$copy->execute([$id]);
foreach (['vessel_risk_status','vessel_risk_assessments','vessel_risk_assessment_parameters','audit_logs','vessel_risk_assessment_audit_refs'] as $table) {
    $staging = $table === 'vessel_risk_status' ? 'sv_aud03_status' : 'sv_aud03_' . $table;
    if ($table !== 'vessel_risk_status') {
        $db->exec("CREATE TEMPORARY TABLE `$staging` LIKE `$table`");
    }
    $db->exec("CREATE TEMPORARY TABLE `$table` LIKE `$staging`");
}
$db->exec('INSERT INTO vessel_risk_status SELECT * FROM sv_aud03_status');
$db->exec("UPDATE vessel_risk_status SET assessment_status='PENDING',assessment_id=NULL");
$db->exec('ALTER TABLE vessel_risk_assessments AUTO_INCREMENT=2147483648');
$result = (new VesselRiskAssessmentV2Service($db))->assessAndStore($id, 1000101, $fixture['request_token']);
$row = $db->query("SELECT a.id,l.record_id,l.description,s.assessment_status,s.assessment_id,r.assessment_id AS audit_assessment_id
    FROM vessel_risk_assessments a
    JOIN audit_logs l ON l.action='VESSEL_RISK_V2_ASSESSED'
    JOIN vessel_risk_assessment_audit_refs r ON r.audit_log_id=l.id
    JOIN vessel_risk_status s ON s.notification_id=a.notification_id")->fetch();
$details = $row ? json_decode($row['description'], true, 512, JSON_THROW_ON_ERROR) : null;
if (!$result || !$row || (string) $row['id'] !== '2147483648' || $row['record_id'] !== null
    || $details['assessment_id'] !== '2147483648' || $row['assessment_status'] !== 'READY'
    || (string) $row['assessment_id'] !== '2147483648'
    || (string) $row['audit_assessment_id'] !== '2147483648'
    || (int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessment_parameters')->fetchColumn() !== 9) {
    throw new RuntimeException('AUD-03 BIGINT typed-reference assessment failed.');
}
$q = $observer->prepare('SELECT assessment_id FROM vessel_risk_status WHERE notification_id=?');
$q->execute([$id]);
if ((string) $q->fetchColumn() !== (string) $fixture['assessment_id']) {
    throw new RuntimeException('Temporary test changed permanent clone status.');
}
echo "PASS: AUD-03 assessment 2147483648 persists in temporary clone tables; audit uses null INT and typed BIGINT reference\n";
$db->exec("UPDATE vessel_risk_status SET assessment_status='PENDING',assessment_id=NULL");
$db->exec('ALTER TABLE audit_logs AUTO_INCREMENT=12345');
$db->exec('INSERT INTO vessel_risk_assessment_audit_refs (audit_log_id,assessment_id) VALUES (12345,2147483648)');
try {
    (new VesselRiskAssessmentV2Service($db))->assessAndStore($id, 1000101, $fixture['request_token']);
    throw new LogicException('Duplicate typed audit reference unexpectedly succeeded.');
} catch (PDOException $e) {
    if ((string) $e->getCode() !== '23000') {
        throw $e;
    }
}
if ((int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn() !== 1
    || (int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessment_parameters')->fetchColumn() !== 9
    || (int) $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() !== 1
    || $db->query('SELECT assessment_status FROM vessel_risk_status')->fetchColumn() !== 'PENDING') {
    throw new RuntimeException('Failed audit reference did not roll back assessment and audit.');
}
echo "PASS: typed audit-reference failure rolls back assessment, details and audit\n";
echo "PASS: permanent clone status and auto-increment are not changed by temporary tables\n";
