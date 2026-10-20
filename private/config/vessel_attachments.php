<?php

return [
    'enabled' => defined('APP_ENV') && APP_ENV === 'development' && getenv('URANS_VESSEL_ATTACHMENTS_ENABLED') === '1',
    'root' => getenv('URANS_VESSEL_ATTACHMENT_ROOT') ?: 'D:/URANS_PrivateStorage/vessel_attachments',
    'max_file_bytes' => 10 * 1024 * 1024,
    'allowed_mime_types' => [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
    ],
];