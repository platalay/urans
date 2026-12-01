<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/private/classes/VesselRiskEvaluatorV2.php';

$config = VesselRiskConfiguration::defaults();
$time = new DateTimeImmutable('2026-12-01 12:00:00', new DateTimeZone('Asia/Bangkok'));
$anchor = $time->modify('-60 days');
$from = $anchor->modify('-360 days');
$base = ['vessel_id' => 1, 'reference_at' => $time->format(DATE_ATOM),
    'mode' => 'STRICT_PIT', 'parameters' => []];
$ready = ['status' => 'READY', 'contract_confirmed' => true, 'coverage' => [
    'confirmed' => true, 'evidence_id' => 'TEST:COVERAGE',
    'from' => '2024-01-01 00:00:00', 'to' => '2026-12-02 00:00:00',
    'known_at' => '2026-11-30 00:00:00']];
$entry = static fn(string $id, DateTimeImmutable $at): array => [
    'id' => $id, 'vessel_id' => 1, 'source_revision' => 'TEST:1', 'actual' => true,
    'cancelled' => false, 'event_at' => $at->format('Y-m-d H:i:s'),
    'known_at' => '2026-11-30 00:00:00', 'precision' => 'SECOND'];
$reference = static function (array $counts) use ($from, $entry): array {
    $events = [];
    foreach ($counts as $block => $count) {
        for ($i = 0; $i < $count; $i++) {
            $events[] = $entry('TEST:R' . $block . '-' . $i,
                $from->modify('+' . ($block * 60) . ' days')->modify('+' . ($i * 60) . ' seconds'));
        }
    }
    return $events;
};
$run = static function (array $events) use ($config, $base, $ready): array {
    $bundle = $base;
    $bundle['parameters']['P08'] = $ready + ['entries' => $events];
    return VesselRiskEvaluatorV2::evaluate($config, $bundle)['parameters']['P08'];
};
$results = [];
$check = static function (string $case, bool $condition, string $description) use (&$results): void {
    $results[$case][] = ['pass' => $condition, 'description' => $description];
};
$deviation = new ReflectionMethod(VesselRiskEvaluatorV2::class, 'deviation');
$deviation->setAccessible(true);
$item = ['history_count' => null];
foreach ([
    ['P8-01', 31, 'LOW'], ['P8-01', 31.0001, 'MEDIUM'],
    ['P8-02', 39, 'MEDIUM'], ['P8-02', 39.0001, 'HIGH'],
    ['P8-03', 9, 'LOW'], ['P8-03', 8.9999, 'MEDIUM'],
    ['P8-03', 1, 'MEDIUM'], ['P8-03', 0.9999, 'HIGH'],
] as [$case, $observed, $level]) {
    $r = $deviation->invoke(null, $item, $config['parameters']['P08'], (float) $observed,
        [20, 20, 20, 20, 20, 20], $from, $anchor, false);
    $check($case, $r['level'] === $level && $r['reference_mean'] == 20,
        'Arithmetic mean 20, target ' . $observed);
}
foreach ([31 => 'LOW', 39 => 'MEDIUM', 9 => 'LOW', 1 => 'MEDIUM'] as $count => $level) {
    $events = $reference([20, 20, 20, 20, 20, 20]);
    for ($i = 0; $i < $count; $i++) {
        $events[] = $entry('TEST:T' . $i, $anchor->modify('+' . ($i * 60) . ' seconds'));
    }
    $r = $run($events);
    $case = $count === 31 ? 'P8-01' : ($count === 39 ? 'P8-02' : 'P8-03');
    $check($case, $r['level'] === $level && $r['observed_value'] == $count
        && $r['history_count'] === 120, 'Integer-entry integration target ' . $count);
}
foreach ([19, 20] as $count) {
    $r = $run($reference([$count, 0, 0, 0, 0, 0]));
    $check('P8-04', $r['history_count'] === $count
        && ($count === 19 ? $r['reason_code'] === 'INSUFFICIENT_HISTORY' : $r['level'] === 'HIGH'),
        'Reference entry minimum ' . $count);
}
$events = $reference([20, 0, 0, 0, 0, 0]);
$events[] = $entry('TEST:TARGET_START', $anchor);
$events[] = $entry('TEST:EXACT_T', $time);
$r = $run($events);
$ids = $r['evidence']['reference_ids'] ?? [];
$check('P8-05', in_array('TEST:R0-0', $ids, true) && !in_array('TEST:TARGET_START', $ids, true)
    && !in_array('TEST:EXACT_T', $ids, true) && $r['observed_value'] == 1
    && $r['history_count'] === 20, 'Reference start included; target start included; T excluded');
$r = $run($reference([0, 5, 0, 5, 0, 10]));
$check('P8-07', $r['history_count'] === 20 && $r['level'] === 'HIGH'
    && $r['evidence']['reference_blocks'] === [0, 5, 0, 5, 0, 10],
    'Covered zero blocks retained in mean');
$failed = array_filter($results, static fn(array $checks): bool =>
    count(array_filter($checks, static fn(array $check): bool => !$check['pass'])) > 0);
echo json_encode(['status' => $failed === [] ? 'PASS' : 'FAIL', 'cases' => $results],
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
