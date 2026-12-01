<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true) || ($argv[1] ?? '') !== $name) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$connect = static function () use ($name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected database.');
    }
    $db->exec("SET time_zone='+07:00'");
    $db->exec('SET SESSION innodb_lock_wait_timeout=10');
    return $db;
};
$db = $connect();
if (($argv[2] ?? '') === '--worker') {
    $id = (int) ($argv[3] ?? 0);
    $other = (int) ($argv[4] ?? 0);
    if ($id < 1 || $other < 1) {
        throw new RuntimeException('Worker fixture IDs required.');
    }
    $provider = new class($db, $other) implements VesselRiskInputProvider {
        public function __construct(private PDO $db, private int $other) {}
        public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
        {
            $q = $this->db->prepare('SELECT id FROM notifications WHERE id=? FOR UPDATE');
            $q->execute([$this->other]);
            return (new VesselRiskSourceAdapter($this->db))->bundle($vesselId, $referenceAt, $mode);
        }
    };
    echo $db->query('SELECT CONNECTION_ID()')->fetchColumn(), PHP_EOL;
    flush();
    (new VesselRiskAssessmentV2Service($db, $provider))->startAfterCommit($id, null);
    exit;
}
$guard = $db->query("SELECT COUNT(*) FROM notifications WHERE remark='TEST: SV-01 real deadlock weighted'");
if ((int) $guard->fetchColumn() !== 0) {
    throw new RuntimeException('Deadlock fixtures already exist; do not duplicate them.');
}
$vessel = (int) $db->query('SELECT MIN(id) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
if ($vessel < 1) {
    throw new RuntimeException('Clone vessel required.');
}
$existingIds = array_map('intval', $db->query("SELECT id FROM notifications WHERE remark='TEST: SV-01 assessment-time'")->fetchAll(PDO::FETCH_COLUMN));
if (count($existingIds) < 4) {
    throw new RuntimeException('Assessment-time fixtures required for deterministic lock weights.');
}
$create = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,remark,
    vessel_risk_revision,vessel_risk_reference_at)
    VALUES (?,'SV-01 deadlock','TRANSSHIPMENT',CURRENT_DATE(),'12:00:00','TEST: SV-01 real deadlock weighted',REPLACE(UUID(),'-',''),NOW(6))");
$create->execute([$vessel]);
$id = (int) $db->lastInsertId();
$create->execute([$vessel]);
$other = (int) $db->lastInsertId();
$db->exec('CREATE TEMPORARY TABLE sv01_deadlock_weight (id INT PRIMARY KEY, value INT NOT NULL) ENGINE=InnoDB');
$seed = $db->prepare('INSERT INTO sv01_deadlock_weight(id,value) VALUES (?,0)');
for ($i = 1; $i <= 100; $i++) {
    $seed->execute([$i]);
}
$db->beginTransaction();
$process = null;
try {
    $db->query('SELECT id FROM notifications WHERE id IN (' . implode(',', $existingIds) . ') FOR UPDATE')->fetchAll();
    $q = $db->prepare('SELECT id FROM notifications WHERE id=? FOR UPDATE');
    $q->execute([$other]);
    $write = $db->prepare("UPDATE notifications SET remark='TEST: deadlock competing transaction' WHERE id=?");
    $write->execute([$other]);
    $db->exec('UPDATE sv01_deadlock_weight SET value=1');
    $process = proc_open([PHP_BINARY, __FILE__, $name, '--worker', (string) $id, (string) $other], [
        0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w'],
    ], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start deadlock worker.');
    }
    fclose($pipes[0]);
    $workerId = (int) trim((string) fgets($pipes[1]));
    if ($workerId < 1 || $workerId === (int) $db->query('SELECT CONNECTION_ID()')->fetchColumn()) {
        throw new RuntimeException('Invalid worker connection.');
    }
    $wait = $db->prepare('SELECT COUNT(*) FROM information_schema.INNODB_LOCK_WAITS w
        JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id=?');
    $blocked = false;
    for ($i = 0; $i < 50; $i++) {
        $wait->execute([$workerId]);
        if ((int) $wait->fetchColumn() > 0) {
            $blocked = true;
            break;
        }
        usleep(100000);
    }
    if (!$blocked) {
        throw new RuntimeException('Risk worker did not reach the lock wait.');
    }
    $q->execute([$id]);
    $db->commit();
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $process = null;
    $q = $db->prepare('SELECT s.assessment_status,s.failure_code,s.request_snapshot_json
        FROM notifications n LEFT JOIN vessel_risk_status s ON s.notification_id=n.id AND s.request_token=n.vessel_risk_revision
        WHERE n.id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    if ($exit !== 0 || !str_contains($stderr, '1213') || !$row || $row['assessment_status'] !== 'FAILED'
        || $row['failure_code'] !== 'SOURCE_PREPARATION_FAILED' || $row['request_snapshot_json'] !== null) {
        throw new RuntimeException('Risk deadlock victim did not preserve the committed Notification: ' . $stderr);
    }
    echo "PASS: actual InnoDB deadlock aborted the V2 transaction; Notification remained committed\n";
    echo "Deadlock fixture IDs: $id, $other\n";
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if (is_resource($process)) {
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
    }
}
