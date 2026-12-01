<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskPreviewService.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$connect = static function () use ($name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected database.');
    }
    $db->exec("SET time_zone='+07:00'");
    return $db;
};
$db = $connect();
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};
$config = VesselRiskConfiguration::defaults();
$base = ['vessel_id'=>1, 'reference_at'=>'2026-12-01 12:00:00', 'mode'=>'STRICT_PIT', 'parameters'=>[]];
$coverage = ['confirmed'=>true, 'evidence_id'=>'TEST:COVERAGE', 'from'=>'2024-01-01 00:00:00',
    'to'=>'2026-12-02 00:00:00', 'known_at'=>'2026-11-30 00:00:00'];
$ready = ['status'=>'READY', 'contract_confirmed'=>true, 'coverage'=>$coverage];
$event = static fn(string $id, string $at): array => ['id'=>$id, 'vessel_id'=>1, 'source_revision'=>'TEST:1',
    'event_at'=>$at, 'known_at'=>'2026-11-30 00:00:00', 'record_status'=>'ACTIVE',
    'verified'=>true, 'group'=>'LEGAL_VIOLATION', 'event_types'=>[]];
$evaluate = static function (string $code, array $input) use ($base, $config): array {
    $bundle = $base;
    $bundle['parameters'][$code] = $input;
    return VesselRiskEvaluatorV2::evaluate($config, $bundle)['parameters'][$code];
};
$older = $event('TEST:OLDER', '2026-03-01 00:00:00');
foreach (['CANCELLED', 'DELETED', 'REJECTED'] as $status) {
    $invalid = $event('TEST:' . $status, '2026-11-01 00:00:00');
    $invalid['record_status'] = $status;
    $r = $evaluate('P01', $ready + ['events'=>[$older, $invalid]]);
    $check($r['level'] === 'MEDIUM' && $r['observed_value'] === $older['event_at'],
        "REC-07: $status event is not the latest eligible event");
}
$invalid = $event('TEST:UNVERIFIED', '2026-11-01 00:00:00');
$invalid['verified'] = false;
$r = $evaluate('P01', $ready + ['events'=>[$older, $invalid]]);
$check($r['level'] === null && $r['reason_code'] === 'EVENT_ADMISSIBILITY_UNCONFIRMED',
    'REC-07: unverified active event is N/A');
$invalid['verified'] = true;
$invalid['known_at'] = '2026-12-01 12:00:01';
$r = $evaluate('P01', $ready + ['events'=>[$older, $invalid]]);
$check($r['level'] === 'MEDIUM' && $r['observed_value'] === $older['event_at'],
    'REC-07: event known after T is excluded');
$unknown = $ready;
$unknown['coverage']['confirmed'] = false;
$r = $evaluate('P01', $unknown + ['events'=>[]]);
$check($r['level'] === null && $r['reason_code'] === 'COVERAGE_UNCONFIRMED',
    'REC-07: missing coverage is not LOW');

$detention = $event('TEST:DETENTION', '2024-01-01 00:00:00');
$detention['event_types'] = ['VESSEL_DETAINED'];
foreach ([
    'flag only'=>null,
    'closed without release'=>['status'=>'CLOSED', 'verified'=>true, 'confirmed_current'=>false],
] as $label => $state) {
    $input = $ready + ['events'=>[$detention]];
    if ($state !== null) {
        $input['state'] = $state;
    }
    $r = $evaluate('P04', $input);
    $check($r['level'] === null && $r['reason_code'] === 'DETENTION_STATE_UNCONFIRMED',
        "SP-02: $label does not imply release or ongoing detention");
}
$released = ['verified'=>true, 'confirmed_current'=>true, 'vessel_id'=>1, 'evidence_id'=>'TEST:RELEASE',
    'source_id'=>'TEST:RELEASE-ORDER', 'source_revision'=>'TEST:1', 'known_at'=>'2026-11-30 00:00:00',
    'valid_from'=>'2026-01-01 00:00:00', 'valid_to'=>'2027-01-01 00:00:00', 'status'=>'RELEASED'];
$r = $evaluate('P04', $ready + ['events'=>[$detention], 'state'=>$released]);
$check($r['level'] === 'LOW', 'SP-02: confirmed release permits historical recency');
$contradictory = $released;
$contradictory['valid_from'] = '2023-01-01 00:00:00';
$r = $evaluate('P04', $ready + ['events'=>[$detention], 'state'=>$contradictory]);
$check($r['level'] === null && $r['reason_code'] === 'DETENTION_STATE_UNCONFIRMED',
    'SP-02: release predating detention cannot establish current release');
$released['status'] = 'CLOSED';
$r = $evaluate('P04', $ready + ['events'=>[$detention], 'state'=>$released]);
$check($r['level'] === null && $r['reason_code'] === 'DETENTION_STATE_UNCONFIRMED',
    'SP-02: a verified closed case is not evidence of release');
$released['status'] = 'DETAINED';
$r = $evaluate('P04', $ready + ['events'=>[$detention], 'state'=>$released]);
$check($r['level'] === 'HIGH', 'SP-02 regression: confirmed current detention remains HIGH');

$voyages = [];
for ($i = 0; $i < 10; $i++) {
    $at = (new DateTimeImmutable('2026-01-01'))->modify('+' . ($i * 10) . ' days');
    $voyages[] = ['id'=>'TEST:V' . $i, 'vessel_id'=>1, 'source_revision'=>'TEST:1',
        'start_at'=>$at->format('Y-m-d H:i:s'), 'completed_at'=>$at->modify('+1 day')->format('Y-m-d H:i:s'),
        'known_at'=>'2026-11-30 00:00:00', 'completed'=>true, 'quantity_confirmed'=>true, 'quantity_kg'=>0];
}
$target = $voyages[0];
$target['id'] = 'TEST:TARGET';
$target['start_at'] = '2026-11-01 00:00:00';
$target['completed_at'] = '2026-11-02 00:00:00';
$target['quantity_kg'] = 100;
$r = $evaluate('P07', $ready + ['voyages'=>array_merge($voyages, [$target, $voyages[0]])]);
$check($r['level'] === null && $r['reason_code'] === 'DUPLICATE_SOURCE_EVENT',
    'DQ-01: duplicate voyage fails closed rather than multiplying quantity');
$r = $evaluate('P07', $ready + ['voyages'=>array_merge($voyages, [$target])]);
$check($r['level'] === null && $r['score'] === null && $r['reason_code'] === 'NONPOSITIVE_REFERENCE_MEAN',
    'DQ-02: zero mean is N/A');
$r = $evaluate('P07', $ready + ['voyages'=>[]]);
$check($r['level'] === null && $r['reason_code'] === 'NO_COMPLETED_VOYAGE'
    && VesselRiskPreviewService::quantile([], 75) === null,
    'DQ-02: no voyages or percentile samples do not produce zero');

$savedZone = date_default_timezone_get();
try {
    foreach (['UTC','America/New_York','Asia/Bangkok'] as $zone) {
        date_default_timezone_set($zone);
        foreach (['2026-12-01 00:30:00','2026-11-30T17:30:00Z','2026-12-01T02:30:00+09:00'] as $value) {
            $check(VesselRiskEvaluatorV2::time($value)->format('Y-m-d H:i:s P') === '2026-12-01 00:30:00 +07:00',
                "PIT-04: $zone preserves Bangkok date for $value");
        }
    }
} finally {
    date_default_timezone_set($savedZone);
}
