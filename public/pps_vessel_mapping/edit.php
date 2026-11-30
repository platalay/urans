<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison']);

$can_manage_mapping = in_array((string) ($session->role ?? ''), ['superuser', 'admin'], true);

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/css/custom.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$mapping_id = filter_input(INPUT_GET, 'mapping_id', FILTER_VALIDATE_INT);
if ($mapping_id === false || $mapping_id === null || $mapping_id <= 0) {
    $mapping_id = filter_input(INPUT_POST, 'mapping_id', FILTER_VALIDATE_INT);
}

if ($mapping_id === false || $mapping_id === null || $mapping_id <= 0) {
    $_SESSION['message'] = t('pps', 'mapping_not_found');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/pps_vessel_mapping/index.php'));
}

$mapping_id = (int) $mapping_id;

global $database;

function pps_fetch_mapping(PDO $database, int $mapping_id): ?array
{
    $sql_mapping = "
        SELECT
            pvm.mapping_id,
            pvm.source_vessel_name,
            pvm.source_registration_no,
            pvm.normalized_vessel_name,
            pvm.normalized_registration_no,
            pvm.vessel_id,
            pvm.match_method,
            pvm.confidence_score,
            pvm.remark,
            pvm.verified_by,
            pvm.verified_at,
            pvm.updated_at,
            vm.id AS current_vessel_id,
            vm.registry_id AS current_registry_id,
            vm.vessel_name AS current_vessel_name,
            vm.license_no AS current_license_no,
            vm.vessel_type AS current_vessel_type,
            vm.flag_country AS current_flag_country,
            vm.owner_name AS current_owner_name,
            COALESCE(verifier.full_name, verifier.username) AS verified_by_name
        FROM pps_vessel_mapping pvm
        LEFT JOIN vessel_master vm
            ON vm.id = pvm.vessel_id
        LEFT JOIN users verifier
            ON verifier.id = pvm.verified_by
        WHERE pvm.mapping_id = :mapping_id
        LIMIT 1
    ";

    $stmt_mapping = $database->prepare($sql_mapping);
    $stmt_mapping->execute([
        ':mapping_id' => $mapping_id,
    ]);

    $mapping = $stmt_mapping->fetch(PDO::FETCH_ASSOC);

    return $mapping ?: null;
}

$mapping = pps_fetch_mapping($database, $mapping_id);

if (!$mapping) {
    $_SESSION['message'] = t('pps', 'mapping_not_found');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/pps_vessel_mapping/index.php'));
}

if (is_post_request()) {
    require_roles(['superuser', 'admin']);

    if (!csrf_verify()) {
        $_SESSION['message'] = t('pps', 'invalid_csrf');
        $_SESSION['message_type'] = 'warning';
        redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
    }

    $action = trim((string) ($_POST['action'] ?? ''));
    $verified_by = (int) ($_SESSION['user_id'] ?? 0);
    $mapping = pps_fetch_mapping($database, $mapping_id);

    if (!$mapping) {
        $_SESSION['message'] = t('pps', 'mapping_not_found');
        $_SESSION['message_type'] = 'warning';
        redirect_to(url_for('/pps_vessel_mapping/index.php'));
    }

    $mapping_identity = trim((string) ($mapping['source_vessel_name'] ?? '') . ' ' . (string) ($mapping['source_registration_no'] ?? ''));

    try {
        if ($action === 'change_mapping') {
            $new_vessel_id = filter_var($_POST['vessel_id'] ?? null, FILTER_VALIDATE_INT);
            $change_reason = trim((string) ($_POST['change_reason'] ?? ''));

            if ($new_vessel_id === false || $new_vessel_id === null || $new_vessel_id <= 0) {
                $_SESSION['message'] = t('pps', 'invalid_vessel_id');
                $_SESSION['message_type'] = 'warning';
                redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
            }

            if ($change_reason === '' || (function_exists('mb_strlen') ? mb_strlen($change_reason, 'UTF-8') : strlen($change_reason)) > 500) {
                $_SESSION['message'] = t('pps', 'mapping_reason_required');
                $_SESSION['message_type'] = 'warning';
                redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
            }

            PpsVesselMappingService::changeMapping(
                $database,
                $mapping_id,
                (int) $new_vessel_id,
                $verified_by,
                $change_reason
            );

            $_SESSION['message'] = t('pps', 'mapping_update_success');
            $_SESSION['message_type'] = 'success';
            redirect_to(url_for('/pps_vessel_mapping/index.php'));
        }

        if ($action === 'confirm_name_exact') {
            $is_confirmable = (
                (string) ($mapping['match_method'] ?? '') === 'NAME_EXACT'
                && $mapping['confidence_score'] !== null
                && (float) $mapping['confidence_score'] === 90.00
                && !empty($mapping['vessel_id'])
            );

            if (!$is_confirmable) {
                $_SESSION['message'] = t('pps', 'mapping_confirm_not_allowed');
                $_SESSION['message_type'] = 'warning';
                redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
            }

            $stmt_update = $database->prepare(
                "
                UPDATE pps_vessel_mapping
                SET
                    confidence_score = 100.00,
                    verified_by = :verified_by,
                    verified_at = NOW(),
                    updated_at = NOW()
                WHERE mapping_id = :mapping_id
                  AND match_method = 'NAME_EXACT'
                  AND confidence_score = 90.00
                  AND vessel_id IS NOT NULL
                LIMIT 1
                "
            );
            $stmt_update->execute([
                ':verified_by' => $verified_by,
                ':mapping_id' => $mapping_id,
            ]);

            if ($stmt_update->rowCount() !== 1) {
                $_SESSION['message'] = t('pps', 'mapping_confirm_not_allowed');
                $_SESSION['message_type'] = 'warning';
                redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
            }

            audit_log(
                'PPS_VESSEL_MAPPING_CONFIRM_NAME_EXACT',
                'pps_vessel_mapping',
                $mapping_id,
                sprintf('PPS NAME_EXACT mapping confirmed: %s -> vessel_id %d', $mapping_identity, (int) $mapping['vessel_id'])
            );

            $_SESSION['message'] = t('pps', 'mapping_confirm_success');
            $_SESSION['message_type'] = 'success';
            redirect_to(url_for('/pps_vessel_mapping/index.php'));
        }

        $_SESSION['message'] = t('pps', 'invalid_request_action');
        $_SESSION['message_type'] = 'warning';
        redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
    } catch (DomainException $e) {
        $_SESSION['message'] = t('pps', $e->getMessage());
        $_SESSION['message_type'] = 'warning';
        redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $_SESSION['message'] = t('pps', 'mapping_update_failed');
        $_SESSION['message_type'] = 'danger';
        redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
    }
}

$vessel_search = trim((string) ($_GET['vessel_search'] ?? ''));
$vessel_results = [];
$selected_vessel = null;

if ($vessel_search !== '' || isset($_GET['selected_vessel_id'])) {
    VesselLicenseStatusService::syncAll($database, 'pps_mapping_options');
}

if ($vessel_search !== '') {
    $stmt_vessels = $database->prepare(
        "SELECT id, vessel_name, registry_id, license_no, vessel_type, flag_country, owner_name
         FROM vessel_master
         WHERE deleted_at IS NULL
           AND is_active = 1
           AND (
               vessel_name LIKE :vessel_name
               OR COALESCE(registry_id, '') LIKE :registry_id
               OR license_no LIKE :license_no
           )
         ORDER BY vessel_name ASC, id ASC
         LIMIT 30"
    );
    $search_pattern = '%' . $vessel_search . '%';
    $stmt_vessels->execute([
        ':vessel_name' => $search_pattern,
        ':registry_id' => $search_pattern,
        ':license_no' => $search_pattern,
    ]);
    $vessel_results = $stmt_vessels->fetchAll(PDO::FETCH_ASSOC);
}

$selected_vessel_id = filter_input(INPUT_GET, 'selected_vessel_id', FILTER_VALIDATE_INT);
if ($selected_vessel_id !== false && $selected_vessel_id !== null && $selected_vessel_id > 0) {
    $stmt_selected_vessel = $database->prepare(
        "SELECT id, vessel_name, registry_id, license_no, vessel_type, flag_country, owner_name
         FROM vessel_master
         WHERE id = :vessel_id
           AND deleted_at IS NULL
           AND is_active = 1
         LIMIT 1"
    );
    $stmt_selected_vessel->execute([':vessel_id' => $selected_vessel_id]);
    $selected_vessel = $stmt_selected_vessel->fetch(PDO::FETCH_ASSOC) ?: null;
}

$flash_message = $_SESSION['message'] ?? '';
$flash_message_type = $_SESSION['message_type'] ?? 'info';

if (!in_array($flash_message_type, ['success', 'info', 'warning', 'danger'], true)) {
    $flash_message_type = 'info';
}

unset($_SESSION['message'], $_SESSION['message_type']);

$show_confirm_button = (
    (string) ($mapping['match_method'] ?? '') === 'NAME_EXACT'
    && $mapping['confidence_score'] !== null
    && (float) $mapping['confidence_score'] === 90.00
    && !empty($mapping['vessel_id'])
);

$swal_payload = [
    'ppsVesselName' => (string) ($mapping['source_vessel_name'] ?? '-'),
    'ppsRegistrationNo' => (string) ($mapping['source_registration_no'] ?? '-'),
    'masterVesselName' => (string) ($mapping['current_vessel_name'] ?? '-'),
    'masterRegistryId' => (string) ($mapping['current_registry_id'] ?? '-'),
    'masterLicenseNo' => (string) ($mapping['current_license_no'] ?? '-'),
    'title' => (string) t('pps', 'confirm_same_vessel_title'),
    'message' => (string) t('pps', 'confirm_same_vessel_message'),
    'ppsSection' => (string) t('pps', 'confirm_pps_section'),
    'masterSection' => (string) t('pps', 'confirm_master_section'),
    'ppsVesselNameLabel' => (string) t('pps', 'source_vessel_name'),
    'ppsRegistrationLabel' => (string) t('pps', 'source_registration_no'),
    'masterVesselNameLabel' => (string) t('pps', 'master_vessel_name'),
    'masterRegistryLabel' => (string) t('pps', 'master_registry_id'),
    'masterLicenseLabel' => (string) t('pps', 'master_license'),
    'confirmButtonText' => (string) t('pps', 'confirm_button'),
    'cancelButtonText' => (string) t('pps', 'review_again_button'),
];

$page_title = t('pps', $can_manage_mapping ? 'vessel_mapping_edit_title' : 'vessel_mapping_view_title');
$show_top_search = false;
$show_notifications = true;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?= h(t('pps', $can_manage_mapping ? 'vessel_mapping_edit_title' : 'vessel_mapping_view_title')); ?></h1>
            <p class="mb-0 text-muted"><?= h(t('pps', $can_manage_mapping ? 'vessel_mapping_edit_description' : 'vessel_mapping_view_description')); ?></p>
        </div>
        <a href="<?= url_for('/pps_vessel_mapping/index.php'); ?>" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left mr-1"></i><?= h(t('common', 'back')); ?>
        </a>
    </div>

    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-<?= h($flash_message_type); ?>">
            <?= h($flash_message); ?>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'mapping_source_information')); ?></h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label><?= h(t('pps', 'source_vessel_name')); ?></label>
                    <input type="text" class="form-control" value="<?= h($mapping['source_vessel_name'] ?? ''); ?>" readonly>
                </div>
                <div class="col-md-6 mb-3">
                    <label><?= h(t('pps', 'source_registration_no')); ?></label>
                    <input type="text" class="form-control" value="<?= h($mapping['source_registration_no'] ?? ''); ?>" readonly>
                </div>
                <div class="col-md-6 mb-3">
                    <label><?= h(t('pps', 'normalized_vessel_name')); ?></label>
                    <input type="text" class="form-control" value="<?= h($mapping['normalized_vessel_name'] ?? ''); ?>" readonly>
                </div>
                <div class="col-md-6 mb-3">
                    <label><?= h(t('pps', 'normalized_registration_no')); ?></label>
                    <input type="text" class="form-control" value="<?= h($mapping['normalized_registration_no'] ?? ''); ?>" readonly>
                </div>
                <div class="col-md-4 mb-3">
                    <label><?= h(t('pps', 'match_method')); ?></label>
                    <input type="text" class="form-control" value="<?= h($mapping['match_method'] ?? '-'); ?>" readonly>
                </div>
                <div class="col-md-4 mb-3">
                    <label><?= h(t('pps', 'confidence_score')); ?></label>
                    <input type="text" class="form-control" value="<?= $mapping['confidence_score'] !== null ? h(number_format((float) $mapping['confidence_score'], 2)) : '-'; ?>" readonly>
                </div>
                <div class="col-md-4 mb-3">
                    <label><?= h(t('pps', 'verified_by')); ?></label>
                    <input type="text" class="form-control" value="<?= h($mapping['verified_by_name'] ?? '-'); ?>" readonly>
                </div>
                <div class="col-md-6 mb-3">
                    <label><?= h(t('pps', 'verified_at')); ?></label>
                    <input type="text" class="form-control" value="<?= h($mapping['verified_at'] ?? '-'); ?>" readonly>
                </div>
                <div class="col-md-6 mb-3">
                    <label><?= h(t('pps', 'updated_at')); ?></label>
                    <input type="text" class="form-control" value="<?= h($mapping['updated_at'] ?? '-'); ?>" readonly>
                </div>
                <div class="col-12">
                    <label><?= h(t('pps', 'remark')); ?></label>
                    <textarea class="form-control" rows="3" readonly><?= h($mapping['remark'] ?? ''); ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'current_vessel_mapping')); ?></h6>
        </div>
        <div class="card-body">
            <?php if (!empty($mapping['current_vessel_id'])) { ?>
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr>
                                <th width="30%"><?= h(t('pps', 'vessel_id')); ?></th>
                                <td><?= h($mapping['current_vessel_id']); ?></td>
                            </tr>
                            <tr>
                                <th><?= h(t('pps', 'master_registry_id')); ?></th>
                                <td><?= h($mapping['current_registry_id'] ?? '-'); ?></td>
                            </tr>
                            <tr>
                                <th><?= h(t('pps', 'master_vessel_name')); ?></th>
                                <td><?= h($mapping['current_vessel_name'] ?? '-'); ?></td>
                            </tr>
                            <tr>
                                <th><?= h(t('pps', 'master_license')); ?></th>
                                <td><?= h($mapping['current_license_no'] ?? '-'); ?></td>
                            </tr>
                            <tr>
                                <th><?= h(t('pps', 'master_vessel_type')); ?></th>
                                <td><?= h($mapping['current_vessel_type'] ?? '-'); ?></td>
                            </tr>
                            <tr>
                                <th><?= h(t('pps', 'master_flag_country')); ?></th>
                                <td><?= h($mapping['current_flag_country'] ?? '-'); ?></td>
                            </tr>
                            <tr>
                                <th><?= h(t('pps', 'master_owner_name')); ?></th>
                                <td><?= h($mapping['current_owner_name'] ?? '-'); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php } else { ?>
                <div class="alert alert-secondary mb-0"><?= h(t('pps', 'no_current_mapping')); ?></div>
            <?php } ?>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', $can_manage_mapping ? 'mapping_change_title' : 'search_vessel_master')); ?></h6>
        </div>
        <div class="card-body">
            <?php if ($can_manage_mapping) { ?>
                <p class="text-muted"><?= h(t('pps', 'mapping_change_description')); ?></p>
            <?php } ?>

            <form method="get" class="form-row align-items-end mb-4">
                <input type="hidden" name="mapping_id" value="<?= (int) $mapping_id; ?>">
                <div class="col-md-9 mb-2">
                    <label for="vesselSearch"><?= h(t('pps', 'search_vessel_master')); ?></label>
                    <input
                        type="search"
                        class="form-control"
                        id="vesselSearch"
                        name="vessel_search"
                        value="<?= h($vessel_search); ?>"
                        placeholder="<?= h(t('pps', 'vessel_master_search_placeholder')); ?>"
                    >
                </div>
                <div class="col-md-3 mb-2">
                    <button type="submit" class="btn btn-outline-primary btn-block">
                        <i class="fas fa-search mr-1"></i><?= h(t('pps', 'search')); ?>
                    </button>
                </div>
            </form>

            <?php if ($vessel_search !== '') { ?>
                <?php if (!empty($vessel_results)) { ?>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-hover">
                            <thead>
                                <tr>
                                    <th><?= h(t('pps', 'vessel_id')); ?></th>
                                    <th><?= h(t('pps', 'master_vessel_name')); ?></th>
                                    <th><?= h(t('pps', 'master_registry_id')); ?></th>
                                    <th><?= h(t('pps', 'master_license')); ?></th>
                                    <th><?= h(t('pps', 'master_vessel_type')); ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($vessel_results as $vessel) { ?>
                                    <?php
                                    $compare_url = url_for('/pps_vessel_mapping/edit.php') . '?' . http_build_query([
                                        'mapping_id' => $mapping_id,
                                        'vessel_search' => $vessel_search,
                                        'selected_vessel_id' => (int) $vessel['id'],
                                    ]);
                                    ?>
                                    <tr>
                                        <td><?= h($vessel['id']); ?></td>
                                        <td><?= h($vessel['vessel_name']); ?></td>
                                        <td><?= h($vessel['registry_id'] ?? '-'); ?></td>
                                        <td><?= h($vessel['license_no']); ?></td>
                                        <td><?= h($vessel['vessel_type']); ?></td>
                                        <td class="text-nowrap">
                                            <a class="btn btn-sm btn-outline-secondary" href="<?= h($compare_url); ?>">
                                                <?= h(t('pps', 'compare_vessel')); ?>
                                            </a>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                <?php } else { ?>
                    <div class="alert alert-secondary"><?= h(t('pps', 'no_vessel_master_results')); ?></div>
                <?php } ?>
            <?php } ?>

            <?php if ($selected_vessel) { ?>
                <h6 class="font-weight-bold mb-3"><?= h(t('pps', 'compare_mapping_title')); ?></h6>
                <div class="row mb-4">
                    <div class="col-md-6 mb-3">
                        <div class="border rounded p-3 h-100">
                            <h6 class="font-weight-bold"><?= h(t('pps', 'source_pps_section')); ?></h6>
                            <div><?= h(t('pps', 'source_vessel_name')); ?>: <?= h($mapping['source_vessel_name'] ?? '-'); ?></div>
                            <div><?= h(t('pps', 'source_registration_no')); ?>: <?= h($mapping['source_registration_no'] ?? '-'); ?></div>
                            <div><?= h(t('pps', 'normalized_vessel_name')); ?>: <?= h($mapping['normalized_vessel_name'] ?? '-'); ?></div>
                            <div><?= h(t('pps', 'normalized_registration_no')); ?>: <?= h($mapping['normalized_registration_no'] ?? '-'); ?></div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div class="border rounded p-3 h-100">
                            <h6 class="font-weight-bold"><?= h(t('pps', 'selected_vessel_section')); ?></h6>
                            <div><?= h(t('pps', 'vessel_id')); ?>: <?= h($selected_vessel['id']); ?></div>
                            <div><?= h(t('pps', 'master_vessel_name')); ?>: <?= h($selected_vessel['vessel_name']); ?></div>
                            <div><?= h(t('pps', 'master_registry_id')); ?>: <?= h($selected_vessel['registry_id'] ?? '-'); ?></div>
                            <div><?= h(t('pps', 'master_license')); ?>: <?= h($selected_vessel['license_no']); ?></div>
                            <div><?= h(t('pps', 'master_vessel_type')); ?>: <?= h($selected_vessel['vessel_type']); ?></div>
                            <div><?= h(t('pps', 'master_flag_country')); ?>: <?= h($selected_vessel['flag_country'] ?? '-'); ?></div>
                            <div><?= h(t('pps', 'master_owner_name')); ?>: <?= h($selected_vessel['owner_name'] ?? '-'); ?></div>
                        </div>
                    </div>
                </div>

                <?php if ($can_manage_mapping) { ?>
                    <form method="post" class="border-top pt-3">
                        <?= csrf_field(); ?>
                        <input type="hidden" name="mapping_id" value="<?= (int) $mapping_id; ?>">
                        <input type="hidden" name="action" value="change_mapping">
                        <input type="hidden" name="vessel_id" value="<?= (int) $selected_vessel['id']; ?>">
                        <div class="form-group">
                            <label for="changeReason"><?= h(t('pps', 'mapping_change_reason')); ?></label>
                            <textarea
                                class="form-control"
                                id="changeReason"
                                name="change_reason"
                                rows="3"
                                maxlength="500"
                                required
                            ></textarea>
                        </div>
                        <button type="submit" class="btn btn-warning">
                            <i class="fas fa-exchange-alt mr-1"></i><?= h(t('pps', 'save_mapping_change')); ?>
                        </button>
                    </form>
                <?php } ?>
            <?php } ?>
        </div>
    </div>

    <?php if ($can_manage_mapping && $show_confirm_button) { ?>
        <form
            method="post"
            id="confirmNameExactForm"
            data-swal-payload="<?= h(json_encode($swal_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>"
        >
            <?= csrf_field(); ?>
            <input type="hidden" name="mapping_id" value="<?= (int) $mapping_id; ?>">
            <input type="hidden" name="action" value="confirm_name_exact">
            <button type="submit" class="btn btn-primary" id="confirmNameExactButton">
                <?= h(t('pps', 'confirm_same_vessel_button')); ?>
            </button>
        </form>
    <?php } ?>

</div>

<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>

<?php if ($can_manage_mapping && $show_confirm_button) { ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('confirmNameExactForm');
    var button = document.getElementById('confirmNameExactButton');

    if (!form || !button || typeof Swal === 'undefined') {
        return;
    }

    var payload = {};

    try {
        payload = JSON.parse(form.getAttribute('data-swal-payload') || '{}');
    } catch (error) {
        return;
    }

    button.addEventListener('click', function (event) {
        event.preventDefault();

        var html = ''
            + '<div class="text-left">'
            + '<p class="mb-3">' + payload.message + '</p>'
            + '<div class="mb-2"><strong>' + payload.ppsSection + '</strong></div>'
            + '<div>' + payload.ppsVesselNameLabel + ': ' + payload.ppsVesselName + '</div>'
            + '<div class="mb-3">' + payload.ppsRegistrationLabel + ': ' + (payload.ppsRegistrationNo || '-') + '</div>'
            + '<div class="mb-2"><strong>' + payload.masterSection + '</strong></div>'
            + '<div>' + payload.masterVesselNameLabel + ': ' + payload.masterVesselName + '</div>'
            + '<div>' + payload.masterRegistryLabel + ': ' + (payload.masterRegistryId || '-') + '</div>'
            + '<div>' + payload.masterLicenseLabel + ': ' + (payload.masterLicenseNo || '-') + '</div>'
            + '</div>';

        Swal.fire({
            title: payload.title,
            html: html,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: payload.confirmButtonText,
            cancelButtonText: payload.cancelButtonText,
            reverseButtons: true,
        }).then(function (result) {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>
<?php } ?>