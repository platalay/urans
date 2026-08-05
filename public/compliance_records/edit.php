<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

$current_role = (string)($session->role ?? '');
$current_user_id = (int)($session->get_user_id() ?? 0);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (is_post_request()) {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: $id;
}

if ($id === false || $id === null || $id <= 0) {
    set_flash_message(t('compliance', 'record_not_found'));
    redirect_to(url_for('/compliance_records/index.php'));
}

$database = Database::connect();
$raw_row = ComplianceRecordService::fetchRawRecordById($database, (int)$id);
if ($raw_row === null) {
    set_flash_message(t('compliance', 'record_not_found'));
    redirect_to(url_for('/compliance_records/index.php'));
}

if (!CompliancePermissionService::canEditRecord($current_role, $raw_row, $current_user_id)) {
    $message = ((int)($raw_row['created_by'] ?? 0) !== $current_user_id && !CompliancePermissionService::canManageAll($current_role))
        ? t('compliance', 'not_record_owner')
        : t('compliance', 'record_locked');
    set_flash_message($message);
    redirect_to(url_for('/compliance_records/view.php?id=' . urlencode((string)$id)));
}

$record_detail = ComplianceRecordService::fetchRecordDetailById($database, (int)$id);
if ($record_detail === null) {
    set_flash_message(t('compliance', 'record_not_found'));
    redirect_to(url_for('/compliance_records/index.php'));
}

$page_title = t('compliance', 'edit_record');
$show_top_search = false;
$show_notifications = true;

$record_type_options = ComplianceRecordService::fetchActiveRecordTypes($database);
$country_options = ComplianceRecordService::fetchCountryOptions($database);
$vessel = [
  'vessel_name' => (string)($record_detail['vessel_name'] ?? ''),
  'registry_id' => (string)($record_detail['registry_id'] ?? ''),
];

$form_values = [
    'id' => (string)$id,
    'vessel_master_id' => (string)($raw_row['vessel_master_id'] ?? ''),
    'notification_id' => (string)($raw_row['notification_id'] ?? ''),
    'transhipment_control_id' => (string)($raw_row['transhipment_control_id'] ?? ''),
    'record_group' => (string)($raw_row['record_group'] ?? 'LEGAL_VIOLATION'),
    'record_type_id' => (string)($raw_row['record_type_id'] ?? ''),
    'country_id' => (string)($raw_row['country_id'] ?? ''),
    'record_date' => (string)($raw_row['record_date'] ?? date('Y-m-d')),
    'detected_date' => (string)($raw_row['detected_date'] ?? ''),
    'location_text' => (string)($raw_row['location_text'] ?? ''),
    'title' => (string)($raw_row['title'] ?? ''),
    'description' => (string)($raw_row['description'] ?? ''),
    'remark' => (string)($raw_row['remark'] ?? ''),
    'source_type' => (string)($raw_row['source_type'] ?? 'MANUAL'),
    'source_agency' => (string)($raw_row['source_agency'] ?? ''),
    'source_reference_no' => (string)($raw_row['source_reference_no'] ?? ''),
    'legal_reference' => (string)($raw_row['legal_reference'] ?? ''),
    'case_reference_no' => (string)($raw_row['case_reference_no'] ?? ''),
    'case_status' => (string)($raw_row['case_status'] ?? ''),
    'fine_amount' => ($raw_row['fine_amount'] ?? '') === null ? '' : (string)$raw_row['fine_amount'],
    'fine_currency' => (string)($raw_row['fine_currency'] ?? ''),
    'imprisonment_days' => ($raw_row['imprisonment_days'] ?? '') === null ? '' : (string)$raw_row['imprisonment_days'],
    'action_taken' => (string)($raw_row['action_taken'] ?? ''),
    'case_result' => (string)($raw_row['case_result'] ?? ''),
];

foreach (ComplianceRecordService::flagFields() as $flag_field) {
    $form_values[$flag_field] = (string)($raw_row[$flag_field] ?? '0');
}

$errors = [];

if (is_post_request()) {
    if (!csrf_verify()) {
        $errors[] = t('compliance', 'invalid_request');
    }

    $validation = ComplianceRecordService::validatePayload($database, $_POST, 'edit', [
        'existing_record' => $raw_row,
        'allow_reference_change' => true,
        'allow_classification_change' => true,
    ]);

    $errors = array_merge($errors, $validation['errors']);
    $form_values = array_merge($form_values, $validation['payload']);

    if (empty($errors)) {
        try {
            $database->beginTransaction();

            $before = $raw_row;
            ComplianceRecordService::updateRecord(
                $database,
                (int)$id,
                $validation['payload'],
                $current_user_id,
                $_SERVER['REMOTE_ADDR'] ?? null
            );

            $after = ComplianceRecordService::fetchRawRecordById($database, (int)$id) ?: [];
            $audit_ok = Audit::log(
                'COMPLIANCE_UPDATE',
                'vessel_compliance_records',
                (int)$id,
                ComplianceRecordService::buildAuditDescription(
                    t('compliance', 'audit_update_record'),
                    $before,
                    $after
                )
            );

            if (!$audit_ok) {
                throw new RuntimeException('Audit log failed for COMPLIANCE_UPDATE');
            }

            if ((int)($before['created_by'] ?? 0) > 0 && (int)($before['created_by'] ?? 0) !== $current_user_id) {
              $record_owner_id = (int)($before['created_by'] ?? 0);
                $notify_ok = NotificationService::dispatch('COMPLIANCE_UPDATED_BY_OTHER', [
                    'actor_id' => $current_user_id,
                'recipient_user_id' => $record_owner_id,
                    'message' => sprintf(t('compliance', 'notification_compliance_updated_by_other_message'), (string)($before['title'] ?? ('#' . $id))),
                ]);

                if (!$notify_ok) {
                error_log('[COMPLIANCE_UPDATE_NOTIFY] Notification dispatch failed for COMPLIANCE_UPDATED_BY_OTHER | record_id=' . $id);
                }
            }

            $database->commit();
            set_flash_message(t('compliance', 'update_record_success'));
            redirect_to(url_for('/compliance_records/view.php?id=' . urlencode((string)$id)));
        } catch (Throwable $exception) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            error_log('[COMPLIANCE_UPDATE] ' . $exception->getMessage());
            $errors[] = t('compliance', 'update_failed');
        }
    }
}

$selected_vessel_id = (int)($form_values['vessel_master_id'] ?? 0);
$selected_notification_id = (int)($form_values['notification_id'] ?? 0);
$notification_options = ComplianceRecordService::fetchNotificationsByVessel($database, $selected_vessel_id);
$transhipment_options = ComplianceRecordService::fetchTranshipmentControlsByVessel(
    $database,
    $selected_vessel_id,
    $selected_notification_id > 0 ? $selected_notification_id : null
);

include SHARED_PATH . '/header.php';
include SHARED_PATH . '/sidebar.php';
include SHARED_PATH . '/topbar.php';
?>

<div class="container-fluid">

  <div class="d-sm-flex align-items-center justify-content-between mb-4">
    <div>
      <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('compliance', 'edit_record')); ?> #<?php echo h((string)$id); ?></h1>
      <p class="mb-0 text-muted"><?php echo h((string)($form_values['title'] ?? '')); ?></p>
    </div>
    <a href="<?php echo url_for('/compliance_records/view.php?id=' . urlencode((string)$id)); ?>" class="btn btn-secondary btn-sm">
      <i class="fas fa-arrow-left mr-1"></i><?php echo h(t('compliance', 'back')); ?>
    </a>
  </div>

  <?php echo display_errors($errors); ?>

  <form method="post" novalidate>
    <?php echo csrf_field(); ?>
    <input type="hidden" name="id" value="<?php echo h((string)$id); ?>">

    <div class="card shadow mb-4">
      <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'vessel_master')); ?></h6></div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-lg-6">
            <label for="vessel_master_id_display"><?php echo h(t('compliance', 'select_vessel')); ?></label>
            <select id="vessel_master_id_display" class="form-control" disabled>
              <?php $label = trim((string)($vessel['vessel_name'] ?? '-')) . ' [' . trim((string)($vessel['registry_id'] ?? '-')) . ']'; ?>
              <option value="<?php echo h((string)$selected_vessel_id); ?>" selected><?php echo h($label); ?></option>
            </select>
          </div>
          <div class="form-group col-lg-3">
            <label for="notification_id"><?php echo h(t('compliance', 'notification_reference')); ?></label>
            <select id="notification_id" name="notification_id" class="form-control">
              <option value=""><?php echo h(t('compliance', 'select_notification_reference')); ?></option>
              <?php foreach ($notification_options as $notification_option) { ?>
                <?php
                  $parts = [];
                  $parts[] = '#' . (int)$notification_option['id'];
                  if (!empty($notification_option['notification_date'])) {
                      $parts[] = (string)$notification_option['notification_date'];
                  }
                  if (!empty($notification_option['activity_type'])) {
                      $parts[] = (string)$notification_option['activity_type'];
                  }
                  if (!empty($notification_option['notification_status'])) {
                      $parts[] = (string)$notification_option['notification_status'];
                  }
                  if (!empty($notification_option['registry_no'])) {
                      $parts[] = (string)$notification_option['registry_no'];
                  }
                ?>
                <option value="<?php echo h((string)$notification_option['id']); ?>" <?php echo (int)$form_values['notification_id'] === (int)$notification_option['id'] ? 'selected' : ''; ?>><?php echo h(implode(' | ', $parts)); ?></option>
              <?php } ?>
            </select>
          </div>
          <div class="form-group col-lg-3">
            <label for="transhipment_control_id"><?php echo h(t('compliance', 'transhipment_reference')); ?></label>
            <select id="transhipment_control_id" name="transhipment_control_id" class="form-control">
              <option value=""><?php echo h(t('compliance', 'select_transhipment_reference')); ?></option>
              <?php foreach ($transhipment_options as $transhipment_option) { ?>
                <?php
                  $port_name = trim((string)($transhipment_option['port_name_snapshot'] ?? ''));
                  if ($port_name === '') {
                      $port_name = trim((string)($transhipment_option['port_raw_text'] ?? ''));
                  }
                  $parts = [];
                  $parts[] = '#' . (int)$transhipment_option['id'];
                  if (!empty($transhipment_option['control_date'])) {
                      $parts[] = (string)$transhipment_option['control_date'];
                  }
                  if ($port_name !== '') {
                      $parts[] = $port_name;
                  }
                  if (!empty($transhipment_option['control_status'])) {
                      $parts[] = (string)$transhipment_option['control_status'];
                  }
                ?>
                <option value="<?php echo h((string)$transhipment_option['id']); ?>" data-notification-id="<?php echo h((string)$transhipment_option['notification_id']); ?>" <?php echo (int)$form_values['transhipment_control_id'] === (int)$transhipment_option['id'] ? 'selected' : ''; ?>><?php echo h(implode(' | ', $parts)); ?></option>
              <?php } ?>
            </select>
          </div>
        </div>
      </div>
    </div>

    <div class="card shadow mb-4">
      <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'record_classification')); ?></h6></div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-lg-4">
            <label for="record_group"><?php echo h(t('compliance', 'record_group')); ?></label>
            <select id="record_group" name="record_group" class="form-control" required>
              <?php foreach (ComplianceRecordService::recordGroups() as $record_group) { ?>
                <option value="<?php echo h($record_group); ?>" <?php echo (string)$form_values['record_group'] === $record_group ? 'selected' : ''; ?>><?php echo h(t('compliance', 'group_' . strtolower($record_group))); ?></option>
              <?php } ?>
            </select>
          </div>
          <div class="form-group col-lg-8">
            <label for="record_type_id"><?php echo h(t('compliance', 'record_type')); ?></label>
            <select id="record_type_id" name="record_type_id" class="form-control" required>
              <option value=""><?php echo h(t('compliance', 'select_record_type')); ?></option>
              <?php foreach ($record_type_options as $record_type_option) { ?>
                <?php $record_type_name = ($_SESSION['lang'] ?? 'th') === 'en' ? $record_type_option['record_name_en'] : $record_type_option['record_name_th']; ?>
                <option value="<?php echo h((string)$record_type_option['id']); ?>" data-group="<?php echo h((string)$record_type_option['record_group']); ?>" <?php echo (int)$form_values['record_type_id'] === (int)$record_type_option['id'] ? 'selected' : ''; ?>><?php echo h((string)$record_type_name . ' (' . (string)$record_type_option['record_code'] . ')'); ?></option>
              <?php } ?>
            </select>
          </div>
        </div>
      </div>
    </div>

    <div class="card shadow mb-4">
      <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'event_information')); ?></h6></div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-lg-3"><label for="record_date"><?php echo h(t('compliance', 'record_date')); ?></label><input id="record_date" type="date" name="record_date" class="form-control" value="<?php echo h((string)$form_values['record_date']); ?>" required></div>
          <div class="form-group col-lg-3"><label for="detected_date"><?php echo h(t('compliance', 'detected_date')); ?></label><input id="detected_date" type="date" name="detected_date" class="form-control" value="<?php echo h((string)$form_values['detected_date']); ?>"></div>
          <div class="form-group col-lg-3"><label for="country_id"><?php echo h(t('compliance', 'country')); ?></label><select id="country_id" name="country_id" class="form-control"><option value=""><?php echo h(t('compliance', 'select_country')); ?></option><?php foreach ($country_options as $country_option) { $country_name = ($_SESSION['lang'] ?? 'th') === 'en' ? $country_option['country_name_en'] : (($country_option['country_name_th'] ?? '') !== '' ? $country_option['country_name_th'] : $country_option['country_name_en']); ?><option value="<?php echo h((string)$country_option['id']); ?>" <?php echo (int)$form_values['country_id'] === (int)$country_option['id'] ? 'selected' : ''; ?>><?php echo h((string)$country_name); ?></option><?php } ?></select></div>
          <div class="form-group col-lg-3"><label for="location_text"><?php echo h(t('compliance', 'location')); ?></label><input id="location_text" type="text" name="location_text" class="form-control" value="<?php echo h((string)$form_values['location_text']); ?>"></div>
        </div>
        <div class="form-group"><label for="title"><?php echo h(t('compliance', 'title')); ?></label><input id="title" type="text" name="title" class="form-control" value="<?php echo h((string)$form_values['title']); ?>" maxlength="255" required></div>
        <div class="form-group"><label for="description"><?php echo h(t('compliance', 'description')); ?></label><textarea id="description" name="description" class="form-control" rows="4"><?php echo h((string)$form_values['description']); ?></textarea></div>
        <div class="form-group"><label for="remark"><?php echo h(t('compliance', 'remark')); ?></label><textarea id="remark" name="remark" class="form-control" rows="2"><?php echo h((string)$form_values['remark']); ?></textarea></div>
      </div>
    </div>

    <div class="card shadow mb-4">
      <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'source_information')); ?></h6></div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-lg-3"><label for="source_type"><?php echo h(t('compliance', 'source_type')); ?></label><select id="source_type" name="source_type" class="form-control"><?php foreach (ComplianceRecordService::sourceTypes() as $source_type) { ?><option value="<?php echo h($source_type); ?>" <?php echo (string)$form_values['source_type'] === $source_type ? 'selected' : ''; ?>><?php echo h(t('compliance', 'source_type_' . strtolower($source_type))); ?></option><?php } ?></select></div>
          <div class="form-group col-lg-5"><label for="source_agency"><?php echo h(t('compliance', 'source_agency')); ?></label><input id="source_agency" type="text" name="source_agency" class="form-control" value="<?php echo h((string)$form_values['source_agency']); ?>"></div>
          <div class="form-group col-lg-4"><label for="source_reference_no"><?php echo h(t('compliance', 'source_reference_no')); ?></label><input id="source_reference_no" type="text" name="source_reference_no" class="form-control" value="<?php echo h((string)$form_values['source_reference_no']); ?>"></div>
        </div>
      </div>
    </div>

    <div class="card shadow mb-4 js-legal-section">
      <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'legal_information')); ?></h6></div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-lg-4"><label for="legal_reference"><?php echo h(t('compliance', 'legal_reference')); ?></label><input id="legal_reference" type="text" name="legal_reference" class="form-control" value="<?php echo h((string)$form_values['legal_reference']); ?>"></div>
          <div class="form-group col-lg-4"><label for="case_reference_no"><?php echo h(t('compliance', 'case_reference_no')); ?></label><input id="case_reference_no" type="text" name="case_reference_no" class="form-control" value="<?php echo h((string)$form_values['case_reference_no']); ?>"></div>
          <div class="form-group col-lg-4"><label for="case_status"><?php echo h(t('compliance', 'case_status')); ?></label><select id="case_status" name="case_status" class="form-control"><option value=""><?php echo h(t('compliance', 'select_case_status')); ?></option><?php foreach (ComplianceRecordService::caseStatuses() as $case_status) { ?><option value="<?php echo h($case_status); ?>" <?php echo (string)$form_values['case_status'] === $case_status ? 'selected' : ''; ?>><?php echo h(t('compliance', 'case_status_' . strtolower($case_status))); ?></option><?php } ?></select></div>
        </div>
        <div class="form-row">
          <div class="form-group col-lg-3"><label for="fine_amount"><?php echo h(t('compliance', 'fine_amount')); ?></label><input id="fine_amount" type="number" min="0" step="0.01" name="fine_amount" class="form-control" value="<?php echo h((string)$form_values['fine_amount']); ?>"></div>
          <div class="form-group col-lg-3"><label for="fine_currency"><?php echo h(t('compliance', 'fine_currency')); ?></label><input id="fine_currency" type="text" name="fine_currency" class="form-control" value="<?php echo h((string)$form_values['fine_currency']); ?>" maxlength="10"></div>
          <div class="form-group col-lg-3"><label for="imprisonment_days"><?php echo h(t('compliance', 'imprisonment_days')); ?></label><input id="imprisonment_days" type="number" min="0" step="1" name="imprisonment_days" class="form-control" value="<?php echo h((string)$form_values['imprisonment_days']); ?>"></div>
        </div>
      </div>
    </div>

    <div class="card shadow mb-4">
      <div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'measures')); ?></h6></div>
      <div class="card-body">
        <div class="form-row">
          <?php foreach (ComplianceRecordService::flagFields() as $flag_field) { ?>
            <div class="form-group col-lg-4 col-md-6">
              <div class="custom-control custom-checkbox mt-2">
                <input type="hidden" name="<?php echo h($flag_field); ?>" value="0">
                <input type="checkbox" class="custom-control-input" id="<?php echo h($flag_field); ?>" name="<?php echo h($flag_field); ?>" value="1" <?php echo (string)$form_values[$flag_field] === '1' || (int)$form_values[$flag_field] === 1 ? 'checked' : ''; ?>>
                <label class="custom-control-label" for="<?php echo h($flag_field); ?>"><?php echo h(t('compliance', str_replace('_flag', '', $flag_field))); ?></label>
              </div>
            </div>
          <?php } ?>
        </div>
        <div class="form-group"><label for="action_taken"><?php echo h(t('compliance', 'action_taken')); ?></label><textarea id="action_taken" name="action_taken" class="form-control" rows="3"><?php echo h((string)$form_values['action_taken']); ?></textarea></div>
        <div class="form-group mb-0"><label for="case_result"><?php echo h(t('compliance', 'case_result')); ?></label><textarea id="case_result" name="case_result" class="form-control" rows="3"><?php echo h((string)$form_values['case_result']); ?></textarea></div>
      </div>
    </div>

    <div class="d-flex flex-wrap mb-4">
      <button type="submit" class="btn btn-primary mr-2 mb-2"><i class="fas fa-save mr-1"></i><?php echo h(t('compliance', 'save_changes')); ?></button>
      <a href="<?php echo url_for('/compliance_records/view.php?id=' . urlencode((string)$id)); ?>" class="btn btn-outline-secondary mb-2"><?php echo h(t('compliance', 'cancel')); ?></a>
    </div>
  </form>

</div>

<?php
$page_script = '
document.addEventListener("DOMContentLoaded", function () {
  const vesselId = ' . json_encode((string)$selected_vessel_id) . ';
  const notificationSelect = document.getElementById("notification_id");
  const transhipmentSelect = document.getElementById("transhipment_control_id");
  const groupSelect = document.getElementById("record_group");
  const typeSelect = document.getElementById("record_type_id");
  const legalSection = document.querySelector(".js-legal-section");
  const refsEndpoint = ' . json_encode(url_for('/compliance_records/reference_options.php')) . ';
  const labels = {
    selectNotification: ' . json_encode(t('compliance', 'select_notification_reference')) . ',
    selectTranshipment: ' . json_encode(t('compliance', 'select_transhipment_reference')) . '
  };

  function resetSelect(select, emptyLabel) {
    select.innerHTML = "";
    const emptyOption = document.createElement("option");
    emptyOption.value = "";
    emptyOption.textContent = emptyLabel;
    select.appendChild(emptyOption);
  }

  function renderOptions(select, rows, emptyLabel) {
    resetSelect(select, emptyLabel);
    rows.forEach(function (row) {
      const option = document.createElement("option");
      option.value = String(row.id);
      option.textContent = String(row.label || row.id);
      if (row.notification_id) {
        option.setAttribute("data-notification-id", String(row.notification_id));
      }
      select.appendChild(option);
    });
  }

  function loadReferenceOptions() {
    if (!vesselId) {
      resetSelect(notificationSelect, labels.selectNotification);
      resetSelect(transhipmentSelect, labels.selectTranshipment);
      return;
    }

    const prevNotificationId = notificationSelect.value;
    const prevTranshipmentId = transhipmentSelect.value;
    const params = new URLSearchParams({ vessel_master_id: vesselId });
    if (prevNotificationId) {
      params.set("notification_id", prevNotificationId);
    }

    fetch(refsEndpoint + "?" + params.toString(), {
      method: "GET",
      headers: { "Accept": "application/json" }
    })
    .then(function (response) { return response.json(); })
    .then(function (payload) {
      if (!payload || payload.ok !== true) {
        resetSelect(notificationSelect, labels.selectNotification);
        resetSelect(transhipmentSelect, labels.selectTranshipment);
        return;
      }

      renderOptions(notificationSelect, payload.notifications || [], labels.selectNotification);
      if (prevNotificationId && Array.from(notificationSelect.options).some(function (o) { return o.value === prevNotificationId; })) {
        notificationSelect.value = prevNotificationId;
      }

      renderOptions(transhipmentSelect, payload.transhipment_controls || [], labels.selectTranshipment);
      if (prevTranshipmentId && Array.from(transhipmentSelect.options).some(function (o) { return o.value === prevTranshipmentId; })) {
        transhipmentSelect.value = prevTranshipmentId;
      }
    })
    .catch(function () {
      resetSelect(transhipmentSelect, labels.selectTranshipment);
    });
  }

  function clearLegalFields() {
    ["legal_reference", "case_reference_no", "case_status", "fine_amount", "fine_currency", "imprisonment_days"].forEach(function (id) {
      const el = document.getElementById(id);
      if (el) {
        el.value = "";
      }
    });
  }

  function syncRecordTypeOptions() {
    const selectedGroup = groupSelect.value;
    Array.from(typeSelect.options).forEach(function (option) {
      if (!option.value) {
        option.hidden = false;
        return;
      }
      option.hidden = option.getAttribute("data-group") !== selectedGroup;
    });

    const selectedOption = typeSelect.options[typeSelect.selectedIndex];
    if (selectedOption && selectedOption.hidden) {
      typeSelect.value = "";
    }

    if (legalSection) {
      const isAbnormal = selectedGroup === "ABNORMAL_EVENT";
      legalSection.style.display = isAbnormal ? "none" : "block";
      if (isAbnormal) {
        clearLegalFields();
      }
    }
  }

  notificationSelect.addEventListener("change", function () {
    resetSelect(transhipmentSelect, labels.selectTranshipment);
    loadReferenceOptions();
  });

  groupSelect.addEventListener("change", syncRecordTypeOptions);

  syncRecordTypeOptions();
  loadReferenceOptions();
});
';

include SHARED_PATH . '/footer.php';
include SHARED_PATH . '/footer_script.php';
