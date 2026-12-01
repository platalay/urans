<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true) || ($argv[1] ?? '') !== $name) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$db->exec("SET time_zone='+07:00'");
$guard = $db->query("SELECT COUNT(*) FROM notifications WHERE remark='TEST: SV-01 status persistence'");
if ((int) $guard->fetchColumn() !== 0) {
    throw new RuntimeException('Status-persistence fixtures already exist; do not duplicate them.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$create = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,
    vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'SV-01 status persistence','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',
        'TEST: SV-01 status persistence',REPLACE(UUID(),'-',''),NOW(6))");
foreach (['INSERT','UPDATE'] as $event) {
    $create->execute([$vessel]);
    $id = (int) $db->lastInsertId();
    $trigger = 'sv01_status_' . strtolower($event) . '_' . bin2hex(random_bytes(5));
    $db->exec("CREATE TRIGGER `$trigger` BEFORE $event ON vessel_risk_status FOR EACH ROW
        BEGIN IF NEW.notification_id=$id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST status persistence failure'; END IF; END");
    try {
        (new VesselRiskAssessmentV2Service($db))->startAfterCommit($id, null);
    } finally {
        $db->exec("DROP TRIGGER `$trigger`");
    }
    $q = $db->prepare('SELECT n.vessel_risk_revision,n.vessel_risk_reference_at,s.assessment_status,s.request_snapshot_json
        FROM notifications n LEFT JOIN vessel_risk_status s ON s.notification_id=n.id AND s.request_token=n.vessel_risk_revision
        WHERE n.id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    if (!$row || $row['vessel_risk_revision'] === null || $row['vessel_risk_reference_at'] === null
        || $row['request_snapshot_json'] !== null
        || ($event === 'INSERT' ? $row['assessment_status'] !== null : $row['assessment_status'] !== 'PENDING')) {
        throw new RuntimeException('Status persistence failure was not detectable for ' . $event);
    }
    echo "PASS: $event status persistence failure leaves committed Notification detectable\n";
}
