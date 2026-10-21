<?php

class VesselLicenseStatusService
{
    public static function syncAll(PDO $database, string $trigger): array
    {
        return self::withinTransaction($database, static function () use ($database, $trigger): array {
            $lockClause = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $statement = $database->query(
                'SELECT id, is_active, manual_deactivated
                 FROM vessel_master
                 WHERE deleted_at IS NULL
                   AND flag_country = \'MYANMAR\'
                 ORDER BY id ASC' . $lockClause
            );
            $vessels = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];

            return self::syncLockedVessels($database, $vessels, $trigger);
        });
    }

    public static function syncForVessel(PDO $database, int $vesselId, string $trigger): array
    {
        return self::syncForVessels($database, [$vesselId], $trigger);
    }

    public static function syncForVessels(PDO $database, array $vesselIds, string $trigger): array
    {
        $vesselIds = array_values(array_unique(array_filter(
            array_map('intval', $vesselIds),
            static function (int $vesselId): bool {
                return $vesselId > 0;
            }
        )));
        sort($vesselIds, SORT_NUMERIC);

        if ($vesselIds === []) {
            return ['updated' => 0];
        }

        return self::withinTransaction($database, static function () use ($database, $vesselIds, $trigger): array {
            $placeholders = implode(',', array_fill(0, count($vesselIds), '?'));
            $lockClause = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $statement = $database->prepare(
                'SELECT id, is_active, manual_deactivated
                 FROM vessel_master
                 WHERE id IN (' . $placeholders . ')
                   AND deleted_at IS NULL
                   AND flag_country = \'MYANMAR\'
                 ORDER BY id ASC' . $lockClause
            );
            $statement->execute($vesselIds);

            return self::syncLockedVessels($database, $statement->fetchAll(PDO::FETCH_ASSOC) ?: [], $trigger);
        });
    }

    public static function hasActiveLicenseWithValidExpiry(PDO $database, int $vesselId, bool $forUpdate = false): bool
    {
        if ($vesselId <= 0) {
            return false;
        }

        $lockClause = $forUpdate && $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? ' FOR UPDATE'
            : '';
        $vessel = $database->prepare(
            'SELECT id, flag_country, is_active, manual_deactivated
             FROM vessel_master
             WHERE id = :vessel_id
               AND deleted_at IS NULL
               AND flag_country = \'MYANMAR\'
             LIMIT 1' . $lockClause
        );
        $vessel->execute([':vessel_id' => $vesselId]);
        $row = $vessel->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int) $row['is_active'] !== 1 || (int) $row['manual_deactivated'] === 1) {
            return false;
        }

        $license = $database->prepare(
            'SELECT id
             FROM vessel_licenses
             WHERE vessel_id = :vessel_id
               AND is_active = 1
               AND expiry_date >= :current_date
             ORDER BY id ASC
             LIMIT 1' . $lockClause
        );
        $license->execute([
            ':vessel_id' => $vesselId,
            ':current_date' => date('Y-m-d'),
        ]);

        return $license->fetchColumn() !== false;
    }

    public static function resolveStatus(array $licenseSummary): array
    {
        $total = (int) ($licenseSummary['total_count'] ?? 0);
        $unexpired = (int) ($licenseSummary['unexpired_active_count'] ?? 0);

        if ($total === 0) {
            return ['status' => 0, 'reason' => 'no_license_records'];
        }
        if ($unexpired > 0) {
            return ['status' => 1, 'reason' => 'active_unexpired_license'];
        }

        return ['status' => 0, 'reason' => 'no_active_unexpired_license'];
    }

    public static function setManualDeactivation(PDO $database, bool $deactivated, ?int $vesselId): array
    {
        return self::withinTransaction($database, static function () use ($database, $deactivated, $vesselId): array {
            $lockClause = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $statement = $database->prepare(
                'SELECT id, is_active, manual_deactivated
                 FROM vessel_master
                 WHERE deleted_at IS NULL AND flag_country = \'MYANMAR\''
                . ($vesselId !== null ? ' AND id = :id' : '')
                . ' ORDER BY id ASC' . $lockClause
            );
            $statement->execute($vesselId !== null ? [':id' => $vesselId] : []);
            $vessels = $statement->fetchAll(PDO::FETCH_ASSOC);
            if ($vesselId !== null && $vessels === []) {
                throw new OutOfBoundsException('Vessel not available for manual status management.');
            }
            if ($vessels === []) {
                return ['updated' => 0];
            }
            $summaries = self::licenseSummaries($database, $vessels);
            $now = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'NOW()' : 'CURRENT_TIMESTAMP';
            $update = $database->prepare(
                'UPDATE vessel_master
                 SET manual_deactivated = :manual, is_active = :active, updated_at = ' . $now . '
                 WHERE id = :id AND deleted_at IS NULL'
            );
            $updated = 0;
            foreach ($vessels as $vessel) {
                $id = (int) $vessel['id'];
                $decision = self::resolveStatus($summaries[$id] ?? []);
                $newManual = (int) $deactivated;
                $newActive = $deactivated ? 0 : (int) $decision['status'];
                $changes = [];
                foreach (['manual_deactivated' => $newManual, 'is_active' => $newActive] as $field => $value) {
                    if ((int) $vessel[$field] !== $value) {
                        $changes[$field] = ['old' => (int) $vessel[$field], 'new' => $value];
                    }
                }
                if ($changes === []) {
                    continue;
                }
                $update->execute([':manual' => $newManual, ':active' => $newActive, ':id' => $id]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('Unexpected manual Vessel status update count.');
                }
                $description = json_encode([
                    'system_generated' => false,
                    'trigger' => $vesselId === null ? 'vessel_manual_status_all' : 'vessel_manual_status',
                    'reason' => $deactivated ? 'manual_deactivation' : 'manual_reactivation',
                    'license_reason' => $decision['reason'],
                    'changes' => $changes,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (!Audit::log('VESSEL_UPDATE', 'vessel_master', $id, $description)) {
                    throw new RuntimeException('Unable to write manual Vessel status audit.');
                }
                $updated++;
            }
            return ['updated' => $updated];
        });
    }

    private static function withinTransaction(PDO $database, callable $operation): array
    {
        $ownsTransaction = !$database->inTransaction();
        if ($ownsTransaction) {
            $database->beginTransaction();
        }

        try {
            $result = $operation();
            if ($ownsTransaction) {
                $database->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $database->inTransaction()) {
                $database->rollBack();
            }
            throw $exception;
        }
    }

    private static function syncLockedVessels(PDO $database, array $vessels, string $trigger): array
    {
        if ($vessels === []) {
            return ['updated' => 0];
        }

        $summaries = self::licenseSummaries($database, $vessels);
        $updated = 0;
        $now = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'NOW()' : 'CURRENT_TIMESTAMP';
        foreach ($vessels as $vessel) {
            $vesselId = (int) $vessel['id'];
            $decision = (int) $vessel['manual_deactivated'] === 1
                ? ['status' => 0, 'reason' => 'manual_deactivation']
                : self::resolveStatus($summaries[$vesselId] ?? []);

            $oldStatus = (int) $vessel['is_active'];
            $newStatus = (int) $decision['status'];
            if ($oldStatus === $newStatus) {
                continue;
            }

            $update = $database->prepare(
                'UPDATE vessel_master
                 SET is_active = :new_status, updated_at = ' . $now . '
                 WHERE id = :vessel_id
                   AND is_active = :old_status
                   AND deleted_at IS NULL'
            );
            $update->execute([
                ':new_status' => $newStatus,
                ':vessel_id' => $vesselId,
                ':old_status' => $oldStatus,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Vessel status changed while its row was locked.');
            }

            $description = json_encode([
                'system_generated' => true,
                'trigger' => $trigger,
                'reason' => $decision['reason'],
                'changes' => ['is_active' => ['old' => $oldStatus, 'new' => $newStatus]],
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (!Audit::log('VESSEL_STATUS_AUTO_UPDATE', 'vessel_master', $vesselId, $description)) {
                throw new RuntimeException('Unable to write automatic vessel status audit.');
            }
            $updated++;
        }

        return ['updated' => $updated];
    }

    private static function licenseSummaries(PDO $database, array $vessels): array
    {
        $vesselIds = array_column($vessels, 'id');
        $placeholders = [];
        $parameters = [':current_date' => date('Y-m-d')];
        foreach ($vesselIds as $index => $vesselId) {
            $placeholder = ':vessel_id_' . $index;
            $placeholders[] = $placeholder;
            $parameters[$placeholder] = $vesselId;
        }
        $statement = $database->prepare(
            'SELECT
                vessel_id,
                COUNT(*) AS total_count,
                SUM(CASE WHEN is_active = 1 AND expiry_date >= :current_date THEN 1 ELSE 0 END) AS unexpired_active_count
             FROM vessel_licenses
             WHERE vessel_id IN (' . implode(',', $placeholders) . ')
             GROUP BY vessel_id'
        );
        $statement->execute($parameters);
        $summaries = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $summary) {
            $summaries[(int) $summary['vessel_id']] = $summary;
        }
        return $summaries;
    }
}
