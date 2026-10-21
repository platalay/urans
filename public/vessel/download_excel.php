<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';
require_once PRIVATE_PATH . '/classes/VesselExcelExportService.php';

require_login();
require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

$export = null;
try {
    $export = VesselExcelExportService::createWorkbook(
        STORAGE_PATH . '/templates/vessel_import_template.xlsx',
        VesselExcelExportService::fetchRows(Database::connect()),
        STORAGE_PATH . '/exports'
    );
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="vessel_master.xlsx"');
    header('Content-Length: ' . (string) filesize($export));
    header('X-Content-Type-Options: nosniff');
    readfile($export);
} catch (Throwable $exception) {
    error_log('[VESSEL_EXCEL_EXPORT] ' . $exception->getMessage());
    http_response_code(500);
    echo h(t('vessel', 'excel_export_failed'));
} finally {
    if ($export !== null && is_file($export)) {
        unlink($export);
    }
}
exit;
