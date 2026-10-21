<?php

require_once dirname(__DIR__) . '/private/classes/VesselExcelExportService.php';
require_once dirname(__DIR__) . '/private/classes/SimpleXLSX.php';

function vessel_export_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function vessel_export_assert_zip(string $path): void
{
    $bytes = file_get_contents($path);
    $end = unpack('Vsignature/vdisk/vcentralDisk/vdiskCount/vcount/Vsize/Voffset/vcommentLength', substr($bytes, -22));
    vessel_export_assert($end['signature'] === 0x06054b50 && $end['offset'] + $end['size'] === strlen($bytes) - 22, 'ZIP central directory is invalid.');
    $offset = $end['offset'];
    for ($index = 0; $index < $end['count']; $index++) {
        $central = unpack('Vsignature/vmade/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength/vcommentLength/vdisk/vinternal/Vexternal/Voffset', substr($bytes, $offset, 46));
        vessel_export_assert($central['signature'] === 0x02014b50 && $central['made'] === 20 && $central['needed'] === 20, 'Invalid ZIP version in central directory: Excel would require repair.');
        $local = unpack('Vsignature/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength', substr($bytes, $central['offset'], 30));
        vessel_export_assert($local['signature'] === 0x04034b50 && $local['needed'] === 20 && $local['method'] === 8, 'Invalid local ZIP header/version.');
        foreach (['needed', 'flags', 'method', 'crc', 'compressed', 'size', 'nameLength'] as $field) {
            vessel_export_assert($local[$field] === $central[$field], 'Local and central ZIP headers disagree: ' . $field);
        }
        $localName = substr($bytes, $central['offset'] + 30, $local['nameLength']);
        vessel_export_assert($localName === substr($bytes, $offset + 46, $central['nameLength']), 'ZIP member names disagree.');
        $payload = substr($bytes, $central['offset'] + 30 + $local['nameLength'] + $local['extraLength'], $local['compressed']);
        $content = gzinflate($payload);
        vessel_export_assert($content !== false && strlen($content) === $local['size'] && sprintf('%u', crc32($content)) === sprintf('%u', $local['crc']), 'ZIP member CRC or size is invalid.');
        $offset += 46 + $central['nameLength'] + $central['extraLength'] + $central['commentLength'];
    }
    vessel_export_assert($offset === $end['offset'] + $end['size'], 'ZIP member count differs from central directory.');
}

$database = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$database->exec('CREATE TABLE vessel_master (id INTEGER PRIMARY KEY, vessel_name TEXT, owner_name TEXT, license_no TEXT, flag_country TEXT, vessel_type TEXT, registry_id TEXT, length_m TEXT, width_m TEXT, gross_tonnage_gt TEXT, deleted_at TEXT)');
$database->exec('CREATE TABLE vessel_licenses (id INTEGER PRIMARY KEY, vessel_id INTEGER, license_no TEXT, expiry_date TEXT, is_active INTEGER)');
$master = $database->prepare('INSERT INTO vessel_master VALUES (?,?,?,?,?,?,?,?,?,?,?)');
$license = $database->prepare('INSERT INTO vessel_licenses VALUES (?,?,?,?,?)');
for ($id = 1; $id <= 60; $id++) {
    $master->execute([$id, $id === 1 ? '=HYPERLINK("test")' : 'Vessel ' . $id, 'Owner', '000123', 'MYANMAR', 'Carrier', '000456-' . $id, '25.50', '6.20', '150.75', null]);
}
$master->execute([61, 'Deleted', '', '', 'MYANMAR', '', '', null, null, null, '2026-01-01']);
$license->execute([1, 1, '000123', '2027-03-31', 0]);
$license->execute([2, 1, 'OTHER', '2028-03-31', 1]);
$license->execute([3, 1, 'HISTORY', '2025-03-31', 0]);
$license->execute([4, 2, '000123', null, 1]);
$rows = VesselExcelExportService::fetchRows($database);
vessel_export_assert(count($rows) === 60 && count(array_unique(array_column($rows, 'id'))) === 60, 'Export must include all non-deleted vessels exactly once.');
$byId = array_column($rows, null, 'id');
vessel_export_assert($byId[1]['license_no'] === '000123' && $byId[1]['license_expiry_date'] === '2027-03-31', 'Export must use the master License, not the active License or the largest child ID.');
vessel_export_assert($byId[2]['license_expiry_date'] === null && $byId[3]['license_expiry_date'] === null, 'Missing expiry or missing child License must stay blank.');
$template = dirname(__DIR__) . '/storage/templates/vessel_import_template.xlsx';
$export = VesselExcelExportService::createWorkbook($template, $rows, dirname(__DIR__) . '/storage/exports');
try {
    vessel_export_assert_zip($export);
    $xlsx = \Shuchkin\SimpleXLSX::parse($export);
    vessel_export_assert($xlsx !== false, 'Export cannot be read by production XLSX parser.');
    $xlsx->setDateTimeFormat(false);
    $data = $xlsx->rows();
    vessel_export_assert(count($data) === 61 && $data[0][10] === 'license_expiry_date', 'Export row count/header mismatch.');
    $last = $data[60];
    vessel_export_assert($last[0] === '1' && $last[1] === '=HYPERLINK("test")' && $last[3] === '000123' && $last[6] === '000456-1', 'Identifier or string content changed.');
    vessel_export_assert((float) $last[7] === 25.50 && (float) $last[8] === 6.20 && (float) $last[9] === 150.75, 'Export changed numeric values.');
    vessel_export_assert($data[59][10] === '' && $data[58][10] === '', 'Missing expiry or missing child License did not export blank.');
    require_once dirname(__DIR__) . '/private/helpers/vessel_data.php';
    vessel_export_assert(vessel_import_parse_license_expiry_date($last[10]) === '2027-03-31', 'Export date serial is incorrect.');
    $original = new PharData($template, 0, null, Phar::ZIP);
    $package = new PharData($export, 0, null, Phar::ZIP);
    $prefix = 'phar://' . str_replace('\\', '/', $original->getPath()) . '/';
    foreach (new RecursiveIteratorIterator($original) as $entry) {
        $part = substr(str_replace('\\', '/', $entry->getPathname()), strlen($prefix));
        if ($part === 'xl/worksheets/sheet1.xml') {
            continue;
        }
        vessel_export_assert($package[$part]->getContent() === $original[$part]->getContent(), 'Template Notes/Formats/relationships changed: ' . $part);
    }
    $xml = new DOMDocument();
    $xml->loadXML($package['xl/worksheets/sheet1.xml']->getContent(), LIBXML_NONET);
    $xpath = new DOMXPath($xml);
    $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    vessel_export_assert($xpath->query('//s:f')->length === 0, 'Exported user text became an Excel formula.');
    foreach (['A', 'D', 'G', 'H', 'I', 'J', 'K'] as $column) {
        $number = ord($column) - 64;
        $style = $xpath->query('//s:col[@min="' . $number . '"]')->item(0)->getAttribute('style');
        vessel_export_assert($xpath->query('//s:c[@r="' . $column . '61"]')->item(0)->getAttribute('s') === $style && $style !== '', 'Cell style differs from template column format: ' . $column);
    }
    unset($package, $original);
} finally {
    unlink($export);
}
$export = VesselExcelExportService::createWorkbook($template, [], dirname(__DIR__) . '/storage/exports');
try {
    vessel_export_assert_zip($export);
    $empty = \Shuchkin\SimpleXLSX::parse($export);
    vessel_export_assert($empty !== false && count($empty->rows()) === 1, 'Empty dataset must export the header row only.');
} finally {
    unlink($export);
}
$beforeFiles = glob(dirname(__DIR__) . '/storage/exports/urans-vessels-*');
$invalidRows = $rows;
$invalidRows[0]['license_expiry_date'] = '2027-02-30';
try {
    VesselExcelExportService::createWorkbook($template, $invalidRows, dirname(__DIR__) . '/storage/exports');
    throw new RuntimeException('Invalid stored expiry must fail rather than export a fabricated date.');
} catch (RuntimeException $exception) {
    vessel_export_assert(strpos($exception->getMessage(), 'Invalid License expiry') === 0, 'Unexpected invalid-expiry error.');
}
vessel_export_assert(glob(dirname(__DIR__) . '/storage/exports/urans-vessels-*') === $beforeFiles, 'Failed export left a temporary file behind.');
$license->execute([5, 1, '000123', '2029-03-31', 1]);
try {
    VesselExcelExportService::fetchRows($database);
    throw new RuntimeException('Duplicate current License should fail explicitly.');
} catch (RuntimeException $exception) {
    vessel_export_assert(strpos($exception->getMessage(), 'Ambiguous current License') === 0, 'Unexpected duplicate-license error.');
}
echo "PASS: 60 vessels without pagination/duplicates; master License and related expiry; NULL/missing children; preserved Notes/Formats, leading zeros, safe strings, date serial and ambiguity rejection\n";
echo "PASS: empty dataset and invalid stored expiry failure; temporary-file cleanup on failure\n";
echo "PASS: ZIP 2.0 local/central headers, compression, CRC, sizes and unchanged template parts including Content Types, Notes and VML\n";
