<?php

function run_vessel_edit_validation(PDO $database, callable $request): void
{
    $state = static function () use ($database): array {
        $result = [];
        foreach (['vessel_master', 'vessel_licenses', 'audit_logs', 'system_notifications', 'system_notification_reads'] as $table) {
            $result[$table] = $database->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll();
        }
        return $result;
    };
    $master = static function () use ($database): array {
        return $database->query('SELECT * FROM vessel_master WHERE id=1')->fetch();
    };
    $assertStatus = static function (string $language, int $active) use ($request): void {
        $response = $request('/vessel/edit.php?id=1', 'liaison', [], null, true, $language);
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
        $xpath = new DOMXPath($document);
        $translations = require dirname(__DIR__) . '/private/lang/' . $language . '/vessel.php';
        $display = $xpath->query('//input[@id="vessel_status_display"][@readonly][not(@name)]')->item(0);
        vessel_db_assert($display !== null
            && $display->getAttribute('value') === $translations[$active === 1 ? 'data_status_active' : 'data_status_inactive'],
            'Edit must display current is_active as readonly without a submitted name.');
    };
    foreach (['th', 'en'] as $language) {
        foreach (['deactivate' => 0, 'reactivate' => 1] as $action => $expectedActive) {
            $licensesBefore = $state()['vessel_licenses'];
            $response = $request('/vessel/manual_status.php', 'liaison', [
                'action' => $action, 'scope' => 'single', 'id' => '1', 'confirmed' => '1',
            ]);
            vessel_db_assert(strpos($response['headers'], '302') !== false
                && (int) $master()['is_active'] === $expectedActive
                && $state()['vessel_licenses'] === $licensesBefore, 'Existing manual status action failed.');
            $beforeDisplay = $state();
            $assertStatus($language, $expectedActive);
            vessel_db_assert($state() === $beforeDisplay, 'Opening Edit changed status or Audit.');
        }
        $response = $request('/vessel/edit.php?id=1', 'liaison', [], null, true, $language);
        vessel_db_assert(strpos($response['headers'], '200 OK') !== false, 'Edit page failed.');
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
        $xpath = new DOMXPath($document);
        vessel_db_assert($xpath->query('//form//*[@name="is_active" or @name="manual_deactivated" or @name="data_status"]')->length === 0, 'Status control remains in Edit.');
        vessel_db_assert($xpath->query('//*[@id="vessel_licenses_display"][@aria-readonly="true"]')->length === 1
            && $xpath->query('//form//*[@name="license_no"]')->length === 0, 'License number must remain display-only.');

        foreach ([[1, 0], [0, 0], [0, 1]] as [$active, $manual]) {
            $database->prepare('UPDATE vessel_master SET is_active=?,manual_deactivated=? WHERE id=1')->execute([$active, $manual]);
            $assertStatus($language, $active);
            foreach ([
                ['is_active' => (string) (1 - $active)],
                ['manual_deactivated' => (string) (1 - $manual)],
                ['data_status' => 'RETIRED'],
                ['is_active' => ['1']],
                ['manual_deactivated' => null],
                ['is_active' => ''],
            ] as $forged) {
                // HTTP form encoding omits NULL; submit an empty value instead.
                $forged = array_map(static fn($value) => $value === null ? '' : $value, $forged);
                $before = $state();
                $response = $request('/vessel/edit.php?id=1', 'liaison', $forged + ['owner_name' => 'Must not save'], null, true, $language);
                vessel_db_assert($state() === $before && strpos($response['body'], 'alert-danger') !== false, 'Forged status POST changed data/Audit or lacked an explicit error.');
            }
            $before = $state();
            $previous = $master();
            $owner = 'Edit test ' . $language . ' ' . $active . '/' . $manual;
            $response = $request('/vessel/edit.php?id=1', 'liaison', [
                'owner_name' => $owner, 'vessel_type' => 'Fishing', 'length_m' => '35.50',
                'width_m' => '6.20', 'gross_tonnage_gt' => '120.75',
                'license_no' => 'FORGED-LICENSE', 'registry_id' => 'FORGED-REGISTRY',
            ], null, true, $language);
            $saved = $master();
            vessel_db_assert(strpos($response['headers'], 'Location: /vessel/vessel_master.php') !== false
                && $saved['owner_name'] === $owner && $saved['length_m'] === '35.50'
                && $saved['width_m'] === '6.20' && $saved['gross_tonnage_gt'] === '120.75', 'Normal Edit save failed.');
            foreach (['is_active', 'manual_deactivated', 'data_status', 'license_no', 'registry_id', 'vessel_name', 'flag_country'] as $field) {
                vessel_db_assert($saved[$field] === $previous[$field], 'Normal Edit changed protected field: ' . $field);
            }
            $after = $state();
            vessel_db_assert($before['vessel_licenses'] === $after['vessel_licenses']
                && $before['system_notifications'] === $after['system_notifications']
                && count($after['audit_logs']) === count($before['audit_logs']) + 1, 'License history/Notification/Audit regression.');
            $audit = end($after['audit_logs']);
            $description = json_decode($audit['description'], true, 512, JSON_THROW_ON_ERROR);
            vessel_db_assert($audit['action'] === 'VESSEL_UPDATE' && (int) $audit['user_id'] === 3
                && $description['changes']['owner_name']['old'] === $previous['owner_name']
                && $description['changes']['owner_name']['new'] === $owner, 'Existing actor/before-after Audit changed.');
            $request('/vessel/edit.php?id=1', 'liaison', ['owner_name' => $owner], null, true, $language);
            vessel_db_assert($state() === $after, 'No-op edit changed status or Audit.');
        }
        echo 'PASS: Edit ' . $language . ' UI, 18 forged status requests, three save/status cases, immutable License history and actor Audit' . PHP_EOL;
        echo 'PASS: Edit ' . $language . " readonly is_active display after actual Deactivate/Reactivate; no status field submitted\n";
    }
    $before = $state();
    foreach (['admin', 'superuser', 'inspector', 'neighboring', 'executive', 'international', 'guest'] as $role) {
        $response = $request('/vessel/edit.php?id=1', $role, ['owner_name' => 'Denied']);
        vessel_db_assert(strpos($response['headers'], '302') !== false && $state() === $before, 'Edit role permissions changed: ' . $role);
    }
    $request('/vessel/edit.php?id=1', 'liaison', ['owner_name' => 'No CSRF'], null, false);
    vessel_db_assert($state() === $before, 'Invalid CSRF changed data.');
    $request('/vessel/edit.php?id=1', 'liaison', ['length_m' => 'invalid']);
    vessel_db_assert($state() === $before, 'Invalid dimensions changed data.');
    $database->exec("CREATE TRIGGER edit_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic edit audit failure'");
    $request('/vessel/edit.php?id=1', 'liaison', ['owner_name' => 'Must roll back']);
    vessel_db_assert($state() === $before, 'Audit failure did not roll back Edit.');
    $database->exec('DROP TRIGGER edit_audit_failure');
    echo "PASS: seven-role denials, CSRF, validation and Audit rollback; temporary isolated MySQL schema only\n";
}
