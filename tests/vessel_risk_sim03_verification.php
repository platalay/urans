<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskPreviewService.php';

$name = 'urans_test_v2_5d060dc98446';
$root = realpath($argv[2] ?? '');
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost','127.0.0.1'], true) || !$root || !is_file($root . '\\fixture.json')) {
    throw new RuntimeException('The explicitly authorized clone HTTP fixture is required.');
}
$manifest = json_decode(file_get_contents($root . '\\fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? '') !== $name) {
    throw new RuntimeException('Unexpected fixture database.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$reason = 'TEST: SIM-03 frozen same-input simulation';
$guard = $db->prepare('SELECT COUNT(*) FROM audit_logs WHERE description=?');
$guard->execute([$reason]);
if ((int) $guard->fetchColumn() !== 0) {
    throw new RuntimeException('SIM-03 fixture already exists; do not duplicate it.');
}
$original = 'TEST: PRE-03 and SIM-03 synthetic verification';
$q = $db->prepare("SELECT record_id FROM audit_logs WHERE action='VR_CONFIG_CREATED' AND description=?");
$q->execute([$original]);
$draftId = (int) $q->fetchColumn();
$q = $db->prepare("SELECT r.id FROM vessel_risk_preview_runs r JOIN audit_logs a ON a.record_id=r.id
    WHERE r.draft_version_id=? AND a.action='VR_PREVIEW_CREATED' AND a.description=?");
$q->execute([$draftId,$original . ' varied']);
$runId = (int) $q->fetchColumn();
if (!$draftId || !$runId) {
    throw new RuntimeException('Synthetic percentile fixture required.');
}
$storage = dirname($root) . '\\v2_preview_inputs';
putenv('VESSEL_RISK_PREVIEW_WEB_ROOTS=' . dirname(__DIR__) . PATH_SEPARATOR . $root . '\\public');
$reader = new VesselRiskPreviewService($db, null, $storage);
$run = $reader->getRun($runId);
$file = $run['input_manifest']['frozen_inputs']['filename'];
$compressed = file_get_contents($storage . '\\' . $file);
if ($compressed === false || ($lines = gzdecode($compressed)) === false) {
    throw new RuntimeException('Synthetic input file unavailable.');
}
$inputs = [];
foreach (explode("\n", $lines) as $line) {
    $item = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    $inputs[(int) $item['vessel_id']] = $item;
}
$provider = new class($inputs) implements VesselRiskInputProvider {
    public function __construct(private array $inputs) {}
    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
    {
        if (!isset($this->inputs[$vesselId]) || $this->inputs[$vesselId]['mode'] !== $mode
            || VesselRiskEvaluatorV2::time($this->inputs[$vesselId]['reference_at']) != VesselRiskEvaluatorV2::time($referenceAt)) {
            throw new RuntimeException('Frozen synthetic input mismatch.');
        }
        return $this->inputs[$vesselId];
    }
};
$service = new VesselRiskConfigurationService($db);
$reference = $run['result']['reference_at'];
$baseline = $service->effectiveAt($reference);
$draft = $service->getVersion($draftId);
if (!$baseline) {
    throw new RuntimeException('Published baseline required.');
}
$countBefore = (int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn();
$output = (new VesselRiskPreviewService($db,$provider,$storage))->simulate(
    $draftId,'STRICT_PIT',$reference,(int) $manifest['users']['superuser'],$reason
);
$simulation = $reader->getRun($output['id']);
if ($simulation['status'] !== 'COMPLETED' || $simulation['result']['compared_samples'] !== count($inputs)
    || count($simulation['rows']) !== count($inputs)) {
    throw new RuntimeException('Simulation did not compare all frozen synthetic inputs.');
}
foreach ($simulation['rows'] as $row) {
    $input = $inputs[$row['vessel_id']] ?? null;
    if (!$input || !hash_equals(hash('sha256',json_encode($input,JSON_THROW_ON_ERROR)), $row['input_sha256'])) {
        throw new RuntimeException('Simulation input hash mismatch.');
    }
    foreach (['draft'=>$draft['payload'],'baseline'=>$baseline['payload']] as $side => $configuration) {
        $evaluated = VesselRiskEvaluatorV2::evaluate($configuration,$input);
        if ($row[$side]['score'] != $evaluated['overall_score'] || $row[$side]['level'] !== $evaluated['final_level']) {
            throw new RuntimeException("Simulation $side did not use the same frozen input.");
        }
    }
}
if ((int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn() !== $countBefore) {
    throw new RuntimeException('Simulation created operational assessments.');
}
echo 'PASS: SIM-03 draft and V2 baseline evaluated the same frozen input for ' . count($inputs) . " vessels\n";
echo "PASS: simulation did not create operational assessments; run={$output['id']}\n";
