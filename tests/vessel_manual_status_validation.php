<?php

function run_vessel_manual_status_validation(PDO $database, callable $request, string $root): void
{
    $assert = static function (bool $condition, string $message): void {
        if (!$condition) { throw new RuntimeException($message); }
    };
    $state = static function () use ($database): string {
        $rows = [];
        foreach (['vessel_master', 'vessel_licenses', 'vessel_snapshot', 'audit_logs', 'system_notifications'] as $table) {
            $rows[$table] = $database->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetchAll();
        }
        return hash('sha256', serialize($rows));
    };
    $vessels = [];
    for ($index = 0; $index < 31; $index++) {
        vessel_db_seed($database, 'vessel_master', [
            'license_no' => 'MANUAL-LIC-' . $index, 'vessel_name' => 'Manual status vessel ' . $index,
            'registry_id' => 'MANUAL-REG-' . $index, 'flag_country' => 'MYANMAR',
            'is_active' => $index < 28 ? 1 : 0,
        ]);
        $id = (int) $database->lastInsertId();
        $vessels[] = $id;
        if ($index !== 30) {
            vessel_db_seed($database, 'vessel_licenses', [
                'vessel_id' => $id, 'license_no' => 'MANUAL-LIC-' . $index,
                'expiry_date' => $index === 28 ? '2000-01-01' : ($index === 29 ? null : '2099-03-31'),
                'is_active' => 1,
            ]);
        }
    }
    foreach (['foreign', 'deleted'] as $fixture) {
        vessel_db_seed($database, 'vessel_master', [
            'license_no' => 'EXCLUDED-' . $fixture, 'vessel_name' => $fixture, 'registry_id' => 'EXCLUDED-' . $fixture,
            'flag_country' => $fixture === 'foreign' ? 'THAILAND' : 'MYANMAR',
            'deleted_at' => $fixture === 'deleted' ? '2026-01-01 00:00:00' : null,
        ]);
    }
    $database->exec("UPDATE vessel_master SET is_active=1 WHERE id=2");
    $baselineLicenses = $database->query('SELECT * FROM vessel_licenses ORDER BY id')->fetchAll();
    $baselineSnapshots = $database->query('SELECT * FROM vessel_snapshot ORDER BY id')->fetchAll();
    $baselineNotifications = $database->query('SELECT * FROM system_notifications ORDER BY id')->fetchAll();
    $excluded = $database->query("SELECT * FROM vessel_master WHERE flag_country<>'MYANMAR' OR deleted_at IS NOT NULL ORDER BY id")->fetchAll();
    $row = static function (int $id) use ($database): array {
        $query = $database->prepare('SELECT * FROM vessel_master WHERE id=?');
        $query->execute([$id]);
        return $query->fetch();
    };
    $auditCount = static function () use ($database): int {
        return (int) $database->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    };
    $post = static function (string $action, string $scope, int $id = 0): array {
        return ['action' => $action, 'scope' => $scope, 'id' => (string) $id, 'confirmed' => '1'];
    };
    $single = $vessels[0];
    foreach (['admin', 'superuser', 'inspector', 'neighboring', 'executive', 'international'] as $role) {
        foreach (['deactivate', 'reactivate'] as $action) {
            foreach (['single', 'all'] as $scope) {
                $before = $state();
                $response = $request('/vessel/manual_status.php', $role, $post($action, $scope, $single));
                $assert(strpos($response['headers'], '302') !== false && $before === $state(), 'Role bypass: ' . $role . '/' . $action . '/' . $scope);
            }
        }
    }
    foreach (['GET', 'csrf', 'confirmation', 'scope', 'action', 'id'] as $invalid) {
        $input = $post('deactivate', 'single', $single);
        if ($invalid === 'confirmation') { $input['confirmed'] = '0'; }
        if ($invalid === 'scope') { $input['scope'] = 'page'; }
        if ($invalid === 'action') { $input['action'] = 'delete'; }
        if ($invalid === 'id') { $input['id'] = 'bad'; }
        $before = $state();
        $response = $request('/vessel/manual_status.php', 'liaison', $invalid === 'GET' ? [] : $input, null, $invalid !== 'csrf');
        $code = $invalid === 'GET' ? '405' : ($invalid === 'csrf' ? '403' : '422');
        $assert(strpos($response['headers'], $code) !== false && $before === $state(), 'Invalid request accepted: ' . $invalid);
    }
    foreach ($database->query("SELECT id FROM vessel_master WHERE flag_country<>'MYANMAR' OR deleted_at IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $excludedId) {
        $before = $state();
        $response = $request('/vessel/manual_status.php', 'liaison', $post('deactivate', 'single', (int) $excludedId));
        $assert(strpos($response['headers'], '404') !== false && $before === $state(), 'Foreign/deleted Vessel accepted for manual action.');
    }
    foreach (['th', 'en'] as $language) {
        $strings = require $root . '/private/lang/' . $language . '/vessel.php';
        foreach (['liaison', 'admin'] as $role) {
            $page = $request('/vessel/vessel_master.php', $role, [], null, true, $language);
            $assert(strpos($page['headers'], '200 OK') !== false, 'List failed: ' . $role);
            $dom = new DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $page['body']);
            $xpath = new DOMXPath($dom);
            $bulk = $xpath->query('//thead//form[input[@name="scope" and @value="all"]]');
            if ($role === 'liaison') {
                $assert($bulk->length === 2, 'Bulk buttons must be in actions header.');
                $assert(strpos($page['body'], 'fa-ban') !== false && strpos($page['body'], 'rotate-ccw') !== false && strpos($page['body'], 'fa-trash') === false, 'Wrong action icons.');
                $assert(strpos($page['body'], $strings['deactivate_all']) !== false && strpos($page['body'], $strings['reactivate_all']) !== false, 'Bulk labels not localized.');
                $assert($xpath->query('//form[contains(@action,"manual_status.php")]/input[@name="confirmed" and @value="0"]')->length > 31, 'Confirmation missing from status forms.');
                $assert(strpos($page['body'], "text: this.dataset.confirm") !== false && strpos($page['body'], 'result.isConfirmed') !== false, 'Confirmation handler missing.');
            } else {
                $assert($bulk->length === 0 && strpos($page['body'], '/vessel/manual_status.php') === false && strpos($page['body'], '/vessel/edit.php') === false && strpos($page['body'], '/vessel/add.php') === false, 'Admin sees management controls.');
            }
        }
    }
    foreach (['edit.php?id=' . $single, 'add.php', 'delete.php'] as $endpoint) {
        $before = $state();
        $response = $request('/vessel/' . $endpoint, 'admin', ['id' => $single, 'owner_name' => 'BYPASS']);
        $assert(strpos($response['headers'], '302') !== false && $before === $state(), 'Admin direct write allowed: ' . $endpoint);
    }
    $assert(strpos($request('/vessel/edit.php?id=' . $single, 'liaison')['headers'], '200 OK') !== false, 'Liaison edit permission lost.');
    $assert(strpos($request('/vessel/edit.php?id=' . $single, 'superuser')['headers'], '302') !== false, 'Superuser edit must be denied.');
    echo "PASS: Liaison/Admin TH/EN UI, header bulk controls, ban/rotate-ccw, confirmation, backend roles/method/CSRF/input validation and Admin view-only\n";

    $before = $auditCount();
    $response = $request('/vessel/manual_status.php', 'liaison', $post('deactivate', 'single', $single));
    $assert(strpos($response['headers'], '302') !== false && (int) $row($single)['manual_deactivated'] === 1 && (int) $row($single)['is_active'] === 0 && $auditCount() === $before + 1, 'Single deactivate failed.');
    $audit = $database->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
    $description = json_decode($audit['description'], true, 512, JSON_THROW_ON_ERROR);
    $assert($audit['action'] === 'VESSEL_UPDATE' && $audit['role'] === 'liaison' && (int) $audit['user_id'] === 3
        && $description['system_generated'] === false && $description['reason'] === 'manual_deactivation'
        && $description['changes']['is_active'] === ['old' => 1, 'new' => 0], 'Manual Audit actor/reason/changes incorrect.');
    $beforeState = $state();
    $request('/vessel/manual_status.php', 'liaison', $post('deactivate', 'single', $single));
    $assert($beforeState === $state(), 'Repeated single deactivate added audit/writes.');
    $request('/vessel/vessel_master.php', 'liaison');
    $request('/vessel/view.php?id=' . $single, 'liaison');
    $assert((int) $row($single)['manual_deactivated'] === 1 && (int) $row($single)['is_active'] === 0, 'List/View reconciliation cleared manual deactivation.');
    $assert($beforeState === $state(), 'Reconciliation repeated manual status Audit.');
    $before = $auditCount();
    $request('/vessel/manual_status.php', 'liaison', $post('reactivate', 'single', $single));
    $assert((int) $row($single)['manual_deactivated'] === 0 && (int) $row($single)['is_active'] === 1 && $auditCount() === $before + 1, 'Single reactivate failed.');
    $beforeState = $state();
    $request('/vessel/manual_status.php', 'liaison', $post('reactivate', 'single', $single));
    $assert($beforeState === $state(), 'Repeated single reactivate added writes/audit.');
    echo "PASS: single Deactivate/Reactivate, real-change-only actor Audit, retry idempotency and reconciliation persistence\n";

    $before = $auditCount();
    $eligibleCount = (int) $database->query("SELECT COUNT(*) FROM vessel_master WHERE deleted_at IS NULL AND flag_country='MYANMAR' AND manual_deactivated=0")->fetchColumn();
    $response = $request('/vessel/manual_status.php?start=0&length=1&search=nomatch', 'liaison', $post('deactivate', 'all', $single));
    $assert(strpos($response['headers'], '302') !== false && $auditCount() === $before + $eligibleCount, 'Bulk deactivate Audit count wrong.');
    $assert((int) $database->query("SELECT COUNT(*) FROM vessel_master WHERE deleted_at IS NULL AND flag_country='MYANMAR' AND (manual_deactivated<>1 OR is_active<>0)")->fetchColumn() === 0, 'Deactivate All only processed selected/page rows.');
    $beforeState = $state();
    $request('/vessel/manual_status.php', 'liaison', $post('deactivate', 'all'));
    $assert($beforeState === $state(), 'Repeated bulk deactivate added writes/audit.');
    $request('/vessel/vessel_master.php', 'liaison');
    $assert($beforeState === $state(), 'Reconciliation cleared bulk manual deactivation.');
    $before = $auditCount();
    $response = $request('/vessel/manual_status.php?length=1', 'liaison', $post('reactivate', 'all'));
    $assert(strpos($response['headers'], '302') !== false && $auditCount() === $before + $eligibleCount, 'Bulk reactivate Audit count wrong.');
    $assert((int) $database->query("SELECT COUNT(*) FROM vessel_master WHERE deleted_at IS NULL AND flag_country='MYANMAR' AND manual_deactivated<>0")->fetchColumn() === 0, 'Reactivate All did not release all manual flags.');
    foreach ($vessels as $index => $id) {
        $assert((int) $row($id)['is_active'] === ($index < 28 ? 1 : 0), 'Reactivation ignored License eligibility.');
    }
    $beforeState = $state();
    $request('/vessel/manual_status.php', 'liaison', $post('reactivate', 'all'));
    $assert($beforeState === $state(), 'Repeated bulk reactivate added writes/audit.');
    echo "PASS: Deactivate All/Reactivate All cover all pages/search; expired/NULL/no License stay Inactive; no License or Vessel deletion\n";

    $beforeState = $state();
    $database->exec("CREATE TRIGGER test_manual_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW
        BEGIN IF NEW.record_id = " . $vessels[1] . " THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic manual Audit failure'; END IF; END");
    $response = $request('/vessel/manual_status.php', 'liaison', $post('deactivate', 'all'));
    $database->exec('DROP TRIGGER test_manual_audit_failure');
    $assert(strpos($response['headers'], '500') !== false && $beforeState === $state(), 'Bulk failure was not rolled back.');
    $response = $request('/vessel/delete.php', 'liaison', ['id' => $single]);
    $assert(strpos($response['headers'], '410') !== false && $beforeState === $state(), 'Legacy delete still deletes vessels.');
    $assert($baselineLicenses === $database->query('SELECT * FROM vessel_licenses ORDER BY id')->fetchAll(), 'Manual actions changed License records.');
    $assert($baselineSnapshots === $database->query('SELECT * FROM vessel_snapshot ORDER BY id')->fetchAll(), 'Manual actions changed historical snapshots.');
    $assert($baselineNotifications === $database->query('SELECT * FROM system_notifications ORDER BY id')->fetchAll(), 'Manual actions changed Notifications.');
    $assert($excluded === $database->query("SELECT * FROM vessel_master WHERE flag_country<>'MYANMAR' OR deleted_at IS NOT NULL ORDER BY id")->fetchAll(), 'Actions changed foreign/deleted vessels.');
    echo "PASS: atomic Audit failure rollback; retired delete endpoint; License/history/Notification and excluded Vessel fingerprints unchanged\n";
}
