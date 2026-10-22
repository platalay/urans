<?php

function run_vessel_attachment_validation(PDO $database, string $address, string $storage, callable $request): void
{
    $send = static function (string $path, string $role, array $post = [], array $files = [], bool $token = true) use ($address): array {
        $boundary = 'DOCSTEST' . bin2hex(random_bytes(8));
        if ($token) { $post['test_token'] = 'valid-test-token'; }
        $body = '';
        foreach ($post as $key=>$value) { $body .= '--'.$boundary."\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n"; }
        foreach ($files as $file) { $body .= '--'.$boundary."\r\nContent-Disposition: form-data; name=\"documents[]\"; filename=\"".$file['name']."\"\r\nContent-Type: ".($file['type'] ?? 'application/pdf')."\r\n\r\n".$file['bytes']."\r\n"; }
        $body .= '--'.$boundary."--\r\n";
        $context = stream_context_create(['http'=>['method'=>'POST','header'=>"X-Test-Role: $role\r\nContent-Type: multipart/form-data; boundary=$boundary",'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>20]]);
        $content = file_get_contents('http://'.$address.$path,false,$context);
        preg_match('/\s(\d{3})\s/',$http_response_header[0],$status);
        return ['status'=>(int)$status[1],'body'=>$content,'headers'=>implode("\n",$http_response_header)];
    };
    $read = static function (int $id, string $role, string $mode='download') use ($address): array {
        $context = stream_context_create(['http'=>['header'=>'X-Test-Role: '.$role,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
        $body = file_get_contents('http://'.$address.'/vessel/attachments/download.php?id='.$id.'&mode='.rawurlencode($mode),false,$context);
        preg_match('/\s(\d{3})\s/',$http_response_header[0],$status);
        return ['status'=>(int)$status[1],'body'=>$body,'headers'=>implode("\n",$http_response_header)];
    };
    $count = static function () use ($database): int { return (int)$database->query('SELECT COUNT(*) FROM vessel_attachments')->fetchColumn(); };
    $state = static function () use ($database,$storage): string {
        $data = [];
        foreach (['vessel_attachments','audit_logs','system_notifications','system_notification_reads'] as $table) { $data[$table] = $database->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll(); }
        foreach (glob($storage.'/*') as $file) { $data['files'][basename($file)] = hash_file('sha256',$file); }
        return hash('sha256',serialize($data));
    };
    $runConcurrentPair = static function (string $action, int $attachmentId, string $bytes='') use ($database,$address,$storage): array {
        $testRoot=dirname($storage,3);
        $workerPath=$testRoot.'/attachment_concurrent_client.php';
        $worker= <<<'PHP'
<?php
$action=$argv[1]; $url=$argv[2]; $attachmentId=(int)$argv[3]; $bytes=base64_decode($argv[4] ?? '',true);
$boundary='CONCURRENT'.bin2hex(random_bytes(8)); $fields=['test_token'=>'valid-test-token'];
if ($action==='upload') { $fields+=['vessel_id'=>'1','license_id'=>'','document_type'=>'VESSEL_REGISTRATION','description'=>'Concurrent fixture']; }
else { $fields+=['vessel_id'=>'1','attachment_id'=>(string)$attachmentId]; }
$body=''; foreach ($fields as $name=>$value) { $body.='--'.$boundary."\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n"; }
if ($action==='upload') { $body.='--'.$boundary."\r\nContent-Disposition: form-data; name=\"documents[]\"; filename=\"concurrent.pdf\"\r\nContent-Type: application/pdf\r\n\r\n".$bytes."\r\n"; }
$body.='--'.$boundary."--\r\n";
$sessionId=bin2hex(random_bytes(12));
$context=stream_context_create(['http'=>['method'=>'POST','header'=>"X-Test-Role: liaison\r\nCookie: URANS_VESSEL_ISOLATED_TEST=$sessionId\r\nContent-Type: multipart/form-data; boundary=$boundary",'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>20]]);
file_get_contents($url,false,$context); preg_match('/\s(\d{3})\s/',$http_response_header[0] ?? '',$match); echo $match[1] ?? '000';
PHP;
        file_put_contents($workerPath,$worker);
        $parallelAddresses=[]; $serverLogs=[]; $serverPipeSets=[]; $servers=[];
        foreach ([0,1] as $index) {
            $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
            if (!$socket) { throw new RuntimeException('Concurrent test socket unavailable: '.$error); }
            $parallelAddresses[]=stream_socket_get_name($socket,false); fclose($socket);
            $serverLogs[]=$testRoot.'/attachment_parallel_server_'.$index.'.log';
            $serverPipeSets[$index]=[];
            $servers[$index]=proc_open([PHP_BINARY,'-S',$parallelAddresses[$index],'-t',$testRoot.'/public'],[0=>['pipe','r'],1=>['file',$serverLogs[$index],'a'],2=>['file',$serverLogs[$index],'a']],$serverPipeSets[$index]);
            if (is_resource($serverPipeSets[$index][0] ?? null)) { fclose($serverPipeSets[$index][0]); }
        }
        $workers=[]; $outputs=[]; $errors=[]; $parentLocked=false;
        try {
            $acceptedBefore=[];
            foreach ($parallelAddresses as $index=>$parallelAddress) {
                $deadline=microtime(true)+5;
                do { $ready=@stream_socket_client('tcp://'.$parallelAddress,$errno,$error,0.2); } while ($ready===false && microtime(true)<$deadline);
                vessel_db_assert(is_resource($ready),'Concurrent secondary HTTP server did not start.'); fclose($ready);
                $acceptedBefore[$index]=is_file($serverLogs[$index])?substr_count((string)file_get_contents($serverLogs[$index]),'Accepted'):0;
            }
            $database->beginTransaction();
            $database->query('SELECT id FROM vessel_master WHERE id=1 FOR UPDATE')->fetchColumn();
            $parentLocked=true;
            foreach ($parallelAddresses as $index=>$target) {
                $outputPath=$testRoot.'/attachment_concurrent_'.$index.'.out';
                $stderrPath=$testRoot.'/attachment_concurrent_'.$index.'.err';
                $url='http://'.$target.'/vessel/attachments/'.($action==='upload'?'upload.php':'reactivate.php');
                $workers[]=proc_open([PHP_BINARY,$workerPath,$action,$url,(string)$attachmentId,base64_encode($bytes)],[0=>['pipe','r'],1=>['file',$outputPath,'w'],2=>['file',$stderrPath,'w']],$workerPipes);
                if (is_resource($workerPipes[0] ?? null)) { fclose($workerPipes[0]); }
                $outputs[]=$outputPath; $errors[]=$stderrPath;
            }
            $deadline=microtime(true)+8;
            $lockWaitObserved=false;
            $waiters=0; $acceptedCounts=$acceptedBefore;
            while (microtime(true)<$deadline) {
                foreach ($serverLogs as $index=>$serverLog) { $acceptedCounts[$index]=is_file($serverLog)?substr_count((string)file_get_contents($serverLog),'Accepted'):0; }
                try { $waiters=(int)$database->query("SELECT COUNT(*) FROM information_schema.innodb_trx WHERE trx_state='LOCK WAIT'")->fetchColumn(); }
                catch (Throwable $exception) { $waiters=0; }
                if ($waiters>=2) { $lockWaitObserved=true; break; }
                if (count($acceptedCounts)===2 && $acceptedCounts[0]>$acceptedBefore[0] && $acceptedCounts[1]>$acceptedBefore[1]) {
                    $bothRunning=true;
                    foreach ($workers as $workerProcess) { if (!is_resource($workerProcess) || !proc_get_status($workerProcess)['running']) { $bothRunning=false; } }
                    if ($bothRunning) { break; }
                }
                usleep(10000);
            }
            foreach ($serverLogs as $index=>$serverLog) { $acceptedCounts[$index]=is_file($serverLog)?substr_count((string)file_get_contents($serverLog),'Accepted'):0; }
            if (!(($lockWaitObserved || ($acceptedCounts[0]>$acceptedBefore[0] && $acceptedCounts[1]>$acceptedBefore[1])) && count($workers)===2)) {
                $states=[]; foreach ($workers as $workerProcess) { $states[]=is_resource($workerProcess)?proc_get_status($workerProcess)['running']:'not-started'; }
                throw new RuntimeException('Concurrent requests did not overlap (lock_waits='.$waiters.', accepted='.json_encode($acceptedCounts).'/'.json_encode($acceptedBefore).', workers='.json_encode($states).', logs='.json_encode(array_map(static function ($path) { return substr((string)@file_get_contents($path),-1200); },$serverLogs)).').');
            }
            $database->commit(); $parentLocked=false;
            $deadline=microtime(true)+25;
            foreach ($workers as $index=>$workerProcess) {
                if (is_resource($workerProcess)) {
                    $status=proc_get_status($workerProcess);
                    while ($status['running'] && microtime(true)<$deadline) { usleep(10000); $status=proc_get_status($workerProcess); }
                    $exit=proc_close($workerProcess); $workers[$index]=null;
                    vessel_db_assert(!$status['running'] && $exit===0,'Concurrent HTTP client failed: '.file_get_contents($errors[$index]));
                }
            }
            return [trim((string)file_get_contents($outputs[0])),trim((string)file_get_contents($outputs[1]))];
        } finally {
            if ($parentLocked && $database->inTransaction()) { $database->rollBack(); }
            foreach ($workers as $workerProcess) { if (is_resource($workerProcess)) { proc_terminate($workerProcess); proc_close($workerProcess); } }
            foreach ($servers as $index=>$server) { if (is_resource($server)) { proc_terminate($server); foreach ($serverPipeSets[$index] as $pipe) { if (is_resource($pipe)) { fclose($pipe); } } proc_close($server); } }
            @unlink($workerPath);
            foreach (glob($testRoot.'/attachment_concurrent_*') ?: [] as $file) { @unlink($file); }
        }
    };
    $pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=');
    $image = imagecreatetruecolor(1,1);
    ob_start(); imagejpeg($image); $jpeg = ob_get_clean(); imagedestroy($image);
    $parent = ['vessel_id'=>1,'license_id'=>'','document_type'=>'VESSEL_REGISTRATION','description'=>'Synthetic document'];
    $file = ['name'=>'synthetic.pdf','bytes'=>$pdf];
    $before = $state();
    foreach (['guest','admin','superuser','inspector','neighboring','international','executive'] as $role) {
        $result = $send('/vessel/attachments/upload.php',$role,$parent,[$file]);
        vessel_db_assert($result['status']===302 && $state()===$before,'Unauthorized attachment upload: '.$role);
    }
    $result = $send('/vessel/attachments/upload.php','liaison',$parent,[$file],false);
    vessel_db_assert($result['status']===403 && $state()===$before,'Attachment CSRF check failed.');
    foreach ([array_replace($parent,['license_id'=>999999,'document_type'=>'FISHING_LICENSE']),array_replace($parent,['vessel_id'=>999999]),array_replace($parent,['license_id'=>1])] as $invalidParent) {
        $result = $send('/vessel/attachments/upload.php','liaison',$invalidParent,[$file]);
        vessel_db_assert($result['status']===422 && $state()===$before,'Invalid attachment parent mutated state.');
    }
    foreach ([['name'=>'spoof.pdf','bytes'=>$png],['name'=>'spoof.png','bytes'=>$pdf],['name'=>'script.php','bytes'=>$pdf],['name'=>'empty.pdf','bytes'=>''],['name'=>'oversize.pdf','bytes'=>$pdf.str_repeat('x',10485761)]] as $invalidFile) {
        $result = $send('/vessel/attachments/upload.php','liaison',$parent,[$invalidFile]);
        vessel_db_assert($result['status']===422 && $state()===$before,'Invalid MIME/size accepted: '.$invalidFile['name']);
    }
    $result = $send('/vessel/attachments/upload.php','liaison',$parent,[$file,['name'=>'bad.php','bytes'=>'bad']]);
    vessel_db_assert($result['status']===422 && $state()===$before,'Mixed-file validation caused partial upload.');
    $result = $send('/vessel/attachments/upload.php','liaison',$parent,[$file,$file,['name'=>'synthetic.png','bytes'=>$png],['name'=>'synthetic.jpg','bytes'=>$jpeg],['name'=>'synthetic.jpeg','bytes'=>$jpeg]]);
    vessel_db_assert($result['status']===302 && $count()===3,'Multi-file duplicate content was not suppressed (HTTP '.$result['status'].', rows '.$count().'): '.$result['body']);
    $documents = $database->query('SELECT * FROM vessel_attachments ORDER BY id')->fetchAll();
    $documentId = (int)$documents[0]['id'];
    vessel_db_assert(count(array_unique(array_column($documents,'stored_file_name')))===3 && count(glob($storage.'/*'))===3,'File overwrite or orphan after successful upload.');
    foreach ($documents as $document) {
        vessel_db_assert((int)$document['uploaded_by']===3 && $document['uploaded_ip']==='127.0.0.1' && hash_file('sha256',$storage.'/'.$document['stored_file_name'])===$document['sha256'],'Attachment metadata/hash mismatch.');
    }
    vessel_db_assert((int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='VESSEL_ATTACHMENT_UPLOAD'")->fetchColumn()===3,'Attachment upload audit missing.');
    $concurrentBytes=$pdf."% concurrent upload content\n";
    $beforeConcurrentUploadCount=$count();
    $beforeConcurrentUploadAudit=(int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='VESSEL_ATTACHMENT_UPLOAD'")->fetchColumn();
    $concurrentUploadStatuses=$runConcurrentPair('upload',0,$concurrentBytes);
    $concurrentHash=hash('sha256',$concurrentBytes);
    $concurrentQuery=$database->prepare('SELECT COUNT(*) FROM vessel_attachments WHERE vessel_id=1 AND license_id IS NULL AND document_type=? AND sha256=?');
    $concurrentQuery->execute(['VESSEL_REGISTRATION',$concurrentHash]);
    vessel_db_assert($concurrentUploadStatuses===['302','302'] && $count()===$beforeConcurrentUploadCount+1 && (int)$concurrentQuery->fetchColumn()===1 && (int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='VESSEL_ATTACHMENT_UPLOAD'")->fetchColumn()===$beforeConcurrentUploadAudit+1,'Concurrent uploads did not serialize to one record/file/Audit.');
    $beforeActiveDuplicate=$state();
    $activeDuplicate=$send('/vessel/attachments/upload.php','liaison',$parent,[$file]);
    vessel_db_assert($activeDuplicate['status']===302 && $state()===$beforeActiveDuplicate,'Active duplicate upload changed metadata or storage.');
    $imageParentFile=['name'=>'same-image.png','bytes'=>$png];
    $inactiveId=(int)$documents[1]['id'];
    $inactivePath=$storage.'/'.$documents[1]['stored_file_name'];
    $result=$send('/vessel/attachments/deactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$inactiveId]);
    vessel_db_assert($result['status']===302,'Could not prepare inactive duplicate fixture.');
    $inactiveRecord=$database->query('SELECT * FROM vessel_attachments WHERE id='.$inactiveId)->fetch();
    $duplicatePath=$storage.'/'.bin2hex(random_bytes(24)).'.png';
    vessel_db_assert(copy($inactivePath,$duplicatePath),'Could not create isolated duplicate file fixture.');
    $duplicateName=basename($duplicatePath);
    $insert=$database->prepare('INSERT INTO vessel_attachments (vessel_id,license_id,document_type,original_file_name,stored_file_name,mime_type,file_size,sha256,description,uploaded_by,uploaded_ip,uploaded_at,is_active,deactivated_by,deactivated_at) VALUES (?,NULL,?,?,?,?,?,?,?,?,?,?,0,?,?)');
    $insert->execute([1,'VESSEL_REGISTRATION','duplicate-image.png',$duplicateName,'image/png',$inactiveRecord['file_size'],$inactiveRecord['sha256'],'Inactive duplicate fixture',3,'127.0.0.1',$inactiveRecord['uploaded_at'],3,$inactiveRecord['deactivated_at']]);
    $selectedDuplicateId=(int)$database->lastInsertId();
    $beforeInactiveDuplicate=$state();
    $inactiveDuplicate=$send('/vessel/attachments/upload.php','liaison',$parent,[$imageParentFile]);
    vessel_db_assert($inactiveDuplicate['status']===302 && strpos($inactiveDuplicate['headers'],'Location: /vessel/view.php?id=1#attachment-'.$selectedDuplicateId)!==false && $state()===$beforeInactiveDuplicate,'Inactive duplicate did not select only the newest existing record.');
    $selectedRecord=$database->query('SELECT * FROM vessel_attachments WHERE id='.$selectedDuplicateId)->fetch();
    $selectedStored=$selectedRecord['stored_file_name'];
    $selectedDeactivatedAt=$selectedRecord['deactivated_at'];
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
    $reactivatedRecord=$database->query('SELECT * FROM vessel_attachments WHERE id='.$selectedDuplicateId)->fetch();
    $reactivateAudit=$database->query("SELECT * FROM audit_logs WHERE action='VESSEL_ATTACHMENT_REACTIVATE' AND record_id=".$selectedDuplicateId.' ORDER BY id DESC LIMIT 1')->fetch();
    $reactivateDescription=json_decode($reactivateAudit['description'] ?? '',true);
    vessel_db_assert($result['status']===302 && (int)$reactivatedRecord['is_active']===1 && $reactivatedRecord['stored_file_name']===$selectedStored && is_file($storage.'/'.$selectedStored) && $reactivatedRecord['deactivated_at']===$selectedDeactivatedAt && (int)$reactivateAudit['user_id']===3 && $reactivateDescription['attachment_id']===$selectedDuplicateId && $reactivateDescription['changes']['is_active']===['old'=>0,'new'=>1],'Reactivate did not retain the selected record/file/history or write actor/status Audit.');
    $afterReactivation=$state();
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$inactiveId]);
    vessel_db_assert($result['status']===409 && $state()===$afterReactivation,'Reactivate automatically created multiple Active copies.');
    $result=$send('/vessel/attachments/deactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
    vessel_db_assert($result['status']===302,'Could not prepare Reactivate denial fixtures.');
    $inactiveSelected=$database->query('SELECT deactivated_at FROM vessel_attachments WHERE id='.$selectedDuplicateId)->fetchColumn();
    $stateBeforeDenied=$state();
    foreach (['guest','admin','superuser','inspector','neighboring','international','executive'] as $role) {
        $result=$send('/vessel/attachments/reactivate.php',$role,['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
        vessel_db_assert($result['status']===302 && $state()===$stateBeforeDenied,'Unauthorized role reactivated a document: '.$role);
    }
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>2,'attachment_id'=>$selectedDuplicateId]);
    vessel_db_assert($result['status']===404 && $state()===$stateBeforeDenied,'Reactivate accepted an incorrect parent Vessel.');
    $database->exec('UPDATE vessel_attachments SET uploaded_by=5 WHERE id='.$selectedDuplicateId);
    $otherOwnerState=$state();
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
    vessel_db_assert($result['status']===403 && $state()===$otherOwnerState,'Liaison reactivated another user document.');
    $database->exec('UPDATE vessel_attachments SET uploaded_by=3 WHERE id='.$selectedDuplicateId);
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId],[],false);
    vessel_db_assert($result['status']===403 && $state()===$stateBeforeDenied,'Reactivate CSRF validation failed.');
    rename($storage.'/'.$selectedStored,$storage.'/'.$selectedStored.'.missing');
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
    rename($storage.'/'.$selectedStored.'.missing',$storage.'/'.$selectedStored);
    vessel_db_assert($result['status']===404 && $state()===$stateBeforeDenied,'Reactivate accepted a missing file.');
    $selectedBytes=file_get_contents($storage.'/'.$selectedStored);
    file_put_contents($storage.'/'.$selectedStored,$selectedBytes.'tampered');
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
    file_put_contents($storage.'/'.$selectedStored,$selectedBytes);
    vessel_db_assert($result['status']===503 && $state()===$stateBeforeDenied,'Reactivate accepted a hash-mismatched file.');
    $database->exec("CREATE TRIGGER attachment_reactivate_audit_fail BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic Reactivate audit failure'");
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
    vessel_db_assert($result['status']===503 && $state()===$stateBeforeDenied,'Reactivate Audit failure did not roll back.');
    $database->exec('DROP TRIGGER attachment_reactivate_audit_fail');
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
    $reactivatedAgain=$database->query('SELECT * FROM vessel_attachments WHERE id='.$selectedDuplicateId)->fetch();
    vessel_db_assert($result['status']===302 && (int)$reactivatedAgain['is_active']===1 && $reactivatedAgain['deactivated_at']===$inactiveSelected,'Reactivate after rollback overwrote prior deactivation history.');
    $concurrentReactivateId=(int)$documents[0]['id'];
    $database->exec('UPDATE vessel_attachments SET is_active=0,deactivated_by=3,deactivated_at=NOW() WHERE id='.$concurrentReactivateId);
    $beforeConcurrentReactivateAudit=(int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='VESSEL_ATTACHMENT_REACTIVATE' AND record_id=".$concurrentReactivateId)->fetchColumn();
    $concurrentReactivateStatuses=$runConcurrentPair('reactivate',$concurrentReactivateId);
    vessel_db_assert($concurrentReactivateStatuses===['302','302'] && (int)$database->query('SELECT is_active FROM vessel_attachments WHERE id='.$concurrentReactivateId)->fetchColumn()===1 && (int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='VESSEL_ATTACHMENT_REACTIVATE' AND record_id=".$concurrentReactivateId)->fetchColumn()===$beforeConcurrentReactivateAudit+1,'Concurrent Reactivate did not update/audit the existing row exactly once.');
    $afterUpload = $state();
    foreach (['admin','superuser','inspector','liaison','neighboring'] as $role) {
        $result = $read($documentId,$role);
        vessel_db_assert($result['status']===200 && $result['body']===$pdf && strpos($result['headers'],'Content-Disposition: attachment;')!==false && strpos($result['headers'],'X-Content-Type-Options: nosniff')!==false,'Guarded attachment download failed: '.$role);
        $preview = $read($documentId,$role,'preview');
        vessel_db_assert($preview['status']===200 && $preview['body']===$pdf && strpos($preview['headers'],'Content-Type: application/pdf')!==false && strpos($preview['headers'],'Content-Disposition: inline;')!==false && strpos($preview['headers'],"script-src 'none'")!==false && strpos($preview['headers'],"object-src 'none'")!==false && strpos($preview['headers'],"frame-ancestors 'none'")!==false && strpos($preview['headers'],'X-Frame-Options: DENY')!==false && strpos($preview['headers'],'Cross-Origin-Resource-Policy: same-origin')!==false && strpos($preview['headers'],'X-Content-Type-Options: nosniff')!==false,'Guarded inline PDF preview/CSP failed: '.$role);
    }
    foreach (['guest','executive','international'] as $role) { vessel_db_assert($read($documentId,$role)['status']===302 && $read($documentId,$role,'preview')['status']===302,'Disallowed attachment preview/download role.'); }
    vessel_db_assert($state()===$afterUpload,'Read/denied requests invented Audit/Notification events.');
    vessel_db_assert($read(999999,'inspector')['status']===404 && $read(999999,'inspector','preview')['status']===404,'Missing document preview/download accepted.');
    vessel_db_assert($read($documentId,'inspector','bad-mode')['status']===400,'Invalid attachment response mode accepted.');
    foreach ($documents as $document) {
        if ($document['mime_type'] === 'image/png' || $document['mime_type'] === 'image/jpeg') {
            $preview = $read((int)$document['id'],'neighboring','preview');
            vessel_db_assert($preview['status']===200 && strpos($preview['headers'],'Content-Type: '.$document['mime_type'])!==false && strpos($preview['headers'],'Content-Disposition: inline;')!==false,'Guarded image preview failed: '.$document['mime_type']);
        }
    }
    $deactivate = ['vessel_id'=>1,'attachment_id'=>$documentId];
    $database->exec('UPDATE vessel_attachments SET uploaded_by=5 WHERE id='.$documentId);
    $otherOwnerState=$state();
    $result = $send('/vessel/attachments/deactivate.php','liaison',$deactivate);
    vessel_db_assert($result['status']===403 && $state()===$otherOwnerState,'Liaison deactivated another uploader document.');
    $database->exec('UPDATE vessel_attachments SET uploaded_by=3 WHERE id='.$documentId);
    $result = $send('/vessel/attachments/deactivate.php','liaison',array_replace($deactivate,['vessel_id'=>2]));
    vessel_db_assert($result['status']===404 && $state()===$afterUpload,'Document IDOR on deactivation.');
    $result = $send('/vessel/attachments/deactivate.php','liaison',$deactivate,[],false);
    vessel_db_assert($result['status']===403 && $state()===$afterUpload,'Deactivation CSRF accepted.');
    $result = $send('/vessel/attachments/deactivate.php','liaison',$deactivate);
    vessel_db_assert($result['status']===302 && (int)$database->query('SELECT is_active FROM vessel_attachments WHERE id='.$documentId)->fetchColumn()===0 && is_file($storage.'/'.$documents[0]['stored_file_name']),'Soft document deactivation failed.');
    vessel_db_assert($read($documentId,'neighboring')['status']===200,'Inactive document history became unreadable.');
    $afterDeactivate = $state();
    $send('/vessel/attachments/deactivate.php','liaison',$deactivate);
    vessel_db_assert($state()===$afterDeactivate,'Deactivation retry changed history.');
    foreach (['admin','superuser','inspector','neighboring','executive','international'] as $role) {
        foreach (['deactivate','reactivate'] as $action) {
            $result=$send('/vessel/attachments/'.$action.'.php',$role,['vessel_id'=>1,'attachment_id'=>$documents[2]['id']]);
            vessel_db_assert($result['status']===302 && $state()===$afterDeactivate,'Read-only role changed document status: '.$role);
        }
    }
    $send('/vessel/attachments/deactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$documents[2]['id']]);
    vessel_db_assert((int)$database->query('SELECT is_active FROM vessel_attachments WHERE id='.(int)$documents[2]['id'])->fetchColumn()===0,'Owner cannot deactivate document.');
    foreach (['liaison'] as $role) {
        $roleFile=['name'=>'synthetic-'.$role.'.pdf','bytes'=>$pdf."% role-specific ".$role."\n"];
        $result = $send('/vessel/attachments/upload.php',$role,$parent,[$roleFile]);
        vessel_db_assert($result['status']===302,'Allowed upload role failed: '.$role);
        $owned = (int)$database->query('SELECT MAX(id) FROM vessel_attachments')->fetchColumn();
        $result = $send('/vessel/attachments/deactivate.php',$role,['vessel_id'=>1,'attachment_id'=>$owned]);
        vessel_db_assert($result['status']===302,'Owner deactivation failed: '.$role);
    }
    $privilegedFile=['name'=>'privileged-reactivate.pdf','bytes'=>$pdf."% privileged reactivation fixture\n"];
    $result=$send('/vessel/attachments/upload.php','liaison',$parent,[$privilegedFile]);
    vessel_db_assert($result['status']===302,'Liaison Reactivate fixture upload failed.');
    $privilegedId=(int)$database->query('SELECT MAX(id) FROM vessel_attachments')->fetchColumn();
    $send('/vessel/attachments/deactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$privilegedId]);
    $result=$send('/vessel/attachments/reactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$privilegedId]);
    vessel_db_assert($result['status']===302 && (int)$database->query('SELECT is_active FROM vessel_attachments WHERE id='.$privilegedId)->fetchColumn()===1 && (int)$database->query("SELECT user_id FROM audit_logs WHERE action='VESSEL_ATTACHMENT_REACTIVATE' AND record_id=".$privilegedId.' ORDER BY id DESC LIMIT 1')->fetchColumn()===3,'Liaison Reactivate permission failed.');
    $license = $database->query('SELECT id,vessel_id FROM vessel_licenses WHERE vessel_id=1 ORDER BY id LIMIT 1')->fetch();
    $licenseParent = array_replace($parent,['license_id'=>$license['id'],'document_type'=>'FISHING_LICENSE']);
    $result = $send('/vessel/attachments/upload.php','liaison',$licenseParent,[$file]);
    vessel_db_assert($result['status']===302,'License document upload failed.');
    $licenseDocument = (int)$database->query('SELECT MAX(id) FROM vessel_attachments')->fetchColumn();
    $request('/vessel/license_status.php','liaison',['vessel_id'=>1,'license_id'=>$license['id'],'is_active'=>'0']);
    vessel_db_assert($read($licenseDocument,'liaison')['status']===200 && $read($licenseDocument,'liaison','preview')['status']===200,'Inactive license lost document preview/download.');
    $database->exec('UPDATE vessel_attachments SET vessel_id=2 WHERE id='.$licenseDocument);
    vessel_db_assert($read($licenseDocument,'inspector','preview')['status']===404,'Preview accepted an inconsistent Vessel/License parent.');
    $database->exec('UPDATE vessel_attachments SET vessel_id=1 WHERE id='.$licenseDocument);
    $otherLicense = $database->query('SELECT id FROM vessel_licenses WHERE vessel_id=2 ORDER BY id LIMIT 1')->fetchColumn();
    $beforeInvalid = $state();
    $result = $send('/vessel/attachments/upload.php','liaison',array_replace($licenseParent,['license_id'=>$otherLicense]),[$file]);
    vessel_db_assert($result['status']===422 && $state()===$beforeInvalid,'Cross-vessel fishing document upload accepted.');
    $database->exec("CREATE TRIGGER attachment_audit_fail BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic attachment audit failure'");
    $auditFailureOne=['name'=>'audit-failure-one.pdf','bytes'=>$pdf."% audit failure one\n"];
    $auditFailureTwo=['name'=>'audit-failure-two.pdf','bytes'=>$pdf."% audit failure two\n"];
    $result = $send('/vessel/attachments/upload.php','liaison',$parent,[$auditFailureOne,$auditFailureTwo]);
    vessel_db_assert($result['status']===503 && $state()===$beforeInvalid,'Audit failure left metadata or new files.');
    $result = $send('/vessel/attachments/deactivate.php','liaison',['vessel_id'=>1,'attachment_id'=>$selectedDuplicateId]);
    vessel_db_assert($result['status']===503 && $state()===$beforeInvalid,'Deactivation audit failure was not atomic.');
    $database->exec('DROP TRIGGER attachment_audit_fail');
    $stored = $documents[2]['stored_file_name'];
    $statement = $database->prepare('UPDATE vessel_attachments SET stored_file_name=? WHERE id=?');
    $statement->execute(['../outside.png',$documents[2]['id']]);
    vessel_db_assert($read((int)$documents[2]['id'],'inspector')['status']===404 && $read((int)$documents[2]['id'],'inspector','preview')['status']===404,'Stored-path traversal accepted by preview or download.');
    $statement->execute([$stored,$documents[2]['id']]);
    $path = $storage.'/'.$stored;
    $temporaryPath = $path.'.test-missing';
    rename($path,$temporaryPath);
    vessel_db_assert($read((int)$documents[2]['id'],'inspector')['status']===404,'Missing attachment file returned success.');
    rename($temporaryPath,$path);
    $originalBytes = file_get_contents($path);
    file_put_contents($path,$originalBytes.'test-corruption');
    vessel_db_assert($read((int)$documents[2]['id'],'inspector')['status']===503,'Attachment integrity check failed.');
    file_put_contents($path,$originalBytes);
    $database->prepare('UPDATE vessel_attachments SET mime_type=? WHERE id=?')->execute(['text/html',$documents[2]['id']]);
    vessel_db_assert($read((int)$documents[2]['id'],'inspector','preview')['status']===503,'Stored MIME spoof was served as inline content.');
    $database->prepare('UPDATE vessel_attachments SET mime_type=? WHERE id=?')->execute([$documents[2]['mime_type'],$documents[2]['id']]);
    $result = $send('/vessel/attachments/upload.php','liaison',$parent,[['name'=>'../../same.pdf','bytes'=>$pdf."% safe path normalization\n"]]);
    vessel_db_assert($result['status']===302,'Safe basename normalization failed.');
    $last = $database->query('SELECT * FROM vessel_attachments ORDER BY id DESC LIMIT 1')->fetch();
    vessel_db_assert($last['original_file_name']==='same.pdf' && preg_match('/^[a-f0-9]{48}\.pdf$/D',$last['stored_file_name'])===1,'Original path controls stored file name.');
    try { $database->exec('DELETE FROM vessel_licenses WHERE id='.(int)$license['id']); throw new RuntimeException('License FK did not restrict delete.'); } catch (PDOException $expected) {}
    foreach (['liaison','inspector','admin','superuser','executive','neighboring','international'] as $role) {
        $result = $request('/vessel/view.php?id=1',$role);
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$result['body']);
        $xpath = new DOMXPath($document);
        $allowed = !in_array($role,['executive','international'],true);
        vessel_db_assert(($xpath->query('//*[@id="vessel-documents"]')->length===1)===$allowed,'Document View role matrix failed.');
        if ($allowed) {
            vessel_db_assert(($xpath->query('//form[@data-attachment-upload]')->length>0)===($role==='liaison'),'Document upload UI permissions failed.');
            vessel_db_assert($xpath->query('//*[@data-document-license="'.(int)$license['id'].'"]//*[@data-attachment-id="'.$licenseDocument.'"]')->length===1,'Inactive License document group missing.');
        }
    }
    vessel_db_assert((int)$database->query("SELECT COUNT(*) FROM system_notifications WHERE event_code LIKE 'VESSEL_ATTACHMENT_%'")->fetchColumn()===0,'Invented attachment notification.');
    echo "PASS: attachments migration/FK, all roles/CSRF/IDOR, duplicate detection, Reactivate role/file/hash/Audit/concurrency, PDF/JPG/JPEG/PNG MIME-verified preview/download, CSP, 10MB limit, inactive history, traversal and rollback; isolated storage only\n";
}