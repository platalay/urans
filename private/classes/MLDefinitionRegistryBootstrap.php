<?php

class MLDefinitionRegistryBootstrap
{
    private const BASELINE_LABEL_REFERENCE = 'LD-RISK-001:v1.0';
    private const BASELINE_RULE_REFERENCES = ['BASE:v1.0', 'RB-006:v1.0'];

    public function __construct(private PDO $database, private ?MLLabelDefinitionResolver $resolver = null)
    {
        $this->resolver = $resolver ?? new MLLabelDefinitionResolver();
    }

    public function ensureSchema(): void
    {
        $path = DATABASE_PATH . '/migrations/20260909_ml_definition_registry_foundation.sql';
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new RuntimeException('ML_DEFINITION_REGISTRY_MIGRATION_NOT_FOUND');
        }

        $this->database->exec($sql);
    }

    public function seedCurrentBaseline(?int $actorUserId = null): array
    {
        $this->ensureSchema();
        $now = gmdate('Y-m-d H:i:s');
        $this->database->beginTransaction();

        try {
            $ruleIds = [];
            foreach (self::BASELINE_RULE_REFERENCES as $reference) {
                $ruleIds[$reference] = $this->seedRule($reference, $actorUserId, $now);
            }

            $labelId = $this->seedLabel($actorUserId, $now);
            $this->seedOrderedRules($labelId, $ruleIds);
            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }

        return $this->readBaseline();
    }

    public function readBaseline(): array
    {
        $rules = $this->database->query("SELECT id, rule_code, rule_version, status, semantic_payload_json, canonical_hash, hash_algorithm_version FROM ml_rule_definitions WHERE (rule_code = 'BASE' AND rule_version = 'v1.0') OR (rule_code = 'RB-006' AND rule_version = 'v1.0') ORDER BY FIELD(rule_code, 'BASE', 'RB-006')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $labelStatement = $this->database->prepare('SELECT id, label_definition_code, label_definition_version, label_code, status, allowed_values_json, source_policies_json, output_mapping_json, escalation_semantics, canonical_snapshot_json, canonical_hash, hash_algorithm_version FROM ml_label_definitions WHERE label_definition_code = :code AND label_definition_version = :version LIMIT 1');
        $labelStatement->execute([':code' => 'LD-RISK-001', ':version' => 'v1.0']);
        $label = $labelStatement->fetch(PDO::FETCH_ASSOC) ?: null;
        $orderedRules = [];
        if ($label !== null) {
            $statement = $this->database->prepare('SELECT r.rule_code, r.rule_version, j.ordered_position FROM ml_label_definition_rules j INNER JOIN ml_rule_definitions r ON r.id = j.rule_definition_id WHERE j.label_definition_id = :label_definition_id ORDER BY j.ordered_position ASC');
            $statement->execute([':label_definition_id' => $label['id']]);
            $orderedRules = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        return ['rules' => $rules, 'label' => $label, 'ordered_rules' => $orderedRules];
    }

    private function seedRule(string $reference, ?int $actorUserId, string $now): int
    {
        $payload = $this->resolver->canonicalSerializeRule($reference);
        $hash = $this->resolver->canonicalHashRule($reference);
        $resolved = $this->resolver->resolveRule($reference);
        $existing = $this->findRuleId((string)$resolved['rule_code'], (string)$resolved['rule_version']);
        if ($existing !== null) {
            $this->assertStoredHash('ml_rule_definitions', $existing, $hash);
            return $existing;
        }

        $statement = $this->database->prepare('INSERT INTO ml_rule_definitions (rule_code, rule_version, status, semantic_payload_json, canonical_hash, hash_algorithm_version, supersedes_id, created_by, created_at, approved_by, approved_at, retired_at) VALUES (:rule_code, :rule_version, :status, :payload, :hash, :algorithm, NULL, :created_by, :created_at, :approved_by, :approved_at, NULL)');
        $statement->execute([
            ':rule_code' => $resolved['rule_code'], ':rule_version' => $resolved['rule_version'], ':status' => 'APPROVED',
            ':payload' => $payload, ':hash' => $hash, ':algorithm' => 'v1', ':created_by' => $actorUserId,
            ':created_at' => $now, ':approved_by' => $actorUserId, ':approved_at' => $now,
        ]);
        return (int)$this->database->lastInsertId();
    }

    private function seedLabel(?int $actorUserId, string $now): int
    {
        $resolved = $this->resolver->resolve(self::BASELINE_LABEL_REFERENCE);
        $snapshot = $this->resolver->canonicalSerialize(self::BASELINE_LABEL_REFERENCE);
        $hash = $this->resolver->canonicalHash(self::BASELINE_LABEL_REFERENCE);
        $existing = $this->findLabelId((string)$resolved['label_definition_code'], (string)$resolved['label_definition_version']);
        if ($existing !== null) {
            $this->assertStoredHash('ml_label_definitions', $existing, $hash);
            return $existing;
        }

        $statement = $this->database->prepare('INSERT INTO ml_label_definitions (label_definition_code, label_definition_version, label_code, status, allowed_values_json, source_policies_json, output_mapping_json, escalation_semantics, canonical_snapshot_json, canonical_hash, hash_algorithm_version, supersedes_id, created_by, created_at, approved_by, approved_at, retired_at) VALUES (:code, :version, :label_code, :status, :allowed_values, :source_policies, :output_mapping, :escalation_semantics, :snapshot, :hash, :algorithm, NULL, :created_by, :created_at, :approved_by, :approved_at, NULL)');
        $statement->execute([
            ':code' => $resolved['label_definition_code'], ':version' => $resolved['label_definition_version'], ':label_code' => $resolved['label_code'], ':status' => 'APPROVED',
            ':allowed_values' => $this->json($resolved['allowed_values']), ':source_policies' => $this->json($resolved['source_policies']), ':output_mapping' => $this->json($resolved['output_mapping']),
            ':escalation_semantics' => $resolved['escalation_semantics'], ':snapshot' => $snapshot, ':hash' => $hash, ':algorithm' => $resolved['hash_algorithm_version'],
            ':created_by' => $actorUserId, ':created_at' => $now, ':approved_by' => $actorUserId, ':approved_at' => $now,
        ]);
        return (int)$this->database->lastInsertId();
    }

    private function seedOrderedRules(int $labelId, array $ruleIds): void
    {
        foreach (self::BASELINE_RULE_REFERENCES as $index => $reference) {
            $statement = $this->database->prepare('SELECT rule_definition_id FROM ml_label_definition_rules WHERE label_definition_id = :label_definition_id AND ordered_position = :ordered_position LIMIT 1');
            $statement->execute([':label_definition_id' => $labelId, ':ordered_position' => $index + 1]);
            $existing = $statement->fetchColumn();
            if ($existing !== false) {
                if ((int)$existing !== $ruleIds[$reference]) {
                    throw new RuntimeException('ML_DEFINITION_REGISTRY_ORDER_MISMATCH');
                }
                continue;
            }
            $insert = $this->database->prepare('INSERT INTO ml_label_definition_rules (label_definition_id, rule_definition_id, ordered_position) VALUES (:label_definition_id, :rule_definition_id, :ordered_position)');
            $insert->execute([':label_definition_id' => $labelId, ':rule_definition_id' => $ruleIds[$reference], ':ordered_position' => $index + 1]);
        }
    }

    private function findRuleId(string $code, string $version): ?int
    {
        $statement = $this->database->prepare('SELECT id FROM ml_rule_definitions WHERE rule_code = :code AND rule_version = :version LIMIT 1');
        $statement->execute([':code' => $code, ':version' => $version]);
        $id = $statement->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    private function findLabelId(string $code, string $version): ?int
    {
        $statement = $this->database->prepare('SELECT id FROM ml_label_definitions WHERE label_definition_code = :code AND label_definition_version = :version LIMIT 1');
        $statement->execute([':code' => $code, ':version' => $version]);
        $id = $statement->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    private function assertStoredHash(string $table, int $id, string $expectedHash): void
    {
        $statement = $this->database->prepare('SELECT canonical_hash FROM ' . $table . ' WHERE id = :id LIMIT 1');
        $statement->execute([':id' => $id]);
        if ($statement->fetchColumn() !== $expectedHash) {
            throw new RuntimeException('ML_DEFINITION_REGISTRY_HASH_MISMATCH');
        }
    }

    private function json(array $value): string
    {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('ML_DEFINITION_REGISTRY_JSON_ENCODE_FAILED');
        }
        return $encoded;
    }
}
