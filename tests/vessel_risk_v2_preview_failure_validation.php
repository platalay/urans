<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/private/config/config.php';
require_once dirname(__DIR__).'/private/classes/VesselRiskPreviewService.php';
$root=realpath($argv[1]??'');
if(PHP_SAPI!=='cli'||APP_ENV!=='development'||!in_array(DB_HOST,['localhost','127.0.0.1'],true)
    ||!$root||!is_file($root.'/fixture.json'))throw new RuntimeException('Existing isolated fixture required.');
$manifest=json_decode(file_get_contents($root.'/fixture.json'),true,512,JSON_THROW_ON_ERROR);
$name=$manifest['database'];
if(!preg_match('/\Aurans_test_v2_[a-f0-9]{12}\z/',$name)||$name===DB_NAME||isset($manifest['preview_failure_validation'])){
    throw new RuntimeException('Clone mismatch or completed failure validation; do not duplicate data.');
}
$db=new PDO('mysql:host='.DB_HOST.';dbname='.$name.';charset='.DB_CHARSET,DB_USER,DB_PASS,[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$checkCount=0;
$check=static function(bool $ok,string $why)use(&$checkCount):void{$checkCount++;if(!$ok)throw new RuntimeException($why);};
$configurations=new VesselRiskConfigurationService($db);
$id=(int)$manifest['default_draft_id']; $actor=(int)$manifest['users']['superuser'];
$before=$configurations->getVersion($id);
$assessmentCount=$db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn();
$provider=new class implements VesselRiskInputProvider {
    public function bundle(int $vesselId,string $referenceAt,string $mode='STRICT_PIT'):array {
        throw new RuntimeException('TEST: intentional preview provider failure');
    }
};
$service=new VesselRiskPreviewService($db,$provider,dirname($root).'/v2_preview_inputs');
$reference=(new DateTimeImmutable('-1 second',new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM);
$failedRun=null;
try {
    $service->calculatePercentiles($id,'STRICT_PIT',$reference,$actor,'TEST: durable preview failure');
} catch(VesselRiskPreviewFailure $e) {
    $failedRun=$service->getRun($e->runId);
    $check($e->getPrevious()?->getMessage()==='TEST: intentional preview provider failure','Original failure cause preserved.');
}
$check($failedRun!==null&&$failedRun['status']==='FAILED','Failure is durable, not COMPLETED or left running.');
$check($failedRun['input_manifest']['inputs_complete']===false&&$failedRun['rows']===[],'Incomplete inputs never claim replayable evidence.');
$check($failedRun['result']['parameters']===[],'Failure never fabricates thresholds or zero samples.');
$audit=$db->prepare("SELECT COUNT(*) FROM audit_logs a JOIN vessel_risk_config_audit_details d ON d.audit_log_id=a.id
    WHERE a.action='VR_PREVIEW_FAILED' AND a.record_id=? AND d.config_version_id=?");
$audit->execute([$failedRun['id'],$id]);
$check((int)$audit->fetchColumn()===1,'Failed run and structured audit committed together.');
$rejected=false;
try{$service->applyThresholds((int)$failedRun['id'],$id,$before['revision'],$actor,'TEST: reject failed run apply');}
catch(DomainException $e){$rejected=true;}
$check($rejected,'Failed run cannot be applied.');
$counts=static function()use($db):array{
    $counts=[];foreach(['vessel_risk_preview_runs','audit_logs','vessel_risk_config_audit_details']as$table){
        $counts[$table]=(int)$db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    }return $counts;
};
$beforeAuditFailure=$counts();
$trigger='vr_v2_test_preview_failure_audit';
$reason='TEST: atomic preview failure audit';
$exists=$db->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');
$exists->execute([$trigger]);
if((int)$exists->fetchColumn()!==0)throw new RuntimeException('Failure-test trigger already exists.');
$db->exec("CREATE TRIGGER `$trigger` BEFORE INSERT ON vessel_risk_config_audit_details FOR EACH ROW
    BEGIN IF NEW.change_reason=".$db->quote($reason)." THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST_PREVIEW_AUDIT_FAILURE'; END IF; END");
try {
    $rejected=false;
    try{$service->simulate($id,'STRICT_PIT',$reference,$actor,$reason);}
    catch(PDOException $e){if($e->getCode()!=='45000')throw $e;$rejected=true;}
    $check($rejected&&$counts()===$beforeAuditFailure,'Failure-audit error rolls back failed run, audit and details.');
} finally {
    $db->exec("DROP TRIGGER `$trigger`");
}
$check($configurations->getVersion($id)['hash']===$before['hash'],'Failed preview never changes Draft criteria.');
$check($db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn()===$assessmentCount,'Failed preview never changes assessments.');
$manifest['preview_failure_validation']=['status'=>'PASS','assertions'=>$checkCount,'failed_run_id'=>(int)$failedRun['id']];
file_put_contents($root.'/fixture.json',json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($manifest['preview_failure_validation'],JSON_THROW_ON_ERROR),PHP_EOL;
