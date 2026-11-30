<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';
require_once PRIVATE_PATH . '/helpers/vessel_status_display.php';
require_once PRIVATE_PATH . '/classes/VesselAttachmentService.php';

require_login();
require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

$page_title = t('vessel', 'menu_vessel_master');
$show_top_search = false;
$show_notifications = true;
$extra_css = [url_for('/assets/css/vessel-documents.css')];

$current_role = (string)($session->role ?? '');
$current_user_id = (int)($session->get_user_id() ?? 0);
$can_manage_licenses = $current_role === 'liaison';
$can_manage_compliance = CompliancePermissionService::canManageAll($current_role);
$can_add_compliance = CompliancePermissionService::canCreate($current_role);
$compliance_status_options = $can_manage_compliance
    ? ['ACTIVE', 'CANCELLED', 'DELETED', 'ALL']
    : ['ACTIVE', 'CANCELLED', 'ALL'];

$compliance_status = strtoupper(trim((string)($_GET['compliance_status'] ?? 'ACTIVE')));
if (!in_array($compliance_status, $compliance_status_options, true)) {
    $compliance_status = 'ACTIVE';
}

if (!$can_manage_compliance && $compliance_status === 'DELETED') {
    $compliance_status = 'ACTIVE';
}

$compliance_page = max(1, (int)($_GET['compliance_page'] ?? 1));
$compliance_per_page = 10;
$compliance_offset = ($compliance_page - 1) * $compliance_per_page;

$database = Database::connect();
$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

VesselLicenseStatusService::syncForVessel($database, $id, 'vessel_model_view');

$sql = "
    SELECT
        id,
        license_no,
        vessel_name,
        owner_name,
        vessel_type,
        flag_country,
        registry_id,
        imo_number,
        call_sign,
        length_m,
        width_m,
        gross_tonnage_gt,
        lbr_ratio,
        source_system,
        data_status,
        is_active,
        manual_deactivated,
        first_seen_batch_id,
        last_seen_batch_id,
        last_seen_at,
        created_at,
        updated_at
    FROM vessel_master
    WHERE id = :id
      AND deleted_at IS NULL
    LIMIT 1
";

$stmt = $database->prepare($sql);
$stmt->bindValue(':id', $id, PDO::PARAM_INT);
$stmt->execute();
$vessel = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vessel) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

$sql_licenses = "
    SELECT id, license_no, expiry_date, is_active, manual_deactivated
    FROM vessel_licenses
    WHERE vessel_id = :vessel_id
    ORDER BY id DESC
";
$stmt_licenses = $database->prepare($sql_licenses);
$stmt_licenses->bindValue(':vessel_id', $id, PDO::PARAM_INT);
$stmt_licenses->execute();
$licenses = $stmt_licenses->fetchAll(PDO::FETCH_ASSOC) ?: [];

$attachment_settings = require PRIVATE_PATH . '/config/vessel_attachments.php';
$attachments_enabled = !empty($attachment_settings['enabled']) && VesselAttachmentService::canRead($current_role);
$vessel_attachments = [];
$attachment_error = false;
if ($attachments_enabled) {
    try {
        $attachment_service = new VesselAttachmentService($database,$attachment_settings);
        $vessel_attachments = $attachment_service->listForVessel($id,$current_role);
    } catch (Throwable $exception) {
        error_log('[VESSEL_ATTACHMENT_LIST] ' . $exception->getMessage());
        $attachment_error = true;
    }
}

$status_where_sql = '';
$status_params = [':vessel_master_id' => $id];

if ($compliance_status === 'ACTIVE') {
    $status_where_sql = ' AND record_status = :record_status';
    $status_params[':record_status'] = 'ACTIVE';
} elseif ($compliance_status === 'CANCELLED') {
    $status_where_sql = ' AND record_status = :record_status';
    $status_params[':record_status'] = 'CANCELLED';
} elseif ($compliance_status === 'DELETED' && $can_manage_compliance) {
    $status_where_sql = ' AND record_status = :record_status';
    $status_params[':record_status'] = 'DELETED';
} elseif ($compliance_status === 'ALL' && !$can_manage_compliance) {
    $status_where_sql = " AND record_status IN ('ACTIVE', 'CANCELLED')";
}

$summary_sql = "
    SELECT
        COUNT(*) AS total_active_records,
        SUM(CASE WHEN record_group = 'LEGAL_VIOLATION' THEN 1 ELSE 0 END) AS legal_violation_count,
        SUM(CASE WHEN record_group = 'ADMINISTRATIVE_ACTION' THEN 1 ELSE 0 END) AS administrative_action_count,
        SUM(CASE WHEN record_group = 'ABNORMAL_EVENT' THEN 1 ELSE 0 END) AS abnormal_event_count,
        MAX(record_date) AS latest_record_date
    FROM vessel_compliance_records
    WHERE vessel_master_id = :vessel_master_id
      AND record_status = 'ACTIVE'
";

$stmt_summary = $database->prepare($summary_sql);
$stmt_summary->bindValue(':vessel_master_id', $id, PDO::PARAM_INT);
$stmt_summary->execute();
$compliance_summary = $stmt_summary->fetch(PDO::FETCH_ASSOC) ?: [];

$latest_sql = "
    SELECT id, record_date, title, record_group, record_type_id, source_agency, case_status, fine_amount, fine_currency, record_status, created_by, created_at
    FROM vessel_compliance_records
    WHERE vessel_master_id = :vessel_master_id
      AND record_status = 'ACTIVE'
    ORDER BY record_date DESC, id DESC
    LIMIT 1
";

$stmt_latest = $database->prepare($latest_sql);
$stmt_latest->bindValue(':vessel_master_id', $id, PDO::PARAM_INT);
$stmt_latest->execute();
$latest_compliance_record = $stmt_latest->fetch(PDO::FETCH_ASSOC) ?: null;

$currency_sql = "
    SELECT COALESCE(NULLIF(fine_currency, ''), '-') AS fine_currency_label, SUM(fine_amount) AS total_amount
    FROM vessel_compliance_records
    WHERE vessel_master_id = :vessel_master_id
      AND record_status = 'ACTIVE'
      AND fine_amount IS NOT NULL
    GROUP BY COALESCE(NULLIF(fine_currency, ''), '-')
    ORDER BY fine_currency_label ASC
";

$stmt_currency = $database->prepare($currency_sql);
$stmt_currency->bindValue(':vessel_master_id', $id, PDO::PARAM_INT);
$stmt_currency->execute();
$fine_amount_summary = $stmt_currency->fetchAll(PDO::FETCH_ASSOC) ?: [];

$count_sql = "
    SELECT COUNT(*)
    FROM vessel_compliance_records
    WHERE vessel_master_id = :vessel_master_id
" . $status_where_sql;

$stmt_count = $database->prepare($count_sql);
foreach ($status_params as $param_name => $param_value) {
    $stmt_count->bindValue($param_name, $param_value, is_int($param_value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt_count->execute();
$compliance_record_count = (int)$stmt_count->fetchColumn();

$list_sql = "
    SELECT
        vcr.id,
        vcr.record_date,
        vcr.record_group,
        vcr.title,
        vcr.source_agency,
        vcr.case_status,
        vcr.fine_amount,
        vcr.fine_currency,
        vcr.record_status,
        vcr.created_by,
        vcr.created_at,
        rcrt.record_name_th,
        rcrt.record_name_en,
        rcrt.record_code,
        cu.full_name AS created_by_name,
        cu.username AS created_by_username
    FROM vessel_compliance_records vcr
    INNER JOIN ref_compliance_record_types rcrt
        ON rcrt.id = vcr.record_type_id
    LEFT JOIN users cu
        ON cu.id = vcr.created_by
    WHERE vcr.vessel_master_id = :vessel_master_id
" . $status_where_sql . "
    ORDER BY vcr.record_date DESC, vcr.id DESC
    LIMIT :limit OFFSET :offset
";

$stmt_compliance = $database->prepare($list_sql);
foreach ($status_params as $param_name => $param_value) {
    $stmt_compliance->bindValue($param_name, $param_value, is_int($param_value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt_compliance->bindValue(':limit', $compliance_per_page, PDO::PARAM_INT);
$stmt_compliance->bindValue(':offset', $compliance_offset, PDO::PARAM_INT);
$stmt_compliance->execute();
$compliance_records = $stmt_compliance->fetchAll(PDO::FETCH_ASSOC) ?: [];

$total_compliance_pages = max(1, (int)ceil($compliance_record_count / $compliance_per_page));
if ($compliance_page > $total_compliance_pages) {
    $compliance_page = $total_compliance_pages;
    $compliance_offset = ($compliance_page - 1) * $compliance_per_page;
}

function vessel_detail_value($value): string
{
    return $value === null || trim((string) $value) === '' ? "\u{2014}" : (string) $value;
}

$vessel_detail_groups = [
    'identity_section' => [
        'id' => 'id',
        'vessel_name' => 'vessel_name',
        'registry_id' => 'registry_id',
        'license_no' => 'master_license_no',
        'flag_country' => 'flag_country',
        'vessel_type' => 'vessel_type',
        'owner_name' => 'owner_name',
        'imo_number' => 'imo_number',
        'call_sign' => 'call_sign',
        'data_status' => 'status',
    ],
    'dimensions_section' => [
        'length_m' => 'length_with_unit',
        'width_m' => 'width_with_unit',
        'gross_tonnage_gt' => 'gross_tonnage_with_unit',
        'lbr_ratio' => 'lbr_ratio',
    ],
    'import_history_section' => [
        'source_system' => 'source_system',
        'first_seen_batch_id' => 'first_seen_batch',
        'last_seen_batch_id' => 'last_seen_batch',
        'last_seen_at' => 'last_seen_at',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ],
];

function vessel_compliance_history_status_label(string $status): string
{
    switch (strtoupper($status)) {
        case 'ACTIVE':
            return t('compliance', 'active_records');
        case 'CANCELLED':
            return t('compliance', 'cancelled_records');
        case 'DELETED':
            return t('compliance', 'deleted_records');
        case 'ALL':
        default:
            return t('compliance', 'all_records');
    }
}

function vessel_compliance_history_status_badge(string $status): string
{
    switch (strtoupper($status)) {
        case 'ACTIVE':
            return 'badge-success';
        case 'CANCELLED':
            return 'badge-warning';
        case 'DELETED':
            return 'badge-dark';
        default:
            return 'badge-secondary';
    }
}

function vessel_compliance_history_record_group_badge(string $group): string
{
    switch (strtoupper($group)) {
        case 'LEGAL_VIOLATION':
            return 'badge-danger';
        case 'ADMINISTRATIVE_ACTION':
            return 'badge-warning';
        case 'ABNORMAL_EVENT':
            return 'badge-info';
        default:
            return 'badge-secondary';
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <?php if (!empty($_SESSION['success_message'])) { ?>
        <div class="alert alert-success" role="status"><?= h($_SESSION['success_message']); ?></div>
        <?php unset($_SESSION['success_message']); ?>
    <?php } ?>

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?= h(t('common', 'view')); ?></h1>

        <a href="<?= url_for('/vessel/vessel_master.php'); ?>" class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?= h(t('common', 'back')); ?>
        </a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('vessel', 'menu_vessel_master')); ?></h6>
        </div>

        <div class="card-body">
            <?php foreach ($vessel_detail_groups as $group_label => $fields) { ?>
                <h6 class="font-weight-bold text-primary border-bottom pb-2 mb-3"><?= h(t('vessel', $group_label)); ?></h6>
                <div class="row">
                    <?php foreach ($fields as $field => $label) { ?>
                        <?php
                        $value = $vessel[$field] ?? null;
                        ?>
                        <div class="col-md-4 mb-3" data-vessel-field="<?= h($field); ?>">
                            <div class="small text-muted"><?= h(t('vessel', $label)); ?></div>
                            <?php if ($field === 'data_status') { ?>
                                <?php $status_licenses = $licenses; include SHARED_PATH . '/vessel_status.php'; ?>
                            <?php } else { ?>
                                <div class="font-weight-bold text-break"><?= h(vessel_detail_value($value)); ?></div>
                            <?php } ?>
                        </div>
                    <?php } ?>
                    <?php if ($group_label === 'identity_section') { ?>
                        <div class="col-md-12 mb-3">
                            <div class="small text-muted mb-2"><?= h(t('vessel', 'related_licenses')); ?></div>
                            <div class="small text-muted mb-2"><?= h(t('vessel', 'license_status_note')); ?></div>
                            <?php if (empty($licenses)) { ?>
                                <div class="text-muted">&mdash;</div>
                            <?php } else { ?>
                                <?php foreach ($licenses as $license_item) { ?>
                                    <?php
                                    $license_active = (int) $license_item['is_active'] === 1;
                                    $license_held = (int) $license_item['manual_deactivated'] === 1;
                                    $target_status = $license_held ? 1 : 0;
                                    $command_label = t('vessel', $license_held ? 'activate_license' : 'deactivate_license');
                                    $target_label = $command_label;
                                    ?>
                                    <div class="d-flex flex-wrap align-items-center justify-content-between border-bottom py-2" data-license-id="<?= h((string) $license_item['id']); ?>">
                                        <span class="text-break mr-2">
                                            <?= h(vessel_detail_value($license_item['license_no'])); ?>
                                            <span class="small text-muted d-block"><?= h(t('vessel', 'license_expiry_date')); ?>: <?= h(vessel_detail_value($license_item['expiry_date'] ?? null)); ?></span>
                                            <?php if ($license_held) { ?><span class="small text-muted d-block"><?= h(t('vessel', 'manually_deactivated')); ?></span><?php } ?>
                                        </span>
                                        <div class="d-inline-flex align-items-center flex-shrink-0">
                                            <span class="badge <?= $license_active ? 'badge-success' : 'badge-secondary'; ?> mr-2" data-license-status="<?= $license_active ? '1' : '0'; ?>"><?= h(t('vessel', $license_active ? 'license_active' : 'license_inactive')); ?></span>
                                            <?php if ($can_manage_licenses) { ?>
                                                <form method="post" action="<?= url_for('/vessel/license_status.php'); ?>" class="js-license-status-form d-inline" data-confirm="<?= h(sprintf(t('vessel', 'license_status_confirm'), $license_item['license_no'], $target_label)); ?>">
                                                    <?= csrf_field(); ?>
                                                    <input type="hidden" name="vessel_id" value="<?= h((string) $id); ?>">
                                                    <input type="hidden" name="license_id" value="<?= h((string) $license_item['id']); ?>">
                                                    <input type="hidden" name="is_active" value="<?= $target_status; ?>">
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm" title="<?= h($command_label); ?>" aria-label="<?= h($command_label); ?>">
                                                        <i class="fas <?= $license_held ? 'fa-toggle-off' : 'fa-toggle-on'; ?>" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            <?php } ?>
                                        </div>
                                    </div>
                                <?php } ?>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
    </div>

    <?php if ($attachments_enabled) { include SHARED_PATH . '/vessel_attachments.php'; } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap">
            <div>
                <h6 class="m-0 font-weight-bold text-primary"><?= h(t('compliance', 'compliance_history')); ?></h6>
                <div class="small text-muted"><?= h(t('compliance', 'no_vessel_no_compliance')); ?></div>
            </div>

            <?php if ($can_add_compliance) { ?>
                <a href="<?= url_for('/compliance_records/add.php?vessel_master_id=' . urlencode((string) $vessel['id'])); ?>" class="btn btn-primary btn-sm mt-2 mt-md-0">
                    <i class="fas fa-plus fa-sm text-white-50 mr-1"></i>
                    <?= h(t('compliance', 'add_compliance_record')); ?>
                </a>
            <?php } ?>
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card border-left-primary shadow h-100 py-2">
                        <div class="card-body">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1"><?= h(t('compliance', 'total_compliance_records')); ?></div>
                            <div class="h4 mb-0 font-weight-bold text-gray-800"><?= number_format((int)($compliance_summary['total_active_records'] ?? 0)); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card border-left-danger shadow h-100 py-2">
                        <div class="card-body">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1"><?= h(t('compliance', 'legal_violations')); ?></div>
                            <div class="h4 mb-0 font-weight-bold text-gray-800"><?= number_format((int)($compliance_summary['legal_violation_count'] ?? 0)); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card border-left-warning shadow h-100 py-2">
                        <div class="card-body">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1"><?= h(t('compliance', 'administrative_actions')); ?></div>
                            <div class="h4 mb-0 font-weight-bold text-gray-800"><?= number_format((int)($compliance_summary['administrative_action_count'] ?? 0)); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card border-left-info shadow h-100 py-2">
                        <div class="card-body">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1"><?= h(t('compliance', 'abnormal_events')); ?></div>
                            <div class="h4 mb-0 font-weight-bold text-gray-800"><?= number_format((int)($compliance_summary['abnormal_event_count'] ?? 0)); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card border-left-success shadow h-100 py-2">
                        <div class="card-body">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1"><?= h(t('compliance', 'latest_compliance_record')); ?></div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= h((string)($latest_compliance_record['title'] ?? t('compliance', 'no_compliance_history'))); ?></div>
                            <div class="small text-muted">
                                <?= h((string)($latest_compliance_record['record_date'] ?? ($compliance_summary['latest_record_date'] ?? '-'))); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card border-left-secondary shadow h-100 py-2">
                        <div class="card-body">
                            <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1"><?= h(t('compliance', 'total_fine_amount')); ?></div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php if (empty($fine_amount_summary)) { ?>
                                    -
                                <?php } else { ?>
                                    <?php foreach ($fine_amount_summary as $fine_row) { ?>
                                        <div><?= h((string)$fine_row['fine_currency_label']); ?> <?= h(number_format((float)($fine_row['total_amount'] ?? 0), 2)); ?></div>
                                    <?php } ?>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-end justify-content-between mb-3">
                <form method="get" class="form-inline mb-2 mb-md-0">
                    <input type="hidden" name="id" value="<?= h((string)$vessel['id']); ?>">
                    <label class="mr-2 mb-0" for="compliance_status"><?= h(t('compliance', 'record_status')); ?></label>
                    <select name="compliance_status" id="compliance_status" class="form-control form-control-sm mr-2">
                        <?php foreach ($compliance_status_options as $status_option) { ?>
                            <option value="<?= h($status_option); ?>" <?= $compliance_status === $status_option ? 'selected' : ''; ?>><?= h(vessel_compliance_history_status_label($status_option)); ?></option>
                        <?php } ?>
                    </select>
                    <button type="submit" class="btn btn-sm btn-outline-primary"><?= h(t('compliance', 'search_button')); ?></button>
                </form>
            </div>

            <?php if (empty($compliance_records)) { ?>
                <div class="alert alert-light border mb-0">
                    <?= h(t('compliance', 'no_compliance_history')); ?>
                </div>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover mb-0">
                        <thead>
                            <tr>
                                <th><?= h(t('compliance', 'record_date')); ?></th>
                                <th><?= h(t('compliance', 'record_group')); ?></th>
                                <th><?= h(t('compliance', 'record_type')); ?></th>
                                <th><?= h(t('compliance', 'title')); ?></th>
                                <th><?= h(t('compliance', 'source_agency')); ?></th>
                                <th><?= h(t('compliance', 'case_status')); ?></th>
                                <th><?= h(t('compliance', 'fine_amount')); ?></th>
                                <th><?= h(t('compliance', 'currency')); ?></th>
                                <th><?= h(t('compliance', 'record_status')); ?></th>
                                <th><?= h(t('compliance', 'created_by')); ?></th>
                                <th><?= h(t('compliance', 'created_at')); ?></th>
                                <th><?= h(t('compliance', 'view')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($compliance_records as $compliance_record) { ?>
                                <?php
                                    $record_type_label = ($_SESSION['lang'] ?? 'th') === 'en'
                                        ? (string)($compliance_record['record_name_en'] ?? '')
                                        : (string)($compliance_record['record_name_th'] ?? '');
                                    if ($record_type_label === '') {
                                        $record_type_label = (string)($compliance_record['record_code'] ?? '-');
                                    }

                                    $created_by_label = (string)($compliance_record['created_by_name'] ?? '');
                                    if ($created_by_label === '') {
                                        $created_by_label = (string)($compliance_record['created_by_username'] ?? '-');
                                    }
                                ?>
                                <tr>
                                    <td><?= h((string)($compliance_record['record_date'] ?? '-')); ?></td>
                                    <td><span class="badge <?= h(vessel_compliance_history_record_group_badge((string)($compliance_record['record_group'] ?? ''))); ?>"><?= h(t('compliance', 'group_' . strtolower((string)($compliance_record['record_group'] ?? '')))); ?></span></td>
                                    <td><?= h($record_type_label); ?></td>
                                    <td><?= h((string)($compliance_record['title'] ?? '-')); ?></td>
                                    <td><?= h((string)($compliance_record['source_agency'] ?? '-')); ?></td>
                                    <td><?= h((string)($compliance_record['case_status'] ?? '-')); ?></td>
                                    <td><?= $compliance_record['fine_amount'] !== null && $compliance_record['fine_amount'] !== '' ? h(number_format((float)$compliance_record['fine_amount'], 2)) : '-'; ?></td>
                                    <td><?= h((string)($compliance_record['fine_currency'] ?? '-')); ?></td>
                                    <td><span class="badge <?= h(vessel_compliance_history_status_badge((string)($compliance_record['record_status'] ?? ''))); ?>"><?= h(t('compliance', strtolower((string)($compliance_record['record_status'] ?? '')))); ?></span></td>
                                    <td><?= h($created_by_label); ?></td>
                                    <td><?= h((string)($compliance_record['created_at'] ?? '-')); ?></td>
                                    <td>
                                        <a class="btn btn-sm btn-outline-info" href="<?= url_for('/compliance_records/view.php?id=' . urlencode((string)$compliance_record['id'])); ?>">
                                            <?= h(t('compliance', 'view')); ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_compliance_pages > 1) { ?>
                    <?php
                        $pagination_query_base = [
                            'id' => $id,
                            'compliance_status' => $compliance_status,
                        ];
                    ?>
                    <nav aria-label="Compliance history pagination" class="mt-3">
                        <ul class="pagination pagination-sm mb-0">
                            <li class="page-item <?= $compliance_page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="<?= url_for('/vessel/view.php?' . http_build_query($pagination_query_base + ['compliance_page' => max(1, $compliance_page - 1)])); ?>">&laquo;</a>
                            </li>
                            <?php for ($page_number = max(1, $compliance_page - 2); $page_number <= min($total_compliance_pages, $compliance_page + 2); $page_number++) { ?>
                                <li class="page-item <?= $page_number === $compliance_page ? 'active' : ''; ?>">
                                    <a class="page-link" href="<?= url_for('/vessel/view.php?' . http_build_query($pagination_query_base + ['compliance_page' => $page_number])); ?>"><?= h((string)$page_number); ?></a>
                                </li>
                            <?php } ?>
                            <li class="page-item <?= $compliance_page >= $total_compliance_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="<?= url_for('/vessel/view.php?' . http_build_query($pagination_query_base + ['compliance_page' => min($total_compliance_pages, $compliance_page + 1)])); ?>">&raquo;</a>
                            </li>
                        </ul>
                    </nav>
                <?php } ?>
            <?php } ?>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<?php if ($can_manage_licenses) { ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-license-status-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            Swal.fire({
                title: <?= json_encode(t('vessel', 'confirm_license_status')); ?>,
                text: form.getAttribute('data-confirm'),
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: <?= json_encode(t('topbar', 'confirm')); ?>,
                cancelButtonText: <?= json_encode(t('common', 'cancel')); ?>
            }).then(function (result) {
                if (result.isConfirmed) {
                    form.querySelector('button[type="submit"]').disabled = true;
                    form.submit();
                }
            });
        });
    });
});
</script>
<?php } ?>
