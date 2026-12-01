-- The marker is part of the Notification revision; V2 processing occurs after commit.
SET @vessel_risk_reference_missing = (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'notifications'
      AND COLUMN_NAME = 'vessel_risk_reference_at'
);
SET @ddl = IF(
    @vessel_risk_reference_missing,
    'ALTER TABLE notifications ADD COLUMN vessel_risk_reference_at DATETIME(6) NULL',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
