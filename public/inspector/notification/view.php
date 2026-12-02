<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'admin']);
require_operational_records_read_request();
$operational_read_only = is_operational_records_read_only();
$vessel_risk_read_only = $operational_read_only;

$page_title = t('notification', 'view_notification');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

$id = $_GET['id'] ?? null;

if (!$id) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* Load notification */
$sql_notification = "
    SELECT *
    FROM notifications
    WHERE id = :id
    LIMIT 1
";

$stmt_notification = $database->prepare($sql_notification);
$stmt_notification->execute([
    ':id' => $id
]);

$notification = $stmt_notification->fetch();

if (!$notification) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

$vessel_risk_service = new VesselRiskAssessmentService($database);
$vessel_risk_error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify() || ($_POST['action'] ?? '') !== 'retry_vessel_risk') {
        http_response_code(400);
        $vessel_risk_error = t('notification', 'invalid_csrf');
    } elseif (!VesselRiskFeature::LIVE_ENABLED
        && ($vessel_risk_service->current((int) $id)['result']['version'] ?? null) === 'VESSEL_WEIGHTED_V2') {
        http_response_code(409);
        $vessel_risk_error = t('vessel_risk_configuration', 'live_off');
    } else {
        try {
            $database->beginTransaction();
            $lock = $database->prepare('SELECT id FROM notifications WHERE id=? FOR UPDATE');
            $lock->execute([(int) $id]);
            if (!$lock->fetchColumn()) {
                throw new OutOfBoundsException('Notification not found for Vessel Risk retry.');
            }
            $token = VesselRiskFeature::LIVE_ENABLED
                ? (new VesselRiskAssessmentV2Service($database))->retryToken((int) $id)
                : $vessel_risk_service->markPending((int) $id);
            $database->commit();
            $vessel_risk_service->attempt((int) $id, (int) $session->get_user_id(), $token);
            redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $id) . '#vessel-risk'));
        } catch (Throwable $exception) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            error_log('Unable to request Vessel Risk retry for notification ' . (int) $id . ': ' . $exception);
            $vessel_risk_error = t('notification', 'vr_retry_failed');
        }
    }
}
$vessel_risk_state = $vessel_risk_service->current((int) $id);
$vessel_risk = $vessel_risk_state['result'];

/* Existing CC */
$sql_cc = "
    SELECT cc_no
    FROM notification_cc
    WHERE notification_id = :notification_id
    ORDER BY id ASC
";

$stmt_cc = $database->prepare($sql_cc);
$stmt_cc->execute([
    ':notification_id' => $id
]);

$cc_rows = $stmt_cc->fetchAll();

/* Existing Species */
$sql_species = "
    SELECT
        rs.th_name,
        rs.en_name
    FROM notification_species ns
    INNER JOIN ref_species rs
        ON rs.id = ns.species_id
    WHERE ns.notification_id = :notification_id
    ORDER BY ns.id ASC
";

$stmt_species = $database->prepare($sql_species);
$stmt_species->execute([
    ':notification_id' => $id
]);

$species_rows = $stmt_species->fetchAll();

/* Preliminary weight details for modal */
$sql_weight_details = "
    SELECT
        npw.id,
        npw.assessment_date,
        npw.cc_weight_kg,
        npw.estimated_weight_kg,
        npw.excess_weight_kg,
        npw.excess_percent,
        npw.remark,
        importers.importer_names,
        assessors.assessor_names
    FROM notification_preliminary_weight npw
    LEFT JOIN (
        SELECT
            npi.notification_preliminary_weight_id,
            GROUP_CONCAT(DISTINCT rp.full_name ORDER BY rp.full_name SEPARATOR '|||') AS importer_names
        FROM notification_preliminary_weight_importers npi
        INNER JOIN ref_person rp
            ON rp.id = npi.person_id
        GROUP BY npi.notification_preliminary_weight_id
    ) importers
        ON importers.notification_preliminary_weight_id = npw.id
    LEFT JOIN (
        SELECT
            npa.notification_preliminary_weight_id,
            GROUP_CONCAT(DISTINCT u.full_name ORDER BY u.full_name SEPARATOR '|||') AS assessor_names
        FROM notification_preliminary_weight_assessors npa
        INNER JOIN users u
            ON u.id = npa.user_id
        GROUP BY npa.notification_preliminary_weight_id
    ) assessors
        ON assessors.notification_preliminary_weight_id = npw.id
    WHERE npw.notification_id = :notification_id
    ORDER BY npw.id ASC
";

$stmt_weight_details = $database->prepare($sql_weight_details);
$stmt_weight_details->execute([
    ':notification_id' => $id
]);

$weight_rows = $stmt_weight_details->fetchAll(PDO::FETCH_ASSOC) ?: [];

/* Notification port details for modal */
$sql_port_details = "
    SELECT
        np.id,
        np.port_order,
        np.arrival_date,
        np.arrival_time,
        np.unloading_date,
        np.unloading_time,
        np.remark,
        rp.port_name_th,
        rp.port_name_en,
        rp.license_no AS port_license_no,
        rp.province
    FROM notification_port np
    LEFT JOIN ref_port rp
        ON rp.id = np.port_id
    WHERE np.notification_id = :notification_id
    ORDER BY np.port_order ASC, np.id ASC
";

$stmt_port_details = $database->prepare($sql_port_details);
$stmt_port_details->execute([
    ':notification_id' => $id
]);

$port_rows = $stmt_port_details->fetchAll(PDO::FETCH_ASSOC) ?: [];

$sql_tc = "
    SELECT
        tc.id,
        tc.notification_id,
        tc.notification_port_id,
        tc.control_date,
        tc.control_start_time,
        tc.control_end_time,
        tc.control_status,
        tc.unloading_status,
        tc.actual_weight_kg,
        tc.estimated_weight_kg,
        COALESCE(ap.port_name_th, ap.port_name_en, tc.port_name_snapshot, tc.port_raw_text) AS actual_port_name,
        importers.importer_names,
        inspectors.inspector_names
    FROM transhipment_controls tc
    LEFT JOIN ref_port ap
        ON ap.id = tc.port_id
    LEFT JOIN (
        SELECT
            tci.transhipment_control_id,
            GROUP_CONCAT(DISTINCT COALESCE(rp.full_name, tci.importer_name_snapshot) ORDER BY COALESCE(rp.full_name, tci.importer_name_snapshot) SEPARATOR ', ') AS importer_names
        FROM transhipment_control_importers tci
        LEFT JOIN ref_person rp
            ON rp.id = tci.person_id
        WHERE tci.is_active = 1
        GROUP BY tci.transhipment_control_id
    ) importers
        ON importers.transhipment_control_id = tc.id
    LEFT JOIN (
        SELECT
            tcs.transhipment_control_id,
            GROUP_CONCAT(DISTINCT COALESCE(u.full_name, tcs.inspector_name_snapshot) ORDER BY COALESCE(u.full_name, tcs.inspector_name_snapshot) SEPARATOR ', ') AS inspector_names
        FROM transhipment_control_inspectors tcs
        LEFT JOIN users u
            ON u.id = tcs.user_id
        WHERE tcs.is_active = 1
        GROUP BY tcs.transhipment_control_id
    ) inspectors
        ON inspectors.transhipment_control_id = tc.id
    WHERE tc.notification_id = :notification_id
    ORDER BY tc.id DESC
";

$stmt_tc = $database->prepare($sql_tc);
$stmt_tc->execute([
    ':notification_id' => $id
]);

$transhipment_controls = $stmt_tc->fetchAll(PDO::FETCH_ASSOC) ?: [];

$has_weight = !empty($weight_rows);
$has_port = !empty($port_rows);
$is_complete = $has_weight && $has_port;

$notification_status = strtoupper((string) ($notification['notification_status'] ?? 'ACTIVE'));
$can_add_transhipment_control = in_array($notification_status, ['ACTIVE'], true);

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <?php if (!empty($_SESSION['success'])) { ?>
        <div class="alert alert-success"><?php echo h((string) $_SESSION['success']); ?></div>
        <?php unset($_SESSION['success']); ?>
    <?php } ?>

    <?php if (!empty($_SESSION['error'])) { ?>
        <div class="alert alert-danger"><?php echo h((string) $_SESSION['error']); ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php } ?>

    <div class="d-sm-flex align-items-center justify-content-between mb-4">

        <h1 class="h3 mb-0 text-gray-800">
            <?php echo t('notification', 'view_notification'); ?>
        </h1>

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary btn-sm">
            <?php echo t('notification', 'back'); ?>
        </a>

    </div>

    <?php include SHARED_PATH . '/vessel_risk_panel.php'; ?>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'notification_information'); ?>
            </h6>
        </div>

        <div class="card-body">

            <div class="form-row">

                <div class="form-group col-md-6">
                    <label><?php echo t('notification', 'vessel_name'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['vessel_name']); ?>"
                           readonly>
                </div>

                <div class="form-group col-md-3">
                      <label><?php echo h(t('operational_records', 'registry_no')); ?></label>
                    <input type="text"
                           class="form-control"
                          value="<?php echo h($notification['registry_no']); ?>"
                           readonly>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'activity'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php
                                if ($notification['activity_type'] === 'TRANSSHIPMENT') {
                                    echo h(t('notification', 'transshipment'));
                                } elseif ($notification['activity_type'] === 'ICE_SUPPLY') {
                                    echo h(t('notification', 'ice_supply'));
                                } else {
                                    echo h(t('notification', 'other'));
                                }
                           ?>"
                           readonly>
                </div>

            </div>

            <div class="form-row">

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'date'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['notification_date']); ?>"
                           readonly>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'time'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h(substr((string)$notification['notification_time'], 0, 5)); ?>"
                           readonly>
                </div>

                <div class="form-group col-md-6">
                    <label><?php echo t('notification', 'remark'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['remark']); ?>"
                           readonly>
                </div>

            </div>

        </div>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'cc_information'); ?>
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($cc_rows)) { ?>

                <div class="alert alert-secondary mb-0">
                    <?php echo t('notification', 'no_cc'); ?>
                </div>

            <?php } else { ?>

                <?php foreach ($cc_rows as $index => $cc) { ?>
                    <div class="form-group">
                        <label><?php echo t('notification', 'cc_number_label'); ?> <?php echo $index + 1; ?></label>
                        <input type="text"
                               class="form-control"
                               value="<?php echo h($cc['cc_no']); ?>"
                               readonly>
                    </div>
                <?php } ?>

            <?php } ?>

        </div>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'species_information'); ?>
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($species_rows)) { ?>

                <div class="alert alert-secondary mb-0">
                    <?php echo t('notification', 'no_species'); ?>
                </div>

            <?php } else { ?>

                <?php foreach ($species_rows as $index => $species) { ?>
                    <div class="form-group">
                        <label>
                            <?php echo t('notification', 'species'); ?> <?php echo $index + 1; ?>
                        </label>

                        <input type="text"
                               class="form-control"
                               value="<?php
                                    echo h($species['th_name']);
                                    if (!empty($species['en_name'])) {
                                        echo ' (' . h($species['en_name']) . ')';
                                    }
                               ?>"
                               readonly>
                    </div>
                <?php } ?>

            <?php } ?>

        </div>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'workflow_status'); ?>
            </h6>
        </div>

        <div class="card-body">

            <div class="form-row">

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'weight'); ?></label><br>
                    <?php if ($has_weight) { ?>
                        <span class="badge badge-success"
                              style="cursor:pointer;"
                              title="<?php echo h(t('notification', 'click_to_view_detail')); ?>"
                              data-toggle="modal"
                              data-target="#weightDetailModal">
                            <i class="fas fa-check-circle"></i>
                            <?php echo t('notification', 'done'); ?>
                        </span>
                    <?php } else { ?>
                        <span class="badge badge-secondary"
                              style="cursor:pointer;"
                              title="<?php echo h(t('notification', 'click_to_view_detail')); ?>"
                              data-toggle="modal"
                              data-target="#weightDetailModal">
                            <i class="fas fa-clock"></i>
                            <?php echo t('notification', 'pending'); ?>
                        </span>
                    <?php } ?>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'port'); ?></label><br>
                    <?php if ($has_port) { ?>
                        <span class="badge badge-success"
                              style="cursor:pointer;"
                              title="<?php echo h(t('notification', 'click_to_view_detail')); ?>"
                              data-toggle="modal"
                              data-target="#portDetailModal">
                            <i class="fas fa-check-circle"></i>
                            <?php echo t('notification', 'done'); ?>
                        </span>
                    <?php } else { ?>
                        <span class="badge badge-secondary"
                              style="cursor:pointer;"
                              title="<?php echo h(t('notification', 'click_to_view_detail')); ?>"
                              data-toggle="modal"
                              data-target="#portDetailModal">
                            <i class="fas fa-clock"></i>
                            <?php echo t('notification', 'pending'); ?>
                        </span>
                    <?php } ?>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'risk'); ?></label><br>

                    <?php if ($operational_read_only) { ?>
                        <span class="badge badge-secondary"><?php echo h(t('notification', in_array($notification['risk_status'], ['HIGH', 'MEDIUM', 'LOW'], true) ? strtolower($notification['risk_status']) : 'pending')); ?></span>
                    <?php } elseif (!$is_complete) { ?>

                        <span class="badge badge-secondary">
                            <i class="fas fa-clock"></i>
                            <?php echo t('notification', 'pending'); ?>
                        </span>

                    <?php } elseif ($notification['risk_status'] === 'PENDING') { ?>

                        <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($id)); ?>"
                           class="badge badge-info">
                            <i class="fas fa-play-circle"></i>
                            <?php echo t('notification', 'assess'); ?>
                        </a>

                    <?php } elseif ($notification['risk_status'] === 'HIGH') { ?>

                        <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($id)); ?>"
                           class="badge badge-danger">
                            <i class="fas fa-exclamation-triangle"></i>
                            <?php echo t('notification', 'high'); ?>
                        </a>

                    <?php } elseif ($notification['risk_status'] === 'MEDIUM') { ?>

                        <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($id)); ?>"
                           class="badge badge-warning">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo t('notification', 'medium'); ?>
                        </a>

                    <?php } elseif ($notification['risk_status'] === 'LOW') { ?>

                        <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($id)); ?>"
                           class="badge badge-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo t('notification', 'low'); ?>
                        </a>

                    <?php } ?>

                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'status'); ?></label><br>
                    <?php if ($is_complete) { ?>
                        <span class="badge badge-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo t('notification', 'complete'); ?>
                        </span>
                    <?php } else { ?>
                        <span class="badge badge-warning">
                            <i class="fas fa-clock"></i>
                            <?php echo t('notification', 'pending'); ?>
                        </span>
                    <?php } ?>
                </div>

            </div>

        </div>

    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('transhipment_controls', 'section_title_in_notification')); ?>
            </h6>

            <?php if (!$operational_read_only && $can_add_transhipment_control) { ?>
                <a href="<?php echo url_for('/transhipment_controls/create.php?notification_id=' . urlencode((string) $id) . '&return_to=notification_view'); ?>"
                   class="btn btn-primary btn-sm">
                    <i class="fas fa-plus fa-sm text-white-50"></i>
                    <?php echo h(t('transhipment_controls', 'add_transhipment_control')); ?>
                </a>
            <?php } ?>
        </div>

        <div class="card-body">
            <?php if (!$can_add_transhipment_control) { ?>
                <div class="alert alert-warning">
                    <?php echo h(t('transhipment_controls', 'notification_not_allowed_add')); ?>
                </div>
            <?php } ?>

            <?php if (empty($transhipment_controls)) { ?>
                <div class="alert alert-secondary mb-0">
                    <?php echo h(t('transhipment_controls', 'no_transhipment_controls')); ?>
                </div>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover mb-0" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th><?php echo h(t('transhipment_controls', 'actual_port')); ?></th>
                                <th><?php echo h(t('transhipment_controls', 'control_date')); ?></th>
                                <th><?php echo h(t('transhipment_controls', 'time')); ?></th>
                                <th><?php echo h(t('transhipment_controls', 'importers')); ?></th>
                                <th><?php echo h(t('transhipment_controls', 'inspectors')); ?></th>
                                <th><?php echo h(t('transhipment_controls', 'status')); ?></th>
                                <?php if (!$operational_read_only): ?>
                                <th style="width:130px;"><?php echo h(t('common', 'actions')); ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transhipment_controls as $tc_row) { ?>
                                <?php
                                $tc_time = trim((string) ($tc_row['control_start_time'] ?? ''));
                                $tc_end = trim((string) ($tc_row['control_end_time'] ?? ''));
                                if ($tc_time !== '' && $tc_end !== '') {
                                    $tc_time .= ' - ' . $tc_end;
                                }
                                if ($tc_time === '') {
                                    $tc_time = '-';
                                }
                                ?>
                                <tr<?php echo ((int) ($tc_row['id'] ?? 0) === (int) ($_GET['tc_highlight'] ?? 0)) ? ' class="table-warning"' : ''; ?>>
                                    <td><?php echo h((string) ($tc_row['id'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($tc_row['actual_port_name'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($tc_row['control_date'] ?? '-')); ?></td>
                                    <td><?php echo h($tc_time); ?></td>
                                    <td><?php echo h((string) ($tc_row['importer_names'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($tc_row['inspector_names'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($tc_row['control_status'] ?? '-')); ?></td>
                                    <?php if (!$operational_read_only): ?>
                                    <td class="text-nowrap">
                                        <a href="<?php echo url_for('/transhipment_controls/view.php?id=' . urlencode((string) ($tc_row['id'] ?? 0))); ?>"
                                           class="text-info mr-2"
                                           title="<?php echo h(t('common', 'view')); ?>">
                                            <i class="fas fa-eye fa-fw"></i>
                                        </a>
                                        <a href="<?php echo url_for('/transhipment_controls/edit.php?id=' . urlencode((string) ($tc_row['id'] ?? 0))); ?>"
                                           class="text-warning"
                                           title="<?php echo h(t('common', 'edit')); ?>">
                                            <i class="fas fa-edit fa-fw"></i>
                                        </a>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </div>

    <div class="mb-4">

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary">
            <?php echo t('notification', 'back'); ?>
        </a>

        <?php if (!$operational_read_only): ?>
        <a href="<?php echo url_for('/inspector/notification/edit.php?id=' . urlencode($id)); ?>"
           class="btn btn-warning">
            <?php echo t('notification', 'edit'); ?>
        </a>
        <?php endif; ?>

    </div>

</div>

<div class="modal fade" id="weightDetailModal" tabindex="-1" role="dialog" aria-labelledby="weightDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="weightDetailModalLabel">
                    <?php echo h(t('notification', 'weight')); ?>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <?php if (empty($weight_rows)) { ?>
                    <div class="alert alert-warning mb-0">
                        <?php echo h(t('notification', 'no_weight_data')); ?>
                    </div>
                <?php } else { ?>
                    <?php foreach ($weight_rows as $index => $weight_row) { ?>
                        <?php
                        $importer_names = [];
                        $assessor_names = [];

                        if (!empty($weight_row['importer_names'])) {
                            $importer_names = array_filter(array_map('trim', explode('|||', (string) $weight_row['importer_names'])));
                        }

                        if (!empty($weight_row['assessor_names'])) {
                            $assessor_names = array_filter(array_map('trim', explode('|||', (string) $weight_row['assessor_names'])));
                        }
                        ?>

                        <?php if ($index > 0) { ?>
                            <hr>
                        <?php } ?>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="small text-muted"><?php echo h(t('preliminary_weight', 'assessment_date')); ?></div>
                                <div class="font-weight-bold"><?php echo h((string) ($weight_row['assessment_date'] ?? '-')); ?></div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted"><?php echo h(t('preliminary_weight', 'excess_percent')); ?></div>
                                <div class="font-weight-bold"><?php echo h(number_format((float) ($weight_row['excess_percent'] ?? 0), 2)); ?> %</div>
                            </div>

                            <div class="col-md-4 mb-3">
                                <div class="small text-muted"><?php echo h(t('preliminary_weight', 'cc_weight_kg')); ?></div>
                                <div class="font-weight-bold"><?php echo h(number_format((float) ($weight_row['cc_weight_kg'] ?? 0), 2)); ?></div>
                            </div>

                            <div class="col-md-4 mb-3">
                                <div class="small text-muted"><?php echo h(t('preliminary_weight', 'estimated_weight_kg')); ?></div>
                                <div class="font-weight-bold"><?php echo h(number_format((float) ($weight_row['estimated_weight_kg'] ?? 0), 2)); ?></div>
                            </div>

                            <div class="col-md-4 mb-3">
                                <div class="small text-muted"><?php echo h(t('preliminary_weight', 'excess_weight_kg')); ?></div>
                                <div class="font-weight-bold"><?php echo h(number_format((float) ($weight_row['excess_weight_kg'] ?? 0), 2)); ?></div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted mb-2"><?php echo h(t('preliminary_weight', 'importer')); ?></div>
                                <?php if (empty($importer_names)) { ?>
                                    <span class="text-muted">-</span>
                                <?php } else { ?>
                                    <?php foreach ($importer_names as $importer_name) { ?>
                                        <span class="badge badge-info mr-1 mb-1"><?php echo h($importer_name); ?></span>
                                    <?php } ?>
                                <?php } ?>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted mb-2"><?php echo h(t('preliminary_weight', 'assessor')); ?></div>
                                <?php if (empty($assessor_names)) { ?>
                                    <span class="text-muted">-</span>
                                <?php } else { ?>
                                    <?php foreach ($assessor_names as $assessor_name) { ?>
                                        <span class="badge badge-secondary mr-1 mb-1"><?php echo h($assessor_name); ?></span>
                                    <?php } ?>
                                <?php } ?>
                            </div>

                            <div class="col-md-12 mb-2">
                                <div class="small text-muted"><?php echo h(t('preliminary_weight', 'remark')); ?></div>
                                <div><?php echo h((string) ($weight_row['remark'] ?? '-')); ?></div>
                            </div>
                        </div>
                    <?php } ?>
                <?php } ?>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal"><?php echo h(t('common', 'close')); ?></button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="portDetailModal" tabindex="-1" role="dialog" aria-labelledby="portDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="portDetailModalLabel">
                    <?php echo h(t('notification', 'port')); ?>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <?php if (empty($port_rows)) { ?>
                    <div class="alert alert-warning mb-0">
                        <?php echo h(t('notification', 'no_port_data')); ?>
                    </div>
                <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th><?php echo h(t('notification_port', 'order')); ?></th>
                                    <th><?php echo h(t('notification_port', 'port')); ?></th>
                                    <th><?php echo h(t('notification_port', 'province')); ?></th>
                                    <th><?php echo h(t('notification_port', 'arrival_date')); ?></th>
                                    <th><?php echo h(t('notification_port', 'arrival_time')); ?></th>
                                    <th><?php echo h(t('notification_port', 'unloading_date')); ?></th>
                                    <th><?php echo h(t('notification_port', 'unloading_time')); ?></th>
                                    <th><?php echo h(t('notification_port', 'remark')); ?></th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($port_rows as $row) { ?>
                                    <tr>
                                        <td><?php echo h($row['port_order']); ?></td>
                                        <td>
                                            <?php echo h((string) ($row['port_name_th'] ?? '-')); ?>

                                            <?php if (!empty($row['port_name_en'])) { ?>
                                                <br>
                                                <small class="text-muted"><?php echo h($row['port_name_en']); ?></small>
                                            <?php } ?>

                                            <?php if (!empty($row['port_license_no'])) { ?>
                                                <br>
                                                <small class="text-muted"><?php echo h($row['port_license_no']); ?></small>
                                            <?php } ?>
                                        </td>
                                        <td><?php echo h((string) ($row['province'] ?? '-')); ?></td>
                                        <td><?php echo h((string) ($row['arrival_date'] ?? '-')); ?></td>
                                        <td><?php echo h((string) ($row['arrival_time'] ?? '-')); ?></td>
                                        <td><?php echo h((string) ($row['unloading_date'] ?? '-')); ?></td>
                                        <td><?php echo h((string) ($row['unloading_time'] ?? '-')); ?></td>
                                        <td><?php echo h((string) ($row['remark'] ?? '-')); ?></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                <?php } ?>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal"><?php echo h(t('common', 'close')); ?></button>
            </div>
        </div>
    </div>
</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>