<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

$current_role = (string)($session->role ?? '');
if (!CompliancePermissionService::canView($current_role)) {
    set_flash_message(t('compliance', 'no_permission'));
    redirect_to(url_for('/index.php'));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id <= 0) {
    set_flash_message(t('compliance', 'record_not_found'));
    redirect_to(url_for('/compliance_records/index.php'));
}

$database = Database::connect();
$row = ComplianceRecordService::fetchRecordDetailById($database, (int)$id);
$raw_row = ComplianceRecordService::fetchRawRecordById($database, (int)$id);

if ($row === null || $raw_row === null) {
    set_flash_message(t('compliance', 'record_not_found'));
    redirect_to(url_for('/compliance_records/index.php'));
}

$current_user_id = (int)($session->get_user_id() ?? 0);
$can_edit = CompliancePermissionService::canEditRecord($current_role, $raw_row, $current_user_id);
$can_cancel = CompliancePermissionService::canCancelRecord($current_role, $raw_row, $current_user_id);
$can_delete = CompliancePermissionService::canDeleteRecord($current_role) && (string)($raw_row['record_status'] ?? '') !== 'DELETED';

function compliance_view_text($value): string
{
    $text = trim((string)($value ?? ''));
    return $text === '' ? '-' : h($text);
}

function compliance_view_country(array $row): string
{
    $lang = $_SESSION['lang'] ?? 'th';
    $country = $lang === 'en'
        ? trim((string)($row['incident_country_en'] ?? ''))
        : trim((string)($row['incident_country_th'] ?? ''));

    if ($country === '') {
        $country = trim((string)($row['incident_country_en'] ?? ''));
    }

    return $country === '' ? '-' : h($country);
}

function compliance_flag_value($value): string
{
    return (int)$value === 1 ? h(t('compliance', 'yes')) : h(t('compliance', 'no'));
}

$page_title = t('compliance', 'view_record');
$show_top_search = false;
$show_notifications = true;

include SHARED_PATH . '/header.php';
include SHARED_PATH . '/sidebar.php';
include SHARED_PATH . '/topbar.php';
?>

<div class="container-fluid">
  <?php if (($message = get_flash_message()) !== '') { ?>
    <div class="alert alert-info"><?php echo h($message); ?></div>
  <?php } ?>

  <div class="d-sm-flex align-items-center justify-content-between mb-4">
    <div>
      <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('compliance', 'view_record')); ?> #<?php echo h((string)$row['id']); ?></h1>
      <p class="mb-0 text-muted"><?php echo h((string)($row['title'] ?? '')); ?></p>
    </div>
    <div class="d-flex flex-wrap">
      <?php if ($can_edit) { ?>
        <a href="<?php echo url_for('/compliance_records/edit.php?id=' . urlencode((string)$row['id'])); ?>" class="btn btn-warning btn-sm mr-2 mb-2"><i class="fas fa-edit mr-1"></i><?php echo h(t('compliance', 'edit_record')); ?></a>
      <?php } ?>
      <a href="<?php echo url_for('/compliance_records/index.php'); ?>" class="btn btn-secondary btn-sm mb-2"><i class="fas fa-arrow-left mr-1"></i><?php echo h(t('compliance', 'back_to_list')); ?></a>
    </div>
  </div>

  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb bg-white shadow-sm py-2 px-3">
      <li class="breadcrumb-item"><a href="<?php echo url_for('/index.php'); ?>"><?php echo h(t('compliance', 'breadcrumb_home')); ?></a></li>
      <li class="breadcrumb-item"><a href="<?php echo url_for('/compliance_records/index.php'); ?>"><?php echo h(t('compliance', 'breadcrumb_module')); ?></a></li>
      <li class="breadcrumb-item active" aria-current="page"><?php echo h(t('compliance', 'view_record')); ?></li>
    </ol>
  </nav>

  <div class="row mb-3">
    <div class="col-md-4 mb-2"><?php echo ComplianceRecordService::renderBadge('group', (string)($row['record_group'] ?? '')); ?></div>
    <div class="col-md-4 mb-2"><?php echo ComplianceRecordService::renderBadge('verification_status', (string)($row['verification_status'] ?? '')); ?></div>
    <div class="col-md-4 mb-2"><?php echo ComplianceRecordService::renderBadge('record_status', (string)($row['record_status'] ?? '')); ?></div>
  </div>

  <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'vessel_master')); ?></h6></div><div class="card-body"><div class="row"><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'vessel_master_id')); ?></div><div class="font-weight-bold"><?php echo h((string)$row['vessel_master_id']); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'vessel_name')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['vessel_name'] ?? null); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'registry_number')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['registry_id'] ?? null); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'flag_country')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text(($_SESSION['lang'] ?? 'th') === 'en' ? ($row['vessel_flag_country_en'] ?? $row['flag_country_snapshot'] ?? null) : (($row['vessel_flag_country_th'] ?? '') !== '' ? $row['vessel_flag_country_th'] : ($row['vessel_flag_country_en'] ?? $row['flag_country_snapshot'] ?? null))); ?></div></div></div></div></div>

  <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'source_references')); ?></h6></div><div class="card-body"><div class="row"><div class="col-md-6 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'notification_reference')); ?></div><div class="font-weight-bold"><?php if (!empty($row['notification_id'])) { ?><a href="<?php echo url_for('/inspector/notification/view.php?id=' . urlencode((string)$row['notification_id'])); ?>"><?php echo h((string)$row['notification_id']); ?></a><?php } else { echo '-'; } ?></div></div><div class="col-md-6 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'transhipment_reference')); ?></div><div class="font-weight-bold"><?php if (!empty($row['transhipment_control_id'])) { ?><a href="<?php echo url_for('/transhipment_controls/view.php?id=' . urlencode((string)$row['transhipment_control_id'])); ?>"><?php echo h((string)$row['transhipment_control_id']); ?></a><?php } else { echo '-'; } ?></div></div></div></div></div>

  <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'record_classification')); ?></h6></div><div class="card-body"><div class="row"><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'record_group')); ?></div><div class="font-weight-bold"><?php echo ComplianceRecordService::renderBadge('group', (string)$row['record_group']); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'record_type')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text((($_SESSION['lang'] ?? 'th') === 'en') ? ($row['record_name_en'] ?? null) : ($row['record_name_th'] ?? null)); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'record_code')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['record_code'] ?? null); ?></div></div></div></div></div>

  <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'event_information')); ?></h6></div><div class="card-body"><div class="row"><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'record_date')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['record_date'] ?? null); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'detected_date')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['detected_date'] ?? null); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'country')); ?></div><div class="font-weight-bold"><?php echo compliance_view_country($row); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'location')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['location_text'] ?? null); ?></div></div></div><div class="row"><div class="col-12 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'title')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['title'] ?? null); ?></div></div><div class="col-12 mb-0"><div class="small text-muted"><?php echo h(t('compliance', 'description')); ?></div><div><?php echo nl2br(h((string)($row['description'] ?? '-'))); ?></div></div></div></div></div>

  <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'source_information')); ?></h6></div><div class="card-body"><div class="row"><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'source_type')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['source_type'] ?? null); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'source_agency')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['source_agency'] ?? null); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'source_reference_no')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['source_reference_no'] ?? null); ?></div></div></div></div></div>

  <?php if (trim((string)($row['legal_reference'] ?? '')) !== '' || trim((string)($row['case_reference_no'] ?? '')) !== '' || trim((string)($row['case_status'] ?? '')) !== '' || $row['fine_amount'] !== null || trim((string)($row['fine_currency'] ?? '')) !== '') { ?>
    <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'legal_information')); ?></h6></div><div class="card-body"><div class="row"><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'legal_reference')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['legal_reference'] ?? null); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'case_reference_no')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['case_reference_no'] ?? null); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'case_status')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['case_status'] ?? null); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'fine_amount')); ?></div><div class="font-weight-bold"><?php echo $row['fine_amount'] !== null && $row['fine_amount'] !== '' ? h(number_format((float)$row['fine_amount'], 2)) : '-'; ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'fine_currency')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['fine_currency'] ?? null); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'imprisonment_days')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['imprisonment_days'] ?? null); ?></div></div></div></div></div>
  <?php } ?>

  <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'measures')); ?></h6></div><div class="card-body"><div class="row"><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'imprisonment')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['imprisonment_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'vessel_detained')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['vessel_detained_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'vessel_seized')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['vessel_seized_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'catch_seized')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['catch_seized_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'gear_seized')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['gear_seized_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'license_suspended')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['license_suspended_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'license_revoked')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['license_revoked_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'port_entry_denied')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['port_entry_denied_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'transhipment_denied')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['transhipment_denied_flag'] ?? 0); ?></div></div><div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'inspection_refused')); ?></div><div class="font-weight-bold"><?php echo compliance_flag_value($row['inspection_refused_flag'] ?? 0); ?></div></div></div><?php if (trim((string)($row['action_taken'] ?? '')) !== '') { ?><div class="small text-muted"><?php echo h(t('compliance', 'action_taken')); ?></div><div class="mb-3"><?php echo nl2br(h((string)$row['action_taken'])); ?></div><?php } ?><?php if (trim((string)($row['case_result'] ?? '')) !== '') { ?><div class="small text-muted"><?php echo h(t('compliance', 'case_result')); ?></div><div><?php echo nl2br(h((string)$row['case_result'])); ?></div><?php } ?></div></div>

  <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'created_updated_information')); ?></h6></div><div class="card-body"><div class="row"><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'created_by')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text(($row['created_by_name'] ?? '') !== '' ? $row['created_by_name'] : ($row['created_by_username'] ?? null)); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'created_at')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['created_at'] ?? null); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'updated_by')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text(($row['updated_by_name'] ?? '') !== '' ? $row['updated_by_name'] : ($row['updated_by_username'] ?? null)); ?></div></div><div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('compliance', 'updated_at')); ?></div><div class="font-weight-bold"><?php echo compliance_view_text($row['updated_at'] ?? null); ?></div></div></div></div></div>

  <?php if ($can_cancel || $can_delete) { ?>
    <div class="d-flex flex-wrap mb-4">
      <?php if ($can_cancel) { ?><form method="post" action="<?php echo url_for('/compliance_records/cancel.php'); ?>" class="js-compliance-cancel-form mr-2 mb-2"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo h((string)$row['id']); ?>"><input type="hidden" name="cancel_reason" value=""><input type="hidden" name="confirm_action" value="0"><button type="submit" class="btn btn-outline-secondary"><i class="fas fa-ban mr-1"></i><?php echo h(t('compliance', 'cancel_record')); ?></button></form><?php } ?>
      <?php if ($can_delete) { ?><form method="post" action="<?php echo url_for('/compliance_records/delete.php'); ?>" class="js-compliance-delete-form mb-2"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo h((string)$row['id']); ?>"><input type="hidden" name="delete_reason" value=""><input type="hidden" name="confirm_action" value="0"><button type="submit" class="btn btn-outline-danger"><i class="fas fa-trash-alt mr-1"></i><?php echo h(t('compliance', 'delete_record')); ?></button></form><?php } ?>
    </div>
  <?php } ?>
</div>

<?php
$page_script = '
document.addEventListener("submit", function (event) {
  const form = event.target;
  let reasonFieldName = "";
  let titleText = "";
  if (form.matches(".js-compliance-cancel-form")) {
    reasonFieldName = "cancel_reason";
    titleText = ' . json_encode(t('compliance', 'confirm_cancel')) . ';
  } else if (form.matches(".js-compliance-delete-form")) {
    reasonFieldName = "delete_reason";
    titleText = ' . json_encode(t('compliance', 'confirm_delete')) . ';
  } else {
    return;
  }

  if (form.dataset.confirmed === "1") {
    return;
  }

  event.preventDefault();
  const promptText = reasonFieldName === "cancel_reason" ? ' . json_encode(t('compliance', 'cancel_reason')) . ' : ' . json_encode(t('compliance', 'delete_reason')) . ';
  if (typeof Swal === "undefined") {
    const reason = window.prompt(titleText + "\n\n" + promptText, "");
    if (!reason || !reason.trim()) {
      return;
    }
    form.querySelector("[name=\"" + reasonFieldName + "\"]").value = reason.trim();
    form.querySelector("[name=\"confirm_action\"]").value = "1";
    form.dataset.confirmed = "1";
    form.submit();
    return;
  }

  Swal.fire({
    title: titleText,
    input: "textarea",
    inputLabel: promptText,
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: ' . json_encode(t('compliance', 'confirm')) . ',
    cancelButtonText: ' . json_encode(t('compliance', 'cancel')) . ',
    reverseButtons: true,
    focusCancel: true,
    inputValidator: function (value) {
      if (!value || !value.trim()) {
        return ' . json_encode(t('compliance', 'reason_required')) . ';
      }
      return null;
    }
  }).then(function (result) {
    if (!result.isConfirmed) {
      return;
    }
    form.querySelector("[name=\"" + reasonFieldName + "\"]").value = result.value.trim();
    form.querySelector("[name=\"confirm_action\"]").value = "1";
    form.dataset.confirmed = "1";
    form.submit();
  });
});
';

include SHARED_PATH . '/footer.php';
include SHARED_PATH . '/footer_script.php';
