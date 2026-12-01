<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/classes/VesselRiskEvaluatorV2.php';

$config = VesselRiskConfiguration::defaults();
$config['baseline_date'] = '2026-11-15';
$time = '2026-12-01 12:00:00';
$bundle = ['vessel_id'=>1, 'reference_at'=>$time, 'mode'=>'STRICT_PIT', 'parameters'=>[]];
$ready = ['status'=>'READY', 'contract_confirmed'=>true, 'events'=>[],
    'history_check'=>['completed'=>true, 'scope'=>'ALL_RECORDED_HISTORY',
        'reference_at'=>$time, 'current_state_checked'=>true]];
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
};
$run = static fn(array $input, array $settings): array => VesselRiskEvaluatorV2::evaluate($settings, $input);
foreach (['P01','P02','P03','P04','P05','P06'] as $code) $bundle['parameters'][$code] = $ready;
$result = $run($bundle, $config);
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $item = $result['parameters'][$code];
    $check($item['level'] === 'LOW' && $item['reason_code'] === 'NO_RECORDED_HISTORY',
        "$code completed history check with a recent baseline is LOW");
}
$check($result['final_level'] === 'LOW' && $result['weighted_coverage'] == 80,
    'No twelve-month waiting period or individual absence certificate');
$event = static fn(string $at): array => ['id'=>'TEST:EVENT', 'vessel_id'=>1,
    'event_at'=>$at, 'known_at'=>'2026-11-30 00:00:00', 'source_revision'=>'TEST:1',
    'record_status'=>'ACTIVE', 'verified'=>true, 'group'=>'LEGAL_VIOLATION', 'event_types'=>[]];
foreach ([['2026-06-01 12:00:01','HIGH'], ['2026-06-01 12:00:00','MEDIUM'],
    ['2025-12-01 12:00:01','MEDIUM'], ['2025-12-01 12:00:00','LOW']] as [$at,$level]) {
    $case = $bundle;
    $case['parameters']['P01']['events'] = [$event($at)];
    $item = $run($case, $config)['parameters']['P01'];
    $check($item['level'] === $level && $item['reason_code'] === 'LATEST_EVENT_' . $level,
        "Verified pre-baseline history $at is $level");
}
$case = $bundle;
$case['parameters']['P01']['events'] = [$event('2026-11-01 00:00:00')];
$earlier = $config;
$earlier['baseline_date'] = '2020-01-01';
$check($run($case, $config)['parameters']['P01']['level'] === 'HIGH'
    && $run($case, $earlier)['parameters']['P01']['level'] === 'HIGH',
    'Changing baseline does not erase verified earlier history');
foreach (['blocked','contract','failed','missing','scope','time','events','identity'] as $failure) {
    $case = $bundle;
    if ($failure === 'blocked') $case['parameters']['P01'] = ['status'=>'BLOCKED','reason_code'=>'SOURCE_UNAVAILABLE'];
    if ($failure === 'contract') $case['parameters']['P01']['contract_confirmed'] = false;
    if ($failure === 'failed') $case['parameters']['P01']['history_check']['completed'] = false;
    if ($failure === 'missing') unset($case['parameters']['P01']['history_check']);
    if ($failure === 'scope') $case['parameters']['P01']['history_check']['scope'] = 'RECENT_ONLY';
    if ($failure === 'time') $case['parameters']['P01']['history_check']['reference_at'] = '2026-12-01 11:59:59';
    if ($failure === 'events') unset($case['parameters']['P01']['events']);
    if ($failure === 'identity') {
        $case['parameters']['P01']['events'] = [$event('2026-11-01 00:00:00')];
        $case['parameters']['P01']['events'][0]['vessel_id'] = 2;
    }
    $item = $run($case, $config)['parameters']['P01'];
    $check($item['level'] === null && $item['score'] === null && $item['reason_code'] !== 'NO_RECORDED_HISTORY',
        "Unavailable or unconfirmed input ($failure) is N/A");
}
foreach (['P04'=>'DETAINED', 'P05'=>'REVOKED_NO_VALID_REPLACEMENT'] as $code=>$status) {
    $case = $bundle;
    $case['parameters'][$code] = ['status'=>'READY','contract_confirmed'=>true,'state'=>[
        'verified'=>true,'confirmed_current'=>true,'vessel_id'=>1,'evidence_id'=>'TEST:STATE',
        'source_id'=>'TEST:ORDER','source_revision'=>'TEST:1','known_at'=>'2026-11-30 00:00:00',
        'valid_from'=>'2024-01-01 00:00:00','valid_to'=>'2027-01-01 00:00:00','status'=>$status]];
    $result = $run($case, $config);
    $check($result['parameters'][$code]['level'] === 'HIGH' && $result['final_level'] === 'HIGH'
        && count($result['override_reasons']) === 1, "$code confirmed current state overrides");
    $case = $bundle;
    $case['parameters'][$code]['history_check']['current_state_checked'] = false;
    $check($run($case, $config)['parameters'][$code]['level'] === null,
        "$code unconfirmed required current state is N/A");
}
foreach (['P04'=>'NOT_DETAINED', 'P05'=>'NOT_REVOKED'] as $code=>$status) {
    $case = $bundle;
    $case['parameters'][$code]['state'] = ['verified'=>true,'confirmed_current'=>true,'vessel_id'=>1,
        'evidence_id'=>'TEST:STATE','source_id'=>'TEST:STATE','source_revision'=>'TEST:1',
        'known_at'=>'2026-11-30 00:00:00','valid_from'=>'2026-01-01 00:00:00',
        'valid_to'=>'2027-01-01 00:00:00','status'=>$status];
    $check($run($case, $config)['parameters'][$code]['level'] === 'LOW',
        "$code confirmed negative current state and no history is LOW");
}
$case = $bundle;
$revocation = $event('2025-11-01 00:00:00');
$revocation['group'] = 'ADMINISTRATIVE_ACTION';
$revocation['event_types'] = ['LICENSE_REVOKED'];
$case['parameters']['P05']['events'] = [$revocation];
$check($run($case, $config)['parameters']['P05']['reason_code'] === 'LICENSE_STATE_UNCONFIRMED',
    'Past revocation without a confirmed current license state is N/A');
$case['parameters']['P05']['state'] = ['verified'=>true,'confirmed_current'=>true,'vessel_id'=>1,
    'evidence_id'=>'TEST:REPLACEMENT','source_id'=>'TEST:LICENSE','source_revision'=>'TEST:1',
    'known_at'=>'2026-11-30 00:00:00','valid_from'=>'2026-01-01 00:00:00',
    'valid_to'=>'2027-01-01 00:00:00','status'=>'VALID_REPLACEMENT'];
$check($run($case, $config)['parameters']['P05']['level'] === 'LOW',
    'Confirmed valid replacement permits historical revocation recency');
$bad = $config;
$bad['baseline_date'] = '2026-02-29';
$check(in_array('INVALID_BASELINE_DATE', VesselRiskConfiguration::validate($bad), true), 'Invalid baseline date rejected');
$bad = $config;
$bad['parameters']['P01']['recency_high_months'] = 7;
$check(in_array('P01:INVALID_COLD_START_RECENCY', VesselRiskConfiguration::validate($bad), true),
    'Approved 6/12 month boundaries cannot be changed for cold start');
$unknown = $bundle;
$unknown['vessel_id'] = null;
try {
    $run($unknown, $config);
    throw new LogicException('Unidentified vessel accepted READY inputs.');
} catch (InvalidArgumentException $e) {
    $check($e->getMessage() === 'Unidentified vessel inputs must be blocked.',
        'Unidentified vessel cannot accept READY source inputs');
}
echo "PASS: all cold-start vectors use synthetic inputs only\n";
