<?php

ini_set('display_errors', '0');
ini_set('html_errors', '0');
ob_start();

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

function dcm_respond(array $payload, int $status_code = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');

    $json = json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($json === false) {
        error_log('[DCM_PROCESS_JSON] ' . json_last_error_msg());
        $json = '{"success":false,"message":"Unexpected JSON error."}';
    }

    echo $json;
    exit;
}

function dcm_error(string $log_message, string $user_message, int $status_code = 400, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    dcm_respond([
        'success' => false,
        'message' => $user_message,
    ], $status_code);
}

function normalize_text($value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/u', ' ', $value);

    return $value ?? '';
}

function normalize_nullable_text($value): ?string
{
    $normalized = normalize_text($value);

    return $normalized === '' ? null : $normalized;
}

function dcm_validate_id($value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);

    if ($id === false || $id === null || $id <= 0) {
        return 0;
    }

    return (int) $id;
}

function dcm_allowed_status(string $status): bool
{
    return in_array($status, ['NEW', 'IN_PROGRESS', 'RESOLVED', 'REJECTED'], true);
}

function dcm_validate_attachments(PDO $database, string $fileField, string $countField): array
{
    $input = $_FILES[$fileField] ?? null;
    $service = null;
    $files = [];
    if (DataCorrectionAttachmentService::hasFileInput($input)) {
        try {
            $service = new DataCorrectionAttachmentService($database);
            $files = $service->validateFiles($input);
        } catch (DomainException $exception) {
            $key = $exception->getMessage() === 'dcm_attachment_invalid_size' ? 'evidence_invalid_size' : 'evidence_invalid_file';
            dcm_respond(['success' => false, 'message' => t('data_correction_message', $key)], 422);
        } catch (Throwable $exception) {
            dcm_error('DCM evidence validation failed', t('data_correction_message', 'evidence_storage_unavailable'), 503, $exception);
        }
    }
    if (isset($_POST[$countField]) && (int)$_POST[$countField] !== count($files)) {
        dcm_error('DCM evidence upload count mismatch', t('data_correction_message', 'evidence_request_limit'), 422);
    }

    return [$service, $files];
}

function dcm_load_by_id(PDO $database, int $id, bool $lock = false): ?array
{
    $stmt = $database->prepare(
        'SELECT
            m.id,
            m.subject,
            m.category_code,
            m.recipient_role,
            m.data_type,
            m.reference_value,
            m.current_data_detail,
            m.requested_data_detail,
            m.note,
            m.status,
            m.admin_reply,
            m.sender_user_id,
            m.responded_by,
            m.responded_at,
            m.created_at,
            m.updated_at,
            COALESCE(sender.full_name, sender.username) AS sender_name,
            COALESCE(responder.full_name, responder.username) AS responded_by_name
         FROM data_correction_messages m
         INNER JOIN users sender ON sender.id = m.sender_user_id
         LEFT JOIN users responder ON responder.id = m.responded_by
         WHERE m.id = :id
         LIMIT 1' . ($lock ? ' FOR UPDATE' : '')
    );

    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function dcm_safe_array(?array $row): array
{
    if ($row === null) {
        return [];
    }

    return [
        'id' => (int) ($row['id'] ?? 0),
        'subject' => (string) ($row['subject'] ?? ''),
        'category_code' => $row['category_code'],
        'recipient_role' => $row['recipient_role'],
        'data_type' => $row['data_type'] !== null ? (string) $row['data_type'] : null,
        'reference_value' => $row['reference_value'] !== null ? (string) $row['reference_value'] : null,
        'current_data_detail' => (string) ($row['current_data_detail'] ?? ''),
        'requested_data_detail' => (string) ($row['requested_data_detail'] ?? ''),
        'note' => $row['note'] !== null ? (string) $row['note'] : null,
        'status' => (string) ($row['status'] ?? 'NEW'),
        'admin_reply' => $row['admin_reply'] !== null ? (string) $row['admin_reply'] : null,
        'sender_user_id' => (int) ($row['sender_user_id'] ?? 0),
        'sender_name' => (string) ($row['sender_name'] ?? ''),
        'responded_by' => $row['responded_by'] !== null ? (int) $row['responded_by'] : null,
        'responded_by_name' => $row['responded_by_name'] !== null ? (string) $row['responded_by_name'] : null,
        'responded_at' => $row['responded_at'] !== null ? (string) $row['responded_at'] : null,
        'created_at' => (string) ($row['created_at'] ?? ''),
        'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
    ];
}

if (!is_post_request()) {
    dcm_respond([
        'success' => false,
        'message' => t('data_correction_message', 'invalid_request'),
    ], 405);
}

if (!isset($session) || !$session->is_logged_in() || !in_array((string) ($session->role ?? ''), DataCorrectionRecipient::ROLES, true)) {
    dcm_respond([
        'success' => false,
        'message' => t('common', 'unauthorized'),
    ], 401);
}

$uploadLimits = DataCorrectionAttachmentService::uploadLimits();
if ($uploadLimits['max_post_bytes'] > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $uploadLimits['max_post_bytes']) {
    dcm_error('DCM request exceeds post_max_size', t('data_correction_message', 'evidence_request_limit'), 413);
}

if (!csrf_verify()) {
    dcm_respond([
        'success' => false,
        'message' => t('data_correction_message', 'invalid_csrf'),
    ], 419);
}

$action = strtolower(trim((string) ($_POST['action'] ?? '')));
$current_role = (string) ($session->role ?? '');
$current_user_id = (int) ($session->get_user_id() ?? 0);

$database = Database::connect();

try {
    if ($action === 'create') {
        if (!in_array($current_role, DataCorrectionRecipient::ROLES, true)) {
            dcm_respond([
                'success' => false,
                'message' => t('common', 'unauthorized'),
            ], 403);
        }

        $subject = normalize_text($_POST['subject'] ?? '');
        $category_code = $_POST['category_code'] ?? null;
        $recipient_role = $_POST['recipient_role'] ?? null;
        $data_type = normalize_text($_POST['data_type'] ?? '');
        $reference_value = normalize_nullable_text($_POST['reference_value'] ?? null);
        $current_data_detail = normalize_text($_POST['current_data_detail'] ?? '');
        $requested_data_detail = normalize_text($_POST['requested_data_detail'] ?? '');
        $note = normalize_nullable_text($_POST['note'] ?? null);

        if ($subject === '') {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'subject_required')], 422);
        }

        if (!DataCorrectionCategory::isValid($category_code)) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'category_required')], 422);
        }

        if (!DataCorrectionRecipient::isAllowed($current_role, $recipient_role)) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'recipient_invalid')], 422);
        }

        if ($data_type === '') {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'data_type_required')], 422);
        }

        if ($current_data_detail === '') {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'current_data_detail_required')], 422);
        }

        if (DataCorrectionAttachmentService::hasFileInput($_FILES['reply_files'] ?? null)) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'invalid_request')], 422);
        }
        [$attachmentService, $validatedAttachments] = dcm_validate_attachments($database, 'evidence_files', 'evidence_file_count');

        $sql_insert = '
            INSERT INTO data_correction_messages (
                subject,
                category_code,
                recipient_role,
                data_type,
                reference_value,
                current_data_detail,
                requested_data_detail,
                note,
                status,
                admin_reply,
                sender_user_id,
                responded_by,
                responded_at,
                created_at,
                updated_at
            ) VALUES (
                :subject,
                :category_code,
                :recipient_role,
                :data_type,
                :reference_value,
                :current_data_detail,
                :requested_data_detail,
                :note,
                :status,
                NULL,
                :sender_user_id,
                NULL,
                NULL,
                NOW(),
                NOW()
            )
        ';

        $createdPaths = [];
        $commitAttempted = false;
        try {
            $database->beginTransaction();

            $stmt_insert = $database->prepare($sql_insert);
            $stmt_insert->bindValue(':subject', $subject, PDO::PARAM_STR);
            $stmt_insert->bindValue(':category_code', $category_code, PDO::PARAM_STR);
            $stmt_insert->bindValue(':recipient_role', $recipient_role, PDO::PARAM_STR);
            $stmt_insert->bindValue(':data_type', $data_type, PDO::PARAM_STR);
            $stmt_insert->bindValue(':reference_value', $reference_value, $reference_value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt_insert->bindValue(':current_data_detail', $current_data_detail, PDO::PARAM_STR);
            $stmt_insert->bindValue(':requested_data_detail', $requested_data_detail, PDO::PARAM_STR);
            $stmt_insert->bindValue(':note', $note, $note === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt_insert->bindValue(':status', 'NEW', PDO::PARAM_STR);
            $stmt_insert->bindValue(':sender_user_id', $current_user_id, PDO::PARAM_INT);

            if (!$stmt_insert->execute()) {
                throw new RuntimeException('DCM create insert failed');
            }

            $new_id = (int) $database->lastInsertId();
            if ($validatedAttachments) {
                $stored = $attachmentService->storeForRequest($new_id, $validatedAttachments, $current_user_id, $_SERVER['REMOTE_ADDR'] ?? null);
                $createdPaths = $stored['paths'];
            }

            $new_row = dcm_load_by_id($database, $new_id);
            $audit_ok = Audit::log(
                'DATA_CORRECTION_CREATE',
                'data_correction_messages',
                $new_id,
                'Created data correction message | values=' . json_encode(dcm_safe_array($new_row), JSON_UNESCAPED_UNICODE)
            );
            if (!$audit_ok) {
                throw new RuntimeException('Audit log failed for DATA_CORRECTION_CREATE');
            }

            NotificationService::dispatch('DATA_CORRECTION_CREATE', [
                'actor_id' => $current_user_id,
                'recipient_role' => $recipient_role,
                'sender_user_id' => $current_user_id,
                'title' => t('data_correction_message', 'notification_new_title'),
                'message' => sprintf(t('data_correction_message', 'notification_new_message'), $subject),
            ]);

            $commitAttempted = true;
            $database->commit();
            $commitAttempted = false;

            dcm_respond([
                'success' => true,
                'message' => t('data_correction_message', 'create_success'),
                'id' => $new_id,
            ]);
        } catch (Throwable $exception) {
            $rolledBack = false;
            if ($database->inTransaction()) {
                $database->rollBack();
                $rolledBack = true;
            }
            if ($attachmentService !== null && $createdPaths) {
                if (!$commitAttempted || $rolledBack) {
                    $attachmentService->cleanup($createdPaths);
                } else {
                    error_log('[DCM_ATTACHMENT_COMMIT] Commit outcome uncertain; retain files for reconciliation. request_id=' . (int)($new_id ?? 0));
                }
            }
            throw $exception;
        }
    }

    if ($action === 'fetch') {
        $id = dcm_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'invalid_id')], 422);
        }

        $row = dcm_load_by_id($database, $id);

        if ($row === null) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'record_not_found')], 404);
        }

        if (!DataCorrectionRecipient::canRead($current_role, $current_user_id, (int)$row['sender_user_id'], $row['recipient_role'])) {
            dcm_respond(['success' => false, 'message' => t('common', 'unauthorized')], 403);
        }

        $safeRow = dcm_safe_array($row);
        $safeRow['category_label'] = DataCorrectionCategory::label($safeRow['category_code']);
        $safeRow['recipient_label'] = DataCorrectionRecipient::label($row['recipient_role']);
        $safeRow['can_manage'] = DataCorrectionRecipient::canManage($current_role, $current_user_id, $row['recipient_role']);
        $attachmentSettings = require PRIVATE_PATH . '/config/data_correction_attachments.php';
        $safeRow['attachments_available'] = DataCorrectionAttachmentService::isAvailable($database, $attachmentSettings);
        if ($safeRow['attachments_available']) {
            $attachmentService = new DataCorrectionAttachmentService($database, $attachmentSettings);
            $attachments = array_map(static function (array $attachment): array {
                $id = (int)$attachment['id'];
                return array_merge($attachment, [
                    'preview_url' => url_for('/data_correction_message/attachment.php?id=' . $id . '&mode=preview'),
                    'download_url' => url_for('/data_correction_message/attachment.php?id=' . $id . '&mode=download'),
                ]);
            }, $attachmentService->listForRequest($id, $current_user_id, $current_role));
            $safeRow['attachments'] = array_values(array_filter($attachments, static function (array $attachment): bool {
                return $attachment['attachment_type'] === 'REQUEST';
            }));
            $safeRow['reply_attachments'] = array_values(array_filter($attachments, static function (array $attachment): bool {
                return $attachment['attachment_type'] === 'REPLY';
            }));
        } else {
            $safeRow['attachments'] = [];
            $safeRow['reply_attachments'] = [];
        }

        dcm_respond([
            'success' => true,
            'data' => $safeRow,
        ]);
    }

    if ($action === 'admin_update') {
        $id = dcm_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'invalid_id')], 422);
        }

        $status = strtoupper(trim((string) ($_POST['status'] ?? '')));
        $admin_reply = normalize_nullable_text($_POST['admin_reply'] ?? null);

        if (!dcm_allowed_status($status)) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'invalid_status')], 422);
        }

        $existing = dcm_load_by_id($database, $id);

        if ($existing === null) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'record_not_found')], 404);
        }

        if (!DataCorrectionRecipient::canManage($current_role, $current_user_id, $existing['recipient_role'])) {
            dcm_respond(['success' => false, 'message' => t('common', 'unauthorized')], 403);
        }

        if (DataCorrectionAttachmentService::hasFileInput($_FILES['evidence_files'] ?? null)) {
            dcm_respond(['success' => false, 'message' => t('data_correction_message', 'invalid_request')], 422);
        }
        [$attachmentService, $validatedAttachments] = dcm_validate_attachments($database, 'reply_files', 'reply_file_count');
        $createdPaths = [];
        $commitAttempted = false;
        try {
            $database->beginTransaction();
            $existing = dcm_load_by_id($database, $id, true);
            if ($existing === null || !DataCorrectionRecipient::canManage($current_role, $current_user_id, $existing['recipient_role'])) {
                $database->rollBack();
                dcm_respond(['success' => false, 'message' => t('common', 'unauthorized')], 403);
            }

            $sql_update = '
                UPDATE data_correction_messages
                SET
                    status = :status,
                    admin_reply = :admin_reply,
                    responded_by = :responded_by,
                    responded_at = NOW(),
                    updated_at = NOW()
                WHERE id = :id
            ';

            $stmt_update = $database->prepare($sql_update);
            $stmt_update->bindValue(':status', $status, PDO::PARAM_STR);
            $stmt_update->bindValue(':admin_reply', $admin_reply, $admin_reply === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt_update->bindValue(':responded_by', $current_user_id, PDO::PARAM_INT);
            $stmt_update->bindValue(':id', $id, PDO::PARAM_INT);

            if (!$stmt_update->execute()) {
                throw new RuntimeException('DCM update failed: id=' . $id);
            }

            $replyAttachments = [];
            if ($validatedAttachments) {
                $stored = $attachmentService->storeForRequest($id, $validatedAttachments, $current_user_id, $_SERVER['REMOTE_ADDR'] ?? null, 'REPLY');
                $createdPaths = $stored['paths'];
                $replyAttachments = $stored['attachments'];
            }
            $after = dcm_load_by_id($database, $id);
            $auditAfter = dcm_safe_array($after);
            if ($replyAttachments) {
                $auditAfter['reply_attachments'] = $replyAttachments;
            }

            $audit_ok = Audit::log(
                'DATA_CORRECTION_STATUS_UPDATE',
                'data_correction_messages',
                $id,
                'Updated data correction message | before=' . json_encode(dcm_safe_array($existing), JSON_UNESCAPED_UNICODE)
                . ' | after=' . json_encode($auditAfter, JSON_UNESCAPED_UNICODE)
            );
            if (!$audit_ok) {
                throw new RuntimeException('Audit log failed for DATA_CORRECTION_STATUS_UPDATE');
            }

            $previous_status = (string) ($existing['status'] ?? '');
            $previous_reply = normalize_nullable_text($existing['admin_reply'] ?? null);
            $sender_user_id = (int) ($existing['sender_user_id'] ?? 0);
            $subject_text = (string) ($after['subject'] ?? '');

            if (($admin_reply !== $previous_reply && $admin_reply !== null) || $replyAttachments) {
                NotificationService::dispatch('DATA_CORRECTION_REPLY', [
                    'actor_id' => $current_user_id,
                    'recipient_role' => DataCorrectionRecipient::effectiveRole($existing['recipient_role']),
                    'sender_user_id' => $sender_user_id,
                    'recipients' => [$sender_user_id],
                    'title' => t('data_correction_message', 'notification_update_title'),
                    'message' => sprintf(t('data_correction_message', 'notification_update_message'), $subject_text, $status),
                ]);
            }

            if ($status !== $previous_status) {
                NotificationService::dispatch('DATA_CORRECTION_STATUS_CHANGE', [
                    'actor_id' => $current_user_id,
                    'recipient_role' => DataCorrectionRecipient::effectiveRole($existing['recipient_role']),
                    'sender_user_id' => $sender_user_id,
                    'recipients' => [$sender_user_id],
                    'title' => t('data_correction_message', 'notification_update_title'),
                    'message' => sprintf(t('data_correction_message', 'notification_update_message'), $subject_text, $status),
                ]);
            }

            $commitAttempted = true;
            $database->commit();
            $commitAttempted = false;
        } catch (Throwable $exception) {
            $rolledBack = false;
            if ($database->inTransaction()) {
                $database->rollBack();
                $rolledBack = true;
            }
            if ($attachmentService !== null && $createdPaths) {
                if (!$commitAttempted || $rolledBack) {
                    $attachmentService->cleanup($createdPaths);
                } else {
                    error_log('[DCM_ATTACHMENT_COMMIT] Commit outcome uncertain; retain reply files for reconciliation. request_id=' . $id);
                }
            }
            throw $exception;
        }
        dcm_respond([
            'success' => true,
            'message' => t('data_correction_message', 'update_success'),
            'id' => $id,
        ]);
    }

    dcm_respond([
        'success' => false,
        'message' => t('data_correction_message', 'invalid_request'),
    ], 422);
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    dcm_error('DCM process exception', t('data_correction_message', 'invalid_request'), 500, $exception);
}
