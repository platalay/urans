<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/private/config/config.php';
require_once dirname(__DIR__).'/private/classes/VesselRiskAssessmentV2Service.php';
require_once dirname(__DIR__).'/private/classes/VesselRiskPreviewService.php';
$name = $argv[1] ?? '';
$fixture = $argv[2] ?? '';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST,['localhost','127.0.0.1'],true)
    || !preg_match('/\Aurans_test_v2_[a-f0-9]{12}\z/',$name) || $name === DB_NAME || !is_file($fixture.'/fixture.json')) {
    throw new RuntimeException('Explicit existing V2 clone fixture required.');
}
if (!method_exists(VesselRiskAssessmentV2Service::class, 'freeze')) {
    throw new RuntimeException('Legacy pre-commit integration test superseded by vessel_risk_sv01_assessment_time_validation.php.');
}
$manifest = json_decode(file_get_contents($fixture.'/fixture.json'),true,512,JSON_THROW_ON_ERROR);
if ($manifest['database'] !== $name || isset($manifest['integration_completed'])) {
    throw new RuntimeException('Fixture mismatch or integration already completed; do not duplicate data.');
}
$db = new PDO('mysql:host='.DB_HOST.';dbname='.$name.';charset='.DB_CHARSET,DB_USER,DB_PASS,[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec("SET time_zone='+07:00'");
$checks=0;
$check=static function(bool $ok,string $why)use(&$checks):void{ $checks++; if(!$ok)throw new RuntimeException($why); };
$reject=static function(callable $fn,string $why)use($check):void{
    try { $fn(); } catch(RuntimeException|LogicException $e) { $check(true,$why); return; }
    $check(false,$why);
};
$fingerprint=static fn(string $table):string=>hash('sha256',json_encode($db->query("SELECT * FROM `$table` ORDER BY 1")->fetchAll(),JSON_THROW_ON_ERROR));
$protected=[];
foreach(array_merge($db->query("SHOW TABLES LIKE 'ml\\_%'")->fetchAll(PDO::FETCH_COLUMN),['transhipment_controls','notification_port','notification_preliminary_weight','vessel_compliance_records','vessel_licenses'])as$table){
    $protected[$table]=$fingerprint($table);
}
$actor=(int)$manifest['users']['superuser'];
$configurations=new VesselRiskConfigurationService($db);
$baseline=$configurations->effectiveAt((new DateTimeImmutable('now'))->format(DATE_ATOM));
$check($baseline!==null,'An explicitly published clone baseline is required.');
$draft=$manifest['default_draft_id'] ?? $configurations->createDraft(VesselRiskConfiguration::defaults(),$actor,'TEST: approved default draft; not auto published');
$manifest['default_draft_id']=$draft;
file_put_contents($fixture.'/fixture.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
$provider=new class implements VesselRiskInputProvider {
    public function bundle(int $vesselId,string $referenceAt,string $mode='STRICT_PIT'):array {
        $time=VesselRiskEvaluatorV2::time($referenceAt);
        $coverage=['confirmed'=>true,'evidence_id'=>'TEST:synthetic-coverage',
            'from'=>$time->modify('-2 years')->format(DATE_ATOM),'to'=>$time->modify('+1 day')->format(DATE_ATOM),
            'known_at'=>$time->modify('-1 second')->format(DATE_ATOM)];
        $parameters=[];
        foreach(['P01','P02','P03','P04','P05','P06']as$code){
            $parameters[$code]=['status'=>'READY','contract_confirmed'=>true,'coverage'=>$coverage,'events'=>[]];
        }
        return ['vessel_id'=>$vesselId,'reference_at'=>$referenceAt,'mode'=>$mode,'parameters'=>$parameters,
            'limitations'=>['TEST_FIXTURE_NOT_REAL_EVIDENCE']];
    }
};
$inputDirectory=dirname($fixture).'/v2_preview_inputs';
$preview=new VesselRiskPreviewService($db,$provider,$inputDirectory);
$at=(new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok')))->modify('-1 second')->format(DATE_ATOM);
$before=$db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn();
$sim1=$preview->simulate($draft,'STRICT_PIT',$at,$actor,'TEST: configuration-driven baseline');
$run1=$preview->getRun($sim1['id']);
$check($run1['result']['compared_samples']===423,'Same-input simulation covers423 vessels.');
$config=$configurations->getVersion($draft);
$config['payload']['parameters']['P01']['score_low']=40;
$configurations->saveDraft($draft,$config['revision'],$config['payload'],$actor,'TEST: adjustable score');
$sim2=$preview->simulate($draft,'STRICT_PIT',$at,$actor,'TEST: changed configuration same fixture inputs');
$run2=$preview->getRun($sim2['id']);
$check($run2['rows'][0]['draft']['score']>$run1['rows'][0]['draft']['score'],'Configured score affects the real simulator.');
$check($run2['rows'][0]['baseline']===$run1['rows'][0]['baseline'],'Draft did not change Published baseline.');
$check($db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn()===$before,'Simulation never stores operational assessments.');
$check($run1['rows'][0]['input_sha256']===$run2['rows'][0]['input_sha256'],'Same evidence and reference date across configurations.');
$q=static fn(array $a,float $p):?float=>VesselRiskPreviewService::quantile($a,$p);
$check($q([],75)===null && $q([0,10,20,30],75)===22.5 && $q([5,5],95)===5.0,'R7, empty and collapsed quantiles.');
$default=$configurations->getVersion($draft);
$configurations->saveDraft($draft,$default['revision'],VesselRiskConfiguration::defaults(),$actor,'TEST: restore approved default draft');
$readiness=(new VesselRiskSourceAdapter($db))->bundle(1,$at);
$check(count(array_filter($readiness['parameters'],static fn(array $p):bool=>$p['status']==='BLOCKED'))===9,'Unapproved source definitions remain explicitly BLOCKED.');
$strict=(new VesselRiskPreviewService($db,null,$inputDirectory))->calculatePercentiles($draft,'STRICT_PIT',$at,$actor,'TEST: actual data readiness');
$check($strict['result']['operational_eligible_vessels']===0 && $strict['result']['parameters']['P09']['samples']===0,'Actual operational readiness is not fabricated.');
$real=(new VesselRiskPreviewService($db,null,$inputDirectory))->calculatePercentiles($draft,'EXPLORATORY_ASOF',$at,$actor,'TEST: real-data descriptive percentiles only');
$check($real['result']['parameters']['P09']['samples']>0,'Real PPS descriptive sample calculation.');
$check($real['result']['operational_eligible_vessels']===0,'Exploratory results are never operational validation.');
$config=$configurations->getVersion($draft);
(new VesselRiskPreviewService($db,null,$inputDirectory))->applyThresholds($real['id'],$draft,$config['revision'],$actor,'TEST: explicit draft-only apply');
$applied=$configurations->getVersion($draft);
$check((float)$applied['payload']['parameters']['P09']['abs_upper']===round($real['result']['parameters']['P09']['upper_threshold'],8),'Explicit percentile apply changes Draft only.');
$check($configurations->getVersion($baseline['id'])['hash']===$baseline['hash'],'Percentile apply did not alter Published.');
$reject(fn()=>(new VesselRiskPreviewService($db,null,$inputDirectory))->applyThresholds($real['id'],$draft,$config['revision'],$actor,'TEST stale apply'),'Stale preview apply rejected.');
$configurations->saveDraft($draft,$applied['revision'],VesselRiskConfiguration::defaults(),$actor,'TEST: keep approved default draft for UI');
$vessel=(int)$db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
$db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark)
    VALUES (?,'V2 isolated Notification test','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00','TEST: isolated V2 validation')")->execute([$vessel]);
$id=(int)$db->lastInsertId();
$manifest['notification_id']=$id;
file_put_contents($fixture.'/fixture.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
$service=new VesselRiskAssessmentV2Service($db,$provider);
$db->beginTransaction(); $token=$service->freeze($id); $db->commit();
$frozen=$db->query("SELECT request_hash,assessment_reference_at,configuration_version_id FROM vessel_risk_status WHERE notification_id=$id")->fetch();
$result=$service->assessAndStore($id,$actor,$token);
$check($result['version']==='VESSEL_WEIGHTED_V2' && count($result['parameters'])===9,'Frozen request stores9 configurable parameters.');
$snapshot=$db->query("SELECT * FROM vessel_risk_assessments WHERE notification_id=$id ORDER BY id DESC LIMIT 1")->fetch();
$check((int)$db->query('SELECT COUNT(*) FROM vessel_risk_assessment_parameters WHERE assessment_id='.(int)$snapshot['id'])->fetchColumn()===9,'Parent and nine details persisted together.');
$check($service->assessAndStore($id,$actor,$token)===null,'Same request is idempotent.');
$db->beginTransaction(); $same=$service->retryToken($id); $db->commit();
$check($same===$token && $frozen===$db->query("SELECT request_hash,assessment_reference_at,configuration_version_id FROM vessel_risk_status WHERE notification_id=$id")->fetch(),'Retry preserves T, config and input manifest.');
$reject(fn()=>$db->exec("UPDATE vessel_risk_assessments SET final_level='LOW' WHERE id=".(int)$snapshot['id']),'V2 snapshot immutable at DB layer.');
$reject(fn()=>$db->exec("DELETE FROM vessel_risk_assessment_parameters WHERE assessment_id=".(int)$snapshot['id']),'V2 detail cannot be hard deleted.');
$db->beginTransaction(); $newToken=$service->freeze($id); $db->commit();
$check($service->assessAndStore($id,$actor,$token)===null,'Stale request cannot overwrite new pointer.');
$db->exec("CREATE TRIGGER vr_v2_test_assessment_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action='VESSEL_RISK_V2_ASSESSED' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST: assessment audit failure'; END IF; END");
try {
    $service->attempt($id,$actor,$newToken);
    $check($db->query("SELECT assessment_status FROM vessel_risk_status WHERE notification_id=$id")->fetchColumn()==='FAILED','Assessment audit failure visible as FAILED.');
    $check((int)$db->query("SELECT COUNT(*) FROM vessel_risk_assessments WHERE notification_id=$id")->fetchColumn()===1,'Failed audit rolled back parent/details.');
} finally {
    $db->exec('DROP TRIGGER vr_v2_test_assessment_failure');
}
$service->attempt($id,$actor,$newToken);
$check($db->query("SELECT assessment_status FROM vessel_risk_status WHERE notification_id=$id")->fetchColumn()==='READY','Retry after actual failure succeeds with pinned context.');
$check($snapshot===$db->query('SELECT * FROM vessel_risk_assessments WHERE id='.(int)$snapshot['id'])->fetch(),'Previous snapshot unchanged by retry and config operations.');
$check($db->query("SELECT risk_status FROM notifications WHERE id=$id")->fetchColumn()==='PENDING','Transshipment risk untouched.');
foreach($protected as$table=>$hash){
    $check($fingerprint($table)===$hash,'Protected table changed: '.$table);
}
$manifest['integration_completed']=true;
$manifest['integration_results']=['status'=>'PASS','assertions'=>$checks,
    'real_p9_percentiles'=>$real['result']['parameters']['P09'],'strict_operational_eligible'=>0];
file_put_contents($fixture.'/fixture.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($manifest['integration_results'],JSON_THROW_ON_ERROR),PHP_EOL;
