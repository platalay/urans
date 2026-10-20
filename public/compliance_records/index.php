<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

$current_role = (string)($session->role ?? '');
if (!CompliancePermissionService::canView($current_role)) {
    set_flash_message(t('compliance', 'no_permission'));
    redirect_to(url_for('/index.php'));
}

$page_title = t('compliance', 'module_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/sweetalert2/sweetalert2.min.css'),
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js'),
];

$database = Database::connect();
$filters = ComplianceRecordService::sanitizeListFilters($_GET);
$counts = ComplianceRecordService::fetchListCardCounts($database);
$active_record_count = $counts['legal_active'] + $counts['administrative_active'] + $counts['abnormal_active'];
$has_unfiltered_active_history = $counts['total_active'] > 0
  && $active_record_count === 0
  && $filters['record_status'] === 'ACTIVE'
  && $filters['keyword'] === ''
  && $filters['date_from'] === ''
  && $filters['date_to'] === ''
  && $filters['vessel_master_id'] === 0
  && $filters['record_group'] === ''
  && $filters['record_type_id'] === 0
  && $filters['verification_status'] === ''
  && $filters['case_status'] === ''
  && $filters['calculated_severity'] === '';
$vessel_options = ComplianceRecordService::fetchVesselOptions($database);
$record_type_options = ComplianceRecordService::fetchAllRecordTypes($database);
$can_create = CompliancePermissionService::canCreate($current_role);
$is_read_only = CompliancePermissionService::isReadOnly($current_role);

$table_language = [
    'lengthMenu' => t('datatable', 'length_menu'),
    'zeroRecords' => t('datatable', 'zero_records'),
    'info' => t('datatable', 'info'),
    'infoEmpty' => t('datatable', 'info_empty'),
    'infoFiltered' => t('datatable', 'info_filtered'),
    'search' => t('datatable', 'search'),
    'paginate' => [
        'first' => t('datatable', 'first'),
        'last' => t('datatable', 'last'),
        'next' => t('datatable', 'next'),
        'previous' => t('datatable', 'previous'),
    ],
];

$table_language_json = json_encode(
    $table_language,
    JSON_UNESCAPED_UNICODE
    | JSON_UNESCAPED_SLASHES
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
);

$flash_message = get_flash_message();

include SHARED_PATH . '/header.php';
include SHARED_PATH . '/sidebar.php';
include SHARED_PATH . '/topbar.php';
?>

<div class="container-fluid">

  <?php if ($flash_message !== '') { ?>
    <div class="alert alert-info"><?php echo h($flash_message); ?></div>
  <?php } ?>

  <div class="d-sm-flex align-items-center justify-content-between mb-4">
    <div>
      <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('compliance', 'module_title')); ?></h1>
      <p class="mb-0 text-muted"><?php echo h(t('compliance', 'module_description')); ?></p>
    </div>

    <?php if ($can_create) { ?>
      <a href="<?php echo url_for('/compliance_records/add.php'); ?>" class="btn btn-primary btn-sm shadow-sm">
        <i class="fas fa-plus fa-sm text-white-50 mr-1"></i><?php echo h(t('compliance', 'add_record')); ?>
      </a>
    <?php } ?>
  </div>

  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb bg-white shadow-sm py-2 px-3">
      <li class="breadcrumb-item"><a href="<?php echo url_for('/index.php'); ?>"><?php echo h(t('compliance', 'breadcrumb_home')); ?></a></li>
      <li class="breadcrumb-item active" aria-current="page"><?php echo h(t('compliance', 'breadcrumb_module')); ?></li>
    </ol>
  </nav>

  <?php if ($is_read_only) { ?>
    <div class="alert alert-info"><?php echo h(t('compliance', 'read_only')); ?></div>
  <?php } ?>

  <div class="row">
    <div class="col-xl-3 col-md-6 mb-4">
      <div class="card border-left-primary shadow h-100 py-2">
        <div class="card-body">
          <div class="text-xs font-weight-bold text-primary text-uppercase mb-1"><?php echo h(t('compliance', 'all_records')); ?></div>
          <div class="h4 mb-1 font-weight-bold text-gray-800"><?php echo number_format($counts['total_active']); ?></div>
          <div class="small text-muted"><?php echo h(t('compliance', 'total_compliance_records')); ?></div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
      <div class="card border-left-danger shadow h-100 py-2">
        <div class="card-body">
          <div class="text-xs font-weight-bold text-danger text-uppercase mb-1"><?php echo h(t('compliance', 'legal_violation')); ?></div>
          <div class="h4 mb-1 font-weight-bold text-gray-800"><?php echo number_format($counts['legal_active']); ?></div>
          <div class="small text-muted"><?php echo h(t('compliance', 'legal_violation_summary')); ?></div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
      <div class="card border-left-warning shadow h-100 py-2">
        <div class="card-body">
          <div class="text-xs font-weight-bold text-warning text-uppercase mb-1"><?php echo h(t('compliance', 'administrative_action')); ?></div>
          <div class="h4 mb-1 font-weight-bold text-gray-800"><?php echo number_format($counts['administrative_active']); ?></div>
          <div class="small text-muted"><?php echo h(t('compliance', 'administrative_action_summary')); ?></div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6 mb-4">
      <div class="card border-left-info shadow h-100 py-2">
        <div class="card-body">
          <div class="text-xs font-weight-bold text-info text-uppercase mb-1"><?php echo h(t('compliance', 'abnormal_event')); ?></div>
          <div class="h4 mb-1 font-weight-bold text-gray-800"><?php echo number_format($counts['abnormal_active']); ?></div>
          <div class="small text-muted"><?php echo h(t('compliance', 'abnormal_event_summary')); ?></div>
        </div>
      </div>
    </div>
  </div>

  <div class="card shadow mb-4">
    <div class="card-header py-3">
      <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'filter')); ?></h6>
    </div>
    <div class="card-body">
      <form method="get" action="<?php echo url_for('/compliance_records/index.php'); ?>">
        <div class="form-row align-items-end">
          <div class="form-group col-lg-3 col-md-6">
            <label for="keyword"><?php echo h(t('compliance', 'keyword')); ?></label>
            <input id="keyword" type="text" name="keyword" class="form-control form-control-sm" value="<?php echo h($filters['keyword']); ?>" placeholder="<?php echo h(t('compliance', 'compliance_search_placeholder')); ?>">
          </div>

          <div class="form-group col-lg-2 col-md-6">
            <label for="date_from"><?php echo h(t('compliance', 'date_from')); ?></label>
            <input id="date_from" type="date" name="date_from" class="form-control form-control-sm" value="<?php echo h($filters['date_from']); ?>">
          </div>

          <div class="form-group col-lg-2 col-md-6">
            <label for="date_to"><?php echo h(t('compliance', 'date_to')); ?></label>
            <input id="date_to" type="date" name="date_to" class="form-control form-control-sm" value="<?php echo h($filters['date_to']); ?>">
          </div>

          <div class="form-group col-lg-2 col-md-6">
            <label for="vessel_master_id"><?php echo h(t('compliance', 'vessel')); ?></label>
            <select id="vessel_master_id" name="vessel_master_id" class="form-control form-control-sm">
              <option value=""><?php echo h(t('compliance', 'all_vessels')); ?></option>
              <?php foreach ($vessel_options as $vessel_option) { ?>
                <?php $label = trim((string)$vessel_option['vessel_name']) . ' [' . trim((string)($vessel_option['registry_id'] ?? '-')) . ']'; ?>
                <option value="<?php echo h((string)$vessel_option['id']); ?>" <?php echo (int)$filters['vessel_master_id'] === (int)$vessel_option['id'] ? 'selected' : ''; ?>><?php echo h($label); ?></option>
              <?php } ?>
            </select>
          </div>

          <div class="form-group col-lg-3 col-md-6">
            <label for="record_group"><?php echo h(t('compliance', 'record_group')); ?></label>
            <select id="record_group" name="record_group" class="form-control form-control-sm">
              <option value=""><?php echo h(t('compliance', 'all_record_groups')); ?></option>
              <option value="LEGAL_VIOLATION" <?php echo $filters['record_group'] === 'LEGAL_VIOLATION' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'group_legal_violation')); ?></option>
              <option value="ADMINISTRATIVE_ACTION" <?php echo $filters['record_group'] === 'ADMINISTRATIVE_ACTION' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'group_administrative_action')); ?></option>
              <option value="ABNORMAL_EVENT" <?php echo $filters['record_group'] === 'ABNORMAL_EVENT' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'group_abnormal_event')); ?></option>
            </select>
          </div>

          <div class="form-group col-lg-3 col-md-6">
            <label for="record_type_id"><?php echo h(t('compliance', 'record_type')); ?></label>
            <select id="record_type_id" name="record_type_id" class="form-control form-control-sm">
              <option value=""><?php echo h(t('compliance', 'all_record_types')); ?></option>
              <?php foreach ($record_type_options as $record_type_option) { ?>
                <?php
                $record_type_label = ($_SESSION['lang'] ?? 'th') === 'en'
                    ? trim((string)$record_type_option['record_name_en'])
                    : trim((string)$record_type_option['record_name_th']);
                $record_type_label .= ' (' . trim((string)$record_type_option['record_code']) . ')';
                ?>
                <option value="<?php echo h((string)$record_type_option['id']); ?>" <?php echo (int)$filters['record_type_id'] === (int)$record_type_option['id'] ? 'selected' : ''; ?>><?php echo h($record_type_label); ?></option>
              <?php } ?>
            </select>
          </div>

          <div class="form-group col-lg-2 col-md-6">
            <label for="verification_status"><?php echo h(t('compliance', 'verification_status')); ?></label>
            <select id="verification_status" name="verification_status" class="form-control form-control-sm">
              <option value=""><?php echo h(t('compliance', 'all_verification_statuses')); ?></option>
              <?php foreach (ComplianceRecordService::verificationStatuses() as $verification_status) { ?>
                <option value="<?php echo h($verification_status); ?>" <?php echo $filters['verification_status'] === $verification_status ? 'selected' : ''; ?>><?php echo h(t('compliance', 'verification_' . strtolower($verification_status))); ?></option>
              <?php } ?>
            </select>
          </div>

          <div class="form-group col-lg-2 col-md-6">
            <label for="case_status"><?php echo h(t('compliance', 'case_status')); ?></label>
            <select id="case_status" name="case_status" class="form-control form-control-sm">
              <option value=""><?php echo h(t('compliance', 'all_case_statuses')); ?></option>
              <?php foreach (ComplianceRecordService::caseStatuses() as $case_status) { ?>
                <option value="<?php echo h($case_status); ?>" <?php echo $filters['case_status'] === $case_status ? 'selected' : ''; ?>><?php echo h(t('compliance', 'case_status_' . strtolower($case_status))); ?></option>
              <?php } ?>
            </select>
          </div>

          <div class="form-group col-lg-2 col-md-6">
            <label for="record_status"><?php echo h(t('compliance', 'record_status')); ?></label>
            <select id="record_status" name="record_status" class="form-control form-control-sm">
              <option value="ACTIVE" <?php echo $filters['record_status'] === 'ACTIVE' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'active')); ?></option>
              <option value="CANCELLED" <?php echo $filters['record_status'] === 'CANCELLED' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'cancelled')); ?></option>
              <option value="DELETED" <?php echo $filters['record_status'] === 'DELETED' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'deleted')); ?></option>
              <option value="ALL" <?php echo $filters['record_status'] === 'ALL' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'all_status')); ?></option>
            </select>
          </div>

          <div class="form-group col-lg-2 col-md-6">
            <label for="calculated_severity"><?php echo h(t('compliance', 'calculated_severity')); ?></label>
            <select id="calculated_severity" name="calculated_severity" class="form-control form-control-sm">
              <option value=""><?php echo h(t('compliance', 'all_severity_levels')); ?></option>
              <?php foreach (ComplianceRecordService::severityLevels() as $severity_level) { ?>
                <option value="<?php echo h($severity_level); ?>" <?php echo $filters['calculated_severity'] === $severity_level ? 'selected' : ''; ?>><?php echo h(t('compliance', 'severity_' . strtolower($severity_level))); ?></option>
              <?php } ?>
            </select>
          </div>

          <div class="form-group col-12 mb-0">
            <button type="submit" class="btn btn-primary btn-sm mr-2"><i class="fas fa-search mr-1"></i><?php echo h(t('compliance', 'search_button')); ?></button>
            <a href="<?php echo url_for('/compliance_records/index.php'); ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-undo-alt mr-1"></i><?php echo h(t('compliance', 'reset_button')); ?></a>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="card shadow mb-4">
    <div class="card-header py-3 d-flex align-items-center justify-content-between">
      <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'records_list')); ?></h6>
      <small class="text-muted"><?php echo h(t('compliance', 'default_order_label')); ?></small>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table id="complianceRecordsTable" data-internal-id-column="0" data-actions-column="16" class="table table-bordered table-hover" width="100%" cellspacing="0">
          <thead>
            <tr>
              <th><?php echo h(t('compliance', 'id')); ?></th>
              <th><?php echo h(t('compliance', 'record_date')); ?></th>
              <th><?php echo h(t('compliance', 'vessel_name')); ?></th>
              <th><?php echo h(t('compliance', 'registry_number')); ?></th>
              <th><?php echo h(t('compliance', 'flag_country')); ?></th>
              <th><?php echo h(t('compliance', 'record_group')); ?></th>
              <th><?php echo h(t('compliance', 'record_type')); ?></th>
              <th><?php echo h(t('compliance', 'source_agency')); ?></th>
              <th><?php echo h(t('compliance', 'fine_amount')); ?></th>
              <th><?php echo h(t('compliance', 'fine_currency')); ?></th>
              <th><?php echo h(t('compliance', 'case_status')); ?></th>
              <th><?php echo h(t('compliance', 'verification_status')); ?></th>
              <th><?php echo h(t('compliance', 'calculated_severity')); ?></th>
              <th><?php echo h(t('compliance', 'record_status')); ?></th>
              <th><?php echo h(t('compliance', 'created_by')); ?></th>
              <th><?php echo h(t('compliance', 'created_at')); ?></th>
              <th><?php echo h(t('compliance', 'actions')); ?></th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<?php
$page_script = '
document.addEventListener("DOMContentLoaded", function () {
  const table = UransDataTables.create("#complianceRecordsTable", {
    processing: true,
    serverSide: true,
    searchDelay: 400,
    pageLength: 10,
    lengthMenu: [10, 25, 50, 100],
    order: [[1, "desc"], [0, "desc"]],
    ajax: {
      url: ' . json_encode(url_for('/compliance_records/data.php')) . ',
      type: "POST",
      data: function (request) {
        request.keyword = document.getElementById("keyword").value;
        request.date_from = document.getElementById("date_from").value;
        request.date_to = document.getElementById("date_to").value;
        request.vessel_master_id = document.getElementById("vessel_master_id").value;
        request.record_group = document.getElementById("record_group").value;
        request.record_type_id = document.getElementById("record_type_id").value;
        request.verification_status = document.getElementById("verification_status").value;
        request.case_status = document.getElementById("case_status").value;
        request.record_status = document.getElementById("record_status").value;
        request.calculated_severity = document.getElementById("calculated_severity").value;
      }
    },
    columns: [
      { data: "id" },
      { data: "record_date" },
      { data: "vessel_name" },
      { data: "registry_number" },
      { data: "flag_country" },
      { data: "record_group_html", orderable: false, searchable: false },
      { data: "record_type" },
      { data: "source_agency" },
      { data: "fine_amount" },
      { data: "fine_currency" },
      { data: "case_status" },
      { data: "verification_status_html", orderable: false, searchable: false },
      { data: "calculated_severity_html", orderable: false, searchable: false },
      { data: "record_status_html", orderable: false, searchable: false },
      { data: "created_by" },
      { data: "created_at" },
      { data: "actions_html", orderable: false, searchable: false }
    ],
    drawCallback: function (settings) {
      const emptyCell = settings.nTable.querySelector("tbody td.dataTables_empty");
      if (!emptyCell) {
        return;
      }

      const api = this.api();
      const filters = ["keyword", "date_from", "date_to", "vessel_master_id", "record_group", "record_type_id", "verification_status", "case_status", "calculated_severity"];
      const hasAdditionalFilter = filters.some(function (id) {
        return document.getElementById(id).value.trim() !== "";
      });
      const response = settings.json || {};
      const showHistoricalHint = ' . json_encode($has_unfiltered_active_history) . '
        && document.getElementById("record_status").value === "ACTIVE"
        && api.search().trim() === ""
        && !hasAdditionalFilter
        && Number(response.recordsTotal) > 0
        && Number(response.recordsFiltered) === 0;

      emptyCell.textContent = showHistoricalHint
        ? ' . json_encode(t('compliance', 'no_active_records_historical'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '
        : ' . json_encode($table_language['zeroRecords'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
    },
    language: ' . ($table_language_json ?: '{}') . '
  });

  function attachReasonPrompt(selector, reasonFieldName, titleText, inputLabelText, iconName) {
    document.addEventListener("submit", function (event) {
      const form = event.target;
      if (!form.matches(selector) || form.dataset.confirmed === "1") {
        return;
      }

      event.preventDefault();

      if (typeof Swal === "undefined" || typeof Swal.fire !== "function") {
        const reason = window.prompt(titleText + "\n\n" + inputLabelText, "");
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
        inputLabel: inputLabelText,
        icon: iconName,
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
  }

  attachReasonPrompt(".js-compliance-cancel-form", "cancel_reason", ' . json_encode(t('compliance', 'confirm_cancel')) . ', ' . json_encode(t('compliance', 'cancel_reason')) . ', "warning");
  attachReasonPrompt(".js-compliance-delete-form", "delete_reason", ' . json_encode(t('compliance', 'confirm_delete')) . ', ' . json_encode(t('compliance', 'delete_reason')) . ', "warning");
});
';

include SHARED_PATH . '/footer.php';
include SHARED_PATH . '/footer_script.php';
