-- Explicit deployment only. Preserves the existing primary key.
DROP PROCEDURE IF EXISTS vr_add_compliance_pit_index;
DELIMITER //
CREATE PROCEDURE vr_add_compliance_pit_index()
BEGIN
 IF NOT EXISTS (
  SELECT 1 FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vessel_compliance_records'
   AND INDEX_NAME='idx_vrc_vessel_pit'
 ) THEN
  ALTER TABLE vessel_compliance_records ADD INDEX idx_vrc_vessel_pit (vessel_master_id,id);
 END IF;
END//
DELIMITER ;
CALL vr_add_compliance_pit_index();
DROP PROCEDURE vr_add_compliance_pit_index;
