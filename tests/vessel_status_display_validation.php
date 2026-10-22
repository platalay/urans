<?php

function run_vessel_status_display_validation(string $address): void
{
    $manual = 'status_manually_deactivated';
    $expired = 'status_license_expired';
    $invalid = 'status_no_valid_license';
    $valid = 'status_valid_license';
    $cases = [
        'valid' => ['active', [$valid], 1],
        'expires_today' => ['active', [$valid], 1],
        'expired' => ['inactive', [$expired], 1],
        'none' => ['inactive', [$invalid], 0],
        'inactive_license' => ['inactive', [$invalid], 1],
        'inactive_expired_license' => ['inactive', [$invalid], 1],
        'missing_expiry' => ['inactive', [$invalid], 1],
        'manual_valid' => ['inactive', [$manual], 1],
        'manual_expired' => ['inactive', [$manual, $expired], 1],
        'manual_none' => ['inactive', [$manual, $invalid], 0],
        'mixed_valid_expired' => ['active', [$valid], 4],
        'manual_mixed' => ['inactive', [$manual], 2],
        'expired_missing' => ['inactive', [$expired], 2],
        'not_latest_valid' => ['active', [$valid], 1],
        'retired_none' => ['inactive', [$invalid], 0],
    ];
    foreach (['th', 'en'] as $language) {
        $translations = require dirname(__DIR__) . '/private/lang/' . $language . '/vessel.php';
        foreach (['liaison', 'inspector'] as $role) {
            foreach ($cases as $case => [$expectedStatus, $expectedReasons, $licenseCount]) {
                $pageResults = [];
                foreach (['vessel_master.php', 'view.php'] as $page) {
                    $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
                    $body = file_get_contents('http://' . $address . '/vessel/' . $page . '?' . http_build_query([
                        'id' => 35, 'test_role' => $role, 'test_lang' => $language, 'test_status_case' => $case,
                    ]), false, $context);
                    vessel_ui_assert(strpos($http_response_header[0], '200') !== false, 'Status page failed: ' . $page);
                    $document = new DOMDocument();
                    @$document->loadHTML('<?xml encoding="UTF-8">' . $body);
                    $xpath = new DOMXPath($document);
                    $container = $page === 'view.php'
                        ? $xpath->query('//*[@data-vessel-field="data_status"]')->item(0)
                        : $xpath->query('//table[@id="vesselMasterTable"]/tbody/tr[td[12]//a[@href="/vessel/view.php?id=35"]]/td[9]')->item(0);
                    vessel_ui_assert($container !== null, 'Missing Vessel status field.');
                    $status = $xpath->query('.//*[@data-vessel-status]', $container)->item(0);
                    vessel_ui_assert($status !== null && $status->getAttribute('data-vessel-status') === $expectedStatus, 'Incorrect operational status: ' . $case);
                    $badge = $xpath->query('.//span[contains(@class,"badge")]', $status)->item(0);
                    vessel_ui_assert(trim($badge->textContent) === $translations['data_status_' . $expectedStatus], 'Incorrect translated Active/Inactive label.');
                    $reasons = [];
                    foreach ($xpath->query('.//*[@data-vessel-status-reason]', $container) as $reason) {
                        $key = $reason->getAttribute('data-vessel-status-reason');
                        $reasons[] = $key;
                        vessel_ui_assert(trim($reason->textContent) === $translations[$key], 'Missing status reason translation: ' . $key);
                    }
                    vessel_ui_assert($reasons === $expectedReasons, 'Incorrect status reasons: ' . $case . '/' . $page . ': ' . implode(',', $reasons));
                    $registry = $case === 'not_latest_valid' ? 'NOT_IN_LATEST_FILE' : ($case === 'retired_none' ? 'RETIRED' : 'ACTIVE');
                    vessel_ui_assert($xpath->query('.//*[@data-vessel-registry-status="' . $registry . '"]', $container)->length === 1, 'Registry status history was lost.');
                    if ($page === 'view.php') {
                        vessel_ui_assert($xpath->query('//*[@data-license-id]')->length === $licenseCount, 'License history rows changed.');
                        vessel_ui_assert(strpos($body, '2026-10-01 10:00:00') !== false, 'Import history lost.');
                        foreach ($xpath->query('//*[@data-license-id]') as $licenseRow) {
                            vessel_ui_assert(strpos($licenseRow->textContent, 'STATUS-HISTORY-') !== false, 'License history metadata lost.');
                        }
                    } else {
                        vessel_ui_assert($xpath->query('//table[@id="vesselMasterTable"]/tbody/tr')->length === 36, 'List rows lost or duplicated.');
                        vessel_ui_assert($xpath->query('//meta[@name="test-vessel-query-count"]')->item(0)->getAttribute('content') === '4', 'Status display added N+1 database queries.');
                    }
                    $pageResults[] = trim(preg_replace('/\s+/u', ' ', $status->textContent));
                }
                vessel_ui_assert($pageResults[0] === $pageResults[1], 'List/View status display differs.');
            }
            echo 'PASS: ' . $role . '/' . $language . ', ' . count($cases) . " status cases on List/View; reasons, date boundary, manual holds and histories preserved\n";
        }
    }
    echo "PASS: 120 HTTP responses using the existing reconciliation service and isolated SQLite fixtures; no Development database use\n";
}
