SET @schema_name = DATABASE();

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'vessel_licenses' AND COLUMN_NAME = 'expiry_date') = 0,
    'ALTER TABLE vessel_licenses ADD COLUMN expiry_date DATE NULL AFTER license_no',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'vessel_snapshot' AND COLUMN_NAME = 'license_expiry_date') = 0,
    'ALTER TABLE vessel_snapshot ADD COLUMN license_expiry_date DATE NULL AFTER license_no',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
    (SELECT COUNT(*) FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = @schema_name AND TABLE_NAME = 'vessel_licenses' AND INDEX_NAME = 'idx_vessel_licenses_status_expiry') = 0,
    'CREATE INDEX idx_vessel_licenses_status_expiry ON vessel_licenses (vessel_id, is_active, expiry_date)',
    'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
