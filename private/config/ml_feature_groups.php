<?php

return [
    'notification' => [
        'label_key' => 'feature_group_notification',
        'features' => [
            ['code' => 'activity_type', 'label_key' => 'feature_activity_type', 'type' => 'categorical', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0],
            ['code' => 'notification_month', 'label_key' => 'feature_notification_month', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0],
            ['code' => 'day_of_year', 'label_key' => 'feature_day_of_year', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0],
            ['code' => 'day_of_month', 'label_key' => 'feature_day_of_month', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0],
            ['code' => 'notification_day_of_week', 'label_key' => 'feature_notification_day_of_week', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0],
            ['code' => 'notification_hour', 'label_key' => 'feature_notification_hour', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0],
            ['code' => 'has_vessel_master', 'label_key' => 'feature_has_vessel_master', 'type' => 'flag', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0],
        ],
    ],
    'dqf' => [
        'label_key' => 'feature_group_dqf',
        'features' => [
            ['code' => 'dqf_high_count', 'label_key' => 'feature_dqf_high_count', 'type' => 'count'],
            ['code' => 'dqf_warn_count', 'label_key' => 'feature_dqf_warn_count', 'type' => 'count'],
            ['code' => 'dqf_total_count', 'label_key' => 'feature_dqf_total_count', 'type' => 'count'],
            ['code' => 'dqf_high_flag', 'label_key' => 'feature_dqf_high_flag', 'type' => 'flag'],
            ['code' => 'dqf_warn_flag', 'label_key' => 'feature_dqf_warn_flag', 'type' => 'flag'],
        ],
    ],
    'cc' => [
        'label_key' => 'feature_group_cc',
        'features' => [
            ['code' => 'cc_count', 'label_key' => 'feature_cc_count', 'type' => 'count'],
            ['code' => 'cc_multiple_flag', 'label_key' => 'feature_cc_multiple_flag', 'type' => 'flag'],
        ],
    ],
    'species' => [
        'label_key' => 'feature_group_species',
        'features' => [
            ['code' => 'species_count', 'label_key' => 'feature_species_count', 'type' => 'count'],
            ['code' => 'species_multiple_flag', 'label_key' => 'feature_species_multiple_flag', 'type' => 'flag'],
            ['code' => 'species_missing_flag', 'label_key' => 'feature_species_missing_flag', 'type' => 'flag'],
        ],
    ],
    'preliminary_weight' => [
        'label_key' => 'feature_group_preliminary_weight',
        'features' => [
            ['code' => 'has_preliminary_weight', 'label_key' => 'feature_has_preliminary_weight', 'type' => 'flag'],
            ['code' => 'estimated_weight_kg', 'label_key' => 'feature_estimated_weight_kg', 'type' => 'amount'],
            ['code' => 'excess_weight_kg', 'label_key' => 'feature_excess_weight_kg', 'type' => 'amount'],
            ['code' => 'excess_percent', 'label_key' => 'feature_excess_percent', 'type' => 'percentage'],
            ['code' => 'weight_excess_over_5_flag', 'label_key' => 'feature_weight_excess_over_5_flag', 'type' => 'flag'],
            ['code' => 'weight_excess_over_10_flag', 'label_key' => 'feature_weight_excess_over_10_flag', 'type' => 'flag'],
        ],
    ],
    'port' => [
        'label_key' => 'feature_group_port',
        'features' => [
            ['code' => 'declared_port_count', 'label_key' => 'feature_declared_port_count', 'type' => 'count'],
            ['code' => 'multiple_port_flag', 'label_key' => 'feature_multiple_port_flag', 'type' => 'flag'],
        ],
    ],
    'importer' => [
        'label_key' => 'feature_group_importer',
        'features' => [
            ['code' => 'importer_count', 'label_key' => 'feature_importer_count', 'type' => 'count'],
            ['code' => 'multiple_importer_flag', 'label_key' => 'feature_multiple_importer_flag', 'type' => 'flag'],
        ],
    ],
    'historical_behaviour' => [
        'label_key' => 'feature_group_historical_behaviour',
        'features' => [
            ['code' => 'is_first_entry', 'label_key' => 'feature_is_first_entry', 'type' => 'flag'],
            ['code' => 'previous_entry_count', 'label_key' => 'feature_previous_entry_count', 'type' => 'count'],
            ['code' => 'entry_count_7d', 'label_key' => 'feature_entry_count_7d', 'type' => 'count'],
            ['code' => 'entry_count_30d', 'label_key' => 'feature_entry_count_30d', 'type' => 'count'],
            ['code' => 'entry_count_90d', 'label_key' => 'feature_entry_count_90d', 'type' => 'count'],
            ['code' => 'days_since_previous_entry', 'label_key' => 'feature_days_since_previous_entry', 'type' => 'days'],
            ['code' => 'last_port_of_entry', 'label_key' => 'feature_last_port_of_entry', 'type' => 'categorical'],
            ['code' => 'annual_species_diversity', 'label_key' => 'feature_annual_species_diversity', 'type' => 'count'],
            ['code' => 'historical_port_mismatch_count', 'label_key' => 'feature_historical_port_mismatch_count', 'type' => 'count'],
            ['code' => 'historical_port_mismatch_rate', 'label_key' => 'feature_historical_port_mismatch_rate', 'type' => 'percentage'],
            ['code' => 'historical_weight_mismatch_rate', 'label_key' => 'feature_historical_weight_mismatch_rate', 'type' => 'percentage'],
        ],
    ],
    'supply_chain_behaviour' => [
        'label_key' => 'feature_group_supply_chain_behaviour',
        'features' => [
            ['code' => 'historical_importer_count', 'label_key' => 'feature_historical_importer_count', 'type' => 'count'],
            ['code' => 'historical_port_count', 'label_key' => 'feature_historical_port_count', 'type' => 'count'],
            ['code' => 'historical_importer_port_pair_count', 'label_key' => 'feature_historical_importer_port_pair_count', 'type' => 'count'],
            ['code' => 'primary_importer_share', 'label_key' => 'feature_primary_importer_share', 'type' => 'percentage'],
            ['code' => 'primary_port_share', 'label_key' => 'feature_primary_port_share', 'type' => 'percentage'],
        ],
    ],
    'compliance' => [
        'label_key' => 'feature_group_compliance',
        'features' => [
            ['code' => 'compliance_total_before_notification', 'label_key' => 'feature_compliance_total_before_notification', 'type' => 'count'],
            ['code' => 'legal_violation_count_12m', 'label_key' => 'feature_legal_violation_count_12m', 'type' => 'count'],
            ['code' => 'legal_violation_count_24m', 'label_key' => 'feature_legal_violation_count_24m', 'type' => 'count'],
            ['code' => 'administrative_action_count_12m', 'label_key' => 'feature_administrative_action_count_12m', 'type' => 'count'],
            ['code' => 'abnormal_event_count_6m', 'label_key' => 'feature_abnormal_event_count_6m', 'type' => 'count'],
            ['code' => 'abnormal_event_count_12m', 'label_key' => 'feature_abnormal_event_count_12m', 'type' => 'count'],
            ['code' => 'rejected_count_12m', 'label_key' => 'feature_rejected_count_12m', 'type' => 'count'],
            ['code' => 'port_entry_denied_count_24m', 'label_key' => 'feature_port_entry_denied_count_24m', 'type' => 'count'],
            ['code' => 'inspection_refused_count_12m', 'label_key' => 'feature_inspection_refused_count_12m', 'type' => 'count'],
            ['code' => 'license_revoked_count_24m', 'label_key' => 'feature_license_revoked_count_24m', 'type' => 'count'],
            ['code' => 'vessel_detained_count_24m', 'label_key' => 'feature_vessel_detained_count_24m', 'type' => 'count'],
            ['code' => 'days_since_last_compliance', 'label_key' => 'feature_days_since_last_compliance', 'type' => 'days'],
        ],
    ],
];
