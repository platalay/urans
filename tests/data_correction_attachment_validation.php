<?php

function dcm_attachment_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

function run_data_correction_attachment_validation(PDO $database, string $address, string $storage): void
{
    require_once dirname(__DIR__) . '/private/classes/DataCorrectionAttachmentService.php';
    require_once dirname(__DIR__) . '/private/classes/DataCorrectionRecipient.php';
    $configPath = dirname(__DIR__) . '/private/config/data_correction_attachments.php';
    $envKeys = ['URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED', 'URANS_DATA_CORRECTION_ATTACHMENT_ROOT'];
    $savedRequestEnv = [];
    $savedProcessEnv = [];
    foreach ($envKeys as $key) {
        $savedRequestEnv[$key] = $_ENV[$key] ?? null;
        $savedProcessEnv[$key] = getenv($key);
    }
    try {
        $_ENV[$envKeys[0]] = '1';
        $_ENV[$envKeys[1]] = $storage;
        foreach ($envKeys as $key) { putenv($key); }
        $settings = require $configPath;
        dcm_attachment_assert($settings['enabled'] === true && $settings['root'] === $storage
            && DataCorrectionAttachmentService::isAvailable($database, $settings),
            'Request-local attachment readiness was lost when process environment disappeared.');
        putenv($envKeys[0] . '=0');
        putenv($envKeys[1] . '=invalid-process-root');
        $settings = require $configPath;
        dcm_attachment_assert($settings['enabled'] === true && $settings['root'] === $storage,
            'Process environment overrode the loaded request attachment configuration.');
        $_ENV[$envKeys[0]] = '0';
        putenv($envKeys[0] . '=1');
        dcm_attachment_assert((require $configPath)['enabled'] === false,
            'Request-local disabled flag was overridden by process environment.');
        $_ENV[$envKeys[0]] = '';
        $_ENV[$envKeys[1]] = '';
        $settings = require $configPath;
        dcm_attachment_assert($settings['enabled'] === false && $settings['root'] === '',
            'Explicit empty request settings did not fail closed.');
        foreach ($envKeys as $key) { unset($_ENV[$key]); }
        putenv($envKeys[1] . '=' . $storage);
        $settings = require $configPath;
        dcm_attachment_assert($settings['enabled'] === true && $settings['root'] === $storage,
            'Process-only attachment configuration no longer works.');
    } finally {
        foreach ($envKeys as $key) {
            if ($savedRequestEnv[$key] === null) { unset($_ENV[$key]); }
            else { $_ENV[$key] = $savedRequestEnv[$key]; }
            putenv($savedProcessEnv[$key] === false ? $key : $key . '=' . $savedProcessEnv[$key]);
        }
    }
    echo "PASS: request-local attachment configuration survives missing/conflicting process environment, respects disabled/empty values and supports process-only configuration\n";

    vessel_db_seed($database, 'users', ['id'=>8,'username'=>'synthetic_liaison_other','full_name'=>'Other liaison','email'=>'other-liaison@example.invalid','password_hash'=>password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT),'role'=>'liaison','country_id'=>1,'is_active'=>1]);
    $send = static function (string $role, array $fields, array $files = [], bool $token = true, string $language = 'en') use (&$address): array {
        $boundary = 'DCMTEST' . bin2hex(random_bytes(8));
        if ($token) { $fields['test_token'] = 'valid-test-token'; }
        $body = '';
        foreach ($fields as $name=>$value) {
            $body .= '--'.$boundary."\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        foreach ($files as $file) {
            $body .= '--'.$boundary."\r\nContent-Disposition: form-data; name=\"evidence_files[]\"; filename=\"".$file['name']."\"\r\nContent-Type: ".($file['type'] ?? 'application/octet-stream')."\r\n\r\n".$file['bytes']."\r\n";
        }
        $body .= '--'.$boundary."--\r\n";
        $context = stream_context_create(['http'=>['method'=>'POST','header'=>"X-Test-Role: $role\r\nX-Test-Lang: $language\r\nContent-Type: multipart/form-data; boundary=$boundary",'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>30]]);
        $responseBody = file_get_contents('http://'.$address.'/data_correction_message/process.php',false,$context);
        preg_match('/\s(\d{3})\s/',$http_response_header[0] ?? '',$status);
        return ['status'=>(int)($status[1] ?? 0),'body'=>$responseBody ?: '','headers'=>implode("\n",$http_response_header ?? [])];
    };
    $read = static function (int $attachmentId, string $role, string $mode='download', int $userId=0) use (&$address): array {
        $url = 'http://'.$address.'/data_correction_message/attachment.php';
        $context = stream_context_create(['http'=>['header'=>"X-Test-Role: $role\r\nX-Test-User-ID: $userId",'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
        $body = file_get_contents($url.'?id='.$attachmentId.'&mode='.rawurlencode($mode),false,$context);
        preg_match('/\s(\d{3})\s/',$http_response_header[0] ?? '',$status);
        return ['status'=>(int)($status[1] ?? 0),'body'=>$body === false ? '' : $body,'headers'=>implode("\n",$http_response_header ?? [])];
    };
    $state = static function () use ($database,$storage): string {
        $snapshot = [];
        foreach (['data_correction_messages','data_correction_message_attachments','audit_logs','system_notifications','system_notification_reads'] as $table) {
            $snapshot[$table] = $database->query('SELECT * FROM `'.$table.'` ORDER BY id')->fetchAll();
        }
        foreach (glob($storage.'/*') ?: [] as $path) { $snapshot['files'][basename($path)] = hash_file('sha256',$path); }
        return hash('sha256',serialize($snapshot));
    };
    $base = ['action'=>'create','subject'=>'Read-only evidence request','category_code'=>'06','recipient_role'=>'admin','data_type'=>'Information not limited to a vessel','reference_value'=>'','current_data_detail'=>'A document value may be inconsistent.','requested_data_detail'=>'','note'=>'Optional details for review.'];
    $roles = ['inspector','liaison','neighboring','admin','superuser'];
    $before = $state();
    $eventState = static function () use ($database): string {
        return hash('sha256',serialize($database->query('SELECT * FROM system_notification_events ORDER BY id')->fetchAll())
            .serialize($database->query('SELECT * FROM system_notification_event_roles ORDER BY id')->fetchAll()));
    };
    $eventsBefore = $eventState();
    $schema=$database->query('SHOW CREATE TABLE data_correction_message_attachments')->fetch(PDO::FETCH_NUM)[1];
    foreach (['fk_data_correction_attachment_request','fk_data_correction_attachment_uploader','ck_data_correction_attachment_size'] as $constraint) {
        dcm_attachment_assert(strpos($schema,$constraint)!==false,'Prepared attachment migration constraint missing: '.$constraint);
    }

    foreach (['th','en'] as $language) {
        $indexContext = stream_context_create(['http'=>['header'=>"X-Test-Role: liaison\r\nX-Test-Lang: $language",'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
        $page = file_get_contents('http://'.$address.'/data_correction_message/index.php',false,$indexContext);
        $page = (string)$page;
        $modal = new DOMDocument();
        @$modal->loadHTML('<?xml encoding="UTF-8">'.$page);
        $xpath = new DOMXPath($modal);
        $form = $xpath->query('//form[@id="dcmCreateForm"]')->item(0);
        dcm_attachment_assert($form !== null && $form->getAttribute('enctype')==='multipart/form-data','Shared submit form missing for Liaison '.$language);
        dcm_attachment_assert($xpath->query('//select[@name="data_type"]')->length===0 && $xpath->query('//input[@name="data_type"][@type="text"]')->length===1,'Data Type is not free text.');
        dcm_attachment_assert($xpath->query('//input[@name="reference_value"][@required]')->length===0,'Reference became required.');
        dcm_attachment_assert($xpath->query('//textarea[@name="current_data_detail"][@required]')->length===1,'Problem description is not required.');
        dcm_attachment_assert($xpath->query('//textarea[@name="requested_data_detail"][@required]')->length===0,'Suggested Correction is not optional.');
        dcm_attachment_assert($xpath->query('//textarea[@name="note"]')->length===1,'Additional Details no longer uses note.');
        dcm_attachment_assert($xpath->query('//input[@name="evidence_files[]"][@multiple][contains(@accept,".pdf") and contains(@accept,".jpg") and contains(@accept,".png")]')->length===1,'Optional multi-file evidence control missing.');
    }

    $createdIds = [];
    foreach ($roles as $index=>$role) {
        $payload = $base;
        $payload['subject'] .= ' '.$role;
        $payload['data_type'] = ['Vessel Registry','Fishing License','Other Document','Other fact','Reference data'][$index];
        if ($index === 0) { $payload['requested_data_detail'] = 'Correct value is known'; }
        $result = $send($role,$payload,[],true,'en');
        $json = json_decode($result['body'],true);
        dcm_attachment_assert($result['status']===200 && !empty($json['success']),'No-file/optional-correction submit failed for '.$role.': '.$result['body']);
        $createdIds[] = (int)$json['id'];
    }
    $emptySuggestion = $database->query('SELECT requested_data_detail FROM data_correction_messages WHERE id='.(int)$createdIds[1])->fetchColumn();
    dcm_attachment_assert($emptySuggestion==='' && $database->query('SELECT reference_value FROM data_correction_messages WHERE id='.(int)$createdIds[1])->fetchColumn()===null,'Optional fields did not persist as empty string/NULL.');
    dcm_attachment_assert((int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='DATA_CORRECTION_CREATE'")->fetchColumn()>=5,'Existing DATA_CORRECTION_CREATE Audit did not run.');
    dcm_attachment_assert((int)$database->query("SELECT COUNT(*) FROM system_notifications WHERE event_code='DATA_CORRECTION_CREATE'")->fetchColumn()>=5,'Existing DATA_CORRECTION_CREATE Notification did not run.');
    dcm_attachment_assert((int)$database->query('SELECT COUNT(*) FROM data_correction_message_attachments')->fetchColumn()===0,'No-file requests unexpectedly created attachments.');

    foreach (['international','executive'] as $role) {
        $result = $send($role,$base);
        dcm_attachment_assert($result['status']===401,'Excluded role gained request submission permission: '.$role);
    }
    $stateBeforeCsrf = $state();
    dcm_attachment_assert($send('liaison',$base,[],false)['status']===419 && $state()===$stateBeforeCsrf,'CSRF rejection created request/Audit/Notification data.');
    foreach ([array_replace($base,['subject'=>'']),array_replace($base,['data_type'=>'']),array_replace($base,['current_data_detail'=>''])] as $invalid) {
        dcm_attachment_assert($send('inspector',$invalid)['status']===422 && $state()===$stateBeforeCsrf,'Required field validation failed.');
    }
    dcm_attachment_assert($send('liaison',array_replace($base,['evidence_file_count'=>'1']))['status']===422 && $state()===$stateBeforeCsrf,'A batch with all expected files missing created a request.');

    $image = imagecreatetruecolor(2,2);
    $color = imagecolorallocate($image,20,90,130);
    imagefill($image,0,0,$color);
    ob_start(); imagejpeg($image); $jpeg = ob_get_clean(); imagedestroy($image);
    $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=');
    $files = [['name'=>'evidence.pdf','bytes'=>$pdf],['name'=>'evidence.png','bytes'=>$png],['name'=>'evidence.jpeg','bytes'=>$jpeg]];
    $attachedPayload = array_replace($base,['subject'=>'Request with three evidence files','reference_value'=>'Document No. DC-77','requested_data_detail'=>'']);
    $result = $send('inspector',$attachedPayload,$files,true,'en');
    $response = json_decode($result['body'],true);
    dcm_attachment_assert($result['status']===200 && !empty($response['success']),'PDF/JPG/PNG multi-file create failed: '.$result['body']);
    $requestId = (int)$response['id'];
    $metadata = $database->query('SELECT * FROM data_correction_message_attachments WHERE data_correction_message_id='.$requestId.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    dcm_attachment_assert(count($metadata)===3 && count(glob($storage.'/*'))===3,'Evidence metadata/files were not linked to the created Request ID.');
    foreach ($metadata as $index=>$row) {
        dcm_attachment_assert((int)$row['data_correction_message_id']===$requestId && (int)$row['uploaded_by']===5 && hash_file('sha256',$storage.'/'.$row['stored_file_name'])===$row['sha256'],'Evidence metadata/hash ownership mismatch.');
        dcm_attachment_assert((int)$row['file_size']===strlen($files[$index]['bytes']),'Stored evidence size mismatch.');
    }
    $auditRow = $database->query("SELECT * FROM audit_logs WHERE action='DATA_CORRECTION_CREATE' AND record_id=".$requestId.' ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    dcm_attachment_assert($auditRow && (int)$auditRow['user_id']===5,'Create Audit actor/Request ID missing for evidence submit.');
    $notificationRows = $database->query("SELECT COUNT(*) FROM system_notifications WHERE event_code='DATA_CORRECTION_CREATE'")->fetchColumn();
    dcm_attachment_assert((int)$notificationRows===6,'Existing Create Notification event was dropped for evidence submit.');

    $fetch = static function (string $role,int $id) use (&$address): array {
        $fields=['action'=>'fetch','id'=>(string)$id,'test_token'=>'valid-test-token'];
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>"X-Test-Role: $role\r\nX-Test-Lang: en\r\nContent-Type: application/x-www-form-urlencoded",'content'=>http_build_query($fields),'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
        $body=file_get_contents('http://'.$address.'/data_correction_message/process.php',false,$context);
        preg_match('/\s(\d{3})\s/',$http_response_header[0]??'',$status);
        return ['status'=>(int)($status[1]??0),'body'=>$body?:''];
    };
    $ownerFetch=$fetch('inspector',$requestId);
    $ownerData=json_decode($ownerFetch['body'],true)['data']??[];
    dcm_attachment_assert($ownerFetch['status']===200 && count($ownerData['attachments']??[])===3,'Request owner cannot list attached evidence.');
    dcm_attachment_assert($fetch('liaison',$requestId)['status']===403 && $fetch('neighboring',$requestId)['status']===403,'Other submitters can access the Request evidence metadata.');
    dcm_attachment_assert(count(json_decode($fetch('admin',$requestId)['body'],true)['data']['attachments']??[])===3,'Admin cannot access evidence for review.');
    foreach ($metadata as $row) {
        $preview=$read((int)$row['id'],'inspector','preview');
        $download=$read((int)$row['id'],'inspector','download');
        $expected=$files[array_search($row['original_file_name'],array_column($metadata,'original_file_name'),true)]['bytes'];
        dcm_attachment_assert($preview['status']===200 && $preview['body']===$expected && strpos($preview['headers'],'Content-Disposition: inline;')!==false && strpos($preview['headers'],'X-Content-Type-Options: nosniff')!==false,'Secure evidence preview failed: '.$row['mime_type'].' HTTP '.$preview['status'].' headers '.$preview['headers'].' bytes '.strlen($preview['body']).'/'.strlen($expected));
        dcm_attachment_assert($download['status']===200 && $download['body']===$expected && strpos($download['headers'],'Content-Disposition: attachment;')!==false,'Secure evidence download failed: '.$row['mime_type']);
        dcm_attachment_assert($read((int)$row['id'],'liaison','preview')['status']===403 && $read((int)$row['id'],'admin','download')['status']===200,'Evidence role/IDOR permission mismatch.');
    }

    foreach ([['name'=>'spoof.pdf','bytes'=>$png],['name'=>'spoof.gif','bytes'=>$png],['name'=>'empty.pdf','bytes'=>''],['name'=>'oversize.pdf','bytes'=>$pdf.str_repeat('x',10485761-strlen($pdf))]] as $invalidFile) {
        $beforeInvalid=$state();
        dcm_attachment_assert($send('inspector',array_replace($base,['subject'=>'Invalid evidence '.$invalidFile['name']]),[$invalidFile])['status']===422 && $state()===$beforeInvalid,'Invalid evidence accepted: '.$invalidFile['name']);
    }
    $exactLimit = ['name'=>'exact-limit.pdf','bytes'=>$pdf.str_repeat(' ',10485760-strlen($pdf))];
    $limitResult = $send('liaison', array_replace($base,['subject'=>'Exact 10 MiB evidence']), [$exactLimit]);
    dcm_attachment_assert($limitResult['status']===200,'Exactly 10 MiB was not accepted: '.$limitResult['body']);
    $limitRequestId = (int)json_decode($limitResult['body'],true)['id'];
    $limitAttachmentId = (int)$database->query('SELECT id FROM data_correction_message_attachments WHERE data_correction_message_id='.$limitRequestId)->fetchColumn();
    dcm_attachment_assert($read($limitAttachmentId,'liaison','preview')['body']===$exactLimit['bytes'],'Exact-limit preview bytes differ.');
    dcm_attachment_assert($read($limitAttachmentId,'liaison','preview',8)['status']===403,'A second liaison could read the first liaison evidence.');
    unset($exactLimit);

    foreach ($roles as $role) {
        $result=$send($role,array_replace($base,['subject'=>'Evidence role '.$role]),[['name'=>'role.pdf','bytes'=>$pdf]]);
        dcm_attachment_assert($result['status']===200,'Attachment create failed for '.$role);
        $roleRequestId=(int)json_decode($result['body'],true)['id'];
        $attachmentId=(int)$database->query('SELECT id FROM data_correction_message_attachments WHERE data_correction_message_id='.$roleRequestId)->fetchColumn();
        dcm_attachment_assert(count(json_decode($fetch($role,$roleRequestId)['body'],true)['data']['attachments']??[])===1,'Owner metadata unavailable for '.$role);
        foreach (array_merge($roles,['international','executive','guest','port']) as $reader) {
            $result=$read($attachmentId,$reader,'preview');
            $expectedStatus=in_array($reader,[$role,'admin'],true) ? 200 : ($reader==='guest' ? 302 : 403);
            dcm_attachment_assert($result['status']===$expectedStatus,'Attachment access mismatch: '.$role.' / '.$reader.' HTTP '.$result['status']);
        }
    }
    echo "PASS: all five sender roles upload/read own evidence; recipient Admin reads shared files, unrelated roles including Superuser denied; exact 10 MiB accepted and +1 byte rejected\n";

    $missingId=(int)$metadata[0]['id'];
    $stored=$metadata[0]['stored_file_name'];
    $path=$storage.'/'.$stored;
    $database->prepare('UPDATE data_correction_message_attachments SET stored_file_name=? WHERE id=?')->execute(['../outside.pdf',$missingId]);
    dcm_attachment_assert($read($missingId,'inspector')['status']===404,'Stored-path traversal was served.');
    $database->prepare('UPDATE data_correction_message_attachments SET stored_file_name=? WHERE id=?')->execute([$stored,$missingId]);
    rename($path,$path.'.missing');
    dcm_attachment_assert($read($missingId,'inspector')['status']===404,'Missing evidence file was served.');
    rename($path.'.missing',$path);
    $originalBytes=file_get_contents($path);
    file_put_contents($path,$originalBytes.'tamper');
    dcm_attachment_assert($read($missingId,'inspector')['status']===503,'Hash-mismatched evidence was served.');
    file_put_contents($path,$originalBytes);

    $resolved=$send('admin',['action'=>'admin_update','id'=>(string)$requestId,'status'=>'RESOLVED','admin_reply'=>'Evidence reviewed']);
    dcm_attachment_assert($resolved['status']===200 && (string)$database->query('SELECT status FROM data_correction_messages WHERE id='.$requestId)->fetchColumn()==='RESOLVED' && (int)$database->query('SELECT COUNT(*) FROM data_correction_message_attachments WHERE data_correction_message_id='.$requestId)->fetchColumn()===3,'Existing Admin status workflow did not retain evidence.');

    $beforeFailure=$state();
    $database->exec("CREATE TRIGGER dcm_attachment_insert_fail BEFORE INSERT ON data_correction_message_attachments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic DCM attachment insert failure'");
    $failed=$send('inspector',array_replace($base,['subject'=>'Attachment DB rollback']),[['name'=>'rollback.pdf','bytes'=>$pdf]]);
    $database->exec('DROP TRIGGER dcm_attachment_insert_fail');
    dcm_attachment_assert($failed['status']===500 && $state()===$beforeFailure,'Database failure left a Request, attachment metadata, Audit, Notification or orphan file.');

    $database->exec("CREATE TRIGGER dcm_audit_insert_fail BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic DCM Audit failure'");
    $failed=$send('inspector',array_replace($base,['subject'=>'Attachment Audit rollback']),[['name'=>'audit-fail.pdf','bytes'=>$pdf.'% audit failure unique']]);
    $database->exec('DROP TRIGGER dcm_audit_insert_fail');
    dcm_attachment_assert($failed['status']===500 && $state()===$beforeFailure,'Audit failure left a Request, metadata, Notification or orphan file.');

    $database->exec("CREATE TRIGGER dcm_notification_insert_fail BEFORE INSERT ON system_notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic DCM Notification failure'");
    $failed=$send('inspector',array_replace($base,['subject'=>'Attachment Notification rollback']),[['name'=>'notification-fail.pdf','bytes'=>$pdf.'% notification failure unique']]);
    $database->exec('DROP TRIGGER dcm_notification_insert_fail');
    dcm_attachment_assert($failed['status']===500 && $state()===$beforeFailure,'Notification failure left a Request, metadata, Audit or orphan file.');

    $database->exec("CREATE TRIGGER dcm_inbox_insert_fail BEFORE INSERT ON system_notification_reads FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic DCM Inbox failure'");
    $failed=$send('liaison',array_replace($base,['subject'=>'Attachment Inbox rollback']),[['name'=>'inbox-fail.pdf','bytes'=>$pdf]]);
    $database->exec('DROP TRIGGER dcm_inbox_insert_fail');
    dcm_attachment_assert($failed['status']===500 && $state()===$beforeFailure,'Inbox failure left partial data or files.');

    $sandbox = dirname($storage);
    $notificationRequest = static function (string $role, string $path, ?array $fields=null) use (&$address): array {
        $context=stream_context_create(['http'=>[
            'method'=>$fields===null ? 'GET' : 'POST',
            'header'=>"X-Test-Role: $role\r\nContent-Type: application/x-www-form-urlencoded",
            'content'=>$fields===null ? '' : http_build_query($fields),
            'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10,
        ]]);
        $body=file_get_contents('http://'.$address.'/notifications/'.$path,false,$context);
        preg_match('/\s(\d{3})\s/',$http_response_header[0]??'',$status);
        return ['status'=>(int)($status[1]??0),'json'=>json_decode((string)$body,true)];
    };
    $inboxCreate=$send('liaison',array_replace($base,['subject'=>'Liaison inbox evidence flow']),[['name'=>'inbox.pdf','bytes'=>$pdf]]);
    dcm_attachment_assert($inboxCreate['status']===200,'Liaison inbox flow create failed.');
    $inboxRequestId=(int)json_decode($inboxCreate['body'],true)['id'];
    $notificationId=(int)$database->query("SELECT MAX(id) FROM system_notifications WHERE event_code='DATA_CORRECTION_CREATE'")->fetchColumn();
    $recipientIds=$database->query('SELECT user_id FROM system_notification_reads WHERE system_notification_id='.$notificationId.' ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN);
    dcm_attachment_assert(array_map('intval',$recipientIds)===[1,3],'Create notification must reach recipient role and sender.');
    foreach (['admin','liaison'] as $role) {
        $inbox=$notificationRequest($role,'fetch.php');
        dcm_attachment_assert($inbox['status']===200 && in_array($notificationId,array_map('intval',array_column($inbox['json']['items']??[],'id')),true),'Create notification absent from real inbox endpoint for '.$role);
    }
    $readFields=['test_token'=>'valid-test-token','system_notification_id'=>$notificationId];
    dcm_attachment_assert($notificationRequest('superuser','mark_read.php',$readFields)['status']===404,'Unrelated Superuser marked notification as read.');
    dcm_attachment_assert($notificationRequest('admin','mark_read.php',['system_notification_id'=>$notificationId])['status']===419,'Inbox accepted missing CSRF.');
    dcm_attachment_assert($notificationRequest('admin','mark_read.php',$readFields)['status']===200,'Recipient could not mark own notification read.');
    $adminInbox=$notificationRequest('admin','fetch.php');
    dcm_attachment_assert(!in_array($notificationId,array_map('intval',array_column($adminInbox['json']['items']??[],'id')),true),'Read notification still appears in unread inbox.');
    dcm_attachment_assert((int)$database->query('SELECT is_read FROM system_notification_reads WHERE system_notification_id='.$notificationId.' AND user_id=3')->fetchColumn()===0,'Mark-read altered sender inbox.');
    $updated=$send('admin',['action'=>'admin_update','id'=>$inboxRequestId,'status'=>'IN_PROGRESS','admin_reply'=>'Reviewing evidence']);
    dcm_attachment_assert($updated['status']===200,'Inbox flow reply/status update failed.');
    $updateAudit=$database->query("SELECT user_id,description FROM audit_logs WHERE action='DATA_CORRECTION_STATUS_UPDATE' AND record_id=".$inboxRequestId.' ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    dcm_attachment_assert($updateAudit && (int)$updateAudit['user_id']===1 && strpos($updateAudit['description'],'before=')!==false && strpos($updateAudit['description'],'after=')!==false && strpos($updateAudit['description'],'IN_PROGRESS')!==false,'Existing status Audit actor/before/after missing.');
    $replyNotifications=$database->query("SELECT id,event_code FROM system_notifications WHERE id>".$notificationId." AND event_code IN ('DATA_CORRECTION_REPLY','DATA_CORRECTION_STATUS_CHANGE') ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    dcm_attachment_assert(count($replyNotifications)===2,'Reply and status did not use both existing events.');
    $liaisonInbox=$notificationRequest('liaison','fetch.php');
    foreach ($replyNotifications as $notification) {
        $id=(int)$notification['id'];
        $recipients=$database->query('SELECT user_id FROM system_notification_reads WHERE system_notification_id='.$id)->fetchAll(PDO::FETCH_COLUMN);
        dcm_attachment_assert(array_map('intval',$recipients)===[1,3] && in_array($id,array_map('intval',array_column($liaisonInbox['json']['items']??[],'id')),true),'Reply/status inbox not scoped to sender and recipient role.');
    }
    echo 'DCM_INBOX_EVIDENCE='.json_encode([
        'create_recipient_ids'=>array_map('intval',$recipientIds),
        'reply_status_events'=>array_column($replyNotifications,'event_code'),
        'reply_status_recipient_id'=>3,
        'admin_read_does_not_mark_sender_read'=>true,
        'status_audit_actor'=>(int)$updateAudit['user_id'],
        'status_audit_request_id'=>$inboxRequestId,
    ],JSON_UNESCAPED_SLASHES)."\n";
    echo "PASS: existing notification fetch/mark-read endpoints, sender and recipient role inboxes, CSRF/ownership/read isolation, and inbox-insert rollback\n";

    $getPage = static function () use (&$address): string {
        $context=stream_context_create(['http'=>['header'=>"X-Test-Role: liaison\r\nX-Test-Lang: en",'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
        return (string)file_get_contents('http://'.$address.'/data_correction_message/index.php',false,$context);
    };
    $withServer = static function (array $environment, array $ini, callable $check) use (&$address,$sandbox): void {
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
        dcm_attachment_assert(is_resource($socket),'Cannot allocate readiness test socket.');
        $variantAddress=stream_socket_get_name($socket,false); fclose($socket);
        $log=$sandbox.'/dcm_readiness_'.bin2hex(random_bytes(4)).'.log';
        $command=[PHP_BINARY,'-d','log_errors=1','-d','error_log='.$log];
        foreach ($ini as $key=>$value) { $command[]='-d'; $command[]=$key.'='.$value; }
        array_push($command,'-S',$variantAddress,'-t',$sandbox.'/public');
        $environment=array_merge(getenv(),$environment);
        $pipes=[];
        $server=proc_open($command,[0=>['pipe','r'],1=>['file',$log.'.http','a'],2=>['file',$log.'.http','a']],$pipes,null,$environment);
        dcm_attachment_assert(is_resource($server),'Cannot start readiness HTTP server.');
        $originalAddress=$address;
        try {
            fclose($pipes[0]);
            $ready=false; $deadline=microtime(true)+5;
            do { $probe=@stream_socket_client('tcp://'.$variantAddress,$errno,$error,0.2); if ($probe) { fclose($probe); $ready=true; } } while (!$ready && microtime(true)<$deadline);
            dcm_attachment_assert($ready,'Readiness server did not become responsive.');
            $address=$variantAddress;
            $check($log);
        } finally {
            $address=$originalAddress;
            proc_terminate($server); proc_close($server);
            foreach ([$log,$log.'.http'] as $path) { if (is_file($path)) { unlink($path); } }
        }
    };
    foreach ([
        ['URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED'=>'0'],
        ['URANS_DATA_CORRECTION_ATTACHMENT_ROOT'=>$storage.'/missing'],
        ['URANS_DATA_CORRECTION_ATTACHMENT_ROOT'=>dirname(__DIR__)],
        ['URANS_DATA_CORRECTION_ATTACHMENT_ROOT'=>'relative-storage'],
    ] as $environment) {
        $withServer($environment,[],static function (string $log) use ($getPage,$send,$fetch,$read,$state,$base,$pdf,$requestId,$missingId,$environment): void {
            $page=$getPage();
            dcm_attachment_assert(strpos($page,'id="evidenceFiles"')===false && strpos($page,'Evidence attachments are currently unavailable.')!==false,'Unready feature still exposes upload UI.');
            $before=$state();
            dcm_attachment_assert($send('liaison',$base,[['name'=>'disabled.pdf','bytes'=>$pdf]])['status']===503 && $state()===$before,'Unready upload did not reject without mutation.');
            $detail=$fetch('inspector',$requestId);
            $data=json_decode($detail['body'],true)['data']??[];
            dcm_attachment_assert($detail['status']===200 && ($data['attachments_available']??null)===false && ($data['attachments']??null)===[],'Unready attachments blocked request detail or appeared ready.');
            dcm_attachment_assert($read($missingId,'inspector')['status']===503,'Unready feature served a file.');
            dcm_attachment_assert($send('liaison',$base)['status']===200,'Unready attachments blocked a no-file request.');
            dcm_attachment_assert(is_file($log) && strpos(file_get_contents($log),'DCM evidence validation failed')!==false,'Unavailable storage was not logged by the existing PHP logger.');
        });
    }
    $withServer(['URANS_DCM_TEST_APP_ENV'=>'production'],[],static function () use ($getPage,$send,$base,$pdf): void {
        dcm_attachment_assert(strpos($getPage(),'id="evidenceFiles"')!==false,'Explicitly enabled production configuration is unavailable.');
        dcm_attachment_assert($send('liaison',$base,[['name'=>'production-gate.pdf','bytes'=>$pdf]])['status']===200,'Production gate rejected a prepared private test storage.');
    });
    $withServer(['URANS_DCM_TEST_APP_ENV'=>'production','URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED'=>'0'],[],static function () use ($getPage): void {
        dcm_attachment_assert(strpos($getPage(),'id="evidenceFiles"')===false,'Production feature opened without explicit opt-in.');
    });
    $withServer([],['post_max_size'=>'1M'],static function (string $log) use ($send,$state,$base,$pdf): void {
        $before=$state();
        $large=$pdf.str_repeat(' ',1048576-strlen($pdf));
        dcm_attachment_assert($send('liaison',$base,[['name'=>'post-limit.pdf','bytes'=>$large]])['status']===413 && $state()===$before,'Oversized multipart request was not rejected with HTTP 413 and no mutation.');
        dcm_attachment_assert(strpos(file_get_contents($log),'DCM request exceeds post_max_size')!==false,'Request limit rejection was not logged.');
    });
    $withServer([],['max_file_uploads'=>'1'],static function () use ($send,$state,$base,$pdf): void {
        $before=$state();
        $fields=array_replace($base,['evidence_file_count'=>'2']);
        $result=$send('liaison',$fields,[['name'=>'one.pdf','bytes'=>$pdf],['name'=>'two.pdf','bytes'=>$pdf]]);
        dcm_attachment_assert($result['status']===422 && $state()===$before,'PHP-truncated file batch created partial evidence.');
    });
    $withServer([],['upload_max_filesize'=>'1K'],static function () use ($send,$state,$base,$pdf): void {
        $before=$state();
        dcm_attachment_assert($send('liaison',$base,[['name'=>'ini-limit.pdf','bytes'=>$pdf.str_repeat(' ',2048)]])['status']===422 && $state()===$before,'UPLOAD_ERR_INI_SIZE was not rejected atomically.');
    });
    $settings=['enabled'=>true,'root'=>$storage];
    dcm_attachment_assert(!DataCorrectionAttachmentService::isAvailable(new PDO('sqlite::memory:'),$settings),'Missing attachment migration was incorrectly reported ready.');
    echo "PASS: disabled/missing/unsafe storage UI and API gates, no-file compatibility, explicit production opt-in, multipart POST/count/PHP upload limits and existing System Log\n";

    $workerPath = $sandbox.'/dcm_concurrent_client.php';
    file_put_contents($workerPath, <<<'PHP'
<?php
$url=$argv[1]; $subject=$argv[2]; $bytes=base64_decode($argv[3],true); $sessionId=bin2hex(random_bytes(12)); $boundary='DCMCONCURRENT'.bin2hex(random_bytes(8));
$fields=['test_token'=>'valid-test-token','action'=>'create','subject'=>$subject,'category_code'=>'06','recipient_role'=>'admin','data_type'=>'Concurrent review','reference_value'=>'','current_data_detail'=>'Concurrent evidence test','requested_data_detail'=>'','note'=>''];
$body=''; foreach($fields as $name=>$value){$body.='--'.$boundary."\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";}
$body.='--'.$boundary."\r\nContent-Disposition: form-data; name=\"evidence_files[]\"; filename=\"concurrent.pdf\"\r\nContent-Type: application/pdf\r\n\r\n".$bytes."\r\n--".$boundary."--\r\n";
$context=stream_context_create(['http'=>['method'=>'POST','header'=>"X-Test-Role: inspector\r\nCookie: URANS_VESSEL_ISOLATED_TEST=$sessionId\r\nContent-Type: multipart/form-data; boundary=$boundary",'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>30]]);
$response=file_get_contents($url,false,$context); preg_match('/\s(\d{3})\s/',$http_response_header[0]??'', $match); echo ($match[1]??'000')."\n".($response?:'');
PHP
    );
    $serverHandles=[]; $serverPipes=[]; $serverLogs=[]; $clientHandles=[]; $clientOutputs=[]; $clientErrors=[];
    try {
        for($i=0;$i<2;$i++){
            $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
            dcm_attachment_assert(is_resource($socket),'Cannot allocate local concurrency test socket.');
            $serverAddress=stream_socket_get_name($socket,false); fclose($socket);
            $serverLogs[$i]=$sandbox.'/dcm_concurrent_server_'.$i.'.log'; $serverPipes[$i]=[];
            $serverHandles[$i]=proc_open([PHP_BINARY,'-S',$serverAddress,'-t',$sandbox.'/public'],[0=>['pipe','r'],1=>['file',$serverLogs[$i],'a'],2=>['file',$serverLogs[$i],'a']],$serverPipes[$i]);
            if(is_resource($serverPipes[$i][0]??null)){fclose($serverPipes[$i][0]);}
            $deadline=microtime(true)+5; $ready=false;
            do{$probe=@stream_socket_client('tcp://'.$serverAddress,$errno,$error,0.2);if($probe){$ready=true;fclose($probe);}}while(!$ready&&microtime(true)<$deadline);
            dcm_attachment_assert($ready,'Concurrent correction HTTP server did not start.');
            $serverAddresses[$i]=$serverAddress;
        }
        $beforeMessages=(int)$database->query('SELECT COUNT(*) FROM data_correction_messages')->fetchColumn();
        $beforeAttachments=(int)$database->query('SELECT COUNT(*) FROM data_correction_message_attachments')->fetchColumn();
        $beforeFiles=count(glob($storage.'/*')?:[]);
        $beforeAudit=(int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='DATA_CORRECTION_CREATE'")->fetchColumn();
        $beforeNotifications=(int)$database->query("SELECT COUNT(*) FROM system_notifications WHERE event_code='DATA_CORRECTION_CREATE'")->fetchColumn();
        foreach($serverAddresses as $index=>$serverAddress){
            $clientOutputs[$index]=$sandbox.'/dcm_concurrent_client_'.$index.'.out'; $clientErrors[$index]=$sandbox.'/dcm_concurrent_client_'.$index.'.err';
            $clientPipes=[];
            $clientHandles[$index]=proc_open([PHP_BINARY,$workerPath,'http://'.$serverAddress.'/data_correction_message/process.php','Concurrent evidence '.$index,base64_encode($pdf)], [0=>['pipe','r'],1=>['file',$clientOutputs[$index],'w'],2=>['file',$clientErrors[$index],'w']],$clientPipes);
            if(is_resource($clientPipes[0]??null)){fclose($clientPipes[0]);}
        }
        $deadline=microtime(true)+40;
        foreach($clientHandles as $index=>$client){
            $status=proc_get_status($client);
            while($status['running']&&microtime(true)<$deadline){usleep(10000);$status=proc_get_status($client);}
            dcm_attachment_assert(!$status['running'],'Concurrent correction upload timed out.');
            proc_close($clientHandles[$index]); $clientHandles[$index]=null;
        }
        $statuses=[];
        foreach($clientOutputs as $output){$lines=file($output,FILE_IGNORE_NEW_LINES);$statuses[]=$lines[0]??'000';}
        dcm_attachment_assert($statuses===['200','200'],'Concurrent correction upload HTTP status mismatch: '.json_encode($statuses));
        dcm_attachment_assert((int)$database->query('SELECT COUNT(*) FROM data_correction_messages')->fetchColumn()===$beforeMessages+2,'Concurrent uploads lost a correction request.');
        dcm_attachment_assert((int)$database->query('SELECT COUNT(*) FROM data_correction_message_attachments')->fetchColumn()===$beforeAttachments+2 && count(glob($storage.'/*')?:[])===$beforeFiles+2,'Concurrent uploads lost or orphaned evidence.');
        dcm_attachment_assert((int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='DATA_CORRECTION_CREATE'")->fetchColumn()===$beforeAudit+2 && (int)$database->query("SELECT COUNT(*) FROM system_notifications WHERE event_code='DATA_CORRECTION_CREATE'")->fetchColumn()===$beforeNotifications+2,'Concurrent uploads missed existing Audit/Notification events.');
    } finally {
        foreach($clientHandles as $client){if(is_resource($client)){proc_terminate($client);proc_close($client);}}
        foreach($serverHandles as $index=>$server){if(is_resource($server)){proc_terminate($server);foreach($serverPipes[$index] as $pipe){if(is_resource($pipe)){fclose($pipe);}}proc_close($server);}}
        @unlink($workerPath);
        foreach(glob($sandbox.'/dcm_concurrent_*')?:[] as $temporary){@unlink($temporary);}
    }

    dcm_attachment_assert($eventState()===$eventsBefore,'Data Correction tests changed the existing Event Matrix.');
    $systemLog=(string)file_get_contents($sandbox.'/php_error.log');
    $expectedErrors=['DCM_ATTACHMENT_READ','dcm_attachment_integrity_failed','Synthetic DCM attachment insert failure','Synthetic DCM Audit failure','Synthetic DCM Notification failure','Synthetic DCM Inbox failure'];
    foreach ($expectedErrors as $expectedError) {
        dcm_attachment_assert(strpos($systemLog,$expectedError)!==false,'Existing System Log did not capture '.$expectedError);
    }
    echo 'DCM_SYSTEM_LOG_EVIDENCE='.json_encode($expectedErrors,JSON_UNESCAPED_SLASHES)."\n";
    echo "PASS: Data Correction roles/form validation, optional fields/files, PDF/JPG/PNG MIME/size, Secure Preview/Download, IDOR/path/hash, status retention, Audit/Event Matrix unchanged, rollback and concurrent uploads; isolated DB/storage only\n";
}