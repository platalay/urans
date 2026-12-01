<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/private/config/config.php';
require_once dirname(__DIR__).'/private/classes/VesselRiskConfigurationService.php';
$directory=realpath($argv[1]??'');
if(PHP_SAPI!=='cli'||APP_ENV!=='development'||!in_array(DB_HOST,['localhost','127.0.0.1'],true)||!$directory||!is_file($directory.'/fixture.json')){
    throw new RuntimeException('Existing isolated fixture required.');
}
$manifest=json_decode(file_get_contents($directory.'/fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aurans_test_v2_[a-f0-9]{12}\z/',$manifest['database'])||$manifest['database']===DB_NAME){
    throw new RuntimeException('Unexpected fixture database.');
}
$db=new PDO('mysql:host='.DB_HOST.';dbname='.$manifest['database'].';charset='.DB_CHARSET,DB_USER,DB_PASS,[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$checks=[];
$check=static function(bool $ok,string $why)use(&$checks):void{
    $checks[]=['test'=>$why,'status'=>$ok?'PASS':'FAIL']; if(!$ok)throw new RuntimeException($why);
};
$cookie=$directory.'/http-validation-cookies.txt';
$request=static function(string $path,?array $post=null)use($manifest,$cookie,$check,$directory):array{
    $curl=curl_init('http://127.0.0.1:'.$manifest['port'].'/URANS'.$path);
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie,
        CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>30]);
    if($post!==null)curl_setopt($curl,CURLOPT_POSTFIELDS,http_build_query($post));
    $response=curl_exec($curl);
    if($response===false)throw new RuntimeException(curl_error($curl));
    $status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
    $size=curl_getinfo($curl,CURLINFO_HEADER_SIZE);
    curl_close($curl);
    $body=substr($response,$size);
    if(preg_match('/Fatal error|Uncaught |Warning:|Deprecated:|Notice:/',$body)){
        file_put_contents($directory.'/http-validation-failure.html',$body);
        preg_match('/(?:Fatal error|Uncaught |Warning:|Deprecated:|Notice:).{0,500}/s',strip_tags($body),$error);
        throw new RuntimeException('PHP error in '.$path.': '.($error[0]??'See saved fixture response.'));
    }
    return ['status'=>$status,'body'=>$body,'headers'=>substr($response,0,$size)];
};
$csrf=static function(string $html):array{
    $dom=new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $node=(new DOMXPath($dom))->query('//input[@name="'.CSRF_TOKEN_NAME.'"]')->item(0);
    if(!$node)throw new RuntimeException('CSRF token missing.');
    return [CSRF_TOKEN_NAME=>$node->getAttribute('value')];
};
$login=static function(string $role)use($request,$csrf,$check):array{
    $request('/logout.php');
    $page=$request('/login.php');
    $token=$csrf($page['body']);
    $response=$request('/login.php',$token+['username'=>'v2_fixture_'.$role,'password'=>'Isolated-V2-fixture-only-2026!']);
    $check($response['status']===302,'Isolated '.$role.' login');
    return $token;
};
try{
    $path='/superuser/vessel_risk/index.php?id='.(int)$manifest['default_draft_id'];
    $check($request($path)['status']===302,'Unauthenticated direct URL denied');
    $versions=$db->query('SELECT COUNT(*) FROM vessel_risk_config_versions')->fetchColumn();
    foreach(['admin','inspector']as$role){
        $token=$login($role);
        $denied=$request($path);
        $check($denied['status']===302&&str_contains($denied['headers'],'/URANS/index.php'),$role.' configuration GET denied by standard role redirect');
        $deniedPost=$request($path,$token+['action'=>'create','reason'=>'TEST forbidden']);
        $check($deniedPost['status']===302&&str_contains($deniedPost['headers'],'/URANS/index.php'),$role.' direct POST denied by standard role redirect');
        $check($db->query('SELECT COUNT(*) FROM vessel_risk_config_versions')->fetchColumn()===$versions,'Denied '.$role.' request did not mutate configuration');
    }
    $login('superuser');
    $page=$request($path);
    $check($page['status']===200&&str_contains($page['body'],'id="configuration-form"'),'Superuser configuration page renders real controls');
    $token=$csrf($page['body']);
    $check($request($path,['action'=>'create','reason'=>'TEST invalid CSRF'])['status']===400,'Missing CSRF rejected HTTP400');
    $service=new VesselRiskConfigurationService($db);
    $id=(int)$manifest['default_draft_id'];
    $draft=$service->getVersion($id);
    $editable=$draft['payload'];
    unset($editable['engine_version'],$editable['final_override_policy']);
    $before=$draft['hash'];
    $post=$token+['id'=>$id,'revision'=>$draft['revision'],'action'=>'save','reason'=>'TEST invalid weights','payload'=>$editable];
    $post['payload']['parameters']['P01']['weight']=(float)$post['payload']['parameters']['P01']['weight']-1;
    $check($request($path,$post)['status']===422,'Invalid weights rejected server-side HTTP422');
    $post['payload']=$editable; $post['payload']['final_override_policy']='DISABLED';
    $check($request($path,$post)['status']===422,'Mandatory override cannot be overposted');
    $post['payload']=$editable; $post['payload']['parameters']['P08']['evaluation_days']=59;
    $check($request($path,$post)['status']===422,'Nondivisible P08 reference blocks rejected');
    $post['payload']=$editable; $post['payload']['parameters']['P01']['score_low']=75;
    $check($request($path,$post)['status']===422,'Descending parameter scores rejected');
    $check($service->getVersion($id)['hash']===$before,'Invalid POSTs left criteria hash unchanged');
    $check($request($path,$token+['id'=>$id,'revision'=>$draft['revision'],'action'=>'publish',
        'effective_from'=>(new DateTimeImmutable('+10 seconds'))->format(DATE_ATOM),'reason'=>'TEST no confirmation'])['status']===422,
        'Publish requires explicit confirmation');
    $published=$service->effectiveAt((new DateTimeImmutable('now'))->format(DATE_ATOM));
    $locked=$request($path,$token+['id'=>$published['id'],'revision'=>$published['revision'],'action'=>'save',
        'reason'=>'TEST immutable','payload'=>$published['payload']]);
    $check(in_array($locked['status'],[409,422],true),'Published criteria rejected via direct endpoint');
    $request('/change_language.php?lang=en');
    $english=$request($path);
    $check($english['status']===200&&str_contains($english['body'],'Vessel Risk Configuration'),'English UI renders');
    $request('/change_language.php?lang=th');
    $thai=$request($path);
    $check($thai['status']===200&&str_contains($thai['body'],'ตั้งค่าความเสี่ยงเรือ'),'Thai UI renders');
    $th=require dirname(__DIR__).'/private/lang/th/vessel_risk_configuration.php';
    $en=require dirname(__DIR__).'/private/lang/en/vessel_risk_configuration.php';
    $check(array_keys($th)===array_keys($en),'TH/EN localization key parity');
    if(isset($manifest['preview_failure_validation']['failed_run_id'])){
        $failed=$request($path.'&run='.(int)$manifest['preview_failure_validation']['failed_run_id']);
        $check($failed['status']===200&&str_contains($failed['body'],'PREVIEW_EXECUTION_FAILED'),'Failed preview history renders explicit failure.');
        $check(!str_contains($failed['body'],'name="action" value="apply"'),'Failed preview never renders an Apply action.');
    }
    $inspectorToken=$login('inspector');
    $count=$db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn();
    $view=$request('/inspector/notification/view.php?id='.(int)$manifest['notification_id']);
    $check($view['status']===200&&str_contains($view['body'],'id="vessel-risk-v2"'),'Existing inspector result page renders V2');
    $check($db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn()===$count,'Result GET never reassesses');
    $retry=$request('/inspector/notification/view.php?id='.(int)$manifest['notification_id'],
        $inspectorToken+['action'=>'retry_vessel_risk']);
    $check($retry['status']===409&&$db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn()===$count,
        'Live OFF prevents direct V2 retry and does not replace it with V1');
    $check($request($path)['status']===302,'Result viewing does not grant configuration access');
    file_put_contents($directory.'/http-validation-results.json',json_encode(['status'=>'PASS','assertions'=>count($checks),'results'=>$checks],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['status'=>'PASS','assertions'=>count($checks)]),PHP_EOL;
}finally{
    if(is_file($cookie))unlink($cookie);
}
