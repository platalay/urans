<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskConfigurationService.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskEvaluatorV2.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$published = (new VesselRiskConfigurationService($db))->effectiveAt(gmdate('Y-m-d\TH:i:s\Z'));
$defaults = VesselRiskConfiguration::defaults();
if (!$published || $published['hash'] !== VesselRiskConfiguration::hash($defaults)) {
    throw new RuntimeException('The effective clone configuration differs from the approved baseline under examination.');
}
$weights = array_column($defaults['parameters'], 'weight');
$bestNumerator = 0;
$bestDenominator = 1;
$search = static function (int $index, int $numerator, int $denominator) use (
    &$search, &$bestNumerator, &$bestDenominator, $weights
): void {
    if ($index === count($weights)) {
        if ($denominator >= 80 && $numerator < 50 * $denominator
            && $numerator * $bestDenominator > $bestNumerator * $denominator) {
            $bestNumerator = $numerator;
            $bestDenominator = $denominator;
        }
        return;
    }
    $search($index + 1, $numerator, $denominator);
    foreach ([0, 50, 100] as $score) {
        $search($index + 1, $numerator + $weights[$index] * $score, $denominator + $weights[$index]);
    }
};
$search(0, 0, 0);
if ($bestNumerator * 2 !== 95 * $bestDenominator) {
    throw new RuntimeException('Unexpected nearest score under published configuration.');
}
echo "PASS: published baseline nearest score below 50 with coverage >=80 is 47.5, not 49.999999\n";

$fixture = $defaults;
foreach ($fixture['parameters'] as $code => &$parameter) {
    $parameter['weight'] = $code === 'P01' ? 0.01 : ($code === 'P02' ? 19.99 : ($code <= 'P06' ? 20 : 0));
    $parameter['score_low'] = $code === 'P01' ? 49.99 : 50;
    $parameter['score_medium'] = 75;
}
unset($parameter);
if (VesselRiskConfiguration::validate($fixture) !== []) {
    throw new RuntimeException('Proposed synthetic configuration is invalid.');
}
$coverage = ['confirmed'=>true, 'evidence_id'=>'TEST:W08', 'from'=>'2024-01-01 00:00:00',
    'to'=>'2026-12-02 00:00:00', 'known_at'=>'2026-11-30 00:00:00'];
$bundle = ['vessel_id'=>1, 'reference_at'=>'2026-12-01 09:00:00', 'mode'=>'STRICT_PIT', 'parameters'=>[]];
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $bundle['parameters'][$code] = ['status'=>'READY','contract_confirmed'=>true,'coverage'=>$coverage,'events'=>[]];
}
$result = VesselRiskEvaluatorV2::evaluate($fixture, $bundle);
if (abs($result['overall_score'] - 49.999999) > 0.00000000001
    || number_format($result['overall_score'], 2, '.', '') !== '50.00'
    || $result['score_level'] !== 'MEDIUM' || $result['final_level'] !== 'MEDIUM'
    || $result['final_rule_reason'] !== 'SCORE_LEVEL'
    || $result['weighted_coverage'] != 100 || $result['weighted_numerator'] != 4999.9999
    || $result['available_weight'] != 100) {
    throw new RuntimeException('Proposed W-08 synthetic vector failed.');
}
echo "PASS: synthetic valid configuration yields raw 49.999999, display 50.00 and MEDIUM at threshold 50\n";

if (($argv[2] ?? '') !== '--persist') {
    exit(0);
}
$reason = 'TEST: W-08 approved vector reason 20261201';
$guard = $db->prepare('SELECT COUNT(*) FROM notifications WHERE remark=?');
$guard->execute([$reason]);
$auditGuard = $db->prepare('SELECT COUNT(*) FROM audit_logs WHERE description=?');
$auditGuard->execute([$reason]);
if ((int) $guard->fetchColumn() !== 0 || (int) $auditGuard->fetchColumn() !== 0) {
    throw new RuntimeException('W-08 approved vector fixture already exists; do not duplicate it.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$bundle['vessel_id'] = $vessel;
$configurations = new VesselRiskConfigurationService($db);
$draftId = $configurations->createDraft($fixture, 1000101, $reason);
$configuration = $configurations->getVersion($draftId);
$insert = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,
    vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'TEST: W-08 approved','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
$insert->execute([$vessel, $reason]);
$id = (int) $db->lastInsertId();
$query = $db->prepare('SELECT vessel_risk_revision FROM notifications WHERE id=?');
$query->execute([$id]);
$token = (string) $query->fetchColumn();
$frozen = ['notification'=>['id'=>$id, 'vessel_master_id'=>$vessel], 'request_token'=>$token,
    'configuration'=>$configuration, 'bundle'=>$bundle];
$json = json_encode($frozen, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$insert = $db->prepare("INSERT INTO vessel_risk_status
    (notification_id,request_token,assessment_status,assessment_reference_at,configuration_version_id,engine_version,
     request_snapshot_json,request_hash,updated_at)
    VALUES (?,?,'PENDING',?,?,?,?,?,NOW())");
$insert->execute([$id,$token,$bundle['reference_at'],$draftId,VesselRiskConfiguration::ENGINE,$json,hash('sha256',$json)]);
(new VesselRiskAssessmentV2Service($db))->attempt($id, 1000101, $token);
$query = $db->prepare('SELECT s.assessment_status,a.overall_score,a.final_level,a.result_json
    FROM vessel_risk_status s JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=?');
$query->execute([$id]);
$stored = $query->fetch(PDO::FETCH_ASSOC);
$snapshot = $stored ? json_decode($stored['result_json'], true, 512, JSON_THROW_ON_ERROR) : null;
if (!$stored || $stored['assessment_status'] !== 'READY' || $stored['final_level'] !== 'MEDIUM'
    || abs((float) $stored['overall_score'] - 49.999999) > 0.00000000001
    || $snapshot['score_level'] !== 'MEDIUM' || $snapshot['final_rule_reason'] !== 'SCORE_LEVEL'
    || $snapshot['overall_score'] >= 50
    || abs($snapshot['weighted_numerator'] - 4999.9999) > 0.00000001
    || $snapshot['available_weight'] != 100 || $snapshot['configuration']['id'] !== $draftId
    || $snapshot['configuration']['payload']['final_high_start'] != 50) {
    throw new RuntimeException('Approved W-08 persisted snapshot mismatch.');
}
echo "PASS: approved W-08 persisted raw score, numerator, denominator, cutoff, reason and MEDIUM\n";
echo "W-08 approved fixture: notification=$id draft=$draftId\n";
