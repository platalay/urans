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
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$reason = 'TEST: PRE-03 and SIM-03 synthetic verification';
$guard = $db->prepare('SELECT COUNT(*) FROM audit_logs WHERE description=?');
$guard->execute([$reason]);
if ((int) $guard->fetchColumn() !== 0) {
    throw new RuntimeException('PRE-03 fixture already exists; do not duplicate it.');
}
putenv('VESSEL_RISK_PREVIEW_WEB_ROOTS=' . dirname(__DIR__) . PATH_SEPARATOR . $root . '\\public');
$storage = dirname($root) . '\\v2_preview_inputs';
$actor = (int) $manifest['users']['superuser'];
$configs = new VesselRiskConfigurationService($db);
$publishedBefore = $configs->effectiveAt(gmdate('Y-m-d\TH:i:s\Z'));
$draft = $configs->createDraft(VesselRiskConfiguration::defaults(), $actor, $reason);
$reference = (new DateTimeImmutable('-1 minute', new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM);
$provider = new class implements VesselRiskInputProvider {
    public string $scenario = 'collapsed';
    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
    {
        if ($this->scenario === 'failure') {
            throw new RuntimeException('TEST: intentional simulation failure');
        }
        $time = VesselRiskEvaluatorV2::time($referenceAt);
        $parameters = [];
        if ($this->scenario !== 'empty') {
            $coverage = ['confirmed'=>true,'evidence_id'=>'TEST:PRE-COVERAGE',
                'from'=>$time->modify('-2 years')->format(DATE_ATOM),'to'=>$time->modify('+1 day')->format(DATE_ATOM),
                'known_at'=>$time->modify('-1 day')->format(DATE_ATOM)];
            $voyages = [];
            for ($i = 0; $i < 10; $i++) {
                $start = $time->modify('-' . (320 - $i * 15) . ' days');
                $voyages[] = ['id'=>'TEST:PRE-V' . $i,'vessel_id'=>$vesselId,'source_revision'=>'TEST:1',
                    'start_at'=>$start->format(DATE_ATOM),'completed_at'=>$start->modify('+1 day')->format(DATE_ATOM),
                    'known_at'=>$time->modify('-2 days')->format(DATE_ATOM),'completed'=>true,
                    'quantity_confirmed'=>true,'quantity_kg'=>100];
            }
            $start = $time->modify('-5 days');
            $voyages[] = ['id'=>'TEST:PRE-TARGET','vessel_id'=>$vesselId,'source_revision'=>'TEST:1',
                'start_at'=>$start->format(DATE_ATOM),'completed_at'=>$start->modify('+1 day')->format(DATE_ATOM),
                'known_at'=>$time->modify('-2 days')->format(DATE_ATOM),'completed'=>true,
                'quantity_confirmed'=>true,'quantity_kg'=>300 + ($this->scenario === 'varied' ? $vesselId % 100 : 0)];
            $parameters['P07'] = ['status'=>'READY','contract_confirmed'=>true,'coverage'=>$coverage,'voyages'=>$voyages];
        }
        return ['vessel_id'=>$vesselId,'reference_at'=>$referenceAt,'mode'=>$mode,'parameters'=>$parameters,
            'limitations'=>['TEST_ONLY_SYNTHETIC_INPUT']];
    }
};
$preview = new VesselRiskPreviewService($db, $provider, $storage);
$runs = [];
foreach (['collapsed','empty','varied'] as $scenario) {
    $provider->scenario = $scenario;
    $result = $preview->calculatePercentiles($draft, 'STRICT_PIT', $reference, $actor, $reason . ' ' . $scenario);
    $runs[$scenario] = $result['id'];
    $p = $result['result']['parameters']['P07'];
    if ($scenario === 'collapsed' && ($p['lower_threshold'] != 200 || $p['upper_threshold'] != 200)) {
        throw new RuntimeException('Expected collapsed 200% percentiles.');
    }
    if ($scenario === 'empty' && ($p['samples'] !== 0 || $p['lower_threshold'] !== null || $p['upper_threshold'] !== null)) {
        throw new RuntimeException('Empty sample should produce null thresholds.');
    }
    if ($scenario === 'varied' && !($p['lower_threshold'] > 100 && $p['upper_threshold'] > $p['lower_threshold'])) {
        throw new RuntimeException('Expected distinct thresholds greater than 100%.');
    }
    echo "PASS: PRE-03 $scenario percentile output\n";
}
$before = $configs->getVersion($draft);
foreach (['collapsed','empty'] as $scenario) {
    try {
        $preview->applyThresholds($runs[$scenario], $draft, $before['revision'], $actor, $reason);
        throw new LogicException("$scenario preview unexpectedly applied");
    } catch (DomainException $e) {
        echo "PASS: PRE-03 $scenario apply rejected\n";
    }
}
if ($configs->getVersion($draft)['hash'] !== $before['hash']) {
    throw new RuntimeException('Rejected preview changed the draft.');
}
$provider->scenario = 'failure';
try {
    $preview->simulate($draft, 'STRICT_PIT', $reference, $actor, $reason . ' failed simulation');
    throw new LogicException('Failed simulation unexpectedly completed.');
} catch (VesselRiskPreviewFailure $e) {
    $failed = $preview->getRun($e->runId);
    if ($failed['status'] !== 'FAILED' || ($failed['input_manifest']['inputs_complete'] ?? null) !== false
        || $failed['rows'] !== []) {
        throw new RuntimeException('Failed simulation is not durable and explicit.');
    }
    $runs['failure'] = $e->runId;
    echo "PASS: SIM-03 simulation failure is durable, not success or running\n";
}
$publishedAfter = $configs->effectiveAt(gmdate('Y-m-d\TH:i:s\Z'));
if ($publishedAfter['id'] !== $publishedBefore['id'] || $publishedAfter['hash'] !== $publishedBefore['hash']) {
    throw new RuntimeException('Published configuration changed.');
}
echo 'PRE fixtures: draft=' . $draft . ' runs=' . json_encode($runs, JSON_THROW_ON_ERROR) . PHP_EOL;
