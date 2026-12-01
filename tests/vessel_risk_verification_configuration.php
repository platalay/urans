<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$connect = static function () use ($name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected database.');
    }
    $db->exec("SET time_zone='+07:00'");
    $db->exec('SET SESSION innodb_lock_wait_timeout=20');
    return $db;
};
$db = $connect();
$actor = 1000101;
$reason = 'TEST: weighted and configuration verification 20261201';
if (($argv[2] ?? '') === '--worker') {
    $draft = filter_var($argv[3] ?? null, FILTER_VALIDATE_INT);
    $start = $argv[4] ?? '';
    $revision = filter_var($argv[5] ?? null, FILTER_VALIDATE_INT);
    if (!$draft || $draft < 1 || $start === '' || !$revision) {
        throw new RuntimeException('Worker draft and effective time required.');
    }
    echo $db->query('SELECT CONNECTION_ID()')->fetchColumn(), PHP_EOL;
    flush();
    try {
        (new VesselRiskConfigurationService($db))->publish($draft, $revision, $start, $actor, $reason);
        echo json_encode(['status'=>'PUBLISHED','id'=>$draft], JSON_THROW_ON_ERROR), PHP_EOL;
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'Duplicate effective start') {
            throw $e;
        }
        echo json_encode(['status'=>'DUPLICATE_REJECTED','id'=>$draft], JSON_THROW_ON_ERROR), PHP_EOL;
    }
    exit;
}
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};
$guard = $db->prepare('SELECT COUNT(*) FROM audit_logs WHERE description=?');
$guard->execute([$reason]);
$notificationGuard = $db->prepare('SELECT COUNT(*) FROM notifications WHERE remark=?');
$notificationGuard->execute([$reason]);
if ((int) $guard->fetchColumn() !== 0 || (int) $notificationGuard->fetchColumn() !== 0) {
    throw new RuntimeException('Configuration verification fixture already exists; do not duplicate it.');
}
$service = new VesselRiskConfigurationService($db);
$clock = new DateTimeImmutable((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), new DateTimeZone('UTC'));
$old = $service->effectiveAt($clock->format('Y-m-d\TH:i:s.u\Z'));
if (!$old || $old['status'] !== 'PUBLISHED') {
    throw new RuntimeException('An active published clone configuration is required.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$insert = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,
    vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'TEST: CFG-07','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,REPLACE(UUID(),'-',''),NOW(6))");
$insert->execute([$vessel, $reason]);
$notification = (int) $db->lastInsertId();
$trigger = 'vr_cfg07_' . bin2hex(random_bytes(5));
$db->exec("CREATE TRIGGER `$trigger` BEFORE INSERT ON audit_logs FOR EACH ROW
    BEGIN IF NEW.action='VESSEL_RISK_V2_ASSESSED'
    AND JSON_UNQUOTE(JSON_EXTRACT(NEW.description,'$.notification_id'))='$notification'
    THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='TEST CFG-07 audit failure'; END IF; END");
try {
    (new VesselRiskAssessmentV2Service($db))->startAfterCommit($notification, $actor);
} finally {
    $db->exec("DROP TRIGGER `$trigger`");
}
$statusQuery = $db->prepare('SELECT * FROM vessel_risk_status WHERE notification_id=?');
$statusQuery->execute([$notification]);
$frozen = $statusQuery->fetch();
$check($frozen && $frozen['assessment_status'] === 'FAILED' && $frozen['failure_code'] === 'ASSESSMENT_AUDIT_FAILED'
    && $frozen['request_snapshot_json'] !== null && (int) $frozen['configuration_version_id'] === $old['id'],
    'CFG-07: frozen old configuration exists before publish and failed attempt');
$draftA = $service->cloneDraft($old['id'], $actor, $reason);
$draftB = $service->cloneDraft($old['id'], $actor, $reason);
$check($service->getVersion($draftA)['hash'] === $old['hash'] && $service->getVersion($draftB)['hash'] === $old['hash'],
    'Test versions preserve approved configuration payload');
foreach ([$draftA, $draftB] as $draftId) {
    $draft = $service->getVersion($draftId);
    $payload = $draft['payload'];
    $payload['baseline_date'] = $payload['baseline_date'] ?? '2020-01-01';
    $service->saveDraft($draftId, $draft['revision'], $payload, $actor, $reason);
}
$start = (new DateTimeImmutable((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), new DateTimeZone('UTC')))
    ->modify('+25 seconds');
$startArg = $start->format('Y-m-d\TH:i:s.u\Z');
$db->beginTransaction();
$processes = [];
try {
    $db->query("SELECT id FROM vessel_risk_configurations WHERE code='VESSEL_WEIGHTED_V2' FOR UPDATE")->fetchColumn();
    foreach ([$draftA, $draftB] as $draft) {
        $process = proc_open([PHP_BINARY, __FILE__, $name, '--worker', (string) $draft, $startArg,
            (string) $service->getVersion($draft)['revision']], [
            0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w'],
        ], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to launch publish worker.');
        }
        fclose($pipes[0]);
        $connectionId = (int) trim((string) fgets($pipes[1]));
        if ($connectionId < 1) {
            throw new RuntimeException('Invalid publish worker connection.');
        }
        $processes[] = ['process'=>$process, 'stdout'=>$pipes[1], 'stderr'=>$pipes[2], 'connection'=>$connectionId];
    }
    $wait = $db->prepare('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w
        JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id=?');
    foreach ($processes as $worker) {
        $blocked = false;
        for ($i = 0; $i < 100; $i++) {
            $wait->execute([$worker['connection']]);
            if ((int) $wait->fetchColumn() > 0) {
                $blocked = true;
                break;
            }
            usleep(100000);
        }
        if (!$blocked) {
            throw new RuntimeException('Both publish workers must wait on the master row.');
        }
    }
    $db->commit();
    $results = [];
    foreach ($processes as $index => $worker) {
        $stdout = stream_get_contents($worker['stdout']);
        $stderr = stream_get_contents($worker['stderr']);
        fclose($worker['stdout']);
        fclose($worker['stderr']);
        $exit = proc_close($worker['process']);
        $processes[$index]['process'] = null;
        if ($exit !== 0) {
            throw new RuntimeException('Publish worker failed: ' . $stderr);
        }
        $results[] = json_decode(trim($stdout), true, 512, JSON_THROW_ON_ERROR);
    }
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    foreach ($processes as $worker) {
        if (is_resource($worker['process'])) {
            stream_get_contents($worker['stdout']);
            stream_get_contents($worker['stderr']);
            fclose($worker['stdout']);
            fclose($worker['stderr']);
            proc_close($worker['process']);
        }
    }
}
$winner = null;
$kinds = array_column($results, 'status');
sort($kinds);
foreach ($results as $result) {
    if ($result['status'] === 'PUBLISHED') {
        $winner = (int) $result['id'];
    }
}
$check($kinds === ['DUPLICATE_REJECTED','PUBLISHED'] && $winner !== null,
    'CFG-05: two simultaneous publishers serialize and duplicate start is rejected');
$schedule = $db->query("SELECT id,effective_from,effective_to FROM vessel_risk_config_versions
    WHERE status IN ('PUBLISHED','ARCHIVED') AND withdrawn_at IS NULL ORDER BY effective_from")->fetchAll();
foreach ($schedule as $i => $item) {
    if ($i > 0 && $schedule[$i - 1]['effective_to'] !== $item['effective_from']) {
        throw new RuntimeException('Overlapping or discontinuous published windows.');
    }
}
$check($schedule[count($schedule)-1]['effective_to'] === null,
    'CFG-05: serialized publication leaves one contiguous non-overlapping schedule');
$before = $start->modify('-1 microsecond')->format('Y-m-d\TH:i:s.u\Z');
$check($service->effectiveAt($before)['id'] === $old['id'] && $service->effectiveAt($startArg)['id'] === $winner
    && $service->effectiveAt('2020-01-01T00:00:00Z') === null,
    'CFG-06: half-open boundary, future version and no eligible configuration');

for ($i = 0; $i < 400; $i++) {
    $now = new DateTimeImmutable((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), new DateTimeZone('UTC'));
    if ($now >= $start) {
        break;
    }
    usleep(100000);
}
if ($now < $start) {
    throw new RuntimeException('New test version did not become effective.');
}
$check($service->effectiveAt($now->format('Y-m-d\TH:i:s.u\Z'))['id'] === $winner,
    'CFG-07: new version is effective before retry');
$risk = new VesselRiskAssessmentV2Service($db);
$db->beginTransaction();
$token = $risk->retryToken($notification);
$db->commit();
$risk->attempt($notification, $actor, $token);
$statusQuery->execute([$notification]);
$retried = $statusQuery->fetch();
$query = $db->prepare('SELECT id,configuration_version_id,assessment_reference_at,result_json FROM vessel_risk_assessments
    WHERE notification_id=? AND request_token=?');
$query->execute([$notification, $token]);
$assessments = $query->fetchAll();
$result = count($assessments) === 1 ? json_decode($assessments[0]['result_json'], true, 512, JSON_THROW_ON_ERROR) : null;
$check($retried['assessment_status'] === 'READY' && $retried['request_snapshot_json'] === $frozen['request_snapshot_json']
    && $retried['request_hash'] === $frozen['request_hash']
    && $retried['assessment_reference_at'] === $frozen['assessment_reference_at']
    && (int) $retried['configuration_version_id'] === $old['id'] && count($assessments) === 1
    && $result['configuration']['id'] === $old['id'] && $result['final_level'] === 'INSUFFICIENT_DATA',
    'CFG-07: retry uses frozen T, version and input after new version becomes effective');

$service->archive($old['id'], $actor, $reason);
$historicalTime = (new DateTimeImmutable($frozen['assessment_reference_at'], new DateTimeZone('Asia/Bangkok')))
    ->format('Y-m-d\TH:i:s.uP');
$historical = $service->getVersion($old['id']);
$check($historical['status'] === 'ARCHIVED' && $historical['hash'] === $old['hash']
    && $service->effectiveAt($historicalTime)['id'] === $old['id']
    && (int) $assessments[0]['configuration_version_id'] === $old['id']
    && $result['configuration']['hash'] === $historical['hash'],
    'CFG-09: referenced archived version and assessment remain readable at original T');
try {
    $delete = $db->prepare('DELETE FROM vessel_risk_config_versions WHERE id=?');
    $delete->execute([$old['id']]);
    throw new RuntimeException('Archived version was hard-deleted.');
} catch (PDOException $e) {
    if ((string) $e->getCode() !== '45000') {
        throw $e;
    }
}
$check($service->getVersion($old['id'])['status'] === 'ARCHIVED',
    'CFG-09: database guard blocks hard deletion of referenced archived version');

$db->exec('CREATE TEMPORARY TABLE sv_cfg_versions_copy AS SELECT * FROM vessel_risk_config_versions');
try {
    $db->exec('CREATE TEMPORARY TABLE vessel_risk_config_versions AS SELECT * FROM sv_cfg_versions_copy');
    try {
        $overlap = $db->prepare('UPDATE vessel_risk_config_versions SET effective_to=? WHERE id=?');
        $overlap->execute([$start->modify('+1 day')->format('Y-m-d H:i:s.u'), $old['id']]);
        try {
            $service->effectiveAt($startArg);
            throw new LogicException('Overlapping publication windows accepted.');
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'Overlapping configuration versions') {
                throw $e;
            }
        }
        echo "PASS: CFG-06: overlapping configuration windows fail closed\n";
    } finally {
        $db->exec('DROP TEMPORARY TABLE vessel_risk_config_versions');
    }
} finally {
    $db->exec('DROP TEMPORARY TABLE sv_cfg_versions_copy');
}
echo "CFG fixture: notification=$notification archived={$old['id']} published=$winner drafts=$draftA,$draftB\n";
