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
$guard = $db->query("SELECT COUNT(*) FROM notifications WHERE remark='TEST: SV-01 source safety'");
if ((int) $guard->fetchColumn() !== 0) {
    throw new RuntimeException('Source-safety fixtures already exist; do not duplicate them.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$create = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,
    vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'SV-01 source safety','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00','TEST: SV-01 source safety',REPLACE(UUID(),'-',''),NOW(6))");
$state = $db->prepare('SELECT s.assessment_status,s.failure_code,s.request_snapshot_json
    FROM notifications n LEFT JOIN vessel_risk_status s ON s.notification_id=n.id AND s.request_token=n.vessel_risk_revision
    WHERE n.id=?');
foreach (['blocked','future','current_voyage'] as $scenario) {
    $create->execute([$vessel]);
    $id = (int) $db->lastInsertId();
    $provider = new class($db, $scenario) implements VesselRiskInputProvider {
        public function __construct(private PDO $db, private string $scenario) {}
        public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
        {
            $bundle = (new VesselRiskSourceAdapter($this->db))->bundle($vesselId, $referenceAt, $mode);
            if ($this->scenario === 'future') {
                $bundle['parameters']['P01'] = ['status'=>'READY','events'=>[
                    ['known_at'=>VesselRiskEvaluatorV2::time($referenceAt)->modify('+1 second')->format(DATE_ATOM)],
                ]];
            } elseif ($this->scenario === 'current_voyage') {
                $bundle['parameters']['P07']['voyages'] = [['id'=>'TEST:CURRENT']];
            }
            return $bundle;
        }
    };
    (new VesselRiskAssessmentV2Service($db, $provider))->startAfterCommit($id, null);
    $state->execute([$id]);
    $row = $state->fetch();
    if (!$row || ($scenario === 'blocked'
        ? $row['assessment_status'] !== 'READY' || $row['request_snapshot_json'] === null
        : $row['assessment_status'] !== 'FAILED' || $row['failure_code'] !== 'SOURCE_SNAPSHOT_UNCONFIRMED'
            || $row['request_snapshot_json'] !== null)) {
        throw new RuntimeException('Source safety failed for ' . $scenario);
    }
    echo "PASS: $scenario source safety\n";
}
