-- Back up the selected database and pause application writes before deployment.
-- Run after 20261022_vessel_license_expiry.sql and
-- 20261022_vessel_manual_deactivation.sql, before deploying the new status code.
-- Legacy license is_active=0 was a user-controlled hold, not automatic expiry.
-- Preserve every such hold (including records without Audit history).
-- Review matching vessel_licenses Audit entries before running this migration.
-- Do not infer a new hold from automatic is_active=0 on subsequent runs.
SET @schema_name = DATABASE();
SET @license_manual_column_missing = (
    SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @schema_name
      AND TABLE_NAME = 'vessel_licenses'
      AND COLUMN_NAME = 'manual_deactivated'
);

SET @ddl = IF(
    @license_manual_column_missing,
    'ALTER TABLE vessel_licenses ADD COLUMN manual_deactivated TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE vessel_licenses
SET manual_deactivated = 1
WHERE @license_manual_column_missing = 1
  AND is_active = 0
  AND manual_deactivated = 0;
