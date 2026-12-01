<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskPreviewService.php';

$fixture = realpath($argv[1] ?? '');
$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || !$fixture || !is_file($fixture . DIRECTORY_SEPARATOR . 'fixture.json') || $name === DB_NAME
    || realpath(dirname(__DIR__)) === $fixture) {
    throw new RuntimeException('An explicitly authorized isolated clone fixture is required.');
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
$reason = 'TEST: SV-03 private storage';
$guard = $db->prepare('SELECT COUNT(*) FROM audit_logs WHERE description=?');
$guard->execute([$reason]);
$storage = $fixture . DIRECTORY_SEPARATOR . 'sv03_preview_storage';
if ((int) $guard->fetchColumn() !== 0 || file_exists($storage)) {
    throw new RuntimeException('SV-03 fixture already exists; do not duplicate evidence.');
}
if (!mkdir($storage, 0700)) {
    throw new RuntimeException('Unable to create isolated storage fixture.');
}
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};
$reject = static function (callable $call, string $message) use ($check): void {
    try {
        $call();
    } catch (RuntimeException $e) {
        $check(true, $message);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
};
$store = new ReflectionMethod(VesselRiskPreviewService::class, 'storeInputs');
$public = $fixture . DIRECTORY_SEPARATOR . 'public';
$apacheRoot = 'C:\xampp\htdocs';
$previousRoots = getenv('VESSEL_RISK_PREVIEW_WEB_ROOTS');
$previousDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
try {
    $_SERVER['DOCUMENT_ROOT'] = '';
    putenv('VESSEL_RISK_PREVIEW_WEB_ROOTS');
    $service = new VesselRiskPreviewService($db, null, $storage);
    $reject(static fn() => $store->invoke($service, ['TEST']), 'Missing trusted roots fail closed under CLI');
    putenv('VESSEL_RISK_PREVIEW_WEB_ROOTS=.');
    $reject(static fn() => $store->invoke($service, ['TEST']), 'Relative trusted root is rejected');
    putenv('VESSEL_RISK_PREVIEW_WEB_ROOTS=' . $apacheRoot . PATH_SEPARATOR . $public);
    $publicService = new VesselRiskPreviewService($db, null, $public);
    $reject(static fn() => $store->invoke($publicService, ['TEST']), 'Configured web root rejected under CLI');
    $apacheService = new VesselRiskPreviewService($db, null, $apacheRoot);
    $reject(static fn() => $store->invoke($apacheService, ['TEST']), 'Apache document root rejected under CLI');
    $_SERVER['DOCUMENT_ROOT'] = $storage;
    $reject(static fn() => $store->invoke($service, ['TEST']), 'Current request document root is also rejected');
    $_SERVER['DOCUMENT_ROOT'] = '';
    $fileInfo = $store->invoke($service, ['TEST: private storage read/write']);
    $file = $storage . DIRECTORY_SEPARATOR . $fileInfo['filename'];
    $check(is_file($file) && is_readable($file) && hash_file('sha256', $file) === $fileInfo['sha256']
        && gzdecode(file_get_contents($file)) === 'TEST: private storage read/write', 'Private storage read and write succeed');

    $time = (new DateTimeImmutable('-1 second', new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM);
    $run = $service->calculatePercentiles((int) $manifest['default_draft_id'], 'STRICT_PIT', $time,
        (int) $manifest['users']['superuser'], $reason);
    $id = (int) $run['id'];
    $completed = $service->getRun($id);
    $check($completed['status'] === 'COMPLETED', 'Completed preview reads verified frozen input');
    $frozen = $storage . DIRECTORY_SEPARATOR . $completed['input_manifest']['frozen_inputs']['filename'];
    $original = file_get_contents($frozen);
    if ($original === false) {
        throw new RuntimeException('Unable to read newly created frozen input.');
    }
    $backup = $frozen . '.sv03-backup';
    if (!rename($frozen, $backup)) {
        throw new RuntimeException('Unable to stage missing-file test.');
    }
    try {
        $reject(static fn() => $service->getRun($id), 'Missing frozen input rejected');
    } finally {
        if (!rename($backup, $frozen)) {
            throw new RuntimeException('Unable to restore missing-file fixture.');
        }
    }
    try {
        if (file_put_contents($frozen, 'TEST: corrupted file') === false) {
            throw new RuntimeException('Unable to stage corruption test.');
        }
        $reject(static fn() => $service->getRun($id), 'Corrupted frozen input and hash mismatch rejected');
    } finally {
        if (file_put_contents($frozen, $original) !== strlen($original)) {
            throw new RuntimeException('Unable to restore corrupted-file fixture.');
        }
    }
    $db->beginTransaction();
    try {
        $update = $db->prepare("UPDATE vessel_risk_preview_runs SET input_manifest_hash=REPEAT('0',64) WHERE id=?");
        $update->execute([$id]);
        $reject(static fn() => $service->getRun($id), 'Manifest hash mismatch rejected');
    } finally {
        $db->rollBack();
    }
    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT input_manifest_json FROM vessel_risk_preview_runs WHERE id=?');
        $query->execute([$id]);
        $input = json_decode($query->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        $input['frozen_inputs']['filename'] = '..\\outside.ndjson.gz';
        $json = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $update = $db->prepare('UPDATE vessel_risk_preview_runs SET input_manifest_json=?,input_manifest_hash=? WHERE id=?');
        $update->execute([$json, hash('sha256', $json), $id]);
        $reject(static fn() => $service->getRun($id), 'Manifest path traversal rejected even with matching manifest hash');
    } finally {
        $db->rollBack();
    }
    $check($service->getRun($id)['status'] === 'COMPLETED', 'Original preview remains valid after fault tests');

    $unwritable = new VesselRiskPreviewService($db, null, $file);
    set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    try {
        try {
            $unwritable->calculatePercentiles((int) $manifest['default_draft_id'], 'STRICT_PIT', $time,
                (int) $manifest['users']['superuser'], 'TEST: SV-03 write failure');
            throw new RuntimeException('Write failure unexpectedly succeeded.');
        } catch (VesselRiskPreviewFailure $e) {
            $failed = $unwritable->getRun($e->runId);
            $check($failed['status'] === 'FAILED' && $failed['input_manifest']['inputs_complete'] === false,
                'Write failure records FAILED without replayable inputs');
        }
    } finally {
        restore_error_handler();
    }
    echo "Preview fixture run: $id\n";
    echo "Fixture storage: $storage\n";
    echo "Frozen fixture filename: " . basename($frozen) . "\n";
} finally {
    if ($previousRoots === false) {
        putenv('VESSEL_RISK_PREVIEW_WEB_ROOTS');
    } else {
        putenv('VESSEL_RISK_PREVIEW_WEB_ROOTS=' . $previousRoots);
    }
    if ($previousDocumentRoot === null) {
        unset($_SERVER['DOCUMENT_ROOT']);
    } else {
        $_SERVER['DOCUMENT_ROOT'] = $previousDocumentRoot;
    }
}
