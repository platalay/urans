<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/private/classes/VesselRiskEvaluatorV2.php';

$config = VesselRiskConfiguration::defaults();
$base = ['vessel_id' => 1, 'reference_at' => '2026-12-01 12:00:00',
    'mode' => 'STRICT_PIT', 'parameters' => []];
$coverage = ['confirmed' => true, 'evidence_id' => 'TEST:COVERAGE',
    'from' => '2024-01-01 00:00:00', 'to' => '2026-12-02 00:00:00',
    'known_at' => '2026-11-30 00:00:00'];
$ready = ['status' => 'READY', 'contract_confirmed' => true, 'coverage' => $coverage];
$results = [];
$check = static function (string $case, bool $condition, string $description) use (&$results): void {
    $results[$case][] = ['pass' => $condition, 'description' => $description];
};
$voyages = [];
for ($i = 0; $i < 10; $i++) {
    $at = (new DateTimeImmutable('2026-01-01 00:00:00'))->modify('+' . ($i * 10) . ' days');
    $voyages[] = ['id' => 'TEST:V' . $i, 'vessel_id' => 1, 'source_revision' => 'TEST:1',
        'start_at' => $at->format('Y-m-d H:i:s'), 'completed_at' => $at->modify('+1 day')->format('Y-m-d H:i:s'),
        'known_at' => '2026-11-30 00:00:00', 'completed' => true,
        'quantity_confirmed' => true, 'quantity_kg' => 100];
}
$target = $voyages[0];
$target['id'] = 'TEST:TARGET';
$target['start_at'] = '2026-11-01 00:00:00';
$target['completed_at'] = '2026-11-02 00:00:00';
$runVoyages = static function (array $history, array $target) use ($base, $ready, $config): array {
    $bundle = $base;
    $bundle['parameters']['P07'] = $ready + ['voyages' => array_merge($history, [$target])];
    return VesselRiskEvaluatorV2::evaluate($config, $bundle)['parameters']['P07'];
};
foreach ([[70, 'LOW'], [69.9999, 'MEDIUM'], [35, 'MEDIUM'], [34.9999, 'HIGH']] as [$quantity, $level]) {
    $target['quantity_kg'] = $quantity;
    $result = $runVoyages($voyages, $target);
    $check('P7-03', $result['level'] === $level && $result['reference_mean'] == 100,
        'Lower-side threshold at ' . $quantity);
}
$target['quantity_kg'] = 100;
$nine = $runVoyages(array_slice($voyages, 0, 9), $target);
$ten = $runVoyages($voyages, $target);
$check('P7-04', $nine['reason_code'] === 'INSUFFICIENT_HISTORY' && $nine['history_count'] === 9,
    'Nine histories insufficient');
$check('P7-04', $ten['level'] === 'LOW' && $ten['history_count'] === 10, 'Ten histories eligible');
foreach ($voyages as &$voyage) {
    $voyage['quantity_kg'] = 0;
}
unset($voyage);
foreach ([0, 100] as $quantity) {
    $target['quantity_kg'] = $quantity;
    $result = $runVoyages($voyages, $target);
    $check('P7-07', $result['reason_code'] === 'NONPOSITIVE_REFERENCE_MEAN'
        && $result['score'] === null && $result['level'] === null,
        'Zero reference mean with target ' . $quantity . ' is N/A');
}
foreach ([14.99, 15.01] as $weight) {
    $invalid = $config;
    $invalid['parameters']['P01']['weight'] = $weight;
    $check('W-03', in_array('WEIGHTS_MUST_TOTAL_100', VesselRiskConfiguration::validate($invalid), true),
        'Reject total weight ' . (85 + $weight));
}
foreach ([['score_high', 101], ['score_medium', 0], ['score_medium', 100]] as [$field, $value]) {
    $invalid = $config;
    $invalid['parameters']['P01'][$field] = $value;
    $check('W-04', VesselRiskConfiguration::validate($invalid) !== [], 'Reject P01 ' . $field . '=' . $value);
}
$timestamps = ['2026-12-01 12:00:00', '2026-12-01T05:00:00Z', '2026-12-01T14:00:00+09:00'];
foreach (['UTC', 'America/New_York', 'Asia/Bangkok'] as $zone) {
    date_default_timezone_set($zone);
    foreach ($timestamps as $timestamp) {
        $check('PIT-04', VesselRiskEvaluatorV2::time($timestamp)->format('Y-m-d H:i:s P') === '2026-12-01 12:00:00 +07:00',
            $zone . ' / ' . $timestamp);
    }
}
$failed = array_filter($results, static fn(array $checks): bool =>
    count(array_filter($checks, static fn(array $check): bool => !$check['pass'])) > 0);
echo json_encode(['status' => $failed === [] ? 'PASS' : 'FAIL', 'cases' => $results],
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
