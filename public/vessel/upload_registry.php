<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'merge_master') {

	$error = '';

	if (!csrf_verify()) {
		$error = t('vessel', 'invalid_csrf');
	}

	if ($error === '') {
		$database = Database::connect();
		$merge_batch_id = (int) ($_POST['batch_id'] ?? 0);

		try {
			$database->beginTransaction();

			$sql_merge = "
				INSERT INTO vessel_master (
					license_no,
					vessel_name,
					owner_name,
					vessel_type,
					flag_country,
					registry_id,
					length_m,
					width_m,
					gross_tonnage_gt,
					source_system,
					data_status,
					first_seen_batch_id,
					last_seen_batch_id,
					last_seen_at,
					created_at,
					updated_at
				)
				SELECT
					license_no,
					vessel_name,
					owner_name,
					vessel_type,
					flag_country,
					registry_id,
					length_m,
					width_m,
					gross_tonnage_gt,
					'MYANMAR_REGISTRY',
					'ACTIVE',
					batch_id,
					batch_id,
					NOW(),
					NOW(),
					NOW()
				FROM vessel_snapshot
				WHERE batch_id = :batch_id
				  AND row_status IN ('OK','WARNING')
				  AND license_no IS NOT NULL
				  AND license_no <> ''
				ON DUPLICATE KEY UPDATE
					vessel_name = VALUES(vessel_name),
					owner_name = VALUES(owner_name),
					vessel_type = VALUES(vessel_type),
					flag_country = VALUES(flag_country),
					registry_id = VALUES(registry_id),
					length_m = VALUES(length_m),
					width_m = VALUES(width_m),
					gross_tonnage_gt = VALUES(gross_tonnage_gt),
					last_seen_batch_id = VALUES(last_seen_batch_id),
					last_seen_at = NOW(),
					updated_at = NOW()
			";

			$stmt_merge = $database->prepare($sql_merge);
			$stmt_merge->execute([
				':batch_id' => $merge_batch_id
			]);

			$affected = $stmt_merge->rowCount();

			$sql_delete_dqf_flags = "
				DELETE vdf
				FROM vessel_dqf_flag vdf
				INNER JOIN vessel_master vm
					ON vm.id = vdf.vessel_id
				INNER JOIN vessel_snapshot vs
					ON vs.license_no = vm.license_no
				WHERE vs.batch_id = :batch_id
				AND vs.row_status IN ('WARNING','ERROR')
			";

			$stmt_delete_dqf_flags = $database->prepare($sql_delete_dqf_flags);
			$stmt_delete_dqf_flags->execute([
				':batch_id' => $merge_batch_id
			]);

			$sql_insert_dqf_flags = "
				INSERT INTO vessel_dqf_flag (
					vessel_id,
					based_on_version_id,
					dqf_code,
					severity,
					score,
					evidence_json,
					detected_at,
					detected_by,
					is_active,
					created_at,
					updated_at
				)
				SELECT
					vm.id AS vessel_id,
					NULL AS based_on_version_id,
					SUBSTRING_INDEX(vs.error_message, ':', 1) AS dqf_code,
					CASE
						WHEN vs.row_status = 'ERROR' THEN 'HIGH'
						WHEN vs.row_status = 'WARNING' THEN 'WARN'
						ELSE 'INFO'
					END AS severity,
					CASE
						WHEN vs.row_status = 'ERROR' THEN 100
						WHEN vs.row_status = 'WARNING' THEN 50
						ELSE 0
					END AS score,
					JSON_OBJECT(
						'batch_id', vs.batch_id,
						'snapshot_id', vs.id,
						'row_no', vs.row_no,
						'license_no', vs.license_no,
						'vessel_name', vs.vessel_name,
						'row_status', vs.row_status,
						'message', vs.error_message
					) AS evidence_json,
					NOW() AS detected_at,
					'SYSTEM' AS detected_by,
					1 AS is_active,
					NOW() AS created_at,
					NOW() AS updated_at
				FROM vessel_snapshot vs
				INNER JOIN vessel_master vm
					ON vm.license_no = vs.license_no
				WHERE vs.batch_id = :batch_id
				AND vs.row_status IN ('WARNING','ERROR')
				AND vs.error_message IS NOT NULL
				AND vs.error_message <> ''
			";

			$stmt_insert_dqf_flags = $database->prepare($sql_insert_dqf_flags);
			$stmt_insert_dqf_flags->execute([
				':batch_id' => $merge_batch_id
			]);

			$database->commit();

			$_SESSION['message'] = sprintf(
				t('vessel', 'merge_master_success'),
				$merge_batch_id,
				$affected
			);
			$_SESSION['message_type'] = 'success';

			Audit::log(
				'VESSEL_MERGE',
				'etl_import_batches',
				$merge_batch_id,
				sprintf(
					'Vessel merge completed for batch #%d | affected rows=%d',
					$merge_batch_id,
					$affected
				)
			);

		} catch (Exception $e) {
			if ($database->inTransaction()) {
				$database->rollBack();
			}

			error_log($e->getMessage());
			Audit::log(
				'VESSEL_MERGE',
				'etl_import_batches',
				$merge_batch_id,
				'Vessel merge failed: ' . $e->getMessage()
			);
			$_SESSION['message'] = t('vessel', 'merge_master_failed');
			$_SESSION['message_type'] = 'danger';
		}
	} else {
		$_SESSION['message'] = $error;
		$_SESSION['message_type'] = 'warning';
	}

	redirect_to(url_for('/vessel/batches/index.php'));
}

redirect_to(url_for('/vessel/import.php'));