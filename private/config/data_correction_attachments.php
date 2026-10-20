<?php

return [
    // The .env loader snapshots these per request; process environment can change across Apache threads.
    'enabled' => ($_ENV['URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED'] ?? getenv('URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED')) === '1',
    'root' => $_ENV['URANS_DATA_CORRECTION_ATTACHMENT_ROOT'] ?? (getenv('URANS_DATA_CORRECTION_ATTACHMENT_ROOT') ?: ''),
    'max_file_bytes' => 10 * 1024 * 1024,
    'allowed_mime_types' => [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
    ],
];
