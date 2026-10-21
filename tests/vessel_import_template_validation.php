<?php

require_once dirname(__DIR__) . '/private/classes/SimpleXLSX.php';

use Shuchkin\SimpleXLSX;

function vessel_template_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$process = file_get_contents($root . '/public/vessel/import/process.php');
$headers = [];
$foundHeaders = false;
$readingHeaders = false;

foreach (token_get_all($process) as $token) {
    if (is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$required_headers') {
        $foundHeaders = true;
        continue;
    }
    if ($foundHeaders && $token === '[') {
        $readingHeaders = true;
        continue;
    }
    if ($readingHeaders && $token === ']') {
        break;
    }
    if ($readingHeaders && is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
        $headers[] = substr($token[1], 1, -1);
    }
}

vessel_template_assert(count($headers) === 11, 'Unable to read the eleven ETL required headers.');
$expectedHeaders = [
    'id', 'vessel_name', 'owner_name', 'license_no', 'flag_country',
    'vessel_type', 'registry_id', 'length_m', 'width_m', 'gross_tonnage_gt',
    'license_expiry_date',
];
vessel_template_assert($headers === $expectedHeaders, 'Canonical headers must end with license_expiry_date in Column K, not L.');
$path = $root . '/storage/templates/vessel_import_template.xlsx';
$xlsx = SimpleXLSX::parse($path);
vessel_template_assert($xlsx !== false, 'Template cannot be parsed: ' . SimpleXLSX::parseError());
vessel_template_assert(count($xlsx->sheetNames()) === 1, 'Template must contain exactly one worksheet.');
vessel_template_assert($xlsx->rows() === [$expectedHeaders], 'Template must contain only the exact ETL headers in canonical order.');
echo "PASS: production SimpleXLSX reader; one sheet, exact eleven ETL headers, no data rows\n";

foreach ($xlsx->getPackage()['entries'] as $entry) {
    $name = ltrim($entry['path'] . '/' . $entry['name'], '/');
    vessel_template_assert(substr($name, -4) === '.xml' || substr($name, -5) === '.rels' || substr($name, -4) === '.vml', 'Unexpected workbook part: ' . $name);
    vessel_template_assert(in_array($entry['cm'], [-1, 0, 8], true), 'Unsupported ZIP compression.');
    $content = $entry['cm'] === 8 ? gzinflate($entry['data']) : $entry['data'];
    vessel_template_assert(is_string($content) && $content !== '', 'Empty workbook part: ' . $name);
    $xml = new DOMDocument();
    vessel_template_assert($xml->loadXML($content, LIBXML_NONET), 'Invalid XML: ' . $name);
    $xpath = new DOMXPath($xml);
    vessel_template_assert($xpath->query('//*[local-name()="f" or local-name()="externalReference"]')->length === 0, 'Formula or external reference found.');
    vessel_template_assert($xpath->query('//*[local-name()="Relationship"][@TargetMode="External"]')->length === 0, 'External relationship found.');
}
echo "PASS: XLSX package XML; no formulas, macros, or external links\n";

$instruction = 'Upload an Excel file (.xlsx). For the License Expiry Date, the recommended format is DD/MM/YYYY (e.g., 31/03/2027). The system also accepts YYYY-MM-DD, DD-MM-YYYY, and Excel date cells. Buddhist Era (B.E.) years are automatically converted to Common Era (C.E.) years.';
foreach (['th', 'en'] as $language) {
    $strings = require $root . '/private/lang/' . $language . '/vessel.php';
    vessel_template_assert($strings['accepted_format_note'] === $instruction, 'Approved English instruction must be displayed in both language modes.');
}
echo "PASS: approved English import instruction in both existing language resources\n";

$page = file_get_contents($root . '/public/vessel/import.php');
$download = file_get_contents($root . '/public/vessel/download_import_template.php');
$guard = "require_roles(['superuser', 'admin', 'liaison', 'neighboring']);";
vessel_template_assert(strpos($page, $guard) !== false && strpos($download, $guard) !== false, 'Download roles differ from import roles.');
vessel_template_assert(strpos($download, 'require_login();') !== false, 'Download login guard missing.');
vessel_template_assert(strpos($download, '$_GET') === false && strpos($download, '$_POST') === false, 'Download must use a fixed asset path.');
vessel_template_assert(strpos($download, 'Audit::') === false && strpos($download, 'NotificationService::') === false && strpos($download, 'error_log(') === false, 'Download must not add audit/log/notification events.');
vessel_template_assert(strpos($page, "url_for('/vessel/import/process.php')") !== false, 'Upload action changed.');
foreach (['method="post"', 'enctype="multipart/form-data"', 'csrf_field();', 'name="vessel_file"', 'accept=".xlsx"', 'type="submit"', "fileInput.addEventListener('change'"] as $fragment) {
    vessel_template_assert(strpos($page, $fragment) !== false, 'Upload behavior missing: ' . $fragment);
}
vessel_template_assert(preg_match('~<div class="card-header[^\"]*">(.*?)</div>~s', $page, $headerMatch) === 1, 'Import card header missing.');
vessel_template_assert(strpos($headerMatch[1], "t('vessel', 'upload_xlsx_file')") !== false && strpos($headerMatch[1], "url_for('/vessel/download_import_template.php')") !== false, 'Download link must share the import card header.');
vessel_template_assert(strpos($page, "t('vessel', 'xlsx_column_format_note')") === false, 'Required-column note must not be displayed.');
vessel_template_assert(preg_match('~<label for="vessel_file"[^>]*>(.*?)</label>~s', $page, $labelMatch) === 1, 'File label missing.');
$fileLabelPosition = strpos($labelMatch[1], "t('vessel', 'xlsx_file')");
$formatPosition = strpos($labelMatch[1], "t('vessel', 'accepted_format_note')");
vessel_template_assert($fileLabelPosition !== false && $formatPosition !== false && $fileLabelPosition < $formatPosition, 'Accepted format must follow file label before the input.');
$thai = require $root . '/private/lang/th/vessel.php';
$english = require $root . '/private/lang/en/vessel.php';
vessel_template_assert(!empty($thai['download_template']) && $english['download_template'] === 'Download Excel Template', 'Template translations missing.');
vessel_template_assert(array_keys($thai) === array_keys($english), 'Thai/English vessel language keys differ.');
echo "PASS: existing upload form, button placement, translations, role guards, fixed asset, no new events\n";

if (isset($argv[1])) {
    $base = rtrim($argv[1], '/');
    vessel_template_assert(preg_match('~^http://127\.0\.0\.1:\d+$~', $base) === 1, 'HTTP tests require an explicit loopback sandbox URL.');
    foreach (['superuser', 'admin', 'liaison', 'neighboring', 'inspector', 'guest'] as $role) {
        $context = stream_context_create(['http' => [
            'header' => 'X-Test-Role: ' . $role,
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 10,
        ]]);
        $body = file_get_contents($base . '/vessel/download_import_template.php', false, $context);
        $responseHeaders = implode("\n", $http_response_header);
        if (in_array($role, ['inspector', 'guest'], true)) {
            vessel_template_assert(strpos($responseHeaders, '302 Found') !== false, 'Unauthorized request was not redirected.');
            $target = $role === 'guest' ? '/login.php' : '/index.php';
            vessel_template_assert(strpos($responseHeaders, 'Location: ' . $target) !== false, 'Unexpected authorization redirect.');
            vessel_template_assert(strpos($responseHeaders, 'Content-Disposition: attachment') === false && $body === '', 'Unauthorized request received file bytes.');
        } else {
            vessel_template_assert(strpos($responseHeaders, '200 OK') !== false, 'Authorized download failed: ' . $role);
            foreach ([
                'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition: attachment; filename="vessel_import_template.xlsx"',
                'Content-Length: ' . filesize($path),
                'X-Content-Type-Options: nosniff',
            ] as $header) {
                vessel_template_assert(strpos($responseHeaders, $header) !== false, 'Missing HTTP header: ' . $header);
            }
            vessel_template_assert(hash('sha256', $body) === hash_file('sha256', $path), 'Downloaded bytes differ from template.');
            vessel_template_assert(SimpleXLSX::parseData($body)->rows() === [$headers], 'Downloaded XLSX is not readable.');
        }
        echo 'PASS: sandbox HTTP download/authorization: ' . $role . "\n";
    }
    $missingContext = stream_context_create(['http' => [
        'header' => "X-Test-Role: liaison\r\nX-Test-Missing: 1",
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 10,
    ]]);
    $body = file_get_contents($base . '/vessel/download_import_template.php', false, $missingContext);
    vessel_template_assert(strpos($http_response_header[0], '404 Not Found') !== false && $body === '', 'Missing template must return an empty 404.');
    vessel_template_assert(strpos(implode("\n", $http_response_header), 'Content-Disposition: attachment') === false, 'Missing template sent attachment headers.');
    echo "PASS: sandbox HTTP missing asset returns 404 without attachment\n";
}