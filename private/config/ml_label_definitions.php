<?php

return [
    'LD-RISK-001:v1.0' => [
        'label_definition_code' => 'LD-RISK-001',
        'label_definition_version' => 'v1.0',
        'label_code' => 'RISK_LEVEL',
        'allowed_values' => ['LOW', 'MEDIUM', 'HIGH'],
        'status' => 'CURRENT_BEHAVIOR_BASELINE',
        'description' => 'Current confirmed ML RISK_LEVEL baseline structure for BASE + RB-006 percentage-point rules with structural preliminary-weight policies.',
        'ordered_rules' => [
            'BASE:v1.0',
            'RB-006:v1.0',
        ],
        'source_policies' => [
            'missing_weight_policy' => 'EXCLUDE_FROM_LABELLED_DATASET',
            'ambiguous_weight_policy' => 'EXCLUDE_FROM_LABELLED_DATASET',
        ],
        'output_mapping' => [
            'low' => 'LOW',
            'medium' => 'MEDIUM',
            'high' => 'HIGH',
        ],
        'escalation_semantics' => 'monotonic_highest_severity_wins',
        'hash_algorithm_version' => 'v1',
        'notes' => [
            'This is a proposed baseline structure, not a persisted approved registry record.',
            'The current runtime artifact hash remains unchanged and is not rewritten by this definition.',
        ],
    ],
];
