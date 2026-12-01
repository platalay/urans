CREATE TABLE IF NOT EXISTS vessel_risk_assessment_audit_refs (
 audit_log_id INT NOT NULL PRIMARY KEY,
 assessment_id BIGINT UNSIGNED NOT NULL,
 KEY idx_vra_audit_assessment (assessment_id),
 CONSTRAINT fk_vra_audit_header FOREIGN KEY (audit_log_id) REFERENCES audit_logs(id) ON DELETE RESTRICT,
 CONSTRAINT fk_vra_audit_assessment FOREIGN KEY (assessment_id) REFERENCES vessel_risk_assessments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
