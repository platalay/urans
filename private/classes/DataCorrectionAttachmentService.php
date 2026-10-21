<?php

class DataCorrectionAttachmentService
{
    private PDO $database;
    private array $settings;
    private string $root;

    public function __construct(PDO $database, ?array $settings = null)
    {
        $this->database = $database;
        $this->settings = $settings ?? require dirname(__DIR__) . '/config/data_correction_attachments.php';
        $configuredRoot = (string)($this->settings['root'] ?? '');
        $root = realpath($configuredRoot);
        $absoluteRoot = preg_match('~^(?:[A-Za-z]:[\\\\/]|[\\\\/]{2}|/)~', $configuredRoot) === 1;
        if (empty($this->settings['enabled']) || !$absoluteRoot || $root === false || !is_dir($root) || !is_readable($root) || !is_writable($root) || is_link($configuredRoot)) {
            throw new RuntimeException('dcm_attachment_storage_unavailable');
        }

        $storageRootPath = defined('STORAGE_PATH') ? STORAGE_PATH : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage';
        $storageRoot = realpath($storageRootPath);
        if ($storageRoot === false || !self::within($root, $storageRoot)) {
            throw new RuntimeException('dcm_attachment_storage_unavailable');
        }

        $publicRootPath = defined('PUBLIC_PATH') ? PUBLIC_PATH : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
        $publicRoot = realpath($publicRootPath);
        if ($publicRoot !== false && self::within($root, $publicRoot)) {
            throw new RuntimeException('dcm_attachment_storage_unavailable');
        }

        $this->database->query(
            'SELECT id,data_correction_message_id,original_file_name,stored_file_name,mime_type,'
            . 'file_size,sha256,uploaded_by,uploaded_ip,created_at,attachment_type FROM data_correction_message_attachments LIMIT 0'
        );
        $this->root = $root;
    }

    public static function isAvailable(PDO $database, ?array $settings = null): bool
    {
        $settings = $settings ?? require dirname(__DIR__) . '/config/data_correction_attachments.php';
        if (empty($settings['enabled'])) {
            return false;
        }
        try {
            new self($database, $settings);
            return true;
        } catch (RuntimeException $exception) {
            error_log('[DCM_ATTACHMENT_READINESS] ' . $exception->getMessage());
            return false;
        }
    }

    public static function uploadLimits(): array
    {
        $postSize = trim((string)ini_get('post_max_size'));
        $unit = strtolower(substr($postSize, -1));
        $multiplier = ['k' => 1024, 'm' => 1024 * 1024, 'g' => 1024 * 1024 * 1024][$unit] ?? 1;

        return [
            'max_files' => (int)ini_get('max_file_uploads'),
            'max_post_bytes' => max(0, (int)$postSize * $multiplier),
        ];
    }

    private static function within(string $path, string $directory): bool
    {
        $path = str_replace('\\', '/', $path);
        $directory = rtrim(str_replace('\\', '/', $directory), '/');
        if (PHP_OS_FAMILY === 'Windows') {
            $path = strtolower($path);
            $directory = strtolower($directory);
        }

        return $path === $directory || strpos($path, $directory . '/') === 0;
    }

    public static function canReadRequest(string $role, int $actorId, int $senderId, ?string $recipientRole = null): bool
    {
        return DataCorrectionRecipient::canRead($role, $actorId, $senderId, $recipientRole);
    }

    public static function hasFileInput(?array $input): bool
    {
        if ($input === null) {
            return false;
        }
        if (!array_key_exists('error', $input)) {
            return true;
        }

        $errors = is_array($input['error']) ? $input['error'] : [$input['error']];
        foreach ($errors as $error) {
            if ((int)$error !== UPLOAD_ERR_NO_FILE) {
                return true;
            }
        }

        return false;
    }

    public function validateFiles(?array $input): array
    {
        if ($input === null || !isset($input['name'])) {
            return [];
        }

        $files = [];
        $multiple = is_array($input['name']);
        $names = $multiple ? $input['name'] : [$input['name']];
        foreach ($names as $index => $name) {
            $error = $multiple ? ($input['error'][$index] ?? UPLOAD_ERR_NO_FILE) : ($input['error'] ?? UPLOAD_ERR_NO_FILE);
            if ((int)$error === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $files[] = $this->validateFile([
                'name' => $name,
                'tmp_name' => $multiple ? ($input['tmp_name'][$index] ?? null) : ($input['tmp_name'] ?? null),
                'error' => $error,
            ]);
        }

        return $files;
    }

    private function validateFile(array $file): array
    {
        if (in_array((int)($file['error'] ?? UPLOAD_ERR_NO_FILE), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new DomainException('dcm_attachment_invalid_size');
        }
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK
            || !is_string($file['tmp_name'] ?? null)
            || !is_uploaded_file($file['tmp_name'])
            || !is_string($file['name'] ?? null)) {
            throw new DomainException('dcm_attachment_invalid_file');
        }

        $original = basename(str_replace('\\', '/', $file['name']));
        $original = preg_replace('/[\x00-\x1F\x7F]/u', '', $original);
        if (!$original || mb_strlen($original, 'UTF-8') > 255) {
            throw new DomainException('dcm_attachment_invalid_file');
        }

        $size = filesize($file['tmp_name']);
        if ($size === false || $size <= 0 || $size > (int)$this->settings['max_file_bytes']) {
            throw new DomainException('dcm_attachment_invalid_size');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $allowedExtensions = $this->settings['allowed_mime_types'][$mime] ?? [];
        if (!in_array($extension, $allowedExtensions, true)) {
            throw new DomainException('dcm_attachment_invalid_file');
        }

        if ($mime === 'application/pdf') {
            if (file_get_contents($file['tmp_name'], false, null, 0, 5) !== '%PDF-') {
                throw new DomainException('dcm_attachment_invalid_file');
            }
        } else {
            $image = @getimagesize($file['tmp_name']);
            if (!$image || ($image['mime'] ?? '') !== $mime) {
                throw new DomainException('dcm_attachment_invalid_file');
            }
        }

        return [
            'tmp_name' => $file['tmp_name'],
            'original_file_name' => $original,
            'stored_extension' => $mime === 'image/jpeg' ? 'jpg' : $allowedExtensions[0],
            'mime_type' => $mime,
            'file_size' => (int)$size,
            'sha256' => hash_file('sha256', $file['tmp_name']),
        ];
    }

    public function storeForRequest(int $requestId, array $files, int $actorId, ?string $ipAddress, string $attachmentType = 'REQUEST'): array
    {
        if (!in_array($attachmentType, ['REQUEST', 'REPLY'], true)) {
            throw new InvalidArgumentException('Invalid data correction attachment type.');
        }
        if ($attachmentType === 'REPLY') {
            $statement = $this->database->prepare(
                'SELECT u.role,m.recipient_role FROM data_correction_messages m '
                . 'INNER JOIN users u ON u.id=? AND u.is_active=1 WHERE m.id=?'
            );
            $statement->execute([$actorId, $requestId]);
            $request = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$request || !DataCorrectionRecipient::canManage($request['role'], $actorId, $request['recipient_role'])) {
                throw new DomainException('dcm_attachment_denied');
            }
        }
        $createdPaths = [];
        $storedNames = [];
        $attachments = [];
        try {
            foreach ($files as $file) {
                $storedName = bin2hex(random_bytes(24)) . '.' . $file['stored_extension'];
                $path = $this->root . DIRECTORY_SEPARATOR . $storedName;
                $output = @fopen($path, 'x+b');
                if ($output === false) {
                    throw new RuntimeException('dcm_attachment_store_failed');
                }
                $createdPaths[] = $path;
                $storedNames[] = $storedName;
                $input = fopen($file['tmp_name'], 'rb');
                try {
                    if ($input === false || stream_copy_to_stream($input, $output) !== $file['file_size'] || !fflush($output)) {
                        throw new RuntimeException('dcm_attachment_store_failed');
                    }
                } finally {
                    if (is_resource($input)) {
                        fclose($input);
                    }
                    fclose($output);
                }

                if (hash_file('sha256', $path) !== $file['sha256']) {
                    throw new RuntimeException('dcm_attachment_store_failed');
                }

                $statement = $this->database->prepare(
                    'INSERT INTO data_correction_message_attachments '
                    . '(data_correction_message_id,original_file_name,stored_file_name,mime_type,file_size,sha256,uploaded_by,uploaded_ip,attachment_type,created_at) '
                    . 'VALUES (?,?,?,?,?,?,?,?,?,NOW())'
                );
                $statement->execute([
                    $requestId,
                    $file['original_file_name'],
                    $storedName,
                    $file['mime_type'],
                    $file['file_size'],
                    $file['sha256'],
                    $actorId,
                    $ipAddress,
                    $attachmentType,
                ]);
                $attachments[] = [
                    'id' => (int)$this->database->lastInsertId(),
                    'original_file_name' => $file['original_file_name'],
                    'mime_type' => $file['mime_type'],
                    'file_size' => $file['file_size'],
                    'sha256' => $file['sha256'],
                    'uploaded_by' => $actorId,
                    'attachment_type' => $attachmentType,
                ];
            }

            return ['paths' => $createdPaths, 'stored_names' => $storedNames, 'attachments' => $attachments];
        } catch (Throwable $exception) {
            $this->cleanup($createdPaths);
            throw $exception;
        }
    }

    public function cleanup(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_file($path) && !unlink($path)) {
                error_log('[DCM_ATTACHMENT_CLEANUP] Unable to remove new file ' . basename($path));
            }
        }
    }

    public function listForRequest(int $requestId, int $actorId, string $role): array
    {
        $request = $this->database->prepare('SELECT sender_user_id,recipient_role FROM data_correction_messages WHERE id=? LIMIT 1');
        $request->execute([$requestId]);
        $row = $request->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new DomainException('dcm_record_not_found');
        }
        if (!self::canReadRequest($role, $actorId, (int)$row['sender_user_id'], $row['recipient_role'])) {
            throw new DomainException('dcm_attachment_denied');
        }

        $statement = $this->database->prepare(
            'SELECT id,data_correction_message_id,original_file_name,mime_type,file_size,created_at,uploaded_by,attachment_type '
            . 'FROM data_correction_message_attachments WHERE data_correction_message_id=? ORDER BY id ASC'
        );
        $statement->execute([$requestId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function open(int $attachmentId, int $actorId, string $role): array
    {
        $statement = $this->database->prepare(
            'SELECT a.*,m.sender_user_id,m.recipient_role FROM data_correction_message_attachments a '
            . 'INNER JOIN data_correction_messages m ON m.id=a.data_correction_message_id '
            . 'WHERE a.id=? LIMIT 1'
        );
        $statement->execute([$attachmentId]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            throw new DomainException('dcm_attachment_not_found');
        }
        if (!self::canReadRequest($role, $actorId, (int)$record['sender_user_id'], $record['recipient_role'])) {
            throw new DomainException('dcm_attachment_denied');
        }
        if (!preg_match('/^[a-f0-9]{48}\.(pdf|jpg|png)$/D', (string)$record['stored_file_name'])) {
            throw new DomainException('dcm_attachment_not_found');
        }

        $candidate = $this->root . DIRECTORY_SEPARATOR . $record['stored_file_name'];
        $path = realpath($candidate);
        if ($path === false || !self::within($path, $this->root) || !is_file($path) || !is_readable($path) || is_link($candidate)) {
            throw new DomainException('dcm_attachment_not_found');
        }

        if (filesize($path) !== (int)$record['file_size'] || hash_file('sha256', $path) !== $record['sha256']) {
            throw new RuntimeException('dcm_attachment_integrity_failed');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = strtolower(pathinfo($record['stored_file_name'], PATHINFO_EXTENSION));
        if ($mime !== $record['mime_type'] || !in_array($extension, $this->settings['allowed_mime_types'][$mime] ?? [], true)) {
            throw new RuntimeException('dcm_attachment_integrity_failed');
        }
        if ($mime === 'application/pdf') {
            if (file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
                throw new RuntimeException('dcm_attachment_integrity_failed');
            }
        } else {
            $image = @getimagesize($path);
            if (!$image || ($image['mime'] ?? '') !== $mime) {
                throw new RuntimeException('dcm_attachment_integrity_failed');
            }
        }

        $record['resolved_path'] = $path;
        return $record;
    }
}