<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/private/classes/VesselRiskEvaluatorV2.php';

$config = VesselRiskConfiguration::defaults();
$base = ['vessel_id' => 1, 'reference_at' => '2026-12-01 12:00:00',
    'mode' => 'STRICT_PIT', 'parameters' => []];
$ready = ['status' => 'READY', 'contract_confirmed' => true, 'coverage' => [
    'confirmed' => true, 'evidence_id' => 'TEST:COVERAGE',
    'from' => '2024-01-01 00:00:00', 'to' => '2026-12-02 00:00:00',
    'known_at' => '2026-11-30 00:00:00']];
$entry = static fn(string $id, DateTimeImmutable $at): array => [
    'id' => $id, 'vessel_id' => 1, 'source_revision' => 'TEST:1', 'actual' => true,
    'cancelled' => false, 'event_at' => $at->format('Y-m-d H:i:s'),
    'known_at' => '2026-11-30 00:00:00', 'precision' => 'SECOND'];
$anchor = new DateTimeImmutable('2026-10-01 00:00:00');
$events = [];
for ($i = 21; $i >= 1; $i--) {
    $events[] = $entry('TEST:R' . $i, $anchor->modify('-' . ($i * 16) . ' days'));
}
$events[] = $entry('TEST:START', $anchor);
$run = static function (array $events, ?array $settings = null) use ($config, $base, $ready): array {
    $bundle = $base;
    $bundle['parameters']['P09'] = $ready + ['entries' => $events];
    return VesselRiskEvaluatorV2::evaluate($settings ?? $config, $bundle)['parameters']['P09'];
};
$results = [];
$check = static function (string $case, bool $condition, string $description) use (&$results): void {
    $results[$case][] = ['pass' => $condition, 'description' => $description];
};
foreach ([
    [2142719, 'LOW'], [2142720, 'LOW'], [2142721, 'MEDIUM'],
    [622081, 'LOW'], [622080, 'LOW'], [622079, 'MEDIUM'],
    [2695679, 'MEDIUM'], [2695680, 'MEDIUM'], [2695681, 'HIGH'],
    [69121, 'MEDIUM'], [69120, 'MEDIUM'], [69119, 'HIGH'],
    [2764800, 'HIGH'],
] as [$seconds, $level]) {
    $scenario = $events;
    $scenario[] = $entry('TEST:END', $anchor->modify('+' . $seconds . ' seconds'));
    $r = $run($scenario);
    $check('P9-02', $r['history_count'] === 20 && $r['reference_mean'] == 16 && $r['level'] === $level,
        'Completed interval ' . $seconds . ' seconds, mean 16 days');
}
foreach ([
    [2142720, 'abs_lower', '55.00000001', 'LOW'],
    [2142720, 'abs_lower', '54.99999999', 'MEDIUM'],
    [2142720, 'abs_lower', 55.000000001, 'LOW'],
    [2142720, 'abs_lower', 54.999999999, 'MEDIUM'],
    [2695680, 'abs_upper', '95.00000001', 'MEDIUM'],
    [2695680, 'abs_upper', '94.99999999', 'HIGH'],
    [2764800, 'abs_upper', '999999999999', 'MEDIUM'],
] as [$seconds, $field, $threshold, $level]) {
    $scenario = $events;
    $scenario[] = $entry('TEST:END', $anchor->modify('+' . $seconds . ' seconds'));
    $settings = $config;
    $settings['parameters']['P09'][$field] = $threshold;
    $r = $run($scenario, $settings);
    $check('P9-02', $r['level'] === $level,
        'Exact configurable ' . $field . '=' . $threshold . ', interval ' . $seconds);
}
$scenario = $events;
$scenario[] = $entry('TEST:END', $anchor->modify('+20 days'));
$scenario[] = $entry('TEST:BEFORE_REFERENCE', $anchor->modify('-361 days'));
$scenario[] = $entry('TEST:REFERENCE_START', $anchor->modify('-360 days'));
$r = $run($scenario);
$ids = $r['evidence']['reference_ids'] ?? [];
$check('P9-04', in_array('TEST:REFERENCE_START', $ids, true)
    && !in_array('TEST:BEFORE_REFERENCE', $ids, true)
    && !in_array('TEST:START', $ids, true) && !in_array('TEST:END', $ids, true)
    && $r['history_count'] === count($ids) - 1,
    'Contained reference pairs exclude straddling and target endpoints');
$scenario[] = $entry('TEST:FUTURE', new DateTimeImmutable('2026-12-02 12:00:00'));
$after = $run($scenario);
$check('P9-05', $after['observed_value'] == 20
    && $after['evidence']['target_end'] === '2026-10-21T00:00:00+07:00',
    'Future entry excluded; latest completed interval remains target');

$leap = $base;
$leap['reference_at'] = '2024-08-31 12:00:00';
$leapReady = $ready;
$leapReady['coverage']['from'] = '2023-01-01 00:00:00';
$leapReady['coverage']['known_at'] = '2024-08-30 00:00:00';
$event = static fn(string $at): array => ['id' => 'TEST:EVENT', 'vessel_id' => 1,
    'source_revision' => 'TEST:1', 'event_at' => $at, 'known_at' => '2024-08-30 00:00:00',
    'record_status' => 'ACTIVE', 'verified' => true, 'group' => 'LEGAL_VIOLATION', 'event_types' => []];
foreach ([['2024-02-29 12:00:00', 'MEDIUM'], ['2024-03-01 12:00:00', 'HIGH']] as [$at, $level]) {
    $leap['parameters']['P01'] = $leapReady + ['events' => [$event($at)]];
    $r = VesselRiskEvaluatorV2::evaluate($config, $leap);
    $check('REC-06', $r['parameters']['P01']['level'] === $level, 'Leap cutoff ' . $at);
}
$failed = array_filter($results, static fn(array $checks): bool =>
    count(array_filter($checks, static fn(array $check): bool => !$check['pass'])) > 0);
echo json_encode(['status' => $failed === [] ? 'PASS' : 'FAIL', 'cases' => $results],
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === [] ? 0 : 1);
