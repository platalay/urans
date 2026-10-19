<?php

class MLDefinitionRegistryService
{
    public function __construct(private PDO $database, private ?MLLabelDefinitionResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new MLLabelDefinitionResolver();
        (new MLDefinitionRegistryBootstrap($database, $this->resolver))->ensureSchema();
    }

    public function listDefinitions(): array
    {
        $rules = $this->database->query('SELECT id, rule_code, rule_version, status, semantic_payload_json, canonical_hash, created_at, approved_at, supersedes_id FROM ml_rule_definitions ORDER BY rule_code, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rules as &$rule) {
            $rule['semantic_payload'] = $this->decode((string)$rule['semantic_payload_json']);
        }
        unset($rule);

        $labels = $this->database->query('SELECT id, label_definition_code, label_definition_version, label_code, status, allowed_values_json, source_policies_json, output_mapping_json, escalation_semantics, hash_algorithm_version, canonical_snapshot_json, canonical_hash, created_at, approved_at, supersedes_id FROM ml_label_definitions ORDER BY label_definition_code, id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($labels as &$label) {
            $label['ordered_rules'] = $this->labelRules((int)$label['id']);
        }
        unset($label);

        return ['rules' => $rules, 'labels' => $labels];
    }

    public function nextRuleVersion(string $ruleCode): string
    {
        return $this->nextVersion('ml_rule_definitions', 'rule_code', $ruleCode);
    }

    public function nextLabelVersion(string $definitionCode): string
    {
        return $this->nextVersion('ml_label_definitions', 'label_definition_code', $definitionCode);
    }

    public function approvedLabelOptions(): array
    {
        $options = [];
        foreach ($this->listDefinitions()['labels'] as $label) {
            if (($label['status'] ?? '') !== 'APPROVED') {
                continue;
            }
            $options[] = [
                'ref' => $label['label_definition_code'] . ':' . $label['label_definition_version'],
                'code' => $label['label_definition_code'],
                'version' => $label['label_definition_version'],
                'status' => $label['status'],
                'label_code' => $label['label_code'],
                'rules' => array_map(static function (array $rule): array {
                    $payload = json_decode((string)$rule['semantic_payload_json'], true) ?: [];
                    return [
                        'ref' => $rule['rule_code'] . ':' . $rule['rule_version'],
                        'code' => $rule['rule_code'],
                        'version' => $rule['rule_version'],
                        'status' => $rule['status'],
                        'name' => (string)($payload['name'] ?? ''),
                        'description' => (string)($payload['description'] ?? ''),
                        'parameters' => $payload['parameters'] ?? [],
                        'output_mapping' => $payload['output_mapping'] ?? [],
                        'notes' => $payload['notes'] ?? [],
                    ];
                }, $label['ordered_rules']),
                'source_policies' => $this->decode((string)$label['source_policies_json']),
                'escalation_semantics' => $label['escalation_semantics'],
                'hash_algorithm_version' => $label['hash_algorithm_version'],
            ];
        }
        return $options;
    }

    public function resolveApprovedLabel(string $reference): array
    {
        if (!preg_match('/^([^:\s]+):(v\d+\.\d+)$/', trim($reference), $matches)) {
            throw new InvalidArgumentException('LABEL_DEFINITION_REFERENCE');
        }
        $statement = $this->database->prepare('SELECT * FROM ml_label_definitions WHERE label_definition_code = :code AND label_definition_version = :version LIMIT 1');
        $statement->execute([':code' => $matches[1], ':version' => $matches[2]]);
        $label = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$label) {
            throw new InvalidArgumentException('UNKNOWN_LABEL_DEFINITION');
        }
        if (($label['status'] ?? '') !== 'APPROVED') {
            throw new InvalidArgumentException('LABEL_DEFINITION_NOT_APPROVED');
        }
        return $this->buildLabelSnapshot($label);
    }

    public function cloneRule(int $sourceId, string $newVersion, ?int $actorUserId): array
    {
        $source = $this->rule($sourceId);
        $this->assertApproved($source);
        $this->assertVersion($newVersion);
        $payload = $this->decode((string)$source['semantic_payload_json']);
        $payload['rule_version'] = $newVersion;
        $this->assertRb006Payload($payload);
        $hash = $this->resolver->canonicalHashResolvedRule($payload);

        $statement = $this->database->prepare('INSERT INTO ml_rule_definitions (rule_code, rule_version, status, semantic_payload_json, canonical_hash, hash_algorithm_version, supersedes_id, created_by, created_at, approved_by, approved_at, retired_at) VALUES (:code, :version, :status, :payload, :hash, :algorithm, :supersedes_id, :created_by, :created_at, NULL, NULL, NULL)');
        try {
            $statement->execute([':code' => $payload['rule_code'], ':version' => $newVersion, ':status' => 'DRAFT', ':payload' => $this->resolver->canonicalSerializeResolvedRule($payload), ':hash' => $hash, ':algorithm' => 'v1', ':supersedes_id' => $sourceId, ':created_by' => $actorUserId, ':created_at' => gmdate('Y-m-d H:i:s')]);
        } catch (PDOException $exception) {
            throw new InvalidArgumentException('DEFINITION_VERSION_ALREADY_EXISTS');
        }
        $id = (int)$this->database->lastInsertId();
        $this->audit('definition_version_created', 'ml_rule_definitions', $id, ['type' => 'RULE', 'reference' => $payload['rule_code'] . ':' . $newVersion, 'supersedes_id' => $sourceId, 'before_hash' => $source['canonical_hash'], 'after_hash' => $hash]);
        return $this->rule($id);
    }

    public function updateRuleDraft(int $id, array $parameters, ?int $actorUserId): array
    {
        $row = $this->rule($id);
        $this->assertDraft($row);
        $payload = $this->decode((string)$row['semantic_payload_json']);
        $beforeHash = (string)$row['canonical_hash'];
        $payload['parameters']['medium_threshold_percent'] = $parameters['medium_threshold_percent'] ?? null;
        $payload['parameters']['high_threshold_percent'] = $parameters['high_threshold_percent'] ?? null;
        $this->assertRb006Payload($payload);
        $hash = $this->resolver->canonicalHashResolvedRule($payload);
        $statement = $this->database->prepare('UPDATE ml_rule_definitions SET semantic_payload_json = :payload, canonical_hash = :hash WHERE id = :id AND status = "DRAFT"');
        $statement->execute([':payload' => $this->resolver->canonicalSerializeResolvedRule($payload), ':hash' => $hash, ':id' => $id]);
        $this->audit('definition_draft_updated', 'ml_rule_definitions', $id, ['type' => 'RULE', 'reference' => $payload['rule_code'] . ':' . $payload['rule_version'], 'before_hash' => $beforeHash, 'after_hash' => $hash, 'supersedes_id' => $row['supersedes_id']]);
        return $this->rule($id);
    }

    public function validateRuleDraft(int $id, ?int $actorUserId): array
    {
        $row = $this->rule($id);
        $this->assertDraft($row);
        $payload = $this->decode((string)$row['semantic_payload_json']);
        $this->assertRb006Payload($payload);
        $hash = $this->resolver->canonicalHashResolvedRule($payload);
        $statement = $this->database->prepare('UPDATE ml_rule_definitions SET status = "VALIDATED", canonical_hash = :hash WHERE id = :id AND status = "DRAFT"');
        $statement->execute([':hash' => $hash, ':id' => $id]);
        $this->audit('definition_validated', 'ml_rule_definitions', $id, ['type' => 'RULE', 'reference' => $payload['rule_code'] . ':' . $payload['rule_version'], 'before_hash' => $row['canonical_hash'], 'after_hash' => $hash, 'supersedes_id' => $row['supersedes_id']]);
        return $this->rule($id);
    }

    public function reopenRuleValidated(int $id, ?int $actorUserId): array
    {
        $row = $this->rule($id);
        $this->assertValidated($row);
        $this->database->prepare('UPDATE ml_rule_definitions SET status = "DRAFT" WHERE id = :id AND status = "VALIDATED"')->execute([':id' => $id]);
        $this->audit('definition_reopened_draft', 'ml_rule_definitions', $id, ['type' => 'RULE', 'reference' => $row['rule_code'] . ':' . $row['rule_version'], 'before_hash' => $row['canonical_hash'], 'after_hash' => $row['canonical_hash'], 'supersedes_id' => $row['supersedes_id']]);
        return $this->rule($id);
    }

    public function approveRuleValidated(int $id, ?int $actorUserId): array
    {
        $row = $this->rule($id);
        $this->assertValidated($row);
        $this->database->prepare('UPDATE ml_rule_definitions SET status = "APPROVED", approved_by = :approved_by, approved_at = :approved_at WHERE id = :id AND status = "VALIDATED"')->execute([':approved_by' => $actorUserId, ':approved_at' => gmdate('Y-m-d H:i:s'), ':id' => $id]);
        $this->audit('definition_approved', 'ml_rule_definitions', $id, ['type' => 'RULE', 'reference' => $row['rule_code'] . ':' . $row['rule_version'], 'before_hash' => $row['canonical_hash'], 'after_hash' => $row['canonical_hash'], 'supersedes_id' => $row['supersedes_id']]);
        return $this->rule($id);
    }

    public function cloneLabel(int $sourceId, string $newVersion, ?int $actorUserId): array
    {
        $source = $this->label($sourceId);
        $this->assertApproved($source);
        $this->assertVersion($newVersion);
        $statement = $this->database->prepare('INSERT INTO ml_label_definitions (label_definition_code, label_definition_version, label_code, status, allowed_values_json, source_policies_json, output_mapping_json, escalation_semantics, canonical_snapshot_json, canonical_hash, hash_algorithm_version, supersedes_id, created_by, created_at, approved_by, approved_at, retired_at) VALUES (:code, :version, :label_code, "DRAFT", :allowed_values, :source_policies, :output_mapping, :escalation_semantics, :snapshot, :hash, :algorithm, :supersedes_id, :created_by, :created_at, NULL, NULL, NULL)');
        try {
            $statement->execute([':code' => $source['label_definition_code'], ':version' => $newVersion, ':label_code' => $source['label_code'], ':allowed_values' => $source['allowed_values_json'], ':source_policies' => $source['source_policies_json'], ':output_mapping' => $source['output_mapping_json'], ':escalation_semantics' => $source['escalation_semantics'], ':snapshot' => $source['canonical_snapshot_json'], ':hash' => $source['canonical_hash'], ':algorithm' => $source['hash_algorithm_version'], ':supersedes_id' => $sourceId, ':created_by' => $actorUserId, ':created_at' => gmdate('Y-m-d H:i:s')]);
        } catch (PDOException $exception) {
            throw new InvalidArgumentException('DEFINITION_VERSION_ALREADY_EXISTS');
        }
        $id = (int)$this->database->lastInsertId();
        $sourceRules = $this->labelRules($sourceId);
        $this->replaceLabelRules($id, array_column($sourceRules, 'rule_definition_id'));
        $this->refreshLabelDraft($id, $actorUserId, 'definition_version_created', $source['canonical_hash']);
        return $this->label($id);
    }

    public function updateLabelDraft(int $id, array $ruleIds, ?int $actorUserId): array
    {
        $row = $this->label($id);
        $this->assertDraft($row);
        $this->replaceLabelRules($id, $ruleIds);
        $this->refreshLabelDraft($id, $actorUserId, 'definition_draft_updated', (string)$row['canonical_hash']);
        return $this->label($id);
    }

    public function validateLabelDraft(int $id, ?int $actorUserId): array
    {
        $row = $this->label($id);
        $this->assertDraft($row);
        $this->assertLabelRulesApproved((int)$row['id']);
        $snapshot = $this->buildLabelSnapshot($row);
        $hash = $this->resolver->canonicalHashResolvedDefinition($snapshot);
        $statement = $this->database->prepare('UPDATE ml_label_definitions SET status = "VALIDATED", canonical_snapshot_json = :snapshot, canonical_hash = :hash WHERE id = :id AND status = "DRAFT"');
        $statement->execute([':snapshot' => $this->resolver->canonicalSerializeResolvedDefinition($snapshot), ':hash' => $hash, ':id' => $id]);
        $this->audit('definition_validated', 'ml_label_definitions', $id, ['type' => 'LABEL', 'reference' => $row['label_definition_code'] . ':' . $row['label_definition_version'], 'before_hash' => $row['canonical_hash'], 'after_hash' => $hash, 'supersedes_id' => $row['supersedes_id']]);
        return $this->label($id);
    }

    public function approveLabelValidated(int $id, ?int $actorUserId): array
    {
        $row = $this->label($id);
        $this->assertValidated($row);
        $this->assertLabelRulesApproved((int)$row['id']);
        $this->database->prepare('UPDATE ml_label_definitions SET status = "APPROVED", approved_by = :approved_by, approved_at = :approved_at WHERE id = :id AND status = "VALIDATED"')->execute([':approved_by' => $actorUserId, ':approved_at' => gmdate('Y-m-d H:i:s'), ':id' => $id]);
        $this->audit('definition_approved', 'ml_label_definitions', $id, ['type' => 'LABEL', 'reference' => $row['label_definition_code'] . ':' . $row['label_definition_version'], 'before_hash' => $row['canonical_hash'], 'after_hash' => $row['canonical_hash'], 'supersedes_id' => $row['supersedes_id']]);
        return $this->label($id);
    }

    public function reopenLabelValidated(int $id, ?int $actorUserId): array
    {
        $row = $this->label($id);
        $this->assertValidated($row);
        $this->database->prepare('UPDATE ml_label_definitions SET status = "DRAFT" WHERE id = :id AND status = "VALIDATED"')->execute([':id' => $id]);
        $this->audit('definition_reopened_draft', 'ml_label_definitions', $id, ['type' => 'LABEL', 'reference' => $row['label_definition_code'] . ':' . $row['label_definition_version'], 'before_hash' => $row['canonical_hash'], 'after_hash' => $row['canonical_hash'], 'supersedes_id' => $row['supersedes_id']]);
        return $this->label($id);
    }

    private function refreshLabelDraft(int $id, ?int $actorUserId, string $action, string $beforeHash): void
    {
        $row = $this->label($id);
        $snapshot = $this->buildLabelSnapshot($row);
        $hash = $this->resolver->canonicalHashResolvedDefinition($snapshot);
        $statement = $this->database->prepare('UPDATE ml_label_definitions SET canonical_snapshot_json = :snapshot, canonical_hash = :hash WHERE id = :id AND status = "DRAFT"');
        $statement->execute([':snapshot' => $this->resolver->canonicalSerializeResolvedDefinition($snapshot), ':hash' => $hash, ':id' => $id]);
        $this->audit($action, 'ml_label_definitions', $id, ['type' => 'LABEL', 'reference' => $row['label_definition_code'] . ':' . $row['label_definition_version'], 'before_hash' => $beforeHash, 'after_hash' => $hash, 'supersedes_id' => $row['supersedes_id']]);
    }

    private function replaceLabelRules(int $labelId, array $ruleIds): void
    {
        $ruleIds = array_values(array_filter(array_map('intval', $ruleIds), static fn(int $id): bool => $id > 0));
        if (empty($ruleIds)) { throw new InvalidArgumentException('LABEL_DEFINITION_RULES_REQUIRED'); }

        $seenRuleIds = [];
        $seenRuleCodes = [];
        foreach ($ruleIds as $ruleId) {
            if (isset($seenRuleIds[$ruleId])) { throw new InvalidArgumentException('LABEL_DEFINITION_RULE_DUPLICATE'); }
            $seenRuleIds[$ruleId] = true;
            $rule = $this->rule($ruleId);
            if (!in_array($rule['status'], ['APPROVED', 'VALIDATED'], true)) { throw new InvalidArgumentException('LABEL_DEFINITION_RULE_NOT_VALIDATED'); }
            if (isset($seenRuleCodes[$rule['rule_code']])) { throw new InvalidArgumentException('LABEL_DEFINITION_RULE_CODE_DUPLICATE'); }
            $seenRuleCodes[$rule['rule_code']] = true;
        }
        $this->database->prepare('DELETE FROM ml_label_definition_rules WHERE label_definition_id = :id')->execute([':id' => $labelId]);
        $insert = $this->database->prepare('INSERT INTO ml_label_definition_rules (label_definition_id, rule_definition_id, ordered_position) VALUES (:label_id, :rule_id, :position)');
        foreach ($ruleIds as $index => $ruleId) { $insert->execute([':label_id' => $labelId, ':rule_id' => $ruleId, ':position' => $index + 1]); }
    }

    private function buildLabelSnapshot(array $label): array
    {
        $rules = [];
        foreach ($this->labelRules((int)$label['id']) as $row) {
            $rules[] = $this->decode((string)$row['semantic_payload_json']);
        }
        return ['label_definition_code' => $label['label_definition_code'], 'label_definition_version' => $label['label_definition_version'], 'label_code' => $label['label_code'], 'allowed_values' => $this->decode((string)$label['allowed_values_json']), 'source_policies' => $this->decode((string)$label['source_policies_json']), 'escalation_semantics' => $label['escalation_semantics'], 'output_mapping' => $this->decode((string)$label['output_mapping_json']), 'hash_algorithm_version' => $label['hash_algorithm_version'], 'ordered_rules' => $rules];
    }

    private function labelRules(int $labelId): array
    {
        $statement = $this->database->prepare('SELECT j.rule_definition_id, j.ordered_position, r.rule_code, r.rule_version, r.status, r.semantic_payload_json FROM ml_label_definition_rules j INNER JOIN ml_rule_definitions r ON r.id = j.rule_definition_id WHERE j.label_definition_id = :id ORDER BY j.ordered_position');
        $statement->execute([':id' => $labelId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function assertLabelRulesApproved(int $labelId): void
    {
        foreach ($this->labelRules($labelId) as $rule) {
            if (($rule['status'] ?? '') !== 'APPROVED') {
                throw new InvalidArgumentException('LABEL_DEFINITION_RULE_NOT_APPROVED');
            }
        }
    }

    private function nextVersion(string $table, string $codeColumn, string $code): string
    {
        $statement = $this->database->prepare('SELECT ' . ($table === 'ml_rule_definitions' ? 'rule_version' : 'label_definition_version') . ' FROM ' . $table . ' WHERE ' . $codeColumn . ' = :code');
        $statement->execute([':code' => $code]);
        $major = 0;
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) ?: [] as $version) {
            if (preg_match('/^v(\d+)\.\d+$/', (string)$version, $matches)) {
                $major = max($major, (int)$matches[1]);
            }
        }
        return 'v' . ($major + 1) . '.0';
    }

    private function rule(int $id): array { return $this->find('ml_rule_definitions', $id); }
    private function label(int $id): array { return $this->find('ml_label_definitions', $id); }
    private function find(string $table, int $id): array { $statement = $this->database->prepare('SELECT * FROM ' . $table . ' WHERE id = :id LIMIT 1'); $statement->execute([':id' => $id]); $row = $statement->fetch(PDO::FETCH_ASSOC); if (!$row) { throw new InvalidArgumentException('DEFINITION_NOT_FOUND'); } return $row; }
    private function assertApproved(array $row): void { if (($row['status'] ?? '') !== 'APPROVED') { throw new InvalidArgumentException('DEFINITION_NOT_APPROVED'); } }
    private function assertDraft(array $row): void { if (($row['status'] ?? '') !== 'DRAFT') { throw new InvalidArgumentException('DEFINITION_NOT_DRAFT'); } }
    private function assertValidated(array $row): void { if (($row['status'] ?? '') !== 'VALIDATED') { throw new InvalidArgumentException('DEFINITION_NOT_VALIDATED'); } }
    private function assertVersion(string $version): void { if (!preg_match('/^v\d+\.\d+$/', $version)) { throw new InvalidArgumentException('DEFINITION_VERSION_INVALID'); } }
    private function assertRb006Payload(array $payload): void { if (($payload['rule_code'] ?? '') !== 'RB-006' || ($payload['parameters']['value_semantics'] ?? '') !== 'percentage_points' || !is_numeric($payload['parameters']['medium_threshold_percent'] ?? null) || !is_numeric($payload['parameters']['high_threshold_percent'] ?? null) || (float)$payload['parameters']['medium_threshold_percent'] >= (float)$payload['parameters']['high_threshold_percent']) { throw new InvalidArgumentException('RB006_THRESHOLD_INVALID'); } }
    private function decode(string $json): array { $value = json_decode($json, true); if (!is_array($value)) { throw new RuntimeException('ML_DEFINITION_REGISTRY_INVALID_JSON'); } return $value; }
    private function audit(string $action, string $table, int $id, array $payload): void { if (function_exists('audit_log')) { audit_log($action, $table, $id, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); } }
}
