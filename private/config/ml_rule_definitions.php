<?php

return [
    'BASE:v1.0' => [
        'rule_code' => 'BASE',
        'rule_version' => 'v1.0',
        'name' => 'Predictive label baseline',
        'description' => 'Initialize an eligible label row at LOW before enabled escalation rules are evaluated.',
        'status' => 'VALIDATED',
        'input_fields' => [
            'notification_preliminary_weight.row_count',
            'notification_preliminary_weight.excess_percent',
        ],
        'source_tables' => [
            'notifications',
            'notification_preliminary_weight',
        ],
        'parameters' => [],
        'output_mapping' => [
            'base_label' => 'LOW',
        ],
        'escalation_semantics' => 'baseline_low_then_escalate_only',
        'notes' => [
            'BASE applies only after missing and ambiguous preliminary-weight policy checks pass.',
            'BASE does not convert missing or ambiguous source data into LOW.',
        ],
    ],
    'RB-006:v1.0' => [
        'rule_code' => 'RB-006',
        'rule_version' => 'v1.0',
        'name' => 'Preliminary-weight excess percentage',
        'description' => 'Escalate RISK_LEVEL using confirmed preliminary-weight excess percentage with percentage-point semantics.',
        'status' => 'VALIDATED',
        'input_fields' => [
            'notification_preliminary_weight.excess_percent',
        ],
        'source_tables' => [
            'notification_preliminary_weight',
            'notifications',
        ],
        'parameters' => [
            'medium_threshold_percent' => 5,
            'high_threshold_percent' => 10,
            'value_semantics' => 'percentage_points',
        ],
        'output_mapping' => [
            'medium_condition' => 'excess_percent > 5 AND excess_percent <= 10',
            'medium_label' => 'MEDIUM',
            'high_condition' => 'excess_percent > 10',
            'high_label' => 'HIGH',
        ],
        'escalation_semantics' => 'highest_severity_wins',
        'notes' => [
            '0.8 means 0.8%, not 80%.',
            'This definition documents current behavior; thresholds are not editable in Prepare Dataset UI.',
        ],
    ],
];
