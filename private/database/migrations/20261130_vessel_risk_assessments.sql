CREATE TABLE IF NOT EXISTS vessel_risk_assessments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    notification_id INT NOT NULL,
    vessel_master_id BIGINT UNSIGNED NULL,
    assessment_version VARCHAR(40) NOT NULL,
    assessed_at DATETIME NOT NULL,
    assessed_by INT NULL,
    final_level VARCHAR(24) NOT NULL,
    overall_score DECIMAL(12,8) NULL,
    result_json LONGTEXT NOT NULL,
    PRIMARY KEY (id),
    KEY idx_vessel_risk_notification (notification_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
