<?php

function run_vessel_import_whitespace_validation(PDO $test, callable $import, callable $request): void
{
    $seedVessel = static function (array $values) use ($test): int {
        vessel_db_seed($test, 'vessel_master', $values + [
            'owner_name' => 'Whitespace test owner',
            'vessel_type' => 'Carrier',
            'flag_country' => 'MYANMAR',
            'length_m' => '30',
            'width_m' => '5',
            'gross_tonnage_gt' => '100',
            'source_system' => 'MYANMAR_REGISTRY',
            'data_status' => 'ACTIVE',
        ]);

        return (int) $test->lastInsertId();
    };
    $importRow = static function (string $name, string $license, string $registry): array {
        return ['', $name, 'Whitespace test owner', $license, 'MYANMAR', 'Carrier', $registry, '30', '5', '100'];
    };
    $master = static function (int $id) use ($test): array {
        $statement = $test->prepare('SELECT * FROM vessel_master WHERE id=?');
        $statement->execute([$id]);
        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    };

    $legacyVesselId = $seedVessel([
        'vessel_name' => 'SEA  STAR',
        'registry_id' => 'SEA   REG',
        'license_no' => '000  712',
    ]);
    vessel_db_seed($test, 'vessel_licenses', [
        'vessel_id' => $legacyVesselId,
        'license_no' => '000  712',
        'source_system' => 'MYANMAR_REGISTRY',
        'is_active' => 1,
    ]);
    $snapshot = $import([$importRow("SEA\t STAR", "000\u{00A0} 712", "SEA\u{2003} REG")]);
    $normalizedMaster = $master($legacyVesselId);
    $normalizedLicense = $test->query('SELECT license_no FROM vessel_licenses WHERE vessel_id=' . $legacyVesselId)->fetchColumn();
    $rawPayload = json_decode($snapshot['raw_payload_json'], true);
    vessel_db_assert(
        $snapshot['vessel_action'] === 'UPDATED'
        && $snapshot['license_action'] === 'EXISTING_UPDATED'
        && $normalizedMaster['vessel_name'] === 'SEA STAR'
        && $normalizedMaster['registry_id'] === 'SEA REG'
        && $normalizedMaster['license_no'] === '000 712'
        && $normalizedLicense === '000 712'
        && $rawPayload['vessel_name'] === "SEA\t STAR"
        && $rawPayload['registry_id'] === "SEA\u{2003} REG"
        && $rawPayload['license_no'] === "000\u{00A0} 712",
        'Legacy whitespace was not normalized or raw snapshot evidence changed.'
    );
    $snapshot = $import([$importRow('SEA STAR', '000 712', 'SEA REG')]);
    vessel_db_assert($snapshot['vessel_action'] === 'MATCHED', 'Canonical reimport should be MATCHED.');
    $snapshot = $import([$importRow('SEA  STAR', '000   712', 'SEA   REG')]);
    $normalizedMaster = $master($legacyVesselId);
    $normalizedLicense = $test->query('SELECT license_no FROM vessel_licenses WHERE vessel_id=' . $legacyVesselId)->fetchColumn();
    vessel_db_assert(
        $snapshot['vessel_action'] === 'MATCHED'
        && $snapshot['license_action'] === 'EXISTING_UPDATED'
        && $normalizedMaster['vessel_name'] === 'SEA STAR'
        && $normalizedMaster['registry_id'] === 'SEA REG'
        && $normalizedMaster['license_no'] === '000 712'
        && $normalizedLicense === '000 712',
        'Multiple input spaces changed the canonical stored identifiers.'
    );
    $snapshot = $import([$importRow('Sea Star', '000 712', 'sea reg')]);
    $normalizedMaster = $master($legacyVesselId);
    vessel_db_assert(
        $snapshot['vessel_action'] === 'UPDATED'
        && (int) $snapshot['vessel_id'] === $legacyVesselId
        && $normalizedMaster['vessel_name'] === 'Sea Star'
        && $normalizedMaster['registry_id'] === 'sea reg'
        && (int) $test->query('SELECT COUNT(*) FROM vessel_master WHERE id=' . $legacyVesselId)->fetchColumn() === 1,
        'Case-insensitive registry matching changed or discarded input letter case.'
    );
    $accentVesselId = $seedVessel([
        'vessel_name' => "Caf\u{00E9} Ship",
        'registry_id' => 'ACCENT-REG',
        'license_no' => 'ACCENT-LIC',
    ]);
    $snapshot = $import([$importRow('CAFE SHIP', 'ACCENT-LIC', 'ACCENT-REG')]);
    vessel_db_assert(
        $snapshot['vessel_action'] === 'UPDATED'
        && (int) $snapshot['vessel_id'] === $accentVesselId
        && $master($accentVesselId)['vessel_name'] === 'CAFE SHIP',
        'Registry identity matching diverged from the existing accent-insensitive database collation.'
    );

    $snapshot = $import([$importRow("NEW\t  VESSEL", "000\u{202F} 019", "NEW\u{3000} REG")]);
    $insertedMaster = $master((int) $snapshot['vessel_id']);
    $insertedLicense = $test->query('SELECT license_no FROM vessel_licenses WHERE vessel_id=' . (int) $snapshot['vessel_id'])->fetchColumn();
    vessel_db_assert(
        $snapshot['vessel_action'] === 'INSERTED'
        && $snapshot['license_action'] === 'INSERTED'
        && $insertedMaster['vessel_name'] === 'NEW VESSEL'
        && $insertedMaster['registry_id'] === 'NEW REG'
        && $insertedMaster['license_no'] === '000 019'
        && $insertedLicense === '000 019',
        'New whitespace-formatted identifiers were not stored canonically.'
    );

    $duplicateRegistryA = $seedVessel([
        'vessel_name' => 'Registry duplicate A',
        'registry_id' => 'DUP  REG',
        'license_no' => 'DUP-REG-LIC-A',
    ]);
    $duplicateRegistryB = $seedVessel([
        'vessel_name' => 'Registry duplicate B',
        'registry_id' => "DUP\tREG",
        'license_no' => 'DUP-REG-LIC-B',
    ]);
    $snapshot = $import([$importRow('Third registry vessel', 'DUPLICATE-LIC-NEW', "DUP\u{00A0} REG")]);
    vessel_db_assert(
        $snapshot['conflict_type'] === 'REGISTRY_CONFLICT'
        && $snapshot['vessel_action'] === 'CONFLICT'
        && $snapshot['vessel_id'] === null
        && $master($duplicateRegistryA)['vessel_name'] === 'Registry duplicate A'
        && $master($duplicateRegistryB)['vessel_name'] === 'Registry duplicate B',
        'Normalized duplicate registries were not held as a conflict.'
    );

    $duplicateNameA = $seedVessel([
        'vessel_name' => 'AMBIG  SHIP',
        'registry_id' => 'AMBIG-REG-A',
        'license_no' => 'AMBIG-LIC-A',
    ]);
    $duplicateNameB = $seedVessel([
        'vessel_name' => "AMBIG\tSHIP",
        'registry_id' => 'AMBIG-REG-B',
        'license_no' => 'AMBIG-LIC-B',
    ]);
    $snapshot = $import([$importRow('AMBIG SHIP', 'AMBIG-LIC-NEW', 'AMBIG-NEW-REG')]);
    vessel_db_assert(
        $snapshot['vessel_action'] === 'INSERTED'
        && (int) $snapshot['vessel_id'] !== $duplicateNameA
        && (int) $snapshot['vessel_id'] !== $duplicateNameB
        && $master($duplicateNameA)['vessel_name'] === 'AMBIG  SHIP'
        && $master($duplicateNameB)['vessel_name'] === "AMBIG\tSHIP",
        'Duplicate names were used for matching despite the registry identity rule.'
    );

    $licenseTargetId = $seedVessel([
        'vessel_name' => 'License target',
        'registry_id' => 'LICENSE-TARGET-REG',
        'license_no' => 'LICENSE-TARGET-MASTER',
    ]);
    $licenseOwnerId = $seedVessel([
        'vessel_name' => 'License owner',
        'registry_id' => 'LICENSE-OWNER-REG',
        'license_no' => 'OTHER-LIC',
    ]);
    vessel_db_seed($test, 'vessel_licenses', [
        'vessel_id' => $licenseOwnerId,
        'license_no' => 'LIC  900',
        'source_system' => 'MYANMAR_REGISTRY',
        'is_active' => 1,
    ]);
    $licenseTargetBefore = $master($licenseTargetId);
    $snapshot = $import([$importRow('Changed target name', "LIC\t900", 'LICENSE-TARGET-REG')]);
    $normalizedLicenseCount = $test->prepare('SELECT COUNT(*) FROM vessel_licenses WHERE license_no=?');
    $normalizedLicenseCount->execute(['LIC 900']);
    vessel_db_assert(
        $snapshot['conflict_type'] === 'LICENSE_MASTER_CONFLICT'
        && $snapshot['vessel_action'] === 'CONFLICT'
        && $snapshot['license_action'] === 'NOT_PROCESSED'
        && $snapshot['vessel_id'] === null
        && $master($licenseTargetId) === $licenseTargetBefore
        && (int) $normalizedLicenseCount->fetchColumn() === 0,
        'License collision moved or updated a license/vessel.'
    );

    $duplicateLicenseVesselId = $seedVessel([
        'vessel_name' => 'Duplicate license target',
        'registry_id' => 'DUPLICATE-LICENSE-REG',
        'license_no' => 'DUPLICATE-LICENSE-MASTER',
    ]);
    foreach (['OWN  DUP', "OWN\tDUP"] as $duplicateLicense) {
        vessel_db_seed($test, 'vessel_licenses', [
            'vessel_id' => $duplicateLicenseVesselId,
            'license_no' => $duplicateLicense,
            'source_system' => 'MYANMAR_REGISTRY',
            'is_active' => 1,
        ]);
    }
    $duplicateLicenseMasterBefore = $master($duplicateLicenseVesselId);
    $snapshot = $import([$importRow('Changed duplicate target', 'OWN DUP', 'DUPLICATE-LICENSE-REG')]);
    vessel_db_assert(
        $snapshot['conflict_type'] === 'LICENSE_MASTER_CONFLICT'
        && $snapshot['vessel_action'] === 'CONFLICT'
        && $snapshot['license_action'] === 'NOT_PROCESSED'
        && $master($duplicateLicenseVesselId) === $duplicateLicenseMasterBefore,
        'Multiple normalized licenses on the same vessel were auto-selected.'
    );

    $rollbackVesselId = $seedVessel([
        'vessel_name' => 'ROLL  SHIP',
        'registry_id' => 'ROLL-REG',
        'license_no' => 'ROLL  001',
    ]);
    vessel_db_seed($test, 'vessel_licenses', [
        'vessel_id' => $rollbackVesselId,
        'license_no' => 'ROLL  001',
        'source_system' => 'MYANMAR_REGISTRY',
        'is_active' => 1,
    ]);
    $rollbackMasterBefore = $master($rollbackVesselId);
    $rollbackLicenseBefore = $test->query('SELECT * FROM vessel_licenses WHERE vessel_id=' . $rollbackVesselId)->fetchAll(PDO::FETCH_ASSOC);
    $batchCountBefore = (int) $test->query('SELECT COUNT(*) FROM etl_import_batches')->fetchColumn();
    $test->exec("CREATE TRIGGER test_import_whitespace_license_failure BEFORE UPDATE ON vessel_licenses FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic whitespace rollback'");
    try {
        $request('/vessel/import/process.php', 'liaison', [], vessel_db_xlsx([
            $importRow('ROLL SHIP UPDATED', 'ROLL 001', 'ROLL-REG'),
        ]));
    } finally {
        $test->exec('DROP TRIGGER test_import_whitespace_license_failure');
    }
    vessel_db_assert(
        $master($rollbackVesselId) === $rollbackMasterBefore
        && $test->query('SELECT * FROM vessel_licenses WHERE vessel_id=' . $rollbackVesselId)->fetchAll(PDO::FETCH_ASSOC) === $rollbackLicenseBefore
        && (int) $test->query('SELECT COUNT(*) FROM etl_import_batches')->fetchColumn() === $batchCountBefore,
        'License update failure did not roll back the normalized master update and import batch.'
    );

    echo "PASS: Vessel Import whitespace normalization, matching, conflicts, License Actions, evidence preservation and rollback\n";
}
