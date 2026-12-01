<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskEvaluatorV2.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};
$time = new DateTimeImmutable('2026-12-01 09:00:00', new DateTimeZone('Asia/Bangkok'));
$coverage = ['confirmed'=>true, 'evidence_id'=>'TEST:W-COVERAGE', 'from'=>'2024-01-01 00:00:00',
    'to'=>'2026-12-02 00:00:00', 'known_at'=>'2026-11-30 00:00:00'];
$ready = ['status'=>'READY', 'contract_confirmed'=>true, 'coverage'=>$coverage];
$bundle = ['vessel_id'=>1, 'reference_at'=>$time->format('Y-m-d H:i:s'), 'mode'=>'STRICT_PIT', 'parameters'=>[]];
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $bundle['parameters'][$code] = $ready + ['events'=>[]];
}
$voyages = [];
for ($i = 0; $i < 10; $i++) {
    $start = (new DateTimeImmutable('2026-01-01 00:00:00'))->modify('+' . ($i * 10) . ' days');
    $voyages[] = ['id'=>'TEST:W-V' . $i, 'vessel_id'=>1, 'source_revision'=>'TEST:1',
        'start_at'=>$start->format('Y-m-d H:i:s'), 'completed_at'=>$start->modify('+1 day')->format('Y-m-d H:i:s'),
        'known_at'=>'2026-11-30 00:00:00', 'completed'=>true, 'quantity_confirmed'=>true, 'quantity_kg'=>100];
}
$voyages[] = ['id'=>'TEST:W-TARGET', 'vessel_id'=>1, 'source_revision'=>'TEST:1',
    'start_at'=>'2026-11-01 00:00:00', 'completed_at'=>'2026-11-02 00:00:00',
    'known_at'=>'2026-11-30 00:00:00', 'completed'=>true, 'quantity_confirmed'=>true, 'quantity_kg'=>100];
$bundle['parameters']['P07'] = $ready + ['voyages'=>$voyages];
$entries = [];
for ($i = 0; $i < 42; $i++) {
    $at = $time->modify('-' . (419 - $i * 10) . ' days');
    $entries[] = ['id'=>'TEST:W-E' . $i, 'vessel_id'=>1, 'source_revision'=>'TEST:1',
        'actual'=>true, 'cancelled'=>false, 'event_at'=>$at->format('Y-m-d H:i:s'),
        'known_at'=>'2026-11-30 00:00:00', 'precision'=>'SECOND'];
}
foreach (['P08','P09'] as $code) {
    $bundle['parameters'][$code] = $ready + ['entries'=>$entries];
}
$config = VesselRiskConfiguration::defaults();
$mediumBundle = $bundle;
$eventTypes = ['P03'=>'PORT_ENTRY_DENIED','P04'=>'VESSEL_DETAINED','P05'=>'LICENSE_REVOKED'];
$groups = ['P01'=>'LEGAL_VIOLATION','P02'=>'ADMINISTRATIVE_ACTION','P06'=>'ABNORMAL_EVENT'];
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $mediumBundle['parameters'][$code]['events'] = [[
        'id'=>'TEST:W-MEDIUM-' . $code, 'vessel_id'=>1, 'event_at'=>'2026-03-01 00:00:00',
        'known_at'=>'2026-11-30 00:00:00', 'source_revision'=>'TEST:1', 'record_status'=>'ACTIVE',
        'verified'=>true, 'group'=>$groups[$code] ?? 'ADMINISTRATIVE_ACTION',
        'event_types'=>isset($eventTypes[$code]) ? [$eventTypes[$code]] : [],
    ]];
}
$mediumBundle['parameters']['P04']['state'] = [
    'verified'=>true, 'confirmed_current'=>true, 'vessel_id'=>1, 'evidence_id'=>'TEST:W-RELEASE',
    'source_id'=>'TEST:W-RELEASE-ORDER', 'source_revision'=>'TEST:1', 'known_at'=>'2026-11-30 00:00:00',
    'valid_from'=>'2026-04-01 00:00:00', 'valid_to'=>'2026-12-02 00:00:00', 'status'=>'RELEASED',
];
$mediumBundle['parameters']['P07']['voyages'][10]['quantity_kg'] = 140;
foreach ([2,4,6,8] as $days) {
    $mediumBundle['parameters']['P08']['entries'][] = [
        'id'=>'TEST:W-P08-EXTRA-' . $days, 'vessel_id'=>1, 'source_revision'=>'TEST:1',
        'actual'=>true, 'cancelled'=>false, 'event_at'=>$time->modify("-$days days")->format('Y-m-d H:i:s'),
        'known_at'=>'2026-11-30 00:00:00', 'precision'=>'SECOND',
    ];
}
$mediumBundle['parameters']['P09']['entries'][41]['event_at'] = $time->modify('-3 days')->format('Y-m-d H:i:s');
$all = VesselRiskEvaluatorV2::evaluate($config, $mediumBundle);
$check($all['available_parameters'] === 9 && $all['na_parameters'] === 0
    && $all['overall_score'] == 50 && $all['weighted_coverage'] == 100 && $all['final_level'] === 'HIGH'
    && count(array_filter($all['parameters'], static fn(array $p): bool => $p['level'] === 'MEDIUM' && $p['score'] === 50.0)) === 9
    && array_sum(array_column($all['parameters'], 'normalized_contribution')) == 50,
    'W-01: nine MEDIUM parameter scores 50 yield score 50, coverage 100 and HIGH using approved cutpoints');
$partial = ['vessel_id'=>1, 'reference_at'=>$bundle['reference_at'], 'mode'=>'STRICT_PIT', 'parameters'=>[]];
foreach (['P01'=>['LEGAL_VIOLATION','2026-11-01 00:00:00'],
          'P02'=>['ADMINISTRATIVE_ACTION','2026-03-01 00:00:00']] as $code => [$group, $date]) {
    $partial['parameters'][$code] = $ready + ['events'=>[[
        'id'=>'TEST:W-' . $code, 'vessel_id'=>1, 'event_at'=>$date, 'known_at'=>'2026-11-30 00:00:00',
        'source_revision'=>'TEST:1', 'record_status'=>'ACTIVE', 'verified'=>true, 'group'=>$group, 'event_types'=>[],
    ]]];
}
$result = VesselRiskEvaluatorV2::evaluate($config, $partial);
$check($result['overall_score'] == 80 && $result['weighted_numerator'] == 2000
    && $result['weighted_coverage'] == 25 && $result['available_parameters'] === 2
    && $result['na_parameters'] === 7 && $result['final_level'] === 'INSUFFICIENT_DATA',
    'W-01: partial P01=100 P02=50 yields score 80, coverage 25 and insufficient final');

$near = $config;
$near['final_medium_start'] = 50;
$near['final_high_start'] = 75;
$near['parameters']['P01']['weight'] = 0.01;
$near['parameters']['P02']['weight'] = 24.99;
foreach ($near['parameters'] as &$parameter) {
    $parameter['score_low'] = 75;
    $parameter['score_medium'] = 80;
}
unset($parameter);
$near['parameters']['P01']['score_low'] = 74.99;
$result = VesselRiskEvaluatorV2::evaluate($near, $bundle);
$snapshot = json_decode(json_encode($result, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
$check($result['available_parameters'] === 9 && abs($result['overall_score'] - 74.999999) < 0.00000000001
    && number_format($result['overall_score'], 2, '.', '') === '75.00'
    && $result['score_level'] === 'MEDIUM' && $result['final_level'] === 'MEDIUM'
    && abs($snapshot['weighted_numerator'] - 7499.9999) < 0.00000001 && $snapshot['available_weight'] == 100
    && $snapshot['score_level'] === 'MEDIUM' && $snapshot['overall_score'] < 75,
    'W-08: raw 74.999999 rounds to 75.00 in a two-decimal oracle, but snapshot retains MEDIUM and numerator/denominator');

if (($argv[2] ?? '') === '--vectors-only') {
    exit(0);
}
$reason = 'TEST: W-08 synthetic precision snapshot';
$guard = $db->prepare('SELECT COUNT(*) FROM notifications WHERE remark=?');
$guard->execute([$reason]);
$auditGuard = $db->prepare('SELECT COUNT(*) FROM audit_logs WHERE description=?');
$auditGuard->execute([$reason]);
if ((int) $guard->fetchColumn() !== 0 || (int) $auditGuard->fetchColumn() !== 0) {
    throw new RuntimeException('W-08 synthetic persistence fixture already exists; do not duplicate it.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$replaceVessel = static function (array $input) use (&$replaceVessel, $vessel): array {
    foreach ($input as $key => $value) {
        if ($key === 'vessel_id') {
            $input[$key] = $vessel;
        } elseif (is_array($value)) {
            $input[$key] = $replaceVessel($value);
        }
    }
    return $input;
};
$testBundle = $replaceVessel($bundle);
$configurations = new VesselRiskConfigurationService($db);
$draftId = $configurations->createDraft($near, 1000101, $reason);
$testConfiguration = $configurations->getVersion($draftId);
$insert = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,
    vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'TEST: W-08 synthetic','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
$insert->execute([$vessel, $reason]);
$id = (int) $db->lastInsertId();
$query = $db->prepare('SELECT vessel_risk_revision FROM notifications WHERE id=?');
$query->execute([$id]);
$token = (string) $query->fetchColumn();
$frozen = ['notification'=>['id'=>$id, 'vessel_master_id'=>$vessel], 'request_token'=>$token,
    'configuration'=>$testConfiguration, 'bundle'=>$testBundle];
$json = json_encode($frozen, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$insert = $db->prepare("INSERT INTO vessel_risk_status
    (notification_id,request_token,assessment_status,assessment_reference_at,configuration_version_id,engine_version,
     request_snapshot_json,request_hash,updated_at)
    VALUES (?,?,'PENDING',?,?,?,?,?,NOW())");
$insert->execute([$id,$token,$testBundle['reference_at'],$draftId,VesselRiskConfiguration::ENGINE,$json,hash('sha256',$json)]);
(new VesselRiskAssessmentV2Service($db))->attempt($id, 1000101, $token);
$query = $db->prepare('SELECT s.assessment_status,a.overall_score,a.final_level,a.result_json
    FROM vessel_risk_status s JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=?');
$query->execute([$id]);
$stored = $query->fetch(PDO::FETCH_ASSOC);
$storedResult = $stored ? json_decode($stored['result_json'], true, 512, JSON_THROW_ON_ERROR) : null;
$check($stored && $stored['assessment_status'] === 'READY' && $stored['final_level'] === 'MEDIUM'
    && abs((float) $stored['overall_score'] - 74.999999) < 0.00000000001
    && $storedResult['score_level'] === 'MEDIUM' && $storedResult['overall_score'] < 75
    && abs($storedResult['weighted_numerator'] - 7499.9999) < 0.00000001
    && $storedResult['available_weight'] == 100 && $storedResult['configuration']['id'] === $draftId,
    'W-08: synthetic persisted assessment snapshot retains unrounded score, denominator and MEDIUM');
echo "W-08 synthetic fixture: notification=$id draft=$draftId\n";
