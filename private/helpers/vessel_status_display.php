<?php

function vessel_status_display(array $vessel, array $licenses): array
{
    $today = date('Y-m-d');
    $summary = ['total_count' => count($licenses), 'unexpired_active_count' => 0];
    $hasExpiredActiveLicense = false;
    foreach ($licenses as $license) {
        if ((int) $license['is_active'] !== 1) {
            continue;
        }
        $expiry = $license['expiry_date'];
        if ($expiry !== null && $expiry !== '' && $expiry >= $today) {
            $summary['unexpired_active_count']++;
        } elseif ($expiry !== null && $expiry !== '' && $expiry < $today) {
            $hasExpiredActiveLicense = true;
        }
    }
    $licenseStatus = VesselLicenseStatusService::resolveStatus($summary);
    $reasons = [];
    if ((int) $vessel['manual_deactivated'] === 1) {
        $reasons[] = 'status_manually_deactivated';
    }
    if ((int) $licenseStatus['status'] === 0) {
        $reasons[] = $hasExpiredActiveLicense ? 'status_license_expired' : 'status_no_valid_license';
    }

    return [
        'active' => (int) $vessel['is_active'] === 1,
        'reasons' => $reasons,
    ];
}
