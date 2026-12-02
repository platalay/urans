<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/classes/VesselRiskEvaluatorV2.php';
$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    $checks++;
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$config = VesselRiskConfiguration::defaults();
$time = '2026-12-01 12:00:00';
$base = ['vessel_id' => 1, 'reference_at' => $time, 'mode' => 'STRICT_PIT', 'parameters' => []];
$coverage = ['confirmed' => true, 'evidence_id' => 'TEST:COVERAGE',
    'from' => '2024-01-01 00:00:00', 'to' => '2026-12-02 00:00:00', 'known_at' => '2026-11-30 00:00:00'];
$ready = ['status' => 'READY', 'contract_confirmed' => true, 'coverage' => $coverage];
$event = static fn(string $at, string $group, array $types = []): array => [
    'id' => 'TEST:EVENT', 'vessel_id' => 1, 'event_at' => $at, 'known_at' => '2026-11-30 00:00:00',
    'source_revision' => 'TEST:1', 'record_status' => 'ACTIVE', 'verified' => true, 'group' => $group, 'event_types' => $types,
];
$run = static fn(array $bundle, ?array $settings = null): array => VesselRiskEvaluatorV2::evaluate($settings ?? $config, $bundle);
$result = $run($base);
$check($result['overall_score'] === null && $result['weighted_coverage'] == 0 && $result['final_level'] === 'INSUFFICIENT_DATA', 'All N/A is not LOW/zero.');
$check($result['final_rule_reason'] === 'NO_AVAILABLE_WEIGHT', 'No available weight has an explicit final-rule reason.');
$check(VesselRiskConfiguration::validate($config) === [], 'Defaults valid.');
$check(VesselRiskConfiguration::hash($config) === VesselRiskConfiguration::hash(json_decode(VesselRiskConfiguration::canonical($config), true)), 'Stable canonical decimals.');
foreach ([['2026-06-01 12:00:01','HIGH'],['2026-06-01 12:00:00','MEDIUM'],['2025-12-01 12:00:01','MEDIUM'],['2025-12-01 12:00:00','LOW']] as [$at,$level]) {
    $b = $base;
    $b['parameters']['P01'] = $ready + ['events' => [$event($at,'LEGAL_VIOLATION')]];
    $r = $run($b);
    $check($r['parameters']['P01']['level'] === $level, 'Recency boundary ' . $at);
}
$check(VesselRiskEvaluatorV2::monthsBefore(new DateTimeImmutable('2024-08-31 12:00:00'),6)->format('Y-m-d') === '2024-02-29', 'Leap/month-end clamp.');
$b = $base;
$b['parameters']['P01'] = $ready + ['events' => []];
$check($run($b)['parameters']['P01']['level'] === 'LOW', 'Confirmed no events is LOW.');
$b['parameters']['P01']['coverage']['confirmed'] = false;
$check($run($b)['parameters']['P01']['score'] === null, 'Unknown coverage not zero.');
$b['parameters']['P01'] = $ready + ['events' => [$event('2026-11-01 00:00:00','LEGAL_VIOLATION')]];
$b['parameters']['P01']['events'][0]['verified'] = false;
$check($run($b)['parameters']['P01']['reason_code'] === 'EVENT_ADMISSIBILITY_UNCONFIRMED', 'Unverified active event not LOW.');
foreach (['PORT_ENTRY_DENIED','VESSEL_DETAINED','LICENSE_REVOKED'] as $type) {
    $b = $base;
    $b['parameters']['P02'] = $ready + ['events' => [$event('2026-11-01 00:00:00','ADMINISTRATIVE_ACTION',[$type])]];
    $check($run($b)['parameters']['P02']['level'] === 'LOW', 'P2 excludes ' . $type);
}
$b['parameters']['P02']['events'][0]['event_types'] = [];
$check($run($b)['parameters']['P02']['level'] === 'HIGH', 'Other administrative events counted.');
$b = $base;
$b['parameters']['P01'] = $ready + ['events' => [$event('2026-11-01 00:00:00','LEGAL_VIOLATION')]];
$b['parameters']['P01']['events'][0]['known_at'] = $time;
$check($run($b)['parameters']['P01']['level'] === 'LOW', 'Known exactly T excluded.');
$b['parameters']['P01']['events'][0]['known_at'] = '2026-11-30 00:00:00';
$b['parameters']['P01']['events'][] = $b['parameters']['P01']['events'][0];
$check($run($b)['parameters']['P01']['reason_code'] === 'DUPLICATE_SOURCE_EVENT', 'Duplicate compliance rejected.');
foreach (['P04' => 'DETAINED', 'P05' => 'REVOKED_NO_VALID_REPLACEMENT'] as $code => $state) {
    $b = $base;
    $b['parameters'][$code] = ['status' => 'READY', 'contract_confirmed' => true, 'state' => [
        'verified' => true, 'confirmed_current' => true, 'vessel_id' => 1, 'evidence_id' => 'TEST:STATE',
        'source_id' => 'TEST:ORDER', 'source_revision' => 'TEST:1', 'known_at' => '2026-11-30 00:00:00',
        'valid_from' => '2024-01-01 00:00:00', 'valid_to' => '2027-01-01 00:00:00', 'status' => $state,
    ]];
    $c = $config;
    $c['parameters'][$code]['score_high'] = 75;
    $r = $run($b,$c);
    $check($r['final_level'] === 'HIGH' && $r['overall_score'] == 75 && $r['weighted_coverage'] == 15, 'Override precedes coverage, score not fabricated ' . $code);
    $b['parameters'][$code]['state']['confirmed_current'] = false;
    $check($run($b)['final_level'] === 'INSUFFICIENT_DATA', 'Historical flag cannot override.');
}
$voyages = [];
for ($i=0; $i<10; $i++) {
    $at = (new DateTimeImmutable('2026-01-01 00:00:00'))->modify('+' . $i*10 . ' days');
    $voyages[] = ['id' => 'TEST:V'.$i,'vessel_id'=>1,'source_revision'=>'TEST:1','start_at'=>$at->format('Y-m-d H:i:s'),
        'completed_at'=>$at->modify('+1 day')->format('Y-m-d H:i:s'),'known_at'=>'2026-11-30 00:00:00',
        'completed'=>true,'quantity_confirmed'=>true,'quantity_kg'=>100];
}
$target = $voyages[0];
$target['id'] = 'TEST:TARGET'; $target['start_at'] = '2026-11-01 00:00:00'; $target['completed_at'] = '2026-11-02 00:00:00';
foreach ([[130,'LOW'],[130.0001,'MEDIUM'],[165,'MEDIUM'],[165.0001,'HIGH'],[0,'HIGH']] as [$quantity,$level]) {
    $target['quantity_kg'] = $quantity;
    $b = $base; $b['parameters']['P07'] = $ready + ['voyages' => array_merge($voyages,[$target])];
    $r = $run($b)['parameters']['P07'];
    $check($r['level'] === $level && $r['history_count'] === 10 && $r['reference_mean'] == 100, 'P7 own prior mean and boundary ' . $quantity);
}
$b['current_voyage_id'] = 'TEST:TARGET';
$check($run($b)['parameters']['P07']['score'] === null, 'Current Notification voyage excluded.');
$overflow=$base; $largeVoyages=$voyages;
foreach ($largeVoyages as &$voyage) $voyage['quantity_kg']=PHP_FLOAT_MAX;
unset($voyage);
$overflow['parameters']['P07']=$ready+['voyages'=>array_merge($largeVoyages,[$target])];
$r=$run($overflow);
$check($r['parameters']['P07']['reason_code']==='REFERENCE_MEAN_OUT_OF_RANGE'&&json_encode($r,JSON_THROW_ON_ERROR)!==false,'Overflowing reference mean is explicit N/A, never invalid JSON.');
$target['quantity_kg']=PHP_FLOAT_MAX;
$overflow['parameters']['P07']['voyages']=array_merge($voyages,[$target]);
$check($run($overflow)['parameters']['P07']['reason_code']==='DEVIATION_OUT_OF_RANGE','Overflowing deviation is explicit N/A.');
$entry = static fn(string $id,string $at): array => ['id'=>$id,'vessel_id'=>1,'source_revision'=>'TEST:1','actual'=>true,
    'cancelled'=>false,'event_at'=>$at,'known_at'=>'2026-11-30 00:00:00','precision'=>'SECOND'];
$anchor = new DateTimeImmutable('2026-10-02 12:00:00');
$start = $anchor->modify('-360 days');
$entries = [];
for ($i=0;$i<6;$i++) {
    for ($j=0;$j<10;$j++) {
        $entries[] = $entry('TEST:R'.$i.'-'.$j,$start->modify('+'.($i*60+$j*3).' days')->format('Y-m-d H:i:s'));
    }
}
$b = $base; $b['parameters']['P08'] = $ready + ['entries'=>$entries];
$r = $run($b)['parameters']['P08'];
$check($r['observed_value'] == 0 && $r['level'] === 'HIGH' && $r['history_count'] === 60, 'P8 true zero target with certified coverage.');
$b['parameters']['P08']['coverage']['confirmed'] = false;
$check($run($b)['parameters']['P08']['score'] === null, 'P8 unknown zero not usable.');
$b['parameters']['P08']['coverage'] = $coverage;
$b['parameters']['P08']['entries'][] = $entry('TEST:BOUNDARY',$anchor->format('Y-m-d H:i:s'));
$r = $run($b)['parameters']['P08'];
$check($r['observed_value'] == 1 && $r['history_count'] === 60, 'P8 target/reference disjoint.');
$entries = [];
$targetStart = new DateTimeImmutable('2026-10-01 00:00:00');
for ($i=21;$i>=1;$i--) {
    $entries[] = $entry('TEST:I'.$i,$targetStart->modify('-'.($i*10).' days')->format('Y-m-d H:i:s'));
}
$entries[] = $entry('TEST:IS',$targetStart->format('Y-m-d H:i:s'));
$entries[] = $entry('TEST:IE',$targetStart->modify('+20 days')->format('Y-m-d H:i:s'));
$b = $base; $b['parameters']['P09'] = $ready + ['entries'=>$entries];
$r = $run($b)['parameters']['P09'];
$check($r['history_count'] === 20 && $r['reference_mean'] == 10 && $r['observed_value'] == 20
    && $r['absolute_deviation'] == 100 && $r['level'] === 'HIGH', 'P9 completed interval, target excluded, 20 intervals need21 events.');
$later = $b; $later['reference_at'] = '2026-12-02 12:00:00'; $later['parameters']['P09']['coverage']['to'] = '2026-12-03 00:00:00';
$check($run($later)['parameters']['P09']['observed_value'] == 20, 'P9 not time since last arrival.');
array_shift($b['parameters']['P09']['entries']);
$check($run($b)['parameters']['P09']['score'] === null, 'P9 min20 intervals not20 events.');
$b = $base;
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $b['parameters'][$code] = $ready + ['events'=>[]];
}
foreach ([[24.99,'LOW'],[25,'MEDIUM'],[49.99,'MEDIUM'],[50,'HIGH']] as [$score,$level]) {
    $c = $config;
    foreach ($c['parameters'] as &$p) {
        $p['score_low'] = $score; $p['score_medium'] = 75; $p['score_high'] = 100;
    }
    unset($p);
    $r = $run($b,$c);
    $check($r['weighted_coverage'] == 80 && $r['final_level'] === $level, 'Final boundary ' . $score);
}
$c = $config; $c['parameters']['P01']['weight'] = 0; $c['parameters']['P07']['weight'] = 25;
$z = $base; $z['parameters']['P01'] = $ready + ['events'=>[]];
$check($run($z,$c)['overall_score'] === null, 'Available zero-weight parameter is not denominator.');
foreach (['weight','score_high','abs_upper'] as $field) {
    $c = $config; $c['parameters'][$field==='abs_upper'?'P07':'P01'][$field] = -1;
    $check(VesselRiskConfiguration::validate($c) !== [], 'Invalid negative config ' . $field);
}
$c=$config; $c['final_override_policy']='DISABLED';
$check(VesselRiskConfiguration::validate($c)!==[], 'Mandatory override locked.');
$c=$config; $c['parameters']['P09']['abs_upper']=600;
$check(VesselRiskConfiguration::validate($c)===[], 'Deviation threshold may exceed100.');
$b=$base;
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $b['parameters'][$code]=$ready+['events'=>[]];
}
$c=$config; $c['parameters']['P01']['weight']=14.99; $c['parameters']['P07']['weight']=10.01;
$r=$run($b,$c);
$check($r['weighted_coverage']==79.99&&$r['final_level']==='INSUFFICIENT_DATA'&&$r['provisional'],'Coverage just below80 is insufficient, score provisional.');
$check($r['final_rule_reason']==='BELOW_MINIMUM_COVERAGE','Insufficient coverage has an explicit final-rule reason.');
$check($run($base+['dqf_flags'=>[['severity'=>'HIGH']]])['final_level']==='INSUFFICIENT_DATA','Legacy DQF flags do not become V2 current-state proof.');
$b['parameters']['P04']['state']=['verified'=>true,'confirmed_current'=>true,'vessel_id'=>1,
    'evidence_id'=>'TEST:CURRENT-ORDER','source_id'=>'TEST:ORDER','source_revision'=>'TEST:1',
    'known_at'=>'2026-11-30 00:00:00','valid_from'=>'2020-01-01 00:00:00','valid_to'=>'2027-01-01 00:00:00','status'=>'DETAINED'];
$r=$run($b);
$check($r['overall_score']==18.75&&$r['score_level']==='LOW'&&$r['final_level']==='HIGH','Current detention overrides weighted LOW without changing genuine18.75 score.');
$c=$config; $c['parameters']['P04']['weight']=0; $c['parameters']['P07']['weight']=25;
$r=$run($b,$c);
$check($r['overall_score']==0&&$r['weighted_coverage']==65&&$r['final_level']==='HIGH','Weight0 cannot disable mandatory current-state override.');
$onlyState=$base; $onlyState['parameters']['P04']=$b['parameters']['P04'];
$r=$run($onlyState,$c);
$check($r['overall_score']===null&&$r['weighted_coverage']==0&&$r['final_level']==='HIGH','Confirmed override retains NULL score when available weight is0.');
$check($r['final_rule_reason']==='OVERRIDE_HIGH','Override takes precedence in the final-rule reason.');
$fractional=$base;
foreach (['P01','P02','P03','P04','P05','P06'] as $code) $fractional['parameters'][$code]=$ready+['events'=>[]];
$c=$config; $c['parameters']['P01']['weight']=14.99; $c['parameters']['P07']['weight']=10.01; $c['min_coverage']=79.99;
foreach ($c['parameters'] as &$p) $p['score_low']=25;
unset($p);
$r=$run($fractional,$c);
$check($r['overall_score']==25&&$r['weighted_coverage']==79.99&&$r['final_level']==='MEDIUM','Fractional weights preserve exact score25 and coverage79.99 boundaries.');
$c['final_medium_start']=25.00000001;
$check($run($fractional,$c)['final_level']==='LOW','Configured eight-decimal final boundary compared without epsilon.');
require_once dirname(__DIR__).'/private/classes/VesselRiskFeature.php';
$check(VesselRiskFeature::LIVE_ENABLED===false,'V2 Live Switch remains OFF.');
if (!defined('PRIVATE_PATH')) define('PRIVATE_PATH',dirname(__DIR__).'/private');
if (!defined('WWW_ROOT')) define('WWW_ROOT','/URANS');
require_once dirname(__DIR__).'/private/helpers/functions.php';
require_once dirname(__DIR__).'/private/helpers/language.php';
if (!defined('CSRF_TOKEN_NAME')) define('CSRF_TOKEN_NAME','csrf_token');
require_once dirname(__DIR__).'/private/helpers/csrf.php';
session_start(['use_cookies'=>false,'cache_limiter'=>'']);
require_once dirname(__DIR__).'/private/classes/VesselRiskAssessmentService.php';
set_error_handler(static function(int $severity,string $message,string $file,int $line):void {
    throw new ErrorException($message,0,$severity,$file,$line);
});
try {
    $vessel_risk=VesselRiskAssessmentService::calculate(['id'=>1,'vessel_master_id'=>1,'notification_date'=>'2026-12-01'],[1],[],[],['features'=>[],'reason'=>null]);
    $vessel_risk['assessed_at']='2026-12-01 12:00:00';
    $vessel_risk_state=['status'=>'READY']; $vessel_risk_error=null; $id=1;
    ob_start(); include dirname(__DIR__).'/private/shared/vessel_risk_panel.php'; $legacy=ob_get_clean();
    $check(str_contains($legacy,'VESSEL_PERCENTILE_V1')&&!str_contains($legacy,'id="vessel-risk-v2"'),'V1 renderer remains separate without new fields.');
    foreach (['th', 'en'] as $lang) {
        $_SESSION['lang'] = $lang;
        $vessel_risk_read_only = true;
        ob_start(); include dirname(__DIR__).'/private/shared/vessel_risk_panel.php'; $readOnly = ob_get_clean();
        $check(!str_contains($readOnly, '<form') && str_contains($readOnly, 'VESSEL_PERCENTILE_V1'),
            $lang . ' read-only V1 panel retains saved details without reassessment.');
        $vessel_risk_read_only = false;
        ob_start(); include dirname(__DIR__).'/private/shared/vessel_risk_panel.php'; $writable = ob_get_clean();
        $check(str_contains($writable, 'retry_vessel_risk'),
            $lang . ' Inspector V1 panel retains existing reassessment.');
    }
    $vessel_risk=$run($base); $vessel_risk['assessed_at']='2026-12-01 12:00:00';
    ob_start(); include dirname(__DIR__).'/private/shared/vessel_risk_panel.php'; $modern=ob_get_clean();
    $check(str_contains($modern,'id="vessel-risk-v2"')&&substr_count($modern,'<details ')===9&&!str_contains($modern,'Percentile'),'V2 renders exactly9 parameters without reading V1 percentile fields.');
    $check(substr_count($modern,h(t('vessel_risk_configuration','signed_deviation')))===3,'Deviation fields appear only for P07-P09, not recency parameters.');
} finally {
    restore_error_handler();
    session_destroy();
}
echo json_encode(['status'=>'PASS','assertions'=>$checks,'scope'=>'Pure V2 fixture tests; no database or ML access'],JSON_THROW_ON_ERROR),PHP_EOL;
