<?php

require_once dirname(__DIR__) . '/private/initialize.php';

global $database;

function pps_mapping_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$editPage = file_get_contents(dirname(__DIR__) . '/public/pps_vessel_mapping/edit.php');
pps_mapping_assert(is_string($editPage), 'Unable to read mapping edit page.');

$database->beginTransaction();

try {
    $vessels = $database->query(
        'SELECT id FROM vessel_master WHERE deleted_at IS NULL AND is_active = 1 ORDER BY id LIMIT 2'
    )->fetchAll(PDO::FETCH_COLUMN);
    pps_mapping_assert(count($vessels) >= 2, 'Test requires at least two active vessel records.');

    $user = $database->query(
        "SELECT id, username, role FROM users
         WHERE role IN ('superuser', 'admin', 'liaison')
         ORDER BY id LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);
    pps_mapping_assert(is_array($user), 'Test requires an authorized user record.');

    $mapping = $database->query(
        'SELECT mapping_id, vessel_id, match_method, confidence_score, verified_by,
            verified_at, updated_at, source_vessel_name, source_registration_no
         FROM pps_vessel_mapping
         ORDER BY mapping_id DESC
         LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);
    pps_mapping_assert(is_array($mapping), 'Test requires at least one PPS mapping record.');

    $oldVesselId = $mapping['vessel_id'] !== null ? (int) $mapping['vessel_id'] : null;
    $newVesselId = (int) $vessels[0];
    if ($oldVesselId === $newVesselId) {
        $newVesselId = (int) $vessels[1];
    }

    $testReason = 'Automated validation: correcting an incorrect vessel match ' . bin2hex(random_bytes(6));

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = (string) $user['username'];
    $_SESSION['role'] = (string) $user['role'];

    $result = PpsVesselMappingService::changeMapping(
        $database,
        (int) $mapping['mapping_id'],
        $newVesselId,
        (int) $user['id'],
        $testReason
    );

    $updated = $database->prepare(
        'SELECT vessel_id, match_method, confidence_score, verified_by, verified_at,
                source_vessel_name, source_registration_no
         FROM pps_vessel_mapping WHERE mapping_id = :mapping_id'
    );
    $updated->execute([':mapping_id' => (int) $mapping['mapping_id']]);
    $updatedMapping = $updated->fetch(PDO::FETCH_ASSOC);

    pps_mapping_assert($result['old_vessel_id'] === $oldVesselId, 'Old vessel ID was not returned correctly.');
    pps_mapping_assert($result['new_vessel_id'] === $newVesselId, 'New vessel ID was not returned correctly.');
    pps_mapping_assert((int) $updatedMapping['vessel_id'] === $newVesselId, 'Valid vessel reassignment failed.');
    pps_mapping_assert($updatedMapping['match_method'] === 'MANUAL', 'Manual match method was not saved.');
    pps_mapping_assert((float) $updatedMapping['confidence_score'] === 100.00, 'Manual verification score was not saved.');
    pps_mapping_assert((int) $updatedMapping['verified_by'] === (int) $user['id'], 'Verifier was not saved.');
    pps_mapping_assert(!empty($updatedMapping['verified_at']), 'Verification timestamp was not saved.');
    pps_mapping_assert(
        $updatedMapping['source_vessel_name'] === $mapping['source_vessel_name']
        && $updatedMapping['source_registration_no'] === $mapping['source_registration_no'],
        'PPS source fields changed during reassignment.'
    );
    echo "PASS: change mapping to an existing vessel; preserve PPS source fields\n";

    $audit = $database->prepare(
        "SELECT user_id, created_at, description FROM audit_logs
         WHERE action = 'PPS_VESSEL_MAPPING_CHANGE'
           AND target_table = 'pps_vessel_mapping'
           AND record_id = :record_id
           AND description LIKE :vessel_change
           AND description LIKE :reason"
    );
    $audit->execute([
        ':record_id' => (int) $mapping['mapping_id'],
        ':vessel_change' => '%vessel_id ' . ($oldVesselId === null ? 'NULL' : $oldVesselId) . ' -> ' . $newVesselId . '%',
        ':reason' => '%' . $testReason . '%',
    ]);
    $auditRecord = $audit->fetch(PDO::FETCH_ASSOC);
    pps_mapping_assert(
        is_array($auditRecord)
        && (int) $auditRecord['user_id'] === (int) $user['id']
        && !empty($auditRecord['created_at'])
        && strpos($auditRecord['description'], $testReason) !== false,
        'Audit log does not contain the actor, timestamp, old/new IDs, and reason.'
    );
    echo "PASS: audit log records actor, timestamp, old/new vessel IDs, and reason\n";

    $invalidVesselRejected = false;
    try {
        PpsVesselMappingService::changeMapping(
            $database,
            (int) $mapping['mapping_id'],
            PHP_INT_MAX,
            (int) $user['id'],
            'This target must not exist'
        );
    } catch (DomainException $e) {
        $invalidVesselRejected = $e->getMessage() === 'vessel_not_found';
    }
    pps_mapping_assert($invalidVesselRejected, 'A nonexistent vessel ID was not rejected.');
    echo "PASS: reject a nonexistent vessel ID\n";

    pps_mapping_assert(
        strpos($editPage, "require_roles(['superuser', 'admin', 'liaison'])") !== false
        && strpos($editPage, 'if (!csrf_verify())') !== false,
        'Role authorization or CSRF validation is missing from the endpoint.'
    );

    $previousPost = $_POST;
    $_SESSION[CSRF_TOKEN_NAME] = str_repeat('a', 64);
    $_POST = [];
    $missingTokenRejected = !csrf_verify();
    $_POST[CSRF_TOKEN_NAME] = str_repeat('b', 64);
    $invalidTokenRejected = !csrf_verify();
    $_POST[CSRF_TOKEN_NAME] = $_SESSION[CSRF_TOKEN_NAME];
    $validTokenAccepted = csrf_verify();
    $_POST = $previousPost;

    pps_mapping_assert(
        $missingTokenRejected && $invalidTokenRejected && $validTokenAccepted,
        'CSRF validation did not reject missing/invalid tokens and accept the matching token.'
    );
    echo "PASS: role guard is present; CSRF rejects missing/invalid tokens and accepts valid token\n";

    $mappingEvent = $database->prepare(
        "SELECT COUNT(*) FROM system_notification_events
         WHERE event_code = 'PPS_VESSEL_MAPPING_CHANGE'"
    );
    $mappingEvent->execute();
    pps_mapping_assert((int) $mappingEvent->fetchColumn() === 0, 'Unexpected PPS mapping notification event policy exists.');

    $notificationsBefore = $database->query(
        "SELECT COUNT(*) FROM system_notifications WHERE event_code = 'PPS_VESSEL_MAPPING_CHANGE'"
    )->fetchColumn();
    $dispatchResult = NotificationService::dispatch('PPS_VESSEL_MAPPING_CHANGE', [
        'actor_id' => (int) $user['id'],
        'message' => 'Automated mapping event policy check',
    ]);
    $notificationsAfter = $database->query(
        "SELECT COUNT(*) FROM system_notifications WHERE event_code = 'PPS_VESSEL_MAPPING_CHANGE'"
    )->fetchColumn();
    pps_mapping_assert(
        $dispatchResult === false && (int) $notificationsAfter === (int) $notificationsBefore,
        'NotificationService created a mapping notification without an event policy.'
    );
    echo "PASS: no mapping event policy; dispatch creates no notification\n";

    pps_mapping_assert(
        strpos($editPage, '$action === ' . "'confirm_name_exact'") !== false
        && strpos($editPage, "AND confidence_score = 90.00") !== false
        && strpos($editPage, 'confidence_score = 100.00') !== false,
        'NAME_EXACT confirmation conditions or 90-to-100 update changed.'
    );
    echo "PASS: NAME_EXACT confirmation retains the 90-to-100 rule\n";
} finally {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
}

$persistedMappingStmt = $database->prepare(
    'SELECT vessel_id, match_method, confidence_score, verified_by, verified_at, updated_at,
            source_vessel_name, source_registration_no
     FROM pps_vessel_mapping WHERE mapping_id = :mapping_id'
);
$persistedMappingStmt->execute([':mapping_id' => (int) $mapping['mapping_id']]);
$persistedMapping = $persistedMappingStmt->fetch(PDO::FETCH_ASSOC);
foreach (array_keys($persistedMapping) as $field) {
    pps_mapping_assert($persistedMapping[$field] === $mapping[$field], 'Rollback did not restore mapping field: ' . $field);
}

$persistedAuditStmt = $database->prepare(
    "SELECT COUNT(*) FROM audit_logs
     WHERE action = 'PPS_VESSEL_MAPPING_CHANGE'
       AND target_table = 'pps_vessel_mapping'
       AND record_id = :record_id
       AND description LIKE :reason"
);
$persistedAuditStmt->execute([
    ':record_id' => (int) $mapping['mapping_id'],
    ':reason' => '%' . $testReason . '%',
]);
pps_mapping_assert((int) $persistedAuditStmt->fetchColumn() === 0, 'Audit log persisted after mapping transaction rollback.');
echo "PASS: rollback restores mapping and removes its audit row\n";