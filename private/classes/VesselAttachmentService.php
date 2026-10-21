<?php

class VesselAttachmentService
{
    private PDO $database;
    private array $settings;
    private string $root;

    public function __construct(PDO $database, ?array $settings = null)
    {
        $this->database = $database;
        $this->settings = $settings ?? require dirname(__DIR__) . '/config/vessel_attachments.php';
        $configuredRoot = (string)($this->settings['root'] ?? '');
        $root = realpath($configuredRoot);
        $absoluteRoot = preg_match('~^(?:[A-Za-z]:[\\\\/]|[\\\\/]{2}|/)~', $configuredRoot) === 1;
        if (empty($this->settings['enabled']) || !$absoluteRoot || $root === false || !is_dir($root) || !is_readable($root) || !is_writable($root) || is_link($configuredRoot)) {
            throw new RuntimeException('attachment_unavailable');
        }

        $storageRootPath = defined('STORAGE_PATH') ? STORAGE_PATH : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage';
        $storageRoot = realpath($storageRootPath);
        if ($storageRoot === false || !self::within($root, $storageRoot)) {
            throw new RuntimeException('attachment_unavailable');
        }

        $publicRootPath = defined('PUBLIC_PATH') ? PUBLIC_PATH : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public';
        $publicRoot = realpath($publicRootPath);
        if ($publicRoot !== false && self::within($root, $publicRoot)) { throw new RuntimeException('attachment_unavailable'); }
        $this->root = $root;
    }

    private static function within(string $path, string $directory): bool
    {
        $path = str_replace('\\', '/', $path);
        $directory = rtrim(str_replace('\\', '/', $directory), '/');
        if (PHP_OS_FAMILY === 'Windows') { $path = strtolower($path); $directory = strtolower($directory); }
        return $path === $directory || strpos($path, $directory . '/') === 0;
    }

    public static function readRoles(): array { return ['admin','superuser','inspector','liaison','executive']; }
    public static function uploadRoles(): array { return ['admin','superuser','inspector','liaison']; }
    public static function canRead(string $role): bool { return in_array($role, self::readRoles(), true); }
    public static function canUpload(string $role): bool { return in_array($role, self::uploadRoles(), true); }
    public static function canDeactivate(string $role, int $actorId, array $record): bool
    {
        return in_array($role, ['admin','superuser'], true) || (in_array($role, ['inspector','liaison'], true) && $actorId > 0 && (int) $record['uploaded_by'] === $actorId);
    }

    private function parent(int $vesselId, ?int $licenseId, string $type, bool $lock = false): void
    {
        if ($vesselId <= 0 || !in_array($type, ['VESSEL_REGISTRATION','FISHING_LICENSE'], true) || ($type === 'VESSEL_REGISTRATION' && $licenseId !== null) || ($type === 'FISHING_LICENSE' && (!$licenseId || $licenseId <= 0))) { throw new DomainException('attachment_parent_invalid'); }
        $statement = $this->database->prepare('SELECT id FROM vessel_master WHERE id=? AND deleted_at IS NULL LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute([$vesselId]);
        if (!$statement->fetchColumn()) { throw new DomainException('attachment_parent_invalid'); }
        if ($licenseId !== null) {
            $statement = $this->database->prepare('SELECT id FROM vessel_licenses WHERE id=? AND vessel_id=? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
            $statement->execute([$licenseId,$vesselId]);
            if (!$statement->fetchColumn()) { throw new DomainException('attachment_parent_invalid'); }
        }
    }

    public function listForVessel(int $vesselId, string $role): array
    {
        if (!self::canRead($role)) { throw new DomainException('attachment_denied'); }
        $this->parent($vesselId, null, 'VESSEL_REGISTRATION');
        $statement = $this->database->prepare('SELECT a.*,u.full_name AS uploader_name,u.username AS uploader_username FROM vessel_attachments a LEFT JOIN users u ON u.id=a.uploaded_by WHERE a.vessel_id=? ORDER BY a.id DESC');
        $statement->execute([$vesselId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function files(array $input): array
    {
        if (!isset($input['name'],$input['tmp_name'],$input['error'],$input['size'])) { throw new DomainException('attachment_invalid_file'); }
        if (!is_array($input['name'])) { return [$input]; }
        $files = [];
        foreach ($input['name'] as $index=>$name) {
            $files[] = ['name'=>$name,'tmp_name'=>$input['tmp_name'][$index] ?? null,'error'=>$input['error'][$index] ?? null,'size'=>$input['size'][$index] ?? null];
        }
        return $files;
    }

    private function validateFile(array $file): array
    {
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']) || !is_string($file['name'] ?? null)) { throw new DomainException('attachment_invalid_file'); }
        $original = basename(str_replace('\\','/',$file['name']));
        $original = preg_replace('/[\x00-\x1F\x7F]/u', '', $original);
        if (!$original || mb_strlen($original,'UTF-8') > 255) { throw new DomainException('attachment_invalid_file'); }
        $size = filesize($file['tmp_name']);
        if ($size === false || $size <= 0 || $size > $this->settings['max_file_bytes']) { throw new DomainException('attachment_invalid_size'); }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $extensions = $this->settings['allowed_mime_types'][$mime] ?? [];
        if (!in_array($extension, $extensions, true)) { throw new DomainException('attachment_invalid_file'); }
        if ($mime === 'application/pdf') {
            if (file_get_contents($file['tmp_name'], false, null, 0, 5) !== '%PDF-') { throw new DomainException('attachment_invalid_file'); }
        } else {
            $image = @getimagesize($file['tmp_name']);
            if (!$image || ($image['mime'] ?? '') !== $mime) { throw new DomainException('attachment_invalid_file'); }
        }
        return ['tmp_name'=>$file['tmp_name'],'original_file_name'=>$original,'mime_type'=>$mime,'file_size'=>$size,'sha256'=>hash_file('sha256',$file['tmp_name']),'extension'=>$extensions[0]];
    }

    private function duplicate(int $vesselId, ?int $licenseId, string $type, string $sha256, int $active): ?array
    {
        $licenseCondition = $licenseId === null ? 'license_id IS NULL' : 'license_id=?';
        $parameters = $licenseId === null ? [$vesselId,$type,$sha256,$active] : [$vesselId,$type,$sha256,$licenseId,$active];
        $statement = $this->database->prepare('SELECT id,vessel_id,license_id,document_type,original_file_name,uploaded_by,is_active FROM vessel_attachments WHERE vessel_id=? AND document_type=? AND sha256=? AND ' . $licenseCondition . ' AND is_active=? ORDER BY id DESC LIMIT 1');
        $statement->execute($parameters);
        $record = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$record) { return null; }
        $count = $this->database->prepare('SELECT COUNT(*) FROM vessel_attachments WHERE vessel_id=? AND document_type=? AND sha256=? AND ' . $licenseCondition . ' AND is_active=?');
        $count->execute($parameters);
        $record['duplicate_count'] = (int)$count->fetchColumn();
        return $record;
    }

    public function upload(int $vesselId, ?int $licenseId, string $type, array $files, string $description, int $actorId, string $role, ?string $ip): array
    {
        if (!self::canUpload($role) || $actorId <= 0) { throw new DomainException('attachment_denied'); }
        if (!$files || mb_strlen($description,'UTF-8') > 255) { throw new DomainException('attachment_invalid_file'); }
        $validated = [];
        foreach ($files as $file) { $validated[] = $this->validateFile($file); }
        $created = [];
        $ids = [];
        $duplicates = [];
        $committing = false;
        $this->database->beginTransaction();
        try {
            $this->parent($vesselId,$licenseId,$type,true);
            foreach ($validated as $file) {
                $duplicate = $this->duplicate($vesselId,$licenseId,$type,$file['sha256'],1);
                if ($duplicate === null) { $duplicate = $this->duplicate($vesselId,$licenseId,$type,$file['sha256'],0); }
                if ($duplicate !== null) {
                    $duplicates[$duplicate['id']] = $duplicate;
                    continue;
                }
                $stored = bin2hex(random_bytes(24)) . '.' . $file['extension'];
                $path = $this->root . DIRECTORY_SEPARATOR . $stored;
                $output = @fopen($path, 'x+b');
                if ($output === false) { throw new RuntimeException('attachment_upload_failed'); }
                $created[] = $path;
                $input = fopen($file['tmp_name'],'rb');
                try {
                    if ($input === false || stream_copy_to_stream($input,$output) !== $file['file_size'] || !fflush($output)) { throw new RuntimeException('attachment_upload_failed'); }
                } finally {
                    if (is_resource($input)) { fclose($input); }
                    fclose($output);
                }
                if (hash_file('sha256',$path) !== $file['sha256']) { throw new RuntimeException('attachment_upload_failed'); }
                $statement = $this->database->prepare('INSERT INTO vessel_attachments (vessel_id,license_id,document_type,original_file_name,stored_file_name,mime_type,file_size,sha256,description,uploaded_by,uploaded_ip) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $statement->execute([$vesselId,$licenseId,$type,$file['original_file_name'],$stored,$file['mime_type'],$file['file_size'],$file['sha256'],$description === '' ? null : $description,$actorId,$ip]);
                $id = (int) $this->database->lastInsertId();
                $audit = json_encode(['vessel_id'=>$vesselId,'license_id'=>$licenseId,'document_type'=>$type,'original_file_name'=>$file['original_file_name'],'mime_type'=>$file['mime_type'],'file_size'=>$file['file_size'],'sha256'=>$file['sha256']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (!Audit::log('VESSEL_ATTACHMENT_UPLOAD','vessel_attachments',$id,$audit)) { throw new RuntimeException('attachment_upload_failed'); }
                $ids[] = $id;
            }
            $committing = true;
            $this->database->commit();
            $committing = false;
            return ['ids'=>$ids,'duplicates'=>array_values($duplicates)];
        } catch (Throwable $exception) {
            $rolledBack = false;
            if ($this->database->inTransaction()) { $this->database->rollBack(); $rolledBack = true; }
            if (!$committing || $rolledBack) {
                foreach ($created as $path) { if (is_file($path) && !unlink($path)) { error_log('[VESSEL_ATTACHMENT_CLEANUP] Unable to remove new orphan ' . basename($path)); } }
            } else {
                error_log('[VESSEL_ATTACHMENT_COMMIT] Commit outcome uncertain; retain new files for reconciliation.');
            }
            throw $exception;
        }
    }

    private function record(int $id): array
    {
        $statement = $this->database->prepare('SELECT * FROM vessel_attachments WHERE id=? LIMIT 1');
        $statement->execute([$id]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$record) { throw new DomainException('attachment_not_found'); }
        $this->parent((int)$record['vessel_id'], $record['license_id'] === null ? null : (int)$record['license_id'], $record['document_type']);
        return $record;
    }

    public function download(int $id, string $role): array
    {
        if (!self::canRead($role)) { throw new DomainException('attachment_denied'); }
        $record = $this->record($id);
        if (!preg_match('/^[a-f0-9]{48}\.(pdf|jpg|png)$/D',$record['stored_file_name'])) { throw new DomainException('attachment_not_found'); }
        $path = realpath($this->root . DIRECTORY_SEPARATOR . $record['stored_file_name']);
        if ($path === false || !self::within($path,$this->root) || !is_file($path) || !is_readable($path) || is_link($this->root . DIRECTORY_SEPARATOR . $record['stored_file_name'])) { throw new DomainException('attachment_not_found'); }
        if (filesize($path) !== (int)$record['file_size'] || hash_file('sha256',$path) !== $record['sha256']) { throw new RuntimeException('attachment_download_failed'); }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = strtolower(pathinfo($record['stored_file_name'],PATHINFO_EXTENSION));
        if ($mime !== $record['mime_type'] || !in_array($extension,$this->settings['allowed_mime_types'][$mime] ?? [],true)) { throw new RuntimeException('attachment_download_failed'); }
        if ($mime === 'application/pdf') {
            if (file_get_contents($path,false,null,0,5) !== '%PDF-') { throw new RuntimeException('attachment_download_failed'); }
        } else {
            $image = @getimagesize($path);
            if (!$image || ($image['mime'] ?? '') !== $mime) { throw new RuntimeException('attachment_download_failed'); }
        }
        $record['resolved_path'] = $path;
        return $record;
    }

    public function deactivate(int $id, int $vesselId, int $actorId, string $role): void
    {
        $this->database->beginTransaction();
        try {
            $this->parent($vesselId,null,'VESSEL_REGISTRATION',true);
            $statement = $this->database->prepare('SELECT * FROM vessel_attachments WHERE id=? AND vessel_id=? LIMIT 1 FOR UPDATE');
            $statement->execute([$id,$vesselId]);
            $record = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$record) { throw new DomainException('attachment_not_found'); }
            if ($actorId <= 0 || !self::canDeactivate($role,$actorId,$record)) { throw new DomainException('attachment_denied'); }
            $this->parent($vesselId,$record['license_id'] === null ? null : (int)$record['license_id'],$record['document_type'],true);
            if ((int)$record['is_active'] === 1) {
                $statement = $this->database->prepare('UPDATE vessel_attachments SET is_active=0,deactivated_by=?,deactivated_at=NOW(),updated_at=NOW() WHERE id=? AND vessel_id=?');
                $statement->execute([$actorId,$id,$vesselId]);
                $audit = json_encode(['vessel_id'=>$vesselId,'license_id'=>$record['license_id'],'changes'=>['is_active'=>['old'=>1,'new'=>0]]],JSON_THROW_ON_ERROR);
                if (!Audit::log('VESSEL_ATTACHMENT_DEACTIVATE','vessel_attachments',$id,$audit)) { throw new RuntimeException('attachment_deactivate_failed'); }
            }
            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) { $this->database->rollBack(); }
            throw $exception;
        }
    }

    public function reactivate(int $id, int $vesselId, int $actorId, string $role): bool
    {
        $this->database->beginTransaction();
        try {
            $this->parent($vesselId,null,'VESSEL_REGISTRATION',true);
            $statement = $this->database->prepare('SELECT * FROM vessel_attachments WHERE id=? AND vessel_id=? LIMIT 1 FOR UPDATE');
            $statement->execute([$id,$vesselId]);
            $record = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$record) { throw new DomainException('attachment_not_found'); }
            if ($actorId <= 0 || !self::canDeactivate($role,$actorId,$record)) { throw new DomainException('attachment_denied'); }
            if ((int)$record['is_active'] === 1) {
                $this->database->commit();
                return false;
            }
            $this->parent($vesselId,$record['license_id'] === null ? null : (int)$record['license_id'],$record['document_type'],true);
            $this->download($id,$role);
            if ($this->duplicate($vesselId,$record['license_id'] === null ? null : (int)$record['license_id'],$record['document_type'],$record['sha256'],1) !== null) {
                throw new DomainException('attachment_duplicate_active');
            }
            $statement = $this->database->prepare('UPDATE vessel_attachments SET is_active=1,updated_at=NOW() WHERE id=? AND vessel_id=? AND is_active=0');
            $statement->execute([$id,$vesselId]);
            if ($statement->rowCount() !== 1) { throw new RuntimeException('attachment_reactivate_failed'); }
            $audit = json_encode(['attachment_id'=>$id,'vessel_id'=>$vesselId,'license_id'=>$record['license_id'],'changes'=>['is_active'=>['old'=>0,'new'=>1]]],JSON_THROW_ON_ERROR);
            if (!Audit::log('VESSEL_ATTACHMENT_REACTIVATE','vessel_attachments',$id,$audit)) { throw new RuntimeException('attachment_reactivate_failed'); }
            $this->database->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) { $this->database->rollBack(); }
            throw $exception;
        }
    }
}