<?php

require_once __DIR__ . '/VesselRiskConfiguration.php';

/**
 * Configuration governance only; this class does not activate or evaluate risk.
 * All date/time inputs include an explicit UTC offset and are stored as UTC.
 */
class VesselRiskConfigurationService
{
    private PDO $db;
    private const MASTER = 'VESSEL_WEIGHTED_V2';
    private const FIELDS = [
        'score_low', 'score_medium', 'score_high', 'recency_high_months',
        'recency_low_months', 'evaluation_days', 'reference_length', 'reference_unit',
        'min_history', 'abs_lower', 'abs_upper', 'percentile_lower', 'percentile_upper'
    ];

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    private function query(string $sql, array $args = []): PDOStatement
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    private function transaction(callable $fn, bool $allowExisting = false)
    {
        if ($this->db->inTransaction()) {
            if ($allowExisting) {
                return $fn();
            }
            throw new LogicException('Configuration service requires its own transaction');
        }
        $this->db->beginTransaction();
        try {
            $result = $fn();
            $this->db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 65535) {
            throw new InvalidArgumentException('A non-empty change reason is required');
        }
        return $reason;
    }

    private function actor(int $id): array
    {
        $row = $this->query('SELECT id, username, role, is_active FROM users WHERE id=? FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['role'] !== 'superuser' || (int)$row['is_active'] !== 1) {
            throw new RuntimeException('Active superuser required');
        }
        return $row;
    }

    private function master(bool $create, int $actorId = 0): ?int
    {
        if ($create) {
            $this->query(
                'INSERT INTO vessel_risk_configurations (code,name_th,name_en,created_by,created_at)
                 VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE id=id',
                [self::MASTER, 'Vessel Risk V2', 'Vessel Risk V2', $actorId]
            );
        }
        $row = $this->query('SELECT id FROM vessel_risk_configurations WHERE code=? FOR UPDATE', [self::MASTER])->fetch(PDO::FETCH_ASSOC);
        return $row ? (int)$row['id'] : null;
    }

    private function validatePayload(array $payload): array
    {
        $errors = VesselRiskConfiguration::validate($payload);
        if ($errors !== []) {
            throw new InvalidArgumentException('Invalid configuration: ' . json_encode($errors, JSON_UNESCAPED_UNICODE));
        }
        $canonical = VesselRiskConfiguration::canonical($payload);
        $hash = VesselRiskConfiguration::hash($payload);
        if (!is_string($canonical) || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
            || !hash_equals(hash('sha256', $canonical), $hash)) {
            throw new RuntimeException('Invalid canonical configuration contract');
        }
        $normalized = json_decode($canonical, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($normalized)) {
            throw new RuntimeException('Invalid canonical configuration');
        }
        return [$normalized, $canonical, $hash];
    }

    private function number($value)
    {
        if ($value === null || !is_numeric($value)) {
            throw new RuntimeException('Invalid stored numeric configuration');
        }
        $number = (float)$value;
        return floor($number) === $number ? (int)$number : $number;
    }

    private function timestamp(string $value): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            throw new InvalidArgumentException('Timestamp must include seconds and UTC offset');
        }
        try {
            $date = new DateTimeImmutable($value);
            $errors = DateTimeImmutable::getLastErrors();
            if (is_array($errors) && ($errors['warning_count'] || $errors['error_count'])) {
                throw new InvalidArgumentException('Invalid timestamp');
            }
            return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        } catch (Exception $e) {
            throw new InvalidArgumentException('Invalid timestamp', 0, $e);
        }
    }

    private function readVersion(int $id): array
    {
        $row = $this->query('SELECT * FROM vessel_risk_config_versions WHERE id=? FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Configuration version not found');
        }
        $payload = json_decode($row['canonical_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($payload) || !isset($payload['parameters']) || !is_array($payload['parameters'])) {
            throw new RuntimeException('Corrupt canonical configuration');
        }
        $rows = $this->query('SELECT * FROM vessel_risk_parameter_configs WHERE version_id=? ORDER BY parameter_code', [$id])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 9 || count($payload['parameters']) !== 9) {
            throw new RuntimeException('Configuration must have exactly nine parameter rows');
        }
        $typed = $payload;
        foreach (['engine_version', 'final_override_policy'] as $name) {
            $typed[$name] = $row[$name];
        }
        foreach (['final_medium_start', 'final_high_start', 'min_coverage'] as $name) {
            $typed[$name] = $this->number($row[$name]);
        }
        foreach ($rows as $i => $p) {
            $code = sprintf('P%02d', $i + 1);
            if ($p['parameter_code'] !== $code || !isset($payload['parameters'][$code]) ||
                $p['source_policy_json'] !== '{}' || $p['readiness_status'] !== 'BLOCKED' ||
                $p['readiness_evidence_json'] !== null) {
                throw new RuntimeException('Invalid parameter or source readiness');
            }
            $parameter = $payload['parameters'][$code];
            $parameter['weight'] = $this->number((int)$p['weight_bp'] / 100);
            foreach (self::FIELDS as $field) {
                if ($p[$field] === null) {
                    if (array_key_exists($field, $parameter) && $parameter[$field] !== null) {
                        throw new RuntimeException('Missing stored parameter field');
                    }
                } elseif (!array_key_exists($field, $parameter)) {
                    throw new RuntimeException('Unexpected stored parameter field');
                } else {
                    $parameter[$field] = $field === 'reference_unit' ? $p[$field] : $this->number($p[$field]);
                }
            }
            $typed['parameters'][$code] = $parameter;
        }
        [$normalized, $canonical, $hash] = $this->validatePayload($typed);
        if (!hash_equals($row['canonical_sha256'], $hash) || $row['canonical_json'] !== $canonical) {
            throw new RuntimeException('Configuration hash or typed rows mismatch');
        }
        $row['payload'] = $normalized;
        $row['hash'] = $hash;
        unset($row['canonical_json'], $row['canonical_sha256']);
        foreach (['id', 'configuration_id', 'version_no', 'revision', 'created_by', 'published_by', 'archived_by'] as $field) {
            if ($row[$field] !== null) {
                $row[$field] = (int)$row[$field];
            }
        }
        return $row;
    }

    public function getVersion(int $id): array
    {
        return $this->transaction(function () use ($id) {
            $this->master(false);
            return $this->readVersion($id);
        }, true);
    }

    public function listVersions(): array
    {
        return $this->transaction(function () {
            $master = $this->master(false);
            if ($master === null) {
                return [];
            }
            $ids = $this->query('SELECT id FROM vessel_risk_config_versions WHERE configuration_id=? ORDER BY version_no DESC', [$master])->fetchAll(PDO::FETCH_COLUMN);
            $result = [];
            foreach ($ids as $id) {
                $result[] = $this->readVersion((int)$id);
            }
            return $result;
        }, true);
    }

    private function putParameters(int $id, array $payload, bool $insert): void
    {
        foreach ($payload['parameters'] as $code => $p) {
            $values = [(int)round((float)$p['weight'] * 100)];
            foreach (self::FIELDS as $field) {
                $values[] = $p[$field] ?? null;
            }
            if ($insert) {
                $columns = implode(',', self::FIELDS);
                $this->query("INSERT INTO vessel_risk_parameter_configs (version_id,parameter_code,weight_bp,$columns,source_policy_json,readiness_status) VALUES (?,?,?," . implode(',', array_fill(0, count(self::FIELDS), '?')) . ",'{}','BLOCKED')", array_merge([$id, $code], $values));
            } else {
                $sets = ['weight_bp=?'];
                foreach (self::FIELDS as $field) {
                    $sets[] = $field . '=?';
                }
                $this->query('UPDATE vessel_risk_parameter_configs SET ' . implode(',', $sets) . ' WHERE version_id=? AND parameter_code=?', array_merge($values, [$id, $code]));
            }
        }
    }

    private function flatten($value, string $prefix = ''): array
    {
        if (!is_array($value)) {
            return [$prefix => $value];
        }
        $flat = [];
        foreach ($value as $key => $child) {
            $flat += $this->flatten($child, $prefix === '' ? (string)$key : $prefix . '.' . $key);
        }
        return $flat;
    }

    private function audit(array $actor, string $action, int $id, string $reason, array $old, array $new, ?string $beforeHash, ?string $afterHash): void
    {
        $this->query('INSERT INTO audit_logs (user_id,username,role,action,target_table,record_id,description,created_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())',
            [(int)$actor['id'] <= 2147483647 ? $actor['id'] : null, $actor['username'], $actor['role'], $action, 'vessel_risk_config_versions', $id, $reason]);
        $auditId = (int)$this->db->lastInsertId();
        $a = $this->flatten($old);
        $b = $this->flatten($new);
        $keys = array_unique(array_merge(array_keys($a), array_keys($b)));
        foreach ($keys as $key) {
            $oldValue = $a[$key] ?? null;
            $newValue = $b[$key] ?? null;
            if (json_encode($oldValue) === json_encode($newValue)) {
                continue;
            }
            $code = preg_match('/^payload\\.parameters\\.(P0[1-9])\\./', $key, $matches) ? $matches[1] : null;
            $this->query('INSERT INTO vessel_risk_config_audit_details (audit_log_id,config_version_id,actor_id,parameter_code,field_path,old_json,new_json,change_reason,before_hash,after_hash) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$auditId, $id, $actor['id'], $code, $key, json_encode($oldValue, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), json_encode($newValue, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $reason, $beforeHash, $afterHash]);
        }
    }

    private function insertDraft(int $master, array $payload, string $canonical, string $hash, array $actor, string $reason): int
    {
        $number = (int)$this->query('SELECT COALESCE(MAX(version_no),0)+1 FROM vessel_risk_config_versions WHERE configuration_id=?', [$master])->fetchColumn();
        $this->query('INSERT INTO vessel_risk_config_versions (configuration_id,version_no,status,revision,engine_version,final_medium_start,final_high_start,min_coverage,final_override_policy,canonical_json,canonical_sha256,created_by,created_at,change_reason) VALUES (?,?,\'DRAFT\',1,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6),?)',
            [$master, $number, $payload['engine_version'], $payload['final_medium_start'], $payload['final_high_start'], $payload['min_coverage'], $payload['final_override_policy'], $canonical, $hash, $actor['id'], $reason]);
        $id = (int)$this->db->lastInsertId();
        $this->putParameters($id, $payload, true);
        $version = $this->readVersion($id);
        $this->audit($actor, 'VR_CONFIG_CREATED', $id, $reason, [], ['status' => 'DRAFT', 'revision' => 1, 'payload' => $version['payload']], null, $hash);
        return $id;
    }

    public function createDraft(array $payload, int $actorId, string $reason): int
    {
        $reason = $this->reason($reason);
        [$payload, $canonical, $hash] = $this->validatePayload($payload);
        return $this->transaction(function () use ($payload, $canonical, $hash, $actorId, $reason) {
            $master = $this->master(true, $actorId);
            $actor = $this->actor($actorId);
            return $this->insertDraft($master, $payload, $canonical, $hash, $actor, $reason);
        });
    }

    public function saveDraft(int $id, int $revision, array $payload, int $actorId, string $reason, bool $fromPreview = false): void
    {
        $reason = $this->reason($reason);
        [$payload, $canonical, $hash] = $this->validatePayload($payload);
        $this->transaction(function () use ($id, $revision, $payload, $canonical, $hash, $actorId, $reason, $fromPreview) {
            $this->master(false);
            $actor = $this->actor($actorId);
            $old = $this->readVersion($id);
            if ($old['status'] !== 'DRAFT' || $old['revision'] !== $revision) {
                throw new RuntimeException('Draft status or revision conflict');
            }
            $this->query('UPDATE vessel_risk_config_versions SET revision=revision+1,engine_version=?,final_medium_start=?,final_high_start=?,min_coverage=?,final_override_policy=?,canonical_json=?,canonical_sha256=?,change_reason=? WHERE id=?',
                [$payload['engine_version'], $payload['final_medium_start'], $payload['final_high_start'], $payload['min_coverage'], $payload['final_override_policy'], $canonical, $hash, $reason, $id]);
            $this->putParameters($id, $payload, false);
            $new = $this->readVersion($id);
            $this->audit($actor, $fromPreview ? 'VR_THRESHOLDS_APPLIED_TO_DRAFT' : 'VR_DRAFT_UPDATED', $id, $reason, ['revision' => $old['revision'], 'payload' => $old['payload']], ['revision' => $new['revision'], 'payload' => $new['payload']], $old['hash'], $hash);
        });
    }

    public function cloneDraft(int $id, int $actorId, string $reason): int
    {
        $reason = $this->reason($reason);
        return $this->transaction(function () use ($id, $actorId, $reason) {
            $master = $this->master(false);
            $actor = $this->actor($actorId);
            $source = $this->readVersion($id);
            [$payload, $canonical, $hash] = $this->validatePayload($source['payload']);
            return $this->insertDraft($master, $payload, $canonical, $hash, $actor, $reason);
        });
    }

    private function schedule(int $master): array
    {
        return $this->query("SELECT id,effective_from,effective_to,status FROM vessel_risk_config_versions WHERE configuration_id=? AND status IN ('PUBLISHED','ARCHIVED') AND withdrawn_at IS NULL ORDER BY effective_from FOR UPDATE", [$master])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function publish(int $id, int $revision, string $effectiveFrom, int $actorId, string $reason): void
    {
        $reason = $this->reason($reason);
        $start = $this->timestamp($effectiveFrom);
        $this->transaction(function () use ($id, $revision, $actorId, $reason, $start) {
            $master = $this->master(false);
            $actor = $this->actor($actorId);
            $version = $this->readVersion($id);
            if ($version['status'] !== 'DRAFT' || $version['revision'] !== $revision) {
                throw new RuntimeException('Draft status or revision conflict');
            }
            $now = $this->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
            if ($start < $now) {
                throw new InvalidArgumentException('Publication cannot be backdated');
            }
            if (!isset($version['payload']['baseline_date'])) {
                throw new InvalidArgumentException('Vessel Risk baseline date is required');
            }
            $effectiveDate = (new DateTimeImmutable($start, new DateTimeZone('UTC')))
                ->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d');
            if ($version['payload']['baseline_date'] > $effectiveDate) {
                throw new InvalidArgumentException('Vessel Risk baseline date cannot follow effective date');
            }
            $predecessor = null;
            $successor = null;
            $schedule = $this->schedule($master);
            foreach ($schedule as $i => $row) {
                if ($row['effective_from'] === null || ($i > 0 && $schedule[$i - 1]['effective_to'] !== $row['effective_from']) ||
                    ($i === count($schedule) - 1 && $row['effective_to'] !== null)) {
                    throw new RuntimeException('Invalid existing publication timeline');
                }
                if ($row['effective_from'] === $start) {
                    throw new RuntimeException('Duplicate effective start');
                }
                if ($row['effective_from'] < $start) {
                    $predecessor = $row;
                } elseif ($successor === null) {
                    $successor = $row;
                }
            }
            if ($predecessor) {
                $previousVersion = $this->readVersion((int)$predecessor['id']);
                $this->query('UPDATE vessel_risk_config_versions SET effective_to=? WHERE id=?', [$start, $predecessor['id']]);
                $this->audit($actor, 'VR_SCHEDULE_ADJUSTED', (int)$predecessor['id'], $reason, ['effective_to' => $predecessor['effective_to']], ['effective_to' => $start], $previousVersion['hash'], $previousVersion['hash']);
            }
            $end = $successor ? $successor['effective_from'] : null;
            $this->query("UPDATE vessel_risk_config_versions SET status='PUBLISHED',effective_from=?,effective_to=?,published_by=?,published_at=?,change_reason=? WHERE id=?", [$start, $end, $actorId, $now, $reason, $id]);
            $this->audit($actor, 'VR_CONFIG_PUBLISHED', $id, $reason, ['status' => 'DRAFT', 'effective_from' => null, 'effective_to' => null, 'published_by' => null, 'published_at' => null], ['status' => 'PUBLISHED', 'effective_from' => $start, 'effective_to' => $end, 'published_by' => $actorId, 'published_at' => $now], $version['hash'], $version['hash']);
        });
    }

    public function archive(int $id, int $actorId, string $reason): void
    {
        $reason = $this->reason($reason);
        $this->transaction(function () use ($id, $actorId, $reason) {
            $master = $this->master(false);
            $actor = $this->actor($actorId);
            $version = $this->readVersion($id);
            if ($version['status'] !== 'PUBLISHED') {
                throw new RuntimeException('Only published versions can be archived');
            }
            $now = $this->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
            $schedule = $this->schedule($master);
            $position = null;
            foreach ($schedule as $i => $item) {
                if ((int)$item['id'] === $id) {
                    $position = $i;
                }
                if ($item['effective_from'] === null || ($i > 0 && $schedule[$i - 1]['effective_to'] !== $item['effective_from']) ||
                    ($i === count($schedule) - 1 && $item['effective_to'] !== null)) {
                    throw new RuntimeException('Invalid existing publication timeline');
                }
            }
            if ($position === null) {
                throw new RuntimeException('Published version missing from schedule');
            }
            $future = $version['effective_from'] > $now;
            if (!$future && ($version['effective_to'] === null || $now < $version['effective_to']) && !isset($schedule[$position + 1])) {
                throw new RuntimeException('Cannot archive active version without successor');
            }
            if ($future && $position > 0) {
                $prev = $schedule[$position - 1];
                $previousVersion = $this->readVersion((int)$prev['id']);
                $this->query('UPDATE vessel_risk_config_versions SET effective_to=? WHERE id=?', [$version['effective_to'], $prev['id']]);
                $this->audit($actor, 'VR_SCHEDULE_ADJUSTED', (int)$prev['id'], $reason, ['effective_to' => $prev['effective_to']], ['effective_to' => $version['effective_to']], $previousVersion['hash'], $previousVersion['hash']);
            }
            $this->query("UPDATE vessel_risk_config_versions SET status='ARCHIVED',archived_by=?,archived_at=?,withdrawn_at=?,change_reason=? WHERE id=?", [$actorId, $now, $future ? $now : null, $reason, $id]);
            $this->audit($actor, $future ? 'VR_SCHEDULE_WITHDRAWN' : 'VR_CONFIG_ARCHIVED', $id, $reason, ['status' => 'PUBLISHED', 'archived_by' => null, 'archived_at' => null, 'withdrawn_at' => null], ['status' => 'ARCHIVED', 'archived_by' => $actorId, 'archived_at' => $now, 'withdrawn_at' => $future ? $now : null], $version['hash'], $version['hash']);
        });
    }

    public function lockForAssessment(): bool
    {
        if (!$this->db->inTransaction()) {
            throw new LogicException('Assessment configuration lock requires a transaction');
        }
        return $this->master(false) !== null;
    }

    public function effectiveAt(string $referenceAt): ?array
    {
        $at = $this->timestamp($referenceAt);
        return $this->transaction(function () use ($at) {
            $master = $this->master(false);
            if ($master === null) {
                return null;
            }
            $ids = $this->query("SELECT id FROM vessel_risk_config_versions WHERE configuration_id=? AND status IN ('PUBLISHED','ARCHIVED') AND withdrawn_at IS NULL AND published_at<=? AND effective_from<=? AND (effective_to IS NULL OR ?<effective_to)", [$master, $at, $at, $at])->fetchAll(PDO::FETCH_COLUMN);
            if (count($ids) > 1) {
                throw new RuntimeException('Overlapping configuration versions');
            }
            return $ids ? $this->readVersion((int)$ids[0]) : null;
        }, true);
    }

    public function history(int $id): array
    {
        return $this->transaction(function () use ($id) {
            $this->master(false);
            $this->readVersion($id);
            return $this->query('SELECT a.id AS audit_log_id,a.created_at,a.user_id,a.username,a.role,a.action,d.id,d.actor_id,d.parameter_code,d.field_path,d.old_json,d.new_json,d.change_reason,d.before_hash,d.after_hash FROM vessel_risk_config_audit_details d JOIN audit_logs a ON a.id=d.audit_log_id WHERE d.config_version_id=? ORDER BY a.id,d.id', [$id])->fetchAll(PDO::FETCH_ASSOC);
        }, true);
    }
}
