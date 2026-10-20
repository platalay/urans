<?php
define('ROOT_PATH', dirname(__DIR__, 3));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(VesselAttachmentService::readRoles());
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','HEAD'], true)) { http_response_code(405); header('Allow: GET, HEAD'); exit; }
$id = filter_var($_GET['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$id) { http_response_code(404); exit; }
$mode = $_GET['mode'] ?? 'download';
if (!in_array($mode,['download','preview'],true)) { http_response_code(400); exit; }
$preview = $mode === 'preview';
try {
    $service = new VesselAttachmentService(Database::connect());
    $record = $service->download($id,(string)$session->role);
    header('Content-Type: ' . $record['mime_type']);
    header('Content-Length: ' . (string)$record['file_size']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Referrer-Policy: no-referrer');
    if ($preview) {
        header("Content-Security-Policy: default-src 'none'; sandbox; script-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        header('X-Frame-Options: DENY');
    } else {
        header("Content-Security-Policy: default-src 'none'; sandbox");
    }
    header('Content-Disposition: ' . ($preview ? 'inline' : 'attachment') . '; filename="vessel-document-' . $id . '.' . pathinfo($record['stored_file_name'],PATHINFO_EXTENSION) . '"; filename*=UTF-8\'\'' . rawurlencode($record['original_file_name']));
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') { readfile($record['resolved_path']); }
    exit;
} catch (DomainException $exception) {
    http_response_code($exception->getMessage() === 'attachment_denied' ? 403 : 404);
} catch (Throwable $exception) {
    error_log('[VESSEL_ATTACHMENT_DOWNLOAD] ' . $exception->getMessage());
    http_response_code(503);
}