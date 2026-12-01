<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/MLModelRegistryService.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || !preg_match('/\Aurans_test_mig01_restore_[a-f0-9]{12}\z/', $name)) {
    throw new RuntimeException('An explicitly named isolated restored clone is required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Unexpected database.');
$registry = new MLModelRegistryService($db);
$original = $registry->getActiveModelSummary();
if (!$original || empty($original['model_run_id'])) throw new RuntimeException('Original active model required.');
$candidate = null;
foreach ($db->query("SELECT model_run_id,artifact_path,trained_classes_json FROM ml_model_runs
    WHERE status IN ('READY','READY_WITH_WARNING') ORDER BY created_at DESC,id DESC") as $run) {
    $dir = $run['artifact_path'];
    $model = $dir . DIRECTORY_SEPARATOR . 'model.joblib';
    $checksums = is_file($dir . DIRECTORY_SEPARATOR . 'checksums.json')
        ? json_decode((string) file_get_contents($dir . DIRECTORY_SEPARATOR . 'checksums.json'), true) : null;
    $metadata = is_file($dir . DIRECTORY_SEPARATOR . 'model_metadata.json')
        || is_file($dir . DIRECTORY_SEPARATOR . 'metadata.json');
    $classes = json_decode((string) $run['trained_classes_json'], true);
    $manifest = is_file($dir . DIRECTORY_SEPARATOR . 'run_manifest.json')
        ? json_decode((string) file_get_contents($dir . DIRECTORY_SEPARATOR . 'run_manifest.json'), true) : null;
    if ($run['model_run_id'] !== $original['model_run_id'] && is_file($model) && $metadata
        && is_array($classes) && count($classes) >= 2 && is_array($checksums)
        && isset($checksums['model.joblib']) && hash_equals($checksums['model.joblib'], hash_file('sha256', $model))
        && (!isset($manifest['training_contract']['can_train_model'])
            || $manifest['training_contract']['can_train_model'] === true)) {
        $candidate = $run['model_run_id'];
        break;
    }
}
if ($candidate === null) throw new RuntimeException('No distinct activatable model with intact artifact found.');
$configurations = new VesselRiskConfigurationService($db);
$reference = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s.u');
$configuration = $configurations->effectiveAt(VesselRiskEvaluatorV2::time($reference)->format(DATE_ATOM));
if (!$configuration) throw new RuntimeException('Published V2 configuration required.');
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
$coverage = ['confirmed'=>true, 'evidence_id'=>'TEST:REG02', 'from'=>'2020-01-01 00:00:00',
    'to'=>(new DateTimeImmutable($reference, new DateTimeZone('Asia/Bangkok')))->modify('+1 day')->format('Y-m-d H:i:s'),
    'known_at'=>'2020-01-01 00:00:00'];
$bundle = ['vessel_id'=>$vessel, 'reference_at'=>$reference, 'mode'=>'STRICT_PIT', 'parameters'=>[]];
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $bundle['parameters'][$code] = ['status'=>'READY','contract_confirmed'=>true,'coverage'=>$coverage,'events'=>[]];
}
$old = $db->query('SELECT result_json FROM vessel_risk_assessments WHERE notification_id=11639')->fetchColumn();
if (!is_string($old)) throw new RuntimeException('Historical snapshot fixture missing.');
$evaluateAndStore = static function (string $stage) use ($db, $vessel, $reference, $bundle, $configuration): array {
    $q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
        remark,vessel_risk_revision,vessel_risk_reference_at)
        VALUES (?,'TEST: REG-02','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
    $q->execute([$vessel, 'TEST: REG-02 ' . $stage]);
    $id = (int) $db->lastInsertId();
    $q = $db->prepare('SELECT vessel_risk_revision FROM notifications WHERE id=?');
    $q->execute([$id]);
    $token = $q->fetchColumn();
    $snapshot = ['notification'=>['id'=>$id,'vessel_master_id'=>$vessel], 'request_token'=>$token,
        'configuration'=>$configuration, 'bundle'=>$bundle];
    $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $q = $db->prepare("INSERT INTO vessel_risk_status
        (notification_id,request_token,assessment_status,assessment_reference_at,configuration_version_id,engine_version,
         request_snapshot_json,request_hash,updated_at)
        VALUES (?,?,'PENDING',?,?,?,?,?,NOW())");
    $q->execute([$id,$token,$reference,$configuration['id'],VesselRiskConfiguration::ENGINE,$json,hash('sha256',$json)]);
    $result = (new VesselRiskAssessmentV2Service($db))->assessAndStore($id, 1000101, $token);
    if (!$result || !$result['operational_eligible'] || $result['weighted_coverage'] < 80) {
        throw new RuntimeException('Synthetic READY assessment did not succeed: ' . $stage);
    }
    unset($result['notification_id'], $result['request_token'], $result['input_manifest_sha256'], $result['assessed_at']);
    return $result;
};
try {
    $before = $evaluateAndStore('original');
    $registry->activateModelRun($candidate, 1000101);
    if (($registry->getActiveModelSummary()['model_run_id'] ?? null) !== $candidate) {
        throw new RuntimeException('Model activation did not take effect in isolated clone.');
    }
    $after = $evaluateAndStore('switched');
    $db->exec("UPDATE ml_models SET is_active=0,model_status='INACTIVE',deactivated_at=NOW() WHERE is_active=1");
    if ($registry->getActiveModelSummary() !== null) throw new RuntimeException('Active model still exists.');
    $none = $evaluateAndStore('no-model');
    if ($before !== $after || $before !== $none) throw new RuntimeException('V2 result changed with ML model.');
    $current = $configurations->effectiveAt(VesselRiskEvaluatorV2::time($reference)->format(DATE_ATOM));
    if ($current['id'] !== $configuration['id'] || $current['hash'] !== $configuration['hash']
        || $db->query('SELECT result_json FROM vessel_risk_assessments WHERE notification_id=11639')->fetchColumn() !== $old) {
        throw new RuntimeException('Published configuration or historical result changed.');
    }
    echo "PASS: REG-02 activation and no-active-model preserve synthetic READY V2 assessment and published configuration\n";
    echo "PASS: existing V2 snapshot remains byte-for-byte unchanged; no model training or artifact writes\n";
    echo json_encode(['database'=>$name,'original_model'=>$original['model_run_id'],'activated_model'=>$candidate,
        'configuration_id'=>$configuration['id'],'score'=>$before['overall_score'],'level'=>$before['final_level']],
        JSON_THROW_ON_ERROR), "\n";
} finally {
    $registry->activateModelRun($original['model_run_id'], 1000101);
    if (($registry->getActiveModelSummary()['model_run_id'] ?? null) !== $original['model_run_id']) {
        throw new RuntimeException('Unable to restore original active model in isolated clone.');
    }
}
