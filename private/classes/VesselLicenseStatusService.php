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

        self::syncForVessel($database, $vesselId, 'vessel_eligibility');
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
               AND manual_deactivated = 0
               AND expiry_date >= :current_date
             ORDER BY id ASC
             LIMIT 1' . $lockClause
        );
        $license->execute([
            ':vessel_id' => $vesselId,
            ':current_date' => self::today(),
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

    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
    }

    public static function resolveLicenseStatus(array $license, ?string $today = null): array
    {
        if ((int) $license['manual_deactivated'] === 1) {
            return ['status' => 0, 'reason' => 'manual_deactivation'];
        }
        if (empty($license['expiry_date'])) {
            return ['status' => 0, 'reason' => 'missing_expiry'];
        }
        return $license['expiry_date'] >= ($today ?? self::today())
            ? ['status' => 1, 'reason' => 'unexpired_license']
            : ['status' => 0, 'reason' => 'expired_license'];
    }

    public static function setLicenseManualDeactivation(PDO $database, int $vesselId, int $licenseId, bool $deactivated): array
    {
        return self::withinTransaction($database, static function () use ($database, $vesselId, $licenseId, $deactivated): array {
            $lock = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $vessel = $database->prepare('SELECT id FROM vessel_master WHERE id = ? AND deleted_at IS NULL' . $lock);
            $vessel->execute([$vesselId]);
            if (!$vessel->fetchColumn()) {
                throw new OutOfBoundsException('Vessel not available for license status management.');
            }
            $statement = $database->prepare('SELECT id, is_active, manual_deactivated, expiry_date FROM vessel_licenses WHERE id = ? AND vessel_id = ?' . $lock);
            $statement->execute([$licenseId, $vesselId]);
            $license = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$license) {
                throw new OutOfBoundsException('License not available for status management.');
            }
            $effective = $license;
            $effective['manual_deactivated'] = (int) $deactivated;
            $decision = self::resolveLicenseStatus($effective);
            $changes = [];
            foreach (['manual_deactivated' => (int) $deactivated, 'is_active' => $decision['status']] as $field => $value) {
                if ((int) $license[$field] !== $value) {
                    $changes[$field] = ['old' => (int) $license[$field], 'new' => $value];
                }
            }
            if ($changes !== []) {
                $update = $database->prepare('UPDATE vessel_licenses SET manual_deactivated = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                $update->execute([(int) $deactivated, $decision['status'], $licenseId]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('Unexpected manual License status update count.');
                }
                if (!Audit::log('VESSEL_UPDATE', 'vessel_licenses', $licenseId, json_encode([
                    'system_generated' => false,
                    'trigger' => 'license_status_change',
                    'vessel_id' => $vesselId,
                    'reason' => $deactivated ? 'manual_deactivation' : 'manual_reactivation',
                    'license_reason' => $decision['reason'],
                    'changes' => $changes,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('Unable to write manual License status audit.');
                }
            }
            return self::syncForVessel($database, $vesselId, 'license_status_change');
        });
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
            $cases = [];
            $descriptions = [];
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
                $cases[] = 'WHEN ' . $id . ' THEN ' . $newActive;
                $descriptions[$id] = json_encode([
                    'system_generated' => false,
                    'trigger' => $vesselId === null ? 'vessel_manual_status_all' : 'vessel_manual_status',
                    'reason' => $deactivated ? 'manual_deactivation' : 'manual_reactivation',
                    'license_reason' => $decision['reason'],
                    'changes' => $changes,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
            if ($cases !== []) {
                $count = $database->exec(
                    'UPDATE vessel_master SET manual_deactivated = ' . (int) $deactivated .
                    ', is_active = CASE id ' . implode(' ', $cases) . ' END, updated_at = CURRENT_TIMESTAMP
                     WHERE id IN (' . implode(',', array_keys($descriptions)) . ') AND deleted_at IS NULL'
                );
                if ($count !== count($descriptions)) {
                    throw new RuntimeException('Unexpected manual Vessel status update count.');
                }
            }
            foreach ($descriptions as $id => $description) {
                if (!Audit::log('VESSEL_UPDATE', 'vessel_master', $id, $description)) {
                    throw new RuntimeException('Unable to write manual Vessel status audit.');
                }
            }
            return ['updated' => count($descriptions)];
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

        $today = self::today();
        $ids = array_map('intval', array_column($vessels, 'id'));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $lock = $database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $statement = $database->prepare(
            'SELECT id, is_active, manual_deactivated, expiry_date FROM vessel_licenses
             WHERE vessel_id IN (' . $placeholders . ') ORDER BY id ASC' . $lock
        );
        $statement->execute($ids);
        $licenseChanges = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $license) {
            $decision = self::resolveLicenseStatus($license, $today);
            if ((int) $license['is_active'] !== $decision['status']) {
                $licenseChanges[(int) $license['id']] = [
                    'old' => (int) $license['is_active'], 'new' => $decision['status'], 'reason' => $decision['reason'],
                ];
            }
        }
        self::updateStatuses($database, 'vessel_licenses', $licenseChanges, $trigger);
        $summaries = self::licenseSummaries($database, $vessels, $today);
        $vesselChanges = [];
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

            $vesselChanges[$vesselId] = ['old' => $oldStatus, 'new' => $newStatus, 'reason' => $decision['reason']];
        }
        self::updateStatuses($database, 'vessel_master', $vesselChanges, $trigger);
        return ['updated' => count($vesselChanges)];
    }

    private static function updateStatuses(PDO $database, string $table, array $changes, string $trigger): void
    {
        if ($changes === []) {
            return;
        }
        $cases = [];
        foreach ($changes as $id => $change) {
            $cases[] = 'WHEN ' . (int) $id . ' THEN ' . (int) $change['new'];
        }
        $count = $database->exec(
            'UPDATE ' . $table . ' SET is_active = CASE id ' . implode(' ', $cases) . ' END,
             updated_at = CURRENT_TIMESTAMP WHERE id IN (' . implode(',', array_map('intval', array_keys($changes))) . ')'
        );
        if ($count !== count($changes)) {
            throw new RuntimeException('Unexpected automatic status update count for ' . $table . '.');
        }
        foreach ($changes as $id => $change) {
            $description = json_encode([
                'system_generated' => true,
                'trigger' => $trigger,
                'reason' => $change['reason'],
                'changes' => ['is_active' => ['old' => $change['old'], 'new' => $change['new']]],
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $action = $table === 'vessel_master' ? 'VESSEL_STATUS_AUTO_UPDATE' : 'VESSEL_LICENSE_STATUS_AUTO_UPDATE';
            if (!Audit::log($action, $table, $id, $description)) {
                throw new RuntimeException('Unable to write automatic status audit for ' . $table . '.');
            }
        }
    }

    private static function licenseSummaries(PDO $database, array $vessels, ?string $today = null): array
    {
        $vesselIds = array_column($vessels, 'id');
        $placeholders = [];
        $parameters = [':current_date' => $today ?? self::today()];
        foreach ($vesselIds as $index => $vesselId) {
            $placeholder = ':vessel_id_' . $index;
            $placeholders[] = $placeholder;
            $parameters[$placeholder] = $vesselId;
        }
        $statement = $database->prepare(
            'SELECT
                vessel_id,
                COUNT(*) AS total_count,
                SUM(CASE WHEN is_active = 1 AND manual_deactivated = 0 AND expiry_date >= :current_date THEN 1 ELSE 0 END) AS unexpired_active_count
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
