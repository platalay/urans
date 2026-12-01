<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
$source = 'urans_test_v2_5d060dc98446';
$work = $argv[1] ?? '';
$backup = realpath($argv[2] ?? '');
$storage = realpath($argv[3] ?? '');
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || $source === DB_NAME
    || !in_array(DB_HOST, ['localhost','127.0.0.1'], true)
    || !preg_match('/\Aurans_test_mig01_restore_([a-f0-9]{12})\z/', $work, $matches)
    || !$backup || basename($backup) !== 'mig01_clone_' . $matches[1] . '.sql'
    || !$storage || !is_dir($storage)) {
    throw new RuntimeException('Explicit isolated test database and matching evidence required.');
}
$recovery = 'urans_test_mig01_recovery_' . $matches[1];
$connect = static function (string $name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Unexpected database.');
    return $db;
};
$db = $connect($work);
$metadata = dirname($backup) . DIRECTORY_SEPARATOR . 'mig01_clone_' . $matches[1] . '.json';
if (!is_file($metadata)) throw new RuntimeException('Backup fingerprint evidence is missing.');
$recorded = json_decode((string) file_get_contents($metadata), true, 512, JSON_THROW_ON_ERROR);
if (!isset($recorded['backup_sha256'], $recorded['tables'])
    || !hash_equals($recorded['backup_sha256'], hash_file('sha256', $backup))) {
    throw new RuntimeException('Backup does not match recorded fingerprint.');
}
$server = new PDO('mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$q = $server->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
$q->execute([$recovery]);
if ((int) $q->fetchColumn() !== 0) throw new RuntimeException('Recovery database already exists.');
$manifestJson = $db->query('SELECT input_manifest_json FROM vessel_risk_preview_runs WHERE id=22')->fetchColumn();
$manifest = json_decode((string) $manifestJson, true, 512, JSON_THROW_ON_ERROR);
$frozen = $manifest['frozen_inputs'] ?? null;
if (!is_array($frozen) || !preg_match('/\A[a-f0-9]{64}\.ndjson\.gz\z/', $frozen['filename'] ?? '')
    || ($frozen['sha256'] ?? '') . '.ndjson.gz' !== $frozen['filename']) {
    throw new RuntimeException('Unexpected frozen input manifest.');
}
$input = $storage . DIRECTORY_SEPARATOR . $frozen['filename'];
if (!is_file($input) || !hash_equals($frozen['sha256'], hash_file('sha256', $input))) {
    throw new RuntimeException('Frozen input hash mismatch before backup.');
}
$fileBackup = dirname($backup) . DIRECTORY_SEPARATOR . 'mig01_input_backup_' . $matches[1] . '.gz';
$fileRestore = dirname($backup) . DIRECTORY_SEPARATOR . 'mig01_input_restore_' . $matches[1] . '.gz';
if (file_exists($fileBackup) || file_exists($fileRestore)
    || !copy($input, $fileBackup) || !copy($fileBackup, $fileRestore)
    || !hash_equals($frozen['sha256'], hash_file('sha256', $fileRestore))) {
    throw new RuntimeException('Frozen input backup/restore failed.');
}
$server->exec("CREATE DATABASE `$recovery` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$db->exec('DROP TABLE vessel_risk_preview_runs');
if ((int) $db->query("SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vessel_risk_preview_runs'")->fetchColumn() !== 0) {
    throw new RuntimeException('Test loss simulation failed.');
}
$environment = getenv();
$environment['MYSQL_PWD'] = DB_PASS;
$process = proc_open(['C:\\xampp\\mysql\\bin\\mysql.exe','--host=' . DB_HOST,'--user=' . DB_USER,
    '--default-character-set=utf8mb4',$recovery],
    [0=>['file',$backup,'r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, $environment);
if (!is_resource($process)) throw new RuntimeException('Unable to start isolated restore.');
$out = stream_get_contents($pipes[1]);
$err = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
if (proc_close($process) !== 0) throw new RuntimeException('Restore failed: ' . $err . $out);
$restored = $connect($recovery);
$fingerprint = static function (PDO $db): array {
    $tables = $db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_COLUMN);
    sort($tables);
    $result = [];
    foreach ($tables as $table) {
        $quoted = '`' . str_replace('`', '``', $table) . '`';
        $checksum = $db->query('CHECKSUM TABLE ' . $quoted)->fetch();
        $result[$table] = [(int) $db->query('SELECT COUNT(*) FROM ' . $quoted)->fetchColumn(), $checksum['Checksum']];
    }
    return $result;
};
if ($recorded['tables'] !== $fingerprint($restored)
    || $restored->query('SELECT input_manifest_json FROM vessel_risk_preview_runs WHERE id=22')->fetchColumn() !== $manifestJson) {
    throw new RuntimeException('Recovered data differs from original backup state.');
}
echo "PASS: loss simulated only in isolated clone; all recovered tables match recorded backup fingerprint\n";
echo "PASS: restored preview manifest and separately backed-up private input hash match\n";
echo json_encode(['damaged_database'=>$work,'recovered_database'=>$recovery,
    'restored_input_sha256'=>hash_file('sha256',$fileRestore)], JSON_THROW_ON_ERROR), "\n";
