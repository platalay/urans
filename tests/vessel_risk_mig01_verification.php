<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';

$clone = 'urans_test_v2_5d060dc98446';
$directory = realpath($argv[2] ?? '');
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $clone
    || $clone === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || !$directory || !is_dir($directory)) {
    throw new RuntimeException('Explicit local clone and existing evidence directory required.');
}
$suffix = bin2hex(random_bytes(6));
$baseline = 'urans_test_mig01_base_' . $suffix;
$restored = 'urans_test_mig01_restore_' . $suffix;
$backup = $directory . DIRECTORY_SEPARATOR . 'mig01_clone_' . $suffix . '.sql';
$server = new PDO('mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$connect = static function (string $name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
        throw new RuntimeException('Unexpected database.');
    }
    return $db;
};
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
};
$run = static function (array $command, ?string $input, ?string $output): void {
    $env = getenv();
    $env['MYSQL_PWD'] = DB_PASS;
    $descriptors = [
        0 => $input === null ? ['pipe', 'r'] : ['file', $input, 'r'],
        1 => $output === null ? ['pipe', 'w'] : ['file', $output, 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($command, $descriptors, $pipes, null, $env);
    if (!is_resource($process)) throw new RuntimeException('Unable to start database client.');
    if ($input === null) fclose($pipes[0]);
    $stdout = $output === null ? stream_get_contents($pipes[1]) : '';
    if ($output === null) fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) throw new RuntimeException('Database client failed: ' . $stderr . $stdout);
};
foreach ([$baseline, $restored] as $name) {
    $q = $server->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
    $q->execute([$name]);
    if ((int) $q->fetchColumn() !== 0) throw new RuntimeException('Test database already exists.');
    $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
}
$client = ['C:\\xampp\\mysql\\bin\\mysql.exe', '--host=' . DB_HOST, '--user=' . DB_USER,
    '--default-character-set=utf8mb4'];
$dump = ['C:\\xampp\\mysql\\bin\\mysqldump.exe', '--host=' . DB_HOST, '--user=' . DB_USER,
    '--default-character-set=utf8mb4', '--single-transaction', '--skip-lock-tables', '--routines',
    '--triggers', '--hex-blob', $clone];
if (file_exists($backup)) throw new RuntimeException('Backup path already exists.');
$run($dump, null, $backup);
$check(is_file($backup) && filesize($backup) > 0, 'Clone backup created in session evidence directory');
$run(array_merge($client, [$restored]), $backup, null);
$source = $connect($clone);
$copy = $connect($restored);
$fingerprint = static function (PDO $db): array {
    $tables = $db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);
    $result = [];
    foreach ($tables as $table) {
        $quoted = '`' . str_replace('`', '``', $table) . '`';
        $row = $db->query('CHECKSUM TABLE ' . $quoted)->fetch();
        $result[$table] = [(int) $db->query('SELECT COUNT(*) FROM ' . $quoted)->fetchColumn(), $row['Checksum']];
    }
    return $result;
};
$sourceFingerprint = $fingerprint($source);
$check($sourceFingerprint === $fingerprint($copy), 'Restored clone table counts and checksums match backup source');
$metadata = $directory . DIRECTORY_SEPARATOR . 'mig01_clone_' . $suffix . '.json';
if (file_exists($metadata) || file_put_contents($metadata, json_encode([
    'backup_sha256'=>hash_file('sha256', $backup), 'tables'=>$sourceFingerprint,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
    throw new RuntimeException('Unable to persist backup fingerprint.');
}
$check((int) $copy->query('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')->fetchColumn()
    === (int) $source->query('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')->fetchColumn(),
    'Restore includes triggers');

$base = $connect($baseline);
$base->exec('CREATE TABLE notifications (id INT NOT NULL PRIMARY KEY, label VARCHAR(100)) ENGINE=InnoDB');
$base->exec('CREATE TABLE vessel_master (id BIGINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB');
$base->exec('CREATE TABLE audit_logs (id INT NOT NULL PRIMARY KEY, action VARCHAR(100) NOT NULL) ENGINE=InnoDB');
$base->exec("INSERT INTO notifications VALUES (1,'legacy')");
$base->exec('INSERT INTO vessel_master VALUES (1)');
$base->exec("INSERT INTO audit_logs VALUES (1,'LEGACY')");
$migrations = [
    '20261130_vessel_risk_assessments.sql', '20261130_vessel_risk_status.sql',
    '20261201_vessel_risk_failure_code.sql', '20261201_vessel_risk_reference_marker.sql',
    '20261201_vessel_weighted_v2.sql', '20261201_vessel_risk_assessment_audit_refs.sql',
];
$migrationPath = dirname(__DIR__) . '\\private\\database\\migrations\\';
foreach (array_slice($migrations, 0, 2) as $file) {
    $run(array_merge($client, [$baseline]), $migrationPath . $file, null);
}
$base->exec("INSERT INTO vessel_risk_assessments
    (id,notification_id,vessel_master_id,assessment_version,assessed_at,final_level,overall_score,result_json)
    VALUES (1,1,1,'LEGACY_V1','2026-01-01 00:00:00','LOW',12.5,'{\"legacy\":true}')");
$base->exec("INSERT INTO vessel_risk_status (notification_id,request_token,assessment_status,assessment_id,updated_at)
    VALUES (1,REPEAT('a',32),'READY',1,'2026-01-01 00:00:00')");
$pk = static function (PDO $db): array {
    return $db->query("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,EXTRA
        FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_KEY='PRI'
        ORDER BY TABLE_NAME,ORDINAL_POSITION")->fetchAll();
};
$beforePk = $pk($base);
$legacy = $base->query('SELECT * FROM vessel_risk_assessments WHERE id=1')->fetch();
foreach ([1, 2] as $iteration) {
    foreach ($migrations as $file) $run(array_merge($client, [$baseline]), $migrationPath . $file, null);
}
$afterLegacy = $base->query('SELECT * FROM vessel_risk_assessments WHERE id=1')->fetch();
foreach ($legacy as $key => $value) {
    if ($afterLegacy[$key] !== $value) throw new RuntimeException('Legacy field changed: ' . $key);
}
$basePk = $pk($base);
foreach ($beforePk as $row) {
    if (!in_array($row, $basePk, true)) throw new RuntimeException('Existing primary key changed.');
}
$check($afterLegacy['configuration_version_id'] === null && $afterLegacy['result_schema_version'] === null
    && $afterLegacy['result_json'] === $legacy['result_json'],
    'Two migration passes preserve existing PKs and legacy data with nullable V2 fields');
$types = $base->query("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='vessel_risk_assessments' AND COLUMN_NAME='id')
      OR (TABLE_NAME='vessel_risk_assessment_parameters' AND COLUMN_NAME='assessment_id')
      OR (TABLE_NAME='vessel_risk_assessment_audit_refs' AND COLUMN_NAME IN ('assessment_id','audit_log_id'))
      OR (TABLE_NAME='audit_logs' AND COLUMN_NAME='id'))")->fetchAll();
$byColumn = [];
foreach ($types as $row) $byColumn[$row['TABLE_NAME'] . '.' . $row['COLUMN_NAME']] = $row['COLUMN_TYPE'];
$check($byColumn['vessel_risk_assessments.id'] === $byColumn['vessel_risk_assessment_parameters.assessment_id']
    && $byColumn['vessel_risk_assessments.id'] === $byColumn['vessel_risk_assessment_audit_refs.assessment_id']
    && $byColumn['audit_logs.id'] === $byColumn['vessel_risk_assessment_audit_refs.audit_log_id']
    && (int) $base->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn() >= 10,
    'Assessment/audit FK types match and constraints exist');
$beforeRestore = $fingerprint($copy);
foreach ($migrations as $file) $run(array_merge($client, [$restored]), $migrationPath . $file, null);
$check($beforeRestore === $fingerprint($copy), 'Migrations on restored copy preserve table data');
$check(hash_file('sha256', $backup) !== false, 'Backup checksum available for rollback evidence');
echo json_encode(['baseline_database'=>$baseline, 'restore_database'=>$restored,
    'backup'=>$backup, 'backup_sha256'=>hash_file('sha256', $backup),
    'restored_tables'=>count($sourceFingerprint)], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
