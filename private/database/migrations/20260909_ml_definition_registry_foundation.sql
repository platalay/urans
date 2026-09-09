CREATE TABLE IF NOT EXISTS ml_rule_definitions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rule_code VARCHAR(64) NOT NULL,
    rule_version VARCHAR(32) NOT NULL,
    status VARCHAR(32) NOT NULL,
    semantic_payload_json LONGTEXT NOT NULL,
    canonical_hash CHAR(64) NOT NULL,
    hash_algorithm_version VARCHAR(16) NOT NULL,
    supersedes_id BIGINT UNSIGNED NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL,
    approved_by INT NULL,
    approved_at DATETIME NULL,
    retired_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ml_rule_definitions_code_version (rule_code, rule_version),
    KEY idx_ml_rule_definitions_status (status),
    KEY idx_ml_rule_definitions_supersedes (supersedes_id),
    CONSTRAINT fk_ml_rule_definitions_supersedes
        FOREIGN KEY (supersedes_id) REFERENCES ml_rule_definitions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ml_label_definitions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    label_definition_code VARCHAR(64) NOT NULL,
    label_definition_version VARCHAR(32) NOT NULL,
    label_code VARCHAR(64) NOT NULL,
    status VARCHAR(32) NOT NULL,
    allowed_values_json LONGTEXT NOT NULL,
    source_policies_json LONGTEXT NOT NULL,
    output_mapping_json LONGTEXT NOT NULL,
    escalation_semantics VARCHAR(128) NOT NULL,
    canonical_snapshot_json LONGTEXT NOT NULL,
    canonical_hash CHAR(64) NOT NULL,
    hash_algorithm_version VARCHAR(16) NOT NULL,
    supersedes_id BIGINT UNSIGNED NULL,
    created_by INT NULL,
    created_at DATETIME NOT NULL,
    approved_by INT NULL,
    approved_at DATETIME NULL,
    retired_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ml_label_definitions_code_version (label_definition_code, label_definition_version),
    KEY idx_ml_label_definitions_status (status),
    KEY idx_ml_label_definitions_supersedes (supersedes_id),
    CONSTRAINT fk_ml_label_definitions_supersedes
        FOREIGN KEY (supersedes_id) REFERENCES ml_label_definitions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ml_label_definition_rules (
    label_definition_id BIGINT UNSIGNED NOT NULL,
    rule_definition_id BIGINT UNSIGNED NOT NULL,
    ordered_position INT UNSIGNED NOT NULL,
    PRIMARY KEY (label_definition_id, rule_definition_id),
    UNIQUE KEY uq_ml_label_definition_rules_position (label_definition_id, ordered_position),
    KEY idx_ml_label_definition_rules_rule (rule_definition_id),
    CONSTRAINT fk_ml_label_definition_rules_label
        FOREIGN KEY (label_definition_id) REFERENCES ml_label_definitions (id),
    CONSTRAINT fk_ml_label_definition_rules_rule
        FOREIGN KEY (rule_definition_id) REFERENCES ml_rule_definitions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
