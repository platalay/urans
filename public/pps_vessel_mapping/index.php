<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison']);

$can_manage_mapping = in_array((string) ($session->role ?? ''), ['superuser', 'admin'], true);

$page_title = t('pps', 'vessel_mapping_title');
$show_top_search = false;
$show_notifications = true;
$extra_css = [
    url_for('/assets/css/pps-vessel-mapping.css')
];

global $database;

if (is_post_request()) {
    require_roles(['superuser', 'admin']);

    if (!csrf_verify()) {
        $_SESSION['message'] = t('pps', 'invalid_csrf');
        $_SESSION['message_type'] = 'warning';
        redirect_to(url_for('/pps_vessel_mapping/index.php'));
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'sync_pps_vessel_names') {
        try {
            $database->beginTransaction();

            $sql_candidates = "
                SELECT
                    src.source_vessel_name,
                    src.source_registration_no,
                    src.normalized_vessel_name,
                    src.normalized_registration_no
                FROM (
                    SELECT
                        MIN(vessel_name) AS source_vessel_name,
                        MIN(vessel_registration_no) AS source_registration_no,
                        TRIM(vessel_name) AS normalized_vessel_name,
                        NULLIF(TRIM(COALESCE(vessel_registration_no, '')), '') AS normalized_registration_no
                    FROM pps_port_calls
                    WHERE TRIM(COALESCE(vessel_name, '')) <> ''
                    GROUP BY
                        TRIM(vessel_name),
                        NULLIF(TRIM(COALESCE(vessel_registration_no, '')), '')
                ) src
                WHERE NOT EXISTS (
                    SELECT 1
                    FROM pps_vessel_mapping pvm
                    WHERE TRIM(COALESCE(pvm.normalized_vessel_name, '')) = src.normalized_vessel_name
                      AND (
                          (
                              src.normalized_registration_no IS NULL
                              AND NULLIF(TRIM(COALESCE(pvm.normalized_registration_no, '')), '') IS NULL
                          )
                          OR TRIM(COALESCE(pvm.normalized_registration_no, '')) = src.normalized_registration_no
                      )
                )
                ORDER BY src.normalized_vessel_name ASC
            ";

            $stmt_candidates = $database->prepare($sql_candidates);
            $stmt_candidates->execute();
            $candidates = $stmt_candidates->fetchAll(PDO::FETCH_ASSOC);

            $stmt_find_registration = $database->prepare(
                "
                SELECT id
                FROM vessel_master
                WHERE deleted_at IS NULL
                  AND TRIM(COALESCE(registry_id, '')) = :registry_id
                ORDER BY id ASC
                "
            );

            $stmt_find_name = $database->prepare(
                "
                SELECT id
                FROM vessel_master
                WHERE deleted_at IS NULL
                  AND TRIM(COALESCE(vessel_name, '')) = :vessel_name
                ORDER BY id ASC
                "
            );

            $stmt_insert_mapping = $database->prepare(
                "
                INSERT INTO pps_vessel_mapping (
                    source_vessel_name,
                    source_registration_no,
                    normalized_vessel_name,
                    normalized_registration_no,
                    vessel_id,
                    match_method,
                    confidence_score
                ) VALUES (
                    :source_vessel_name,
                    :source_registration_no,
                    :normalized_vessel_name,
                    :normalized_registration_no,
                    :vessel_id,
                    :match_method,
                    :confidence_score
                )
                "
            );

            $added_count = 0;
            $registration_exact_count = 0;
            $name_exact_count = 0;
            $ambiguous_count = 0;
            $unmatched_count = 0;

            foreach ($candidates as $candidate) {
                $source_vessel_name = trim((string) ($candidate['source_vessel_name'] ?? ''));
                $source_registration_no_raw = $candidate['source_registration_no'] ?? null;
                $source_registration_no = $source_registration_no_raw !== null
                    ? trim((string) $source_registration_no_raw)
                    : null;
                $normalized_vessel_name = trim((string) ($candidate['normalized_vessel_name'] ?? ''));
                $normalized_registration_no = $candidate['normalized_registration_no'] !== null
                    ? trim((string) $candidate['normalized_registration_no'])
                    : null;

                $resolved_vessel_id = null;
                $match_method = 'UNMATCHED';
                $confidence_score = null;

                if ($normalized_registration_no !== null && $normalized_registration_no !== '') {
                    $stmt_find_registration->execute([
                        ':registry_id' => $normalized_registration_no,
                    ]);
                    $registration_matches = $stmt_find_registration->fetchAll(PDO::FETCH_ASSOC);
                    $registration_match_count = count($registration_matches);

                    if ($registration_match_count === 1) {
                        $resolved_vessel_id = (int) $registration_matches[0]['id'];
                        $match_method = 'REGISTRATION_EXACT';
                        $confidence_score = 100.00;
                        $registration_exact_count++;
                    } elseif ($registration_match_count > 1) {
                        $match_method = 'AMBIGUOUS';
                        $ambiguous_count++;
                    }
                }

                if ($resolved_vessel_id === null && $match_method !== 'AMBIGUOUS') {
                    $stmt_find_name->execute([
                        ':vessel_name' => $normalized_vessel_name,
                    ]);
                    $name_matches = $stmt_find_name->fetchAll(PDO::FETCH_ASSOC);
                    $name_match_count = count($name_matches);

                    if ($name_match_count === 1) {
                        $resolved_vessel_id = (int) $name_matches[0]['id'];
                        $match_method = 'NAME_EXACT';
                        $confidence_score = 90.00;
                        $name_exact_count++;
                    } elseif ($name_match_count > 1) {
                        $match_method = 'AMBIGUOUS';
                        $ambiguous_count++;
                    } else {
                        $match_method = 'UNMATCHED';
                        $unmatched_count++;
                    }
                }

                $stmt_insert_mapping->execute([
                    ':source_vessel_name' => $source_vessel_name,
                    ':source_registration_no' => $source_registration_no !== '' ? $source_registration_no : null,
                    ':normalized_vessel_name' => $normalized_vessel_name,
                    ':normalized_registration_no' => $normalized_registration_no,
                    ':vessel_id' => $resolved_vessel_id,
                    ':match_method' => $match_method,
                    ':confidence_score' => $confidence_score,
                ]);

                $added_count++;
            }

            audit_log(
                'PPS_VESSEL_MAPPING_SYNC',
                'pps_vessel_mapping',
                null,
                sprintf(
                    'PPS vessel mapping synced: added %d, registration exact %d, name exact %d, ambiguous %d, unmatched %d',
                    $added_count,
                    $registration_exact_count,
                    $name_exact_count,
                    $ambiguous_count,
                    $unmatched_count
                )
            );

            $database->commit();

            $_SESSION['message'] = sprintf(
                t('pps', 'sync_vessel_mapping_summary'),
                $added_count,
                $registration_exact_count,
                $name_exact_count,
                $ambiguous_count,
                $unmatched_count
            );
            $_SESSION['message_type'] = 'success';
            redirect_to(url_for('/pps_vessel_mapping/index.php'));
        } catch (Throwable $e) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }

            error_log($e->getMessage());
            $_SESSION['message'] = t('pps', 'sync_vessel_mapping_failed');
            $_SESSION['message_type'] = 'danger';
            redirect_to(url_for('/pps_vessel_mapping/index.php'));
        }
    }

    $_SESSION['message'] = t('pps', 'invalid_request_action');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/pps_vessel_mapping/index.php'));
}

$flash_message = $_SESSION['message'] ?? '';
$flash_message_type = $_SESSION['message_type'] ?? 'info';

if (!in_array($flash_message_type, ['success', 'info', 'warning', 'danger'], true)) {
    $flash_message_type = 'info';
}

unset($_SESSION['message'], $_SESSION['message_type']);

$summary_sql = "
    SELECT
        COUNT(*) AS total_count,
        SUM(CASE WHEN vessel_id IS NOT NULL THEN 1 ELSE 0 END) AS mapped_count,
        SUM(CASE WHEN vessel_id IS NULL THEN 1 ELSE 0 END) AS unmapped_count,
        SUM(CASE WHEN vessel_id IS NULL AND match_method = 'AMBIGUOUS' THEN 1 ELSE 0 END) AS ambiguous_count,
        SUM(CASE WHEN verified_at IS NOT NULL THEN 1 ELSE 0 END) AS verified_count
    FROM pps_vessel_mapping
";
$stmt_summary = $database->prepare($summary_sql);
$stmt_summary->execute();
$summary = $stmt_summary->fetch(PDO::FETCH_ASSOC) ?: [];

$source_vessel_name_query = trim((string) ($_GET['source_vessel_name'] ?? ''));
$source_registration_no_query = trim((string) ($_GET['source_registration_no'] ?? ''));
$master_vessel_name_query = trim((string) ($_GET['master_vessel_name'] ?? ''));
$status_filter = strtoupper(trim((string) ($_GET['status'] ?? 'ALL')));
$match_method_filter = strtoupper(trim((string) ($_GET['match_method'] ?? 'ALL')));
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = $page !== false && $page !== null && $page > 0 ? $page : 1;
$page_size = 10;
$offset = ($page - 1) * $page_size;

$allowed_status_filters = ['ALL', 'VERIFIED', 'MAPPED', 'UNMATCHED', 'AMBIGUOUS'];
if (!in_array($status_filter, $allowed_status_filters, true)) {
    $status_filter = 'ALL';
}

$allowed_method_filters = ['ALL', 'REGISTRATION_EXACT', 'NAME_EXACT', 'AMBIGUOUS', 'UNMATCHED', 'MANUAL'];
if (!in_array($match_method_filter, $allowed_method_filters, true)) {
    $match_method_filter = 'ALL';
}

$where = [];
$params = [];

if ($source_vessel_name_query !== '') {
    $where[] = 'pvm.source_vessel_name LIKE :source_vessel_name';
    $params[':source_vessel_name'] = '%' . $source_vessel_name_query . '%';
}

if ($source_registration_no_query !== '') {
    $where[] = 'COALESCE(pvm.source_registration_no, \'\') LIKE :source_registration_no';
    $params[':source_registration_no'] = '%' . $source_registration_no_query . '%';
}

if ($master_vessel_name_query !== '') {
    $where[] = 'COALESCE(vm.vessel_name, \'\') LIKE :master_vessel_name';
    $params[':master_vessel_name'] = '%' . $master_vessel_name_query . '%';
}

if ($status_filter === 'VERIFIED') {
    $where[] = 'pvm.verified_at IS NOT NULL';
} elseif ($status_filter === 'MAPPED') {
    $where[] = 'pvm.vessel_id IS NOT NULL';
    $where[] = 'pvm.verified_at IS NULL';
} elseif ($status_filter === 'UNMATCHED') {
    $where[] = 'pvm.vessel_id IS NULL';
    $where[] = "pvm.match_method = 'UNMATCHED'";
} elseif ($status_filter === 'AMBIGUOUS') {
    $where[] = 'pvm.vessel_id IS NULL';
    $where[] = "pvm.match_method = 'AMBIGUOUS'";
}

if ($match_method_filter !== 'ALL') {
    $where[] = 'pvm.match_method = :match_method';
    $params[':match_method'] = $match_method_filter;
}

$base_sql = "
    FROM pps_vessel_mapping pvm
    LEFT JOIN vessel_master vm
        ON vm.id = pvm.vessel_id
    LEFT JOIN users verifier
        ON verifier.id = pvm.verified_by
";

if (!empty($where)) {
    $base_sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql_count = 'SELECT COUNT(*) ' . $base_sql;
$stmt_count = $database->prepare($sql_count);
$stmt_count->execute($params);
$total_rows = (int) $stmt_count->fetchColumn();
$total_pages = max(1, (int) ceil($total_rows / $page_size));

if ($page > $total_pages) {
    $page = $total_pages;
    $offset = ($page - 1) * $page_size;
}

$sql_rows = "
    SELECT
        pvm.mapping_id,
        pvm.source_vessel_name,
        pvm.source_registration_no,
        pvm.normalized_vessel_name,
        pvm.normalized_registration_no,
        pvm.vessel_id,
        pvm.match_method,
        pvm.confidence_score,
        pvm.verified_by,
        pvm.verified_at,
        pvm.updated_at,
        vm.vessel_name AS master_vessel_name,
        vm.registry_id AS master_registry_id,
        vm.license_no AS master_license_no,
        COALESCE(verifier.full_name, verifier.username) AS verified_by_name
    " . $base_sql . "
    ORDER BY
        CASE WHEN pvm.verified_at IS NOT NULL THEN 0 ELSE 1 END,
        pvm.updated_at DESC,
        pvm.mapping_id DESC
    LIMIT :limit OFFSET :offset
";

$stmt_rows = $database->prepare($sql_rows);
foreach ($params as $key => $value) {
    $stmt_rows->bindValue($key, $value, PDO::PARAM_STR);
}
$stmt_rows->bindValue(':limit', $page_size, PDO::PARAM_INT);
$stmt_rows->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt_rows->execute();
$rows = $stmt_rows->fetchAll(PDO::FETCH_ASSOC);

$query_params = [
    'source_vessel_name' => $source_vessel_name_query,
    'source_registration_no' => $source_registration_no_query,
    'master_vessel_name' => $master_vessel_name_query,
    'status' => $status_filter,
    'match_method' => $match_method_filter,
];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?= h(t('pps', 'vessel_mapping_title')); ?></h1>
            <p class="mb-0 text-muted"><?= h(t('pps', 'vessel_mapping_description')); ?></p>
        </div>
    </div>

    <div class="row mb-4">
        <div class="col-xl-2 col-md-4 col-6 mb-3">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1"><?= h(t('pps', 'mapping_total')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($summary['total_count'] ?? 0)); ?></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6 mb-3">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1"><?= h(t('pps', 'mapping_mapped')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($summary['mapped_count'] ?? 0)); ?></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6 mb-3">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1"><?= h(t('pps', 'mapping_unmapped')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($summary['unmapped_count'] ?? 0)); ?></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6 mb-3">
            <div class="card border-left-danger shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1"><?= h(t('pps', 'mapping_ambiguous')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($summary['ambiguous_count'] ?? 0)); ?></div>
                </div>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-6 mb-3">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1"><?= h(t('pps', 'mapping_verified')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($summary['verified_count'] ?? 0)); ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-body">
            <form method="get" class="form-row align-items-end">
                <div class="form-group col-lg-3 col-md-6">
                    <label for="sourceVesselNameInput"><?= h(t('pps', 'source_vessel_name')); ?></label>
                    <input
                        id="sourceVesselNameInput"
                        type="text"
                        name="source_vessel_name"
                        value="<?= h($source_vessel_name_query); ?>"
                        class="form-control"
                        placeholder="<?= h(t('pps', 'search_source_vessel_name_placeholder')); ?>"
                    >
                </div>

                <div class="form-group col-lg-3 col-md-6">
                    <label for="sourceRegistrationInput"><?= h(t('pps', 'source_registration_no')); ?></label>
                    <input
                        id="sourceRegistrationInput"
                        type="text"
                        name="source_registration_no"
                        value="<?= h($source_registration_no_query); ?>"
                        class="form-control"
                        placeholder="<?= h(t('pps', 'search_source_registration_placeholder')); ?>"
                    >
                </div>

                <div class="form-group col-lg-3 col-md-6">
                    <label for="masterVesselNameInput"><?= h(t('pps', 'master_vessel_name')); ?></label>
                    <input
                        id="masterVesselNameInput"
                        type="text"
                        name="master_vessel_name"
                        value="<?= h($master_vessel_name_query); ?>"
                        class="form-control"
                        placeholder="<?= h(t('pps', 'search_master_vessel_name_placeholder')); ?>"
                    >
                </div>

                <div class="form-group col-lg-1 col-md-3">
                    <label for="statusFilter"><?= h(t('pps', 'status')); ?></label>
                    <select id="statusFilter" name="status" class="form-control">
                        <option value="ALL" <?= $status_filter === 'ALL' ? 'selected' : ''; ?>><?= h(t('pps', 'filter_all')); ?></option>
                        <option value="VERIFIED" <?= $status_filter === 'VERIFIED' ? 'selected' : ''; ?>><?= h(t('pps', 'status_verified')); ?></option>
                        <option value="MAPPED" <?= $status_filter === 'MAPPED' ? 'selected' : ''; ?>><?= h(t('pps', 'status_mapped')); ?></option>
                        <option value="UNMATCHED" <?= $status_filter === 'UNMATCHED' ? 'selected' : ''; ?>><?= h(t('pps', 'status_unmatched')); ?></option>
                        <option value="AMBIGUOUS" <?= $status_filter === 'AMBIGUOUS' ? 'selected' : ''; ?>><?= h(t('pps', 'status_ambiguous')); ?></option>
                    </select>
                </div>

                <div class="form-group col-lg-2 col-md-3">
                    <label for="methodFilter"><?= h(t('pps', 'match_method')); ?></label>
                    <select id="methodFilter" name="match_method" class="form-control">
                        <option value="ALL" <?= $match_method_filter === 'ALL' ? 'selected' : ''; ?>><?= h(t('pps', 'filter_all')); ?></option>
                        <option value="REGISTRATION_EXACT" <?= $match_method_filter === 'REGISTRATION_EXACT' ? 'selected' : ''; ?>><?= h(t('pps', 'match_method_registration_exact')); ?></option>
                        <option value="NAME_EXACT" <?= $match_method_filter === 'NAME_EXACT' ? 'selected' : ''; ?>><?= h(t('pps', 'match_method_name_exact')); ?></option>
                        <option value="AMBIGUOUS" <?= $match_method_filter === 'AMBIGUOUS' ? 'selected' : ''; ?>><?= h(t('pps', 'match_method_ambiguous')); ?></option>
                        <option value="UNMATCHED" <?= $match_method_filter === 'UNMATCHED' ? 'selected' : ''; ?>><?= h(t('pps', 'match_method_unmatched')); ?></option>
                        <option value="MANUAL" <?= $match_method_filter === 'MANUAL' ? 'selected' : ''; ?>><?= h(t('pps', 'match_method_manual')); ?></option>
                    </select>
                </div>

                <div class="form-group col-12">
                    <button type="submit" class="btn btn-primary mr-2">
                        <i class="fas fa-search mr-1"></i><?= h(t('common', 'search')); ?>
                    </button>
                    <a href="<?= url_for('/pps_vessel_mapping/index.php'); ?>" class="btn btn-secondary">
                        <?= h(t('pps', 'reset_filter')); ?>
                    </a>
                </div>
            </form>

            <?php if ($can_manage_mapping) { ?>
                <form method="post" class="mt-3">
                    <?= csrf_field(); ?>
                    <input type="hidden" name="action" value="sync_pps_vessel_names">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-sync-alt mr-1"></i><?= h(t('pps', 'sync_pps_vessel_names_button')); ?>
                    </button>
                </form>
            <?php } ?>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'vessel_mapping_list')); ?></h6>
        </div>

        <div class="card-body">
            <?php if (!empty($flash_message)) { ?>
                <div class="alert alert-<?= h($flash_message_type); ?>">
                    <?= h($flash_message); ?>
                </div>
            <?php } ?>

            <div class="table-responsive">
                <table class="table table-bordered table-hover mb-0" id="pps-vessel-mapping-table">
                    <thead>
                        <tr>
                            <th><?= h(t('common', 'actions')); ?></th>
                            <th><?= h(t('pps', 'source_vessel_name')); ?></th>
                            <th><?= h(t('pps', 'source_registration_no')); ?></th>
                            <th><?= h(t('pps', 'master_vessel_name')); ?></th>
                            <th><?= h(t('pps', 'master_registry_id')); ?></th>
                            <th><?= h(t('pps', 'master_license')); ?></th>
                            <th><?= h(t('pps', 'match_method')); ?></th>
                            <th><?= h(t('pps', 'confidence_score')); ?></th>
                            <th><?= h(t('pps', 'status')); ?></th>
                            <th><?= h(t('pps', 'verified_by')); ?></th>
                            <th><?= h(t('pps', 'verified_at')); ?></th>
                            <th><?= h(t('pps', 'updated_at')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)) { ?>
                            <tr>
                                <td colspan="12" class="text-center text-muted"><?= h(t('pps', 'no_mapping_records')); ?></td>
                            </tr>
                        <?php } ?>

                        <?php foreach ($rows as $row) { ?>
                            <?php
                            $status_label = t('pps', 'status_unmatched');
                            $status_class = 'badge-secondary';

                            if (!empty($row['verified_at'])) {
                                $status_label = t('pps', 'status_verified');
                                $status_class = 'badge-info';
                            } elseif (!empty($row['vessel_id'])) {
                                $status_label = t('pps', 'status_mapped');
                                $status_class = 'badge-success';
                            } elseif (($row['match_method'] ?? '') === 'AMBIGUOUS') {
                                $status_label = t('pps', 'status_ambiguous');
                                $status_class = 'badge-warning';
                            }

                            $match_method_label = '-';
                            if (($row['match_method'] ?? '') === 'REGISTRATION_EXACT') {
                                $match_method_label = t('pps', 'match_method_registration_exact');
                            } elseif (($row['match_method'] ?? '') === 'NAME_EXACT') {
                                $match_method_label = t('pps', 'match_method_name_exact');
                            } elseif (($row['match_method'] ?? '') === 'AMBIGUOUS') {
                                $match_method_label = t('pps', 'match_method_ambiguous');
                            } elseif (($row['match_method'] ?? '') === 'UNMATCHED') {
                                $match_method_label = t('pps', 'match_method_unmatched');
                            } elseif (($row['match_method'] ?? '') === 'MANUAL') {
                                $match_method_label = t('pps', 'match_method_manual');
                            }
                            ?>
                            <tr>
                                <td class="pps-mapping-actions">
                                    <a href="<?= url_for('/pps_vessel_mapping/edit.php?mapping_id=' . (int) $row['mapping_id']); ?>"
                                       class="pps-mapping-action pps-mapping-action-<?= $can_manage_mapping ? 'edit' : 'view'; ?>"
                                       title="<?= h(t('common', $can_manage_mapping ? 'edit' : 'view')); ?>"
                                       aria-label="<?= h(t('common', $can_manage_mapping ? 'edit' : 'view')); ?>">
                                        <i class="fas <?= $can_manage_mapping ? 'fa-edit' : 'fa-eye'; ?>" aria-hidden="true"></i>
                                    </a>
                                </td>
                                <td><?= h($row['source_vessel_name'] ?? '-'); ?></td>
                                <td><?= h($row['source_registration_no'] ?? '-'); ?></td>
                                <td><?= h($row['master_vessel_name'] ?? '-'); ?></td>
                                <td><?= h($row['master_registry_id'] ?? '-'); ?></td>
                                <td><?= h($row['master_license_no'] ?? '-'); ?></td>
                                <td><?= h($match_method_label); ?></td>
                                <td><?= $row['confidence_score'] !== null ? h(number_format((float) $row['confidence_score'], 2)) : '-'; ?></td>
                                <td><span class="badge <?= h($status_class); ?>"><?= h($status_label); ?></span></td>
                                <td><?= h($row['verified_by_name'] ?? '-'); ?></td>
                                <td><?= h($row['verified_at'] ?? '-'); ?></td>
                                <td><?= h($row['updated_at'] ?? '-'); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1) { ?>
                <nav class="mt-4" aria-label="PPS vessel mapping pagination">
                    <ul class="pagination justify-content-center mb-0">
                        <?php for ($page_number = 1; $page_number <= $total_pages; $page_number++) { ?>
                            <?php
                            $page_query = $query_params;
                            $page_query['page'] = $page_number;
                            $page_url = url_for('/pps_vessel_mapping/index.php') . '?' . http_build_query($page_query);
                            ?>
                            <li class="page-item <?= $page_number === $page ? 'active' : ''; ?>">
                                <a class="page-link" href="<?= h($page_url); ?>"><?= number_format($page_number); ?></a>
                            </li>
                        <?php } ?>
                    </ul>
                </nav>
            <?php } ?>
        </div>
    </div>

</div>

<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>