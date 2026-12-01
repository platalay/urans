<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskPreviewService.php';

$fixture = realpath($argv[1] ?? '');
$name = 'urans_test_v2_5d060dc98446';
$id = filter_var($argv[2] ?? null, FILTER_VALIDATE_INT);
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || !$fixture || !is_file($fixture . DIRECTORY_SEPARATOR . 'fixture.json')
    || $name === DB_NAME || !$id || $id < 1) {
    throw new RuntimeException('An explicitly authorized clone fixture and run ID are required.');
}
$manifest = json_decode(file_get_contents($fixture . DIRECTORY_SEPARATOR . 'fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? null) !== $name) {
    throw new RuntimeException('Unexpected fixture database.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$storage = $fixture . DIRECTORY_SEPARATOR . 'sv03_preview_storage';
$service = new VesselRiskPreviewService($db, null, $storage);
$run = $service->getRun($id);
$audit = $db->prepare("SELECT COUNT(*) FROM audit_logs WHERE action='VR_PREVIEW_CREATED' AND record_id=? AND description=?");
$audit->execute([$id, 'TEST: SV-03 private storage']);
if ((int) $audit->fetchColumn() !== 1 || $run['status'] !== 'COMPLETED') {
    throw new RuntimeException('Expected SV-03 preview fixture required.');
}
$reject = static function (callable $call, string $case): void {
    try {
        $call();
    } catch (RuntimeException $e) {
        echo "PASS: $case\n";
        return;
    }
    throw new LogicException("$case was accepted.");
};
$frozen = $storage . DIRECTORY_SEPARATOR . $run['input_manifest']['frozen_inputs']['filename'];
$original = file_get_contents($frozen);
if ($original === false) {
    throw new RuntimeException('Unable to read original frozen input.');
}
$backup = $frozen . '.sv03-backup';
if (file_exists($backup) || !rename($frozen, $backup)) {
    throw new RuntimeException('Unable to stage missing-input fixture.');
}
try {
    $reject(static fn() => $service->getRun($id), 'missing file rejected');
} finally {
    if (!rename($backup, $frozen)) {
        throw new RuntimeException('Unable to restore missing-input fixture.');
    }
}
try {
    if (file_put_contents($frozen, 'TEST: changed bytes') === false) {
        throw new RuntimeException('Unable to stage hash mismatch.');
    }
    $reject(static fn() => $service->getRun($id), 'file hash mismatch rejected');
} finally {
    if (file_put_contents($frozen, $original) !== strlen($original)) {
        throw new RuntimeException('Unable to restore frozen input.');
    }
}
$db->beginTransaction();
try {
    $update = $db->prepare("UPDATE vessel_risk_preview_runs SET input_manifest_hash=REPEAT('0',64) WHERE id=?");
    $update->execute([$id]);
    $reject(static fn() => $service->getRun($id), 'manifest hash mismatch rejected');
} finally {
    $db->rollBack();
}
$db->beginTransaction();
try {
    $input = $run['input_manifest'];
    $input['frozen_inputs']['filename'] = '..\\outside.ndjson.gz';
    $json = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $update = $db->prepare('UPDATE vessel_risk_preview_runs SET input_manifest_json=?,input_manifest_hash=? WHERE id=?');
    $update->execute([$json, hash('sha256', $json), $id]);
    $reject(static fn() => $service->getRun($id), 'manifest path traversal rejected');
} finally {
    $db->rollBack();
}
$invalidNdjson = gzencode('TEST: malformed NDJSON');
if ($invalidNdjson === false) {
    throw new RuntimeException('Unable to build invalid NDJSON fixture.');
}
foreach (['invalid gzip' => 'TEST: malformed gzip', 'invalid NDJSON' => $invalidNdjson] as $case => $bytes) {
    $sha = hash('sha256', $bytes);
    $path = $storage . DIRECTORY_SEPARATOR . $sha . '.ndjson.gz';
    if (file_exists($path) || file_put_contents($path, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Unable to create isolated malformed input fixture.');
    }
    try {
        $input = $run['input_manifest'];
        $input['frozen_inputs']['filename'] = basename($path);
        $input['frozen_inputs']['sha256'] = $sha;
        $input['frozen_inputs']['bytes'] = strlen($bytes);
        $json = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $db->beginTransaction();
        try {
            $update = $db->prepare('UPDATE vessel_risk_preview_runs SET input_manifest_json=?,input_manifest_hash=? WHERE id=?');
            $update->execute([$json, hash('sha256', $json), $id]);
            try {
                $service->getRun($id);
            } catch (RuntimeException $e) {
                echo "PASS: $case rejected despite matching file and manifest hashes\n";
                continue;
            }
            throw new LogicException("$case was accepted.");
        } finally {
            $db->rollBack();
        }
    } finally {
        if (!unlink($path)) {
            throw new RuntimeException('Unable to remove malformed input fixture.');
        }
    }
}
if ($service->getRun($id)['status'] !== 'COMPLETED') {
    throw new RuntimeException('Original preview was not restored.');
}
echo "PASS: original preview remains valid\n";
