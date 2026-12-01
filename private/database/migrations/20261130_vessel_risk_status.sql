SET @vessel_risk_revision_missing = (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'notifications'
      AND COLUMN_NAME = 'vessel_risk_revision'
);
SET @ddl = IF(
    @vessel_risk_revision_missing,
    'ALTER TABLE notifications ADD COLUMN vessel_risk_revision CHAR(32) NULL',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS vessel_risk_status (
    notification_id INT NOT NULL,
    request_token CHAR(32) NOT NULL,
    assessment_status VARCHAR(16) NOT NULL,
    assessment_id BIGINT UNSIGNED NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (notification_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
