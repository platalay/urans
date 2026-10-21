SET @schema_name = DATABASE();
SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'vessel_master' AND COLUMN_NAME = 'manual_deactivated') = 0,
    'ALTER TABLE vessel_master ADD COLUMN manual_deactivated TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
