ALTER TABLE data_correction_messages
    ADD COLUMN recipient_role VARCHAR(20) NULL DEFAULT NULL,
    ADD INDEX idx_dcm_recipient_role (recipient_role);
