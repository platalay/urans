-- Apply explicitly before enabling V2. This does not change existing primary keys.
SET @vessel_risk_failure_code_missing = (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'vessel_risk_status'
      AND COLUMN_NAME = 'failure_code'
);
SET @ddl = IF(
    @vessel_risk_failure_code_missing,
    'ALTER TABLE vessel_risk_status ADD COLUMN failure_code VARCHAR(64) NULL',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
