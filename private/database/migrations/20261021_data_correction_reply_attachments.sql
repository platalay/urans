ALTER TABLE data_correction_message_attachments
    ADD COLUMN attachment_type VARCHAR(10) NOT NULL DEFAULT 'REQUEST';
