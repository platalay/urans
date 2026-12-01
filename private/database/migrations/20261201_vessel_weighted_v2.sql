-- Explicit deployment only. No configuration or evidence is seeded.
CREATE TABLE IF NOT EXISTS vessel_risk_configurations (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL,
 name_th VARCHAR(200) NOT NULL, name_en VARCHAR(200) NOT NULL,
 lock_revision INT NOT NULL DEFAULT 0, created_by BIGINT NOT NULL,
 created_at DATETIME(6) NOT NULL, UNIQUE KEY uq_vrc_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vessel_risk_config_versions (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, configuration_id INT NOT NULL,
 version_no INT NOT NULL, status VARCHAR(16) NOT NULL, revision INT NOT NULL,
 engine_version VARCHAR(40) NOT NULL, final_medium_start DECIMAL(11,8) NOT NULL,
 final_high_start DECIMAL(11,8) NOT NULL, min_coverage DECIMAL(11,8) NOT NULL,
 final_override_policy VARCHAR(32) NOT NULL, canonical_json LONGTEXT NOT NULL,
 canonical_sha256 CHAR(64) NOT NULL, effective_from DATETIME(6) NULL,
 effective_to DATETIME(6) NULL, created_by BIGINT NOT NULL, created_at DATETIME(6) NOT NULL,
 published_by BIGINT NULL, published_at DATETIME(6) NULL, archived_by BIGINT NULL,
 archived_at DATETIME(6) NULL, withdrawn_at DATETIME(6) NULL, change_reason TEXT NOT NULL,
 UNIQUE KEY uq_vrc_version (configuration_id,version_no),
 KEY idx_vrc_schedule (configuration_id,effective_from,effective_to),
 CONSTRAINT fk_vrc_version_master FOREIGN KEY (configuration_id) REFERENCES vessel_risk_configurations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vessel_risk_parameter_configs (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, version_id INT NOT NULL, parameter_code CHAR(3) NOT NULL,
 weight_bp INT NOT NULL, score_low DECIMAL(5,2) NOT NULL, score_medium DECIMAL(5,2) NOT NULL,
 score_high DECIMAL(5,2) NOT NULL, recency_high_months INT NULL, recency_low_months INT NULL,
 evaluation_days INT NULL, reference_length INT NULL, reference_unit VARCHAR(8) NULL,
 min_history INT NULL, abs_lower DECIMAL(20,8) NULL, abs_upper DECIMAL(20,8) NULL,
 percentile_lower DECIMAL(11,8) NULL, percentile_upper DECIMAL(11,8) NULL,
 source_policy_json LONGTEXT NOT NULL, readiness_status VARCHAR(16) NOT NULL DEFAULT 'BLOCKED',
 readiness_evidence_json LONGTEXT NULL,
 UNIQUE KEY uq_vrc_parameter (version_id,parameter_code),
 CONSTRAINT fk_vrc_parameter_version FOREIGN KEY (version_id) REFERENCES vessel_risk_config_versions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vessel_risk_preview_runs (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, run_kind VARCHAR(16) NOT NULL,
 draft_version_id INT NOT NULL, draft_revision INT NOT NULL, draft_hash CHAR(64) NOT NULL,
 baseline_version_id INT NULL, mode VARCHAR(32) NOT NULL, status VARCHAR(24) NOT NULL,
 requested_by BIGINT NOT NULL, requested_at DATETIME(6) NOT NULL, completed_at DATETIME(6) NULL,
 input_manifest_json LONGTEXT NOT NULL, input_manifest_hash CHAR(64) NOT NULL,
 result_summary_json LONGTEXT NULL, detail_manifest_json LONGTEXT NULL, failure_code VARCHAR(64) NULL,
 KEY idx_vrc_preview_version (draft_version_id,id),
 CONSTRAINT fk_vrc_preview_draft FOREIGN KEY (draft_version_id) REFERENCES vessel_risk_config_versions(id) ON DELETE RESTRICT,
 CONSTRAINT fk_vrc_preview_baseline FOREIGN KEY (baseline_version_id) REFERENCES vessel_risk_config_versions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vessel_risk_assessment_parameters (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, assessment_id BIGINT UNSIGNED NOT NULL,
 parameter_code CHAR(3) NOT NULL, level VARCHAR(24) NULL, score DECIMAL(5,2) NULL,
 weight_bp INT NOT NULL, raw_contribution DECIMAL(20,12) NULL, normalized_contribution DECIMAL(20,12) NULL,
 observed DECIMAL(28,12) NULL, reference_mean DECIMAL(28,12) NULL, history_count INT NULL,
 reference_from DATETIME(6) NULL, reference_to DATETIME(6) NULL, signed_deviation DECIMAL(28,12) NULL,
 absolute_deviation DECIMAL(28,12) NULL, reason_code VARCHAR(64) NULL, detail_json LONGTEXT NOT NULL,
 UNIQUE KEY uq_vra_parameter (assessment_id,parameter_code),
 CONSTRAINT fk_vra_parameter_assessment FOREIGN KEY (assessment_id) REFERENCES vessel_risk_assessments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vessel_risk_config_audit_details (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, audit_log_id INT NOT NULL,
 config_version_id INT NOT NULL, actor_id BIGINT NOT NULL, parameter_code CHAR(3) NULL,
 field_path VARCHAR(160) NOT NULL, old_json LONGTEXT NULL, new_json LONGTEXT NULL,
 change_reason TEXT NOT NULL, before_hash CHAR(64) NULL, after_hash CHAR(64) NULL,
 KEY idx_vrc_audit_version (config_version_id,id),
 CONSTRAINT fk_vrc_audit_header FOREIGN KEY (audit_log_id) REFERENCES audit_logs(id) ON DELETE RESTRICT,
 CONSTRAINT fk_vrc_audit_version FOREIGN KEY (config_version_id) REFERENCES vessel_risk_config_versions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vessel_risk_evidence (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(24) NOT NULL,
 vessel_id BIGINT UNSIGNED NOT NULL, source_table VARCHAR(64) NOT NULL, source_id VARCHAR(100) NOT NULL,
 source_revision VARCHAR(100) NOT NULL, event_at DATETIME(6) NULL, valid_from DATETIME(6) NULL,
 valid_to DATETIME(6) NULL, known_at DATETIME(6) NOT NULL, captured_at DATETIME(6) NOT NULL,
 supersedes_id BIGINT UNSIGNED NULL, payload_json LONGTEXT NOT NULL, sha256 CHAR(64) NOT NULL,
 provenance_json LONGTEXT NOT NULL,
 UNIQUE KEY uq_vre_source (kind,source_table,source_id,source_revision),
 KEY idx_vre_lookup (vessel_id,kind,known_at,event_at),
 CONSTRAINT fk_vre_vessel FOREIGN KEY (vessel_id) REFERENCES vessel_master(id) ON DELETE RESTRICT,
 CONSTRAINT fk_vre_supersedes FOREIGN KEY (supersedes_id) REFERENCES vessel_risk_evidence(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each additive column/index is independently restart-safe on MariaDB/MySQL.
DROP PROCEDURE IF EXISTS vr_v2_add_column;
DELIMITER //
CREATE PROCEDURE vr_v2_add_column(IN t VARCHAR(64), IN c VARCHAR(64), IN definition_sql TEXT)
BEGIN
 IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=t AND COLUMN_NAME=c) THEN
  SET @vr_ddl=CONCAT('ALTER TABLE `',t,'` ADD COLUMN `',c,'` ',definition_sql);
  PREPARE vr_stmt FROM @vr_ddl; EXECUTE vr_stmt; DEALLOCATE PREPARE vr_stmt;
 END IF;
END//
DELIMITER ;
CALL vr_v2_add_column('vessel_risk_assessments','configuration_version_id','INT NULL');
CALL vr_v2_add_column('vessel_risk_assessments','assessment_reference_at','DATETIME(6) NULL');
CALL vr_v2_add_column('vessel_risk_assessments','request_token','CHAR(32) NULL');
CALL vr_v2_add_column('vessel_risk_assessments','weighted_coverage','DECIMAL(5,2) NULL');
CALL vr_v2_add_column('vessel_risk_assessments','available_parameters','TINYINT UNSIGNED NULL');
CALL vr_v2_add_column('vessel_risk_assessments','na_parameters','TINYINT UNSIGNED NULL');
CALL vr_v2_add_column('vessel_risk_assessments','input_manifest_sha256','CHAR(64) NULL');
CALL vr_v2_add_column('vessel_risk_assessments','result_schema_version','VARCHAR(20) NULL');
CALL vr_v2_add_column('vessel_risk_status','assessment_reference_at','DATETIME(6) NULL');
CALL vr_v2_add_column('vessel_risk_status','configuration_version_id','INT NULL');
CALL vr_v2_add_column('vessel_risk_status','engine_version','VARCHAR(40) NULL');
CALL vr_v2_add_column('vessel_risk_status','request_snapshot_json','LONGTEXT NULL');
CALL vr_v2_add_column('vessel_risk_status','request_hash','CHAR(64) NULL');
DROP PROCEDURE vr_v2_add_column;

DROP PROCEDURE IF EXISTS vr_v2_add_index;
DELIMITER //
CREATE PROCEDURE vr_v2_add_index(IN t VARCHAR(64), IN n VARCHAR(64), IN cols VARCHAR(200))
BEGIN
 IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=t AND INDEX_NAME=n) THEN
  SET @vr_ddl=CONCAT('ALTER TABLE `',t,'` ADD INDEX `',n,'` (',cols,')');
  PREPARE vr_stmt FROM @vr_ddl; EXECUTE vr_stmt; DEALLOCATE PREPARE vr_stmt;
 END IF;
END//
DELIMITER ;
CALL vr_v2_add_index('vessel_risk_assessments','idx_vra_request','notification_id,request_token');
CALL vr_v2_add_index('vessel_risk_assessments','idx_vra_config_time','configuration_version_id,assessment_reference_at');
DROP PROCEDURE vr_v2_add_index;

-- Payload and row guards supplement the transactional service and least-privilege grants.
DROP TRIGGER IF EXISTS vr_v2_version_update;
DROP TRIGGER IF EXISTS vr_v2_version_delete;
DROP TRIGGER IF EXISTS vr_v2_parameter_insert;
DROP TRIGGER IF EXISTS vr_v2_parameter_update;
DROP TRIGGER IF EXISTS vr_v2_parameter_delete;
DROP TRIGGER IF EXISTS vr_v2_audit_update;
DROP TRIGGER IF EXISTS vr_v2_audit_delete;
DROP TRIGGER IF EXISTS vr_v2_master_delete;
DROP TRIGGER IF EXISTS vr_v2_assessment_update;
DROP TRIGGER IF EXISTS vr_v2_assessment_delete;
DROP TRIGGER IF EXISTS vr_v2_assessment_parameter_update;
DROP TRIGGER IF EXISTS vr_v2_assessment_parameter_delete;
DROP TRIGGER IF EXISTS vr_v2_audit_header_update;
DROP TRIGGER IF EXISTS vr_v2_audit_header_delete;
DROP TRIGGER IF EXISTS vr_v2_evidence_insert;
DROP TRIGGER IF EXISTS vr_v2_evidence_update;
DROP TRIGGER IF EXISTS vr_v2_evidence_delete;
DELIMITER //
CREATE TRIGGER vr_v2_version_update BEFORE UPDATE ON vessel_risk_config_versions FOR EACH ROW
BEGIN
 IF (OLD.status <> 'DRAFT' OR NEW.status <> 'DRAFT') AND (NOT (BINARY OLD.engine_version <=> BINARY NEW.engine_version)
  OR NOT (OLD.final_medium_start <=> NEW.final_medium_start) OR NOT (OLD.final_high_start <=> NEW.final_high_start)
  OR NOT (OLD.min_coverage <=> NEW.min_coverage) OR NOT (OLD.final_override_policy <=> NEW.final_override_policy)
  OR NOT (BINARY OLD.canonical_json <=> BINARY NEW.canonical_json) OR NOT (BINARY OLD.canonical_sha256 <=> BINARY NEW.canonical_sha256)
  OR NOT (OLD.configuration_id <=> NEW.configuration_id) OR NOT (OLD.version_no <=> NEW.version_no)
  OR NOT (OLD.revision <=> NEW.revision)
  OR (OLD.status <> 'DRAFT' AND (NOT (OLD.effective_from <=> NEW.effective_from)
      OR NOT (OLD.published_at <=> NEW.published_at) OR NOT (OLD.published_by <=> NEW.published_by)))
  OR NOT (OLD.created_at <=> NEW.created_at) OR NOT (OLD.created_by <=> NEW.created_by)) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Published configuration payload is immutable';
 END IF;
 IF NOT (OLD.status = NEW.status OR (OLD.status='DRAFT' AND NEW.status='PUBLISHED') OR (OLD.status='PUBLISHED' AND NEW.status='ARCHIVED')) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid configuration lifecycle transition';
 END IF;
 IF OLD.status='DRAFT' AND NEW.status='PUBLISHED' AND
  (NEW.effective_from IS NULL OR NEW.published_at IS NULL OR NEW.published_by IS NULL
   OR NEW.effective_from < NEW.published_at OR NOT (BINARY NEW.canonical_sha256 <=> BINARY SHA2(NEW.canonical_json,256))
   OR (SELECT COUNT(*) FROM vessel_risk_parameter_configs WHERE version_id=OLD.id) <> 9
   OR (SELECT COALESCE(SUM(weight_bp),0) FROM vessel_risk_parameter_configs WHERE version_id=OLD.id) <> 10000) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid publication payload or schedule';
 END IF;
END//
CREATE TRIGGER vr_v2_version_delete BEFORE DELETE ON vessel_risk_config_versions FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Configuration deletion prohibited'; END//
CREATE TRIGGER vr_v2_parameter_insert BEFORE INSERT ON vessel_risk_parameter_configs FOR EACH ROW
BEGIN
 IF (SELECT status FROM vessel_risk_config_versions WHERE id=NEW.version_id) <> 'DRAFT' OR NEW.readiness_status <> 'BLOCKED' OR NEW.readiness_evidence_json IS NOT NULL OR NEW.source_policy_json <> '{}' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid parameter insertion';
 END IF;
END//
CREATE TRIGGER vr_v2_parameter_update BEFORE UPDATE ON vessel_risk_parameter_configs FOR EACH ROW
BEGIN
 IF (SELECT status FROM vessel_risk_config_versions WHERE id=OLD.version_id) <> 'DRAFT' OR NEW.version_id <> OLD.version_id OR NEW.parameter_code <> OLD.parameter_code OR NEW.readiness_status <> 'BLOCKED' OR NEW.readiness_evidence_json IS NOT NULL OR NEW.source_policy_json <> '{}' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable parameter or source readiness';
 END IF;
END//
CREATE TRIGGER vr_v2_parameter_delete BEFORE DELETE ON vessel_risk_parameter_configs FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Parameter deletion prohibited'; END//
CREATE TRIGGER vr_v2_audit_update BEFORE UPDATE ON vessel_risk_config_audit_details FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit detail is append-only'; END//
CREATE TRIGGER vr_v2_audit_delete BEFORE DELETE ON vessel_risk_config_audit_details FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit detail is append-only'; END//
CREATE TRIGGER vr_v2_master_delete BEFORE DELETE ON vessel_risk_configurations FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Configuration master deletion prohibited'; END//
CREATE TRIGGER vr_v2_assessment_update BEFORE UPDATE ON vessel_risk_assessments FOR EACH ROW
BEGIN
 IF BINARY OLD.assessment_version = BINARY 'VESSEL_WEIGHTED_V2' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='V2 assessment is append-only';
 END IF;
END//
CREATE TRIGGER vr_v2_assessment_delete BEFORE DELETE ON vessel_risk_assessments FOR EACH ROW
BEGIN
 IF BINARY OLD.assessment_version = BINARY 'VESSEL_WEIGHTED_V2' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='V2 assessment is append-only';
 END IF;
END//
CREATE TRIGGER vr_v2_assessment_parameter_update BEFORE UPDATE ON vessel_risk_assessment_parameters FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Assessment parameter is append-only'; END//
CREATE TRIGGER vr_v2_assessment_parameter_delete BEFORE DELETE ON vessel_risk_assessment_parameters FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Assessment parameter is append-only'; END//
CREATE TRIGGER vr_v2_audit_header_update BEFORE UPDATE ON audit_logs FOR EACH ROW
BEGIN
 IF LEFT(OLD.action,3) = 'VR_' OR LEFT(OLD.action,15) = 'VESSEL_RISK_V2_'
    OR LEFT(NEW.action,3) = 'VR_' OR LEFT(NEW.action,15) = 'VESSEL_RISK_V2_' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='V2 audit header is append-only';
 END IF;
END//
CREATE TRIGGER vr_v2_audit_header_delete BEFORE DELETE ON audit_logs FOR EACH ROW
BEGIN
 IF LEFT(OLD.action,3) = 'VR_' OR LEFT(OLD.action,15) = 'VESSEL_RISK_V2_' THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='V2 audit header is append-only';
 END IF;
END//
CREATE TRIGGER vr_v2_evidence_insert BEFORE INSERT ON vessel_risk_evidence FOR EACH ROW
BEGIN
 IF BINARY NEW.kind NOT IN (BINARY 'SOURCE_REVISION', BINARY 'COVERAGE',
     BINARY 'DETENTION_STATE', BINARY 'LICENSE_STATE') THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid evidence kind';
 END IF;
END//
CREATE TRIGGER vr_v2_evidence_update BEFORE UPDATE ON vessel_risk_evidence FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Evidence is append-only'; END//
CREATE TRIGGER vr_v2_evidence_delete BEFORE DELETE ON vessel_risk_evidence FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Evidence is append-only'; END//
DELIMITER ;
