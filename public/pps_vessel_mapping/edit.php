<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison']);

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
    } catch (Throwable $e) {
        error_log($e->getMessage());
        $_SESSION['message'] = t('pps', 'mapping_update_failed');
        $_SESSION['message_type'] = 'danger';
        redirect_to(url_for('/pps_vessel_mapping/edit.php?mapping_id=' . $mapping_id));
    }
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

$page_title = t('pps', 'vessel_mapping_edit_title');
$show_top_search = false;
$show_notifications = true;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?= h(t('pps', 'vessel_mapping_edit_title')); ?></h1>
            <p class="mb-0 text-muted"><?= h(t('pps', 'vessel_mapping_edit_description')); ?></p>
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

    <?php if ($show_confirm_button) { ?>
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

<?php if ($show_confirm_button) { ?>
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