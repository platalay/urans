<?php

class PpsVesselMappingService
{
    public static function changeMapping(
        PDO $database,
        int $mappingId,
        int $newVesselId,
        int $userId,
        string $reason
    ): array {
        $reason = trim($reason);

        if ($mappingId <= 0 || $newVesselId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('invalid_vessel_id');
        }

        if ($reason === '' || (function_exists('mb_strlen') ? mb_strlen($reason, 'UTF-8') : strlen($reason)) > 500) {
            throw new InvalidArgumentException('mapping_reason_required');
        }

        $ownsTransaction = !$database->inTransaction();

        if ($ownsTransaction) {
            $database->beginTransaction();
        }

        try {
            VesselLicenseStatusService::syncForVessel($database, $newVesselId, 'pps_mapping_change');
            $stmtMapping = $database->prepare(
                'SELECT vessel_id, source_vessel_name, source_registration_no
                 FROM pps_vessel_mapping
                 WHERE mapping_id = :mapping_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmtMapping->execute([':mapping_id' => $mappingId]);
            $mapping = $stmtMapping->fetch(PDO::FETCH_ASSOC);

            if (!$mapping) {
                throw new DomainException('mapping_not_found');
            }

            $stmtVessel = $database->prepare(
                'SELECT id
                 FROM vessel_master
                 WHERE id = :vessel_id
                   AND deleted_at IS NULL
                   AND is_active = 1
                 LIMIT 1'
            );
            $stmtVessel->execute([':vessel_id' => $newVesselId]);

            if (!$stmtVessel->fetchColumn()) {
                throw new DomainException('vessel_not_found');
            }

            $oldVesselId = $mapping['vessel_id'] !== null ? (int) $mapping['vessel_id'] : null;

            if ($oldVesselId === $newVesselId) {
                throw new DomainException('mapping_same_vessel');
            }

            $stmtUpdate = $database->prepare(
                "UPDATE pps_vessel_mapping
                 SET vessel_id = :vessel_id,
                     match_method = 'MANUAL',
                     confidence_score = 100.00,
                     verified_by = :verified_by,
                     verified_at = NOW(),
                     updated_at = NOW()
                 WHERE mapping_id = :mapping_id"
            );
            $stmtUpdate->execute([
                ':vessel_id' => $newVesselId,
                ':verified_by' => $userId,
                ':mapping_id' => $mappingId,
            ]);

            $identity = trim(
                (string) ($mapping['source_vessel_name'] ?? '') . ' ' .
                (string) ($mapping['source_registration_no'] ?? '')
            );
            $oldVesselLabel = $oldVesselId === null ? 'NULL' : (string) $oldVesselId;
            $description = sprintf(
                'PPS vessel mapping changed: %s; vessel_id %s -> %d; reason: %s',
                $identity,
                $oldVesselLabel,
                $newVesselId,
                $reason
            );

            if (!audit_log('PPS_VESSEL_MAPPING_CHANGE', 'pps_vessel_mapping', $mappingId, $description)) {
                throw new RuntimeException('Unable to write vessel mapping audit log.');
            }

            if ($ownsTransaction) {
                $database->commit();
            }

            return [
                'old_vessel_id' => $oldVesselId,
                'new_vessel_id' => $newVesselId,
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $database->inTransaction()) {
                $database->rollBack();
            }

            throw $e;
        }
    }
}