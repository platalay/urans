<?php

class MLLabelDefinitionResolver
{
    private const DEFAULT_LABEL_DEFINITIONS_PATH = 'private/config/ml_label_definitions.php';
    private const DEFAULT_RULE_DEFINITIONS_PATH = 'private/config/ml_rule_definitions.php';
    private const SUPPORTED_HASH_ALGORITHM_VERSION = 'v1';

    private array $labelDefinitions;
    private array $ruleDefinitions;

    public function __construct(?array $labelDefinitions = null, ?array $ruleDefinitions = null)
    {
        $this->labelDefinitions = $labelDefinitions ?? require PROJECT_PATH . DIRECTORY_SEPARATOR . self::DEFAULT_LABEL_DEFINITIONS_PATH;
        $this->ruleDefinitions = $ruleDefinitions ?? require PROJECT_PATH . DIRECTORY_SEPARATOR . self::DEFAULT_RULE_DEFINITIONS_PATH;
    }

    public function resolve(string $definitionReference): array
    {
        $definitionReference = $this->assertVersionedReference($definitionReference, 'LABEL_DEFINITION_REFERENCE');
        $definition = $this->labelDefinitions[$definitionReference] ?? null;
        if ($definition === null) {
            throw new InvalidArgumentException('UNKNOWN_LABEL_DEFINITION');
        }
        $this->assertDefinitionKeyMatches($definitionReference, $definition);

        $orderedRuleReferences = $definition['ordered_rules'] ?? [];
        if (!is_array($orderedRuleReferences) || empty($orderedRuleReferences)) {
            throw new InvalidArgumentException('MISSING_REQUIRED_SEMANTIC_FIELD:ordered_rules');
        }

        $resolvedRules = [];
        $seenRuleReferences = [];
        foreach ($orderedRuleReferences as $ruleReference) {
            $ruleReference = $this->assertVersionedReference($ruleReference, 'RULE_REFERENCE');
            if (isset($seenRuleReferences[$ruleReference])) {
                throw new InvalidArgumentException('DUPLICATE_RULE_REFERENCE');
            }
            $seenRuleReferences[$ruleReference] = true;
            $resolvedRules[] = $this->resolveRule($ruleReference);
        }

        $snapshot = [
            'label_definition_code' => $definition['label_definition_code'] ?? null,
            'label_definition_version' => $definition['label_definition_version'] ?? null,
            'label_code' => $definition['label_code'] ?? null,
            'allowed_values' => $definition['allowed_values'] ?? [],
            'source_policies' => $definition['source_policies'] ?? [],
            'escalation_semantics' => $definition['escalation_semantics'] ?? null,
            'output_mapping' => $definition['output_mapping'] ?? [],
            'hash_algorithm_version' => $definition['hash_algorithm_version'] ?? null,
            'ordered_rules' => $resolvedRules,
        ];

        $this->assertRequiredSemanticFields($snapshot);

        if (($snapshot['hash_algorithm_version'] ?? null) !== self::SUPPORTED_HASH_ALGORITHM_VERSION) {
            throw new InvalidArgumentException('UNSUPPORTED_HASH_ALGORITHM_VERSION');
        }

        return $snapshot;
    }

    public function canonicalSerialize(string $definitionReference): string
    {
        return $this->canonicalSerializeResolvedDefinition($this->resolve($definitionReference));
    }

    public function canonicalSerializeResolvedDefinition(array $resolvedDefinition): string
    {
        $this->assertRequiredSemanticFields($resolvedDefinition);
        $snapshot = $this->canonicalizeValue($resolvedDefinition);
        $encoded = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('CANONICAL_SERIALIZATION_FAILED');
        }
        return $encoded;
    }

    public function canonicalHash(string $definitionReference): string
    {
        return hash('sha256', $this->canonicalSerialize($definitionReference));
    }

    public function canonicalHashResolvedDefinition(array $resolvedDefinition): string
    {
        return hash('sha256', $this->canonicalSerializeResolvedDefinition($resolvedDefinition));
    }

    public function resolveRule(string $ruleReference): array
    {
        $ruleReference = $this->assertVersionedReference($ruleReference, 'RULE_REFERENCE');
        $rule = $this->ruleDefinitions[$ruleReference] ?? null;
        if ($rule === null) {
            throw new InvalidArgumentException('UNKNOWN_RULE_REFERENCE');
        }
        $this->assertRuleKeyMatches($ruleReference, $rule);
        if (($rule['status'] ?? '') !== 'VALIDATED') {
            throw new InvalidArgumentException('RULE_STATUS_NOT_VALIDATED');
        }

        return [
            'rule_code' => $rule['rule_code'] ?? null,
            'rule_version' => $rule['rule_version'] ?? null,
            'parameters' => $rule['parameters'] ?? [],
            'output_mapping' => $rule['output_mapping'] ?? [],
            'escalation_semantics' => $rule['escalation_semantics'] ?? null,
        ];
    }

    public function canonicalSerializeRule(string $ruleReference): string
    {
        return $this->canonicalSerializeResolvedRule($this->resolveRule($ruleReference));
    }

    public function canonicalSerializeResolvedRule(array $resolvedRule): string
    {
        foreach (['rule_code', 'rule_version', 'parameters', 'output_mapping', 'escalation_semantics'] as $field) {
            if (!array_key_exists($field, $resolvedRule)) {
                throw new InvalidArgumentException('MISSING_REQUIRED_SEMANTIC_FIELD:' . $field);
            }
        }
        $payload = $this->canonicalizeValue($resolvedRule);
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('CANONICAL_SERIALIZATION_FAILED');
        }
        return $encoded;
    }

    public function canonicalHashRule(string $ruleReference): string
    {
        return hash('sha256', $this->canonicalSerializeRule($ruleReference));
    }

    public function canonicalHashResolvedRule(array $resolvedRule): string
    {
        return hash('sha256', $this->canonicalSerializeResolvedRule($resolvedRule));
    }

    private function canonicalizeValue($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        $isList = array_keys($value) === range(0, count($value) - 1);
        if (!$isList) {
            ksort($value);
        }

        foreach ($value as $key => $child) {
            $value[$key] = $this->canonicalizeValue($child);
        }

        return $value;
    }

    private function assertVersionedReference(string $reference, string $errorCode): string
    {
        $reference = trim($reference);
        if (!preg_match('/^[^:\s]+:v\d+\.\d+$/', $reference)) {
            throw new InvalidArgumentException($errorCode);
        }
        return $reference;
    }

    private function assertDefinitionKeyMatches(string $reference, array $definition): void
    {
        $expected = (string)($definition['label_definition_code'] ?? '') . ':' . (string)($definition['label_definition_version'] ?? '');
        if ($expected !== $reference) {
            throw new InvalidArgumentException('LABEL_DEFINITION_KEY_MISMATCH');
        }
    }

    private function assertRuleKeyMatches(string $reference, array $rule): void
    {
        $expected = (string)($rule['rule_code'] ?? '') . ':' . (string)($rule['rule_version'] ?? '');
        if ($expected !== $reference) {
            throw new InvalidArgumentException('RULE_KEY_MISMATCH');
        }
    }

    private function assertRequiredSemanticFields(array $snapshot): void
    {
        foreach (['label_definition_code', 'label_definition_version', 'label_code', 'escalation_semantics', 'hash_algorithm_version'] as $field) {
            if (($snapshot[$field] ?? null) === null || $snapshot[$field] === '') {
                throw new InvalidArgumentException('MISSING_REQUIRED_SEMANTIC_FIELD:' . $field);
            }
        }
    }
}
