<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';
require_once PRIVATE_PATH . '/classes/DataCorrectionAttachmentService.php';

require_login();
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$attachmentId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$mode = $_GET['mode'] ?? 'download';
if (!$attachmentId || !in_array($mode, ['preview', 'download'], true)) {
    http_response_code(404);
    exit;
}

try {
    $service = new DataCorrectionAttachmentService(Database::connect());
    $record = $service->open((int)$attachmentId, (int)$session->get_user_id(), (string)$session->role);
    $extension = pathinfo($record['stored_file_name'], PATHINFO_EXTENSION);

    header('Content-Type: ' . $record['mime_type']);
    header('Content-Length: ' . (string)$record['file_size']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; sandbox; script-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    header('X-Frame-Options: DENY');
    header('Content-Disposition: ' . ($mode === 'preview' ? 'inline' : 'attachment') . '; filename="correction-evidence-' . (int)$record['id'] . '.' . $extension . '"; filename*=UTF-8\'\'' . rawurlencode($record['original_file_name']));

    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        readfile($record['resolved_path']);
    }
    exit;
} catch (DomainException $exception) {
    http_response_code($exception->getMessage() === 'dcm_attachment_denied' ? 403 : 404);
} catch (Throwable $exception) {
    error_log('[DCM_ATTACHMENT_READ] ' . $exception->getMessage());
    http_response_code(503);
}