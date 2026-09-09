<?php

class MLLabelDefinitionEvaluator
{
    public function evaluate(array $resolvedDefinition, array $input): array
    {
        $this->assertResolvedDefinition($resolvedDefinition);

        $weightRowCount = (int)($input['weight_row_count'] ?? 0);
        $excessPercent = array_key_exists('excess_percent', $input) ? $input['excess_percent'] : null;
        $labelValue = null;
        $matchedRule = null;
        $ruleReasons = [];

        if ($weightRowCount === 0 && ($resolvedDefinition['source_policies']['missing_weight_policy'] ?? '') === 'EXCLUDE_FROM_LABELLED_DATASET') {
            return $this->exclusionResult($resolvedDefinition, 'LABEL_MISSING_WEIGHT_EXCLUDED', 'missing_preliminary_weight');
        }

        if ($weightRowCount > 1 && ($resolvedDefinition['source_policies']['ambiguous_weight_policy'] ?? '') === 'EXCLUDE_FROM_LABELLED_DATASET') {
            return $this->exclusionResult($resolvedDefinition, 'LABEL_AMBIGUOUS_WEIGHT_EXCLUDED', 'ambiguous_preliminary_weight');
        }

        if ($excessPercent === null || !is_numeric($excessPercent)) {
            return $this->exclusionResult($resolvedDefinition, 'LABEL_SOURCE_MISSING', 'preliminary_weight_excess_percent_missing');
        }

        $excessPercent = (float)$excessPercent;
        $orderedRules = $resolvedDefinition['ordered_rules'] ?? [];
        $applicableRules = [];

        foreach ($orderedRules as $rule) {
            $ruleCode = strtoupper((string)($rule['rule_code'] ?? ''));
            $parameters = $rule['parameters'] ?? [];
            $outputMapping = $rule['output_mapping'] ?? [];

            if ($ruleCode === 'BASE') {
                $labelValue = (string)($outputMapping['base_label'] ?? 'LOW');
                $matchedRule = 'BASE';
                $ruleReasons[] = 'base_low_initialized';
                continue;
            }

            if ($ruleCode === 'RB-006') {
                $mediumThreshold = $this->validatedNumericThreshold($parameters, 'medium_threshold_percent');
                $highThreshold = $this->validatedNumericThreshold($parameters, 'high_threshold_percent');
                if (($parameters['value_semantics'] ?? '') !== 'percentage_points') {
                    throw new InvalidArgumentException('UNSUPPORTED_RULE_SEMANTICS');
                }
                if ($mediumThreshold >= $highThreshold) {
                    throw new InvalidArgumentException('INVALID_RULE_THRESHOLD_ORDER');
                }

                if ($excessPercent > $highThreshold) {
                    $applicableRules[] = ['rule_code' => 'RB-006_HIGH', 'severity' => 'HIGH', 'reason' => 'confirmed_weight_difference_gt_10_percent'];
                } elseif ($excessPercent > $mediumThreshold && $excessPercent <= $highThreshold) {
                    $applicableRules[] = ['rule_code' => 'RB-006_MEDIUM', 'severity' => 'MEDIUM', 'reason' => 'confirmed_weight_difference_gt_5_to_10_percent'];
                }
                continue;
            }

            throw new InvalidArgumentException('UNSUPPORTED_RULE_SEMANTICS');
        }

        foreach ($applicableRules as $rule) {
            $ruleReasons[] = $rule['reason'];
            if (($this->severityRank($rule['severity']) ?? 0) > ($this->severityRank($labelValue) ?? 0)) {
                $labelValue = $rule['severity'];
                $matchedRule = $rule['rule_code'];
            }
        }

        return [
            'label_code' => (string)$resolvedDefinition['label_code'],
            'label_value' => $labelValue,
            'matched_rule' => $matchedRule,
            'rule_reasons' => array_values(array_unique($ruleReasons)),
            'exclusion_reason' => $labelValue === null ? 'LABEL_RULE_UNMATCHED' : null,
        ];
    }

    private function exclusionResult(array $resolvedDefinition, string $exclusionReason, string $reason): array
    {
        return [
            'label_code' => (string)$resolvedDefinition['label_code'],
            'label_value' => null,
            'matched_rule' => null,
            'rule_reasons' => [$reason],
            'exclusion_reason' => $exclusionReason,
        ];
    }

    private function validatedNumericThreshold(array $parameters, string $field): float
    {
        if (!array_key_exists($field, $parameters) || !is_numeric($parameters[$field])) {
            throw new InvalidArgumentException('INVALID_RULE_PARAMETER');
        }

        return (float)$parameters[$field];
    }

    private function severityRank(?string $severity): ?int
    {
        $map = ['LOW' => 1, 'MEDIUM' => 2, 'HIGH' => 3];
        return $map[$severity] ?? null;
    }

    private function assertResolvedDefinition(array $definition): void
    {
        foreach (['label_code', 'allowed_values', 'source_policies', 'ordered_rules', 'escalation_semantics', 'output_mapping', 'hash_algorithm_version'] as $field) {
            if (!array_key_exists($field, $definition)) {
                throw new InvalidArgumentException('MISSING_REQUIRED_SEMANTIC_FIELD:' . $field);
            }
        }

        if (($definition['hash_algorithm_version'] ?? '') !== 'v1') {
            throw new InvalidArgumentException('UNSUPPORTED_HASH_ALGORITHM_VERSION');
        }
    }
}
