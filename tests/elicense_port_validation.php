<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/private/classes/ElicensePortRepository.php';
require_once dirname(__DIR__) . '/private/database/ElicenseDatabase.php';

function checkElicense(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

class ElicenseFixtureDatabase extends PDO
{
    public function __construct()
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $fixture = "(SELECT 'A-1' AS license_no, 'First' AS port_name,
                    53 AS port_province_id, 4 AS port_amphur_id, 5 AS port_tambon_id,
                    '4' AS port_moo, '85000' AS port_zip, 'active' AS state
                    UNION ALL SELECT 'A-1', 'Second', 53, 4, 6, '5', '85000', 'active'
                    UNION ALL SELECT 'A-1', 'Inactive', 53, 4, 7, '6', '85000', 'inactive'
                    UNION ALL SELECT 'B-2', 'Other', 53, 99, 8, '', '', 'active')";
        $query = str_replace('public.elicense_license_port', $fixture, $query);
        $query = str_replace('public.province', "(SELECT 53 AS id, 'Ranong' AS name) province", $query);
        $query = str_replace('public.amphur', "(SELECT 4 AS id, 53 AS province_id, 'District' AS name
            UNION ALL SELECT 99, 54, 'Wrong district') amphur", $query);
        $query = str_replace('public.tambon', "(SELECT 5 AS id, 4 AS amphur_id, 'Subdistrict' AS name
            UNION ALL SELECT 6, 4, 'Second subdistrict'
            UNION ALL SELECT 8, 99, 'Wrong subdistrict') tambon", $query);
        return parent::prepare($query, $options);
    }
}

$repository = new ElicensePortRepository(new ElicenseFixtureDatabase());
$matches = $repository->findByLicenseNo('A-1');
checkElicense(count($matches) === 2, 'returns every active duplicate and excludes inactive records');
checkElicense(array_column($matches, 'port_tambon_id') === [5, 6], 'returns each matching geographic ID');
checkElicense($repository->findByLicenseNo('a-1') === [], 'lookup preserves exact licence matching');
checkElicense($repository->findByLicenseNo("' OR 1=1 --") === [], 'lookup parameterizes licence input');
$details = $repository->findForImportByLicenseNo('A-1');
checkElicense(count($details) === 2 && $details[0]['province_name'] === 'Ranong'
    && $details[0]['district_name'] === 'District' && $details[0]['subdistrict_name'] === 'Subdistrict'
    && $details[0]['port_moo'] === '4' && $details[0]['port_zip'] === '85000',
    'import lookup returns all active matches with address and location names');
$inconsistent = $repository->findForImportByLicenseNo('B-2');
checkElicense(count($inconsistent) === 1 && $inconsistent[0]['district_name'] === null
    && $inconsistent[0]['subdistrict_name'] === null, 'inconsistent location hierarchy is not resolved');
try {
    $repository->findByLicenseNo('  ');
    throw new RuntimeException('FAIL: blank licence was accepted');
} catch (InvalidArgumentException $exception) {
    checkElicense(true, 'blank licence is rejected');
}

$keys = ['ELICENSE_DB_HOST', 'ELICENSE_DB_PORT', 'ELICENSE_DB_NAME', 'ELICENSE_DB_USER', 'ELICENSE_DB_PASS'];
foreach ($keys as $key) {
    $_ENV[$key] = '';
}
try {
    ElicenseDatabase::connect();
    throw new RuntimeException('FAIL: missing configuration was accepted');
} catch (RuntimeException $exception) {
    foreach ($keys as $key) {
        checkElicense(strpos($exception->getMessage(), $key) !== false, 'reports missing ' . $key);
    }
}
$_ENV['ELICENSE_DB_HOST'] = 'localhost;dbname=other';
$_ENV['ELICENSE_DB_PORT'] = '5432';
$_ENV['ELICENSE_DB_NAME'] = 'test';
$_ENV['ELICENSE_DB_USER'] = 'test';
$_ENV['ELICENSE_DB_PASS'] = 'test-secret-marker';
try {
    ElicenseDatabase::connect();
    throw new RuntimeException('FAIL: unsafe host was accepted');
} catch (RuntimeException $exception) {
    checkElicense(strpos($exception->getMessage(), 'host contains invalid characters') !== false
        && strpos($exception->getMessage(), 'test-secret-marker') === false, 'rejects unsafe configuration without exposing password');
}
$_ENV['ELICENSE_DB_HOST'] = 'localhost';
$_ENV['ELICENSE_DB_PORT'] = '0';
try {
    ElicenseDatabase::connect();
    throw new RuntimeException('FAIL: invalid port was accepted');
} catch (RuntimeException $exception) {
    checkElicense(strpos($exception->getMessage(), 'port must be between 1 and 65535') !== false, 'rejects invalid port');
}
