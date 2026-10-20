CREATE TABLE data_correction_message_attachments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    data_correction_message_id INT(11) NOT NULL,
    original_file_name VARCHAR(255) NOT NULL,
    stored_file_name VARCHAR(80) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    uploaded_by BIGINT(20) NOT NULL,
    uploaded_ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_data_correction_attachment_file (stored_file_name),
    KEY idx_data_correction_attachment_request (data_correction_message_id,id),
    KEY idx_data_correction_attachment_hash (data_correction_message_id,sha256),
    CONSTRAINT fk_data_correction_attachment_request FOREIGN KEY (data_correction_message_id) REFERENCES data_correction_messages(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_data_correction_attachment_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT ck_data_correction_attachment_size CHECK (file_size > 0 AND file_size <= 10485760)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;