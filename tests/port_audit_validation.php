<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/database/Database.php';
require_once dirname(__DIR__) . '/private/classes/PortAuditPortRepository.php';

if (APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('This test requires local development databases.');
}

$repository = PortAuditPortRepository::connect();
$source = PortAuditDatabase::connect();
$primary = Database::connect();

function checkPortAudit(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

checkPortAudit($source !== $primary && $source->query('SELECT DATABASE()')->fetchColumn() === ($_ENV['PORT_AUDIT_DB_NAME'] ?? getenv('PORT_AUDIT_DB_NAME')), 'separate source connection');
checkPortAudit($primary->query('SELECT DATABASE()')->fetchColumn() === DB_NAME, 'primary connection remains available');
checkPortAudit($source->query('SELECT @@character_set_connection')->fetchColumn() === 'utf8mb4', 'UTF-8 connection');
checkPortAudit($source->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_EXCEPTION, 'PDO exceptions enabled');
checkPortAudit(!$source->getAttribute(PDO::ATTR_EMULATE_PREPARES), 'native prepared statements');

$count = $repository->countRecords();
$page = $repository->getPage(2);
checkPortAudit($count === (int) $source->query('SELECT COUNT(*) FROM pipo_port')->fetchColumn(), 'record count');
checkPortAudit(count($page) === min(2, $count), 'first page');
if ($count >= 2) {
    $next = $repository->getPage(1, 1);
    checkPortAudit($page[1]['id'] === $next[0]['id'] && $page[0]['id'] !== $next[0]['id'], 'stable pagination');
}
if ($count > 0) {
    checkPortAudit(array_keys($page[0]) === [
        'id', 'create_date', 'name', 'province_id', 'amphur_id', 'port_lat', 'port_lon',
        'date_expire', 'license_no', 'pipo_center_id', 'port_license_type', 'usedat',
        'active', 'cancelled', 'aborted',
    ], 'source field shape');
    checkPortAudit($repository->findById((string) $page[0]['id']) === $page[0], 'source ID lookup');
    if ($page[0]['license_no'] !== null) {
        $reference = $source->prepare('SELECT COUNT(*) FROM pipo_port WHERE license_no = :license_no');
        $reference->execute([':license_no' => $page[0]['license_no']]);
        checkPortAudit(count($repository->findByLicenseNo($page[0]['license_no'])) === (int) $reference->fetchColumn(), 'licence lookup returns all matches');
    }
}

$duplicate = $source->query(
    "SELECT license_no FROM pipo_port WHERE license_no IS NOT NULL AND license_no <> ''
     GROUP BY license_no HAVING COUNT(*) > 1 LIMIT 1"
)->fetchColumn();
if ($duplicate !== false) {
    $reference = $source->prepare('SELECT COUNT(*) FROM pipo_port WHERE license_no = :license_no');
    $reference->execute([':license_no' => $duplicate]);
    checkPortAudit(count($repository->findByLicenseNo($duplicate)) === (int) $reference->fetchColumn(), 'duplicate licence lookup');
}

$thaiName = null;
foreach ($source->query('SELECT name FROM pipo_port WHERE name IS NOT NULL') as $row) {
    if (preg_match('/\p{Thai}/u', $row['name'])) {
        $thaiName = $row['name'];
        break;
    }
}
if ($thaiName === null) {
    throw new RuntimeException('FAIL: no Thai name available for UTF-8 validation.');
}
$thaiMatches = $repository->searchByName($thaiName, 1);
checkPortAudit(count($thaiMatches) === 1 && $thaiMatches[0]['name'] === $thaiName, 'Thai name round-trip and search');

foreach (['%', '_', '!'] as $literal) {
    $literalMatches = true;
    foreach ($repository->searchByName($literal, 100) as $row) {
        $literalMatches = $literalMatches && strpos($row['name'], $literal) !== false;
    }
    checkPortAudit($literalMatches, 'literal search metacharacter ' . $literal);
}
$injection = "' OR 1=1 -- ";
$reference = $source->prepare('SELECT COUNT(*) FROM pipo_port WHERE license_no = :license_no');
$reference->execute([':license_no' => $injection]);
checkPortAudit(count($repository->findByLicenseNo($injection)) === (int) $reference->fetchColumn(), 'licence input is parameterized');

foreach ([[0, 0], [1, -1]] as [$limit, $offset]) {
    try {
        $repository->getPage($limit, $offset);
        throw new RuntimeException('FAIL: invalid pagination was accepted.');
    } catch (InvalidArgumentException $exception) {
        checkPortAudit(true, 'invalid pagination rejected');
    }
}
try {
    $repository->findById('1 OR 1=1');
    throw new RuntimeException('FAIL: invalid ID was accepted.');
} catch (InvalidArgumentException $exception) {
    checkPortAudit(true, 'invalid ID rejected');
}
try {
    $source->prepare('SELECT nonexistent_port_audit_test_column FROM pipo_port')->execute();
    throw new RuntimeException('FAIL: invalid SQL was accepted.');
} catch (PDOException $exception) {
    checkPortAudit(true, 'invalid query raises an exception');
}
