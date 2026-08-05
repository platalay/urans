<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

$current_role = (string)($session->role ?? '');
if (!CompliancePermissionService::canManageTypes($current_role)) {
    set_flash_message(t('compliance', 'no_permission'));
    redirect_to(url_for('/index.php'));
}

$page_title = t('compliance', 'record_type_management');
$show_top_search = false;
$show_notifications = true;

$allowed_groups = ['LEGAL_VIOLATION', 'ADMINISTRATIVE_ACTION', 'ABNORMAL_EVENT'];

$keyword = trim((string)($_GET['keyword'] ?? ''));
$record_group = strtoupper(trim((string)($_GET['record_group'] ?? '')));
$status = trim((string)($_GET['status'] ?? ''));

if (!in_array($record_group, $allowed_groups, true)) {
    $record_group = '';
}

if ($status !== '1' && $status !== '0') {
    $status = '';
}

$where = [];
$params = [];

if ($keyword !== '') {
  $where[] = '(record_code LIKE :keyword_code OR record_name_th LIKE :keyword_th OR record_name_en LIKE :keyword_en)';
  $search_param = '%' . $keyword . '%';
  $params[':keyword_code'] = $search_param;
  $params[':keyword_th'] = $search_param;
  $params[':keyword_en'] = $search_param;
}

if ($record_group !== '') {
    $where[] = 'record_group = :record_group';
    $params[':record_group'] = $record_group;
}

if ($status !== '') {
    $where[] = 'is_active = :is_active';
    $params[':is_active'] = (int)$status;
}

$where_sql = '';
if (!empty($where)) {
    $where_sql = ' WHERE ' . implode(' AND ', $where);
}

$stmt_total = $database->prepare('SELECT COUNT(*) FROM ref_compliance_record_types');
$stmt_total->execute();
$total_count = (int)$stmt_total->fetchColumn();

$stmt_filtered = $database->prepare('SELECT COUNT(*) FROM ref_compliance_record_types' . $where_sql);
foreach ($params as $name => $value) {
    $stmt_filtered->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt_filtered->execute();
$filtered_count = (int)$stmt_filtered->fetchColumn();

$sql = 'SELECT id, record_group, record_code, record_name_th, record_name_en, default_score, sort_order, is_active, created_at, updated_at
        FROM ref_compliance_record_types'
    . $where_sql
    . ' ORDER BY sort_order ASC, id ASC';

$stmt = $database->prepare($sql);
foreach ($params as $name => $value) {
    $stmt->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$flash_message = get_flash_message();

$group_labels = [
    'LEGAL_VIOLATION' => t('compliance', 'group_legal_violation'),
    'ADMINISTRATIVE_ACTION' => t('compliance', 'group_administrative_action'),
    'ABNORMAL_EVENT' => t('compliance', 'group_abnormal_event'),
];

include SHARED_PATH . '/header.php';
include SHARED_PATH . '/sidebar.php';
include SHARED_PATH . '/topbar.php';
?>

<div class="container-fluid">

  <div class="d-sm-flex align-items-center justify-content-between mb-4">
    <div>
      <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('compliance', 'record_type_management')); ?></h1>
      <p class="mb-0 text-muted"><?php echo h(t('compliance', 'vessel_master_required')); ?></p>
    </div>
    <a href="<?php echo url_for('/compliance_record_types/add.php'); ?>" class="btn btn-primary btn-sm shadow-sm">
      <i class="fas fa-plus fa-sm text-white-50 mr-1"></i><?php echo h(t('compliance', 'add_record_type')); ?>
    </a>
  </div>

  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb bg-white shadow-sm py-2 px-3">
      <li class="breadcrumb-item"><a href="<?php echo url_for('/index.php'); ?>"><?php echo h(t('compliance', 'breadcrumb_home')); ?></a></li>
      <li class="breadcrumb-item"><a href="<?php echo url_for('/compliance_records/index.php'); ?>"><?php echo h(t('compliance', 'breadcrumb_module')); ?></a></li>
      <li class="breadcrumb-item active" aria-current="page"><?php echo h(t('compliance', 'record_type_management')); ?></li>
    </ol>
  </nav>

  <?php if ($flash_message !== '') { ?>
    <div class="alert alert-info"><?php echo h($flash_message); ?></div>
  <?php } ?>

  <div class="card shadow mb-4">
    <div class="card-header py-3">
      <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'filter')); ?></h6>
    </div>
    <div class="card-body">
      <form method="get" action="<?php echo url_for('/compliance_record_types/index.php'); ?>" class="mb-0">
        <div class="form-row align-items-end">
          <div class="form-group col-md-4">
            <label for="keyword"><?php echo h(t('compliance', 'keyword')); ?></label>
            <input id="keyword" type="text" name="keyword" class="form-control form-control-sm" value="<?php echo h($keyword); ?>" placeholder="<?php echo h(t('compliance', 'keyword_placeholder')); ?>">
          </div>

          <div class="form-group col-md-3">
            <label for="record_group"><?php echo h(t('compliance', 'record_group')); ?></label>
            <select id="record_group" name="record_group" class="form-control form-control-sm">
              <option value=""><?php echo h(t('compliance', 'all_groups')); ?></option>
              <?php foreach ($allowed_groups as $group) { ?>
                <option value="<?php echo h($group); ?>" <?php echo $record_group === $group ? 'selected' : ''; ?>><?php echo h($group_labels[$group] ?? $group); ?></option>
              <?php } ?>
            </select>
          </div>

          <div class="form-group col-md-3">
            <label for="status"><?php echo h(t('compliance', 'active_status')); ?></label>
            <select id="status" name="status" class="form-control form-control-sm">
              <option value=""><?php echo h(t('compliance', 'all_status')); ?></option>
              <option value="1" <?php echo $status === '1' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'active')); ?></option>
              <option value="0" <?php echo $status === '0' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'inactive')); ?></option>
            </select>
          </div>

          <div class="form-group col-md-2 d-flex align-items-end">
            <button type="submit" class="btn btn-primary btn-sm mr-2 w-50"><?php echo h(t('compliance', 'search')); ?></button>
            <a href="<?php echo url_for('/compliance_record_types/index.php'); ?>" class="btn btn-light btn-sm border w-50"><?php echo h(t('compliance', 'reset')); ?></a>
          </div>
        </div>
      </form>
    </div>
  </div>

  <div class="card shadow mb-4">
    <div class="card-header py-3 d-flex justify-content-between align-items-center">
      <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'record_type_management')); ?></h6>
      <small class="text-muted"><?php echo h(t('compliance', 'all_records')); ?>: <?php echo number_format($filtered_count); ?> / <?php echo number_format($total_count); ?></small>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-bordered table-hover mb-0">
          <thead>
            <tr>
              <th><?php echo h(t('compliance', 'id')); ?></th>
              <th><?php echo h(t('compliance', 'record_group')); ?></th>
              <th><?php echo h(t('compliance', 'record_code')); ?></th>
              <th><?php echo h(t('compliance', 'record_name_th')); ?></th>
              <th><?php echo h(t('compliance', 'record_name_en')); ?></th>
              <th><?php echo h(t('compliance', 'default_score')); ?></th>
              <th><?php echo h(t('compliance', 'sort_order')); ?></th>
              <th><?php echo h(t('compliance', 'active_status')); ?></th>
              <th><?php echo h(t('compliance', 'updated_at')); ?></th>
              <th><?php echo h(t('compliance', 'actions_label')); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($rows)) { ?>
              <tr>
                <td colspan="10" class="text-center text-muted py-4"><?php echo h(t('compliance', 'no_data')); ?></td>
              </tr>
            <?php } else { ?>
              <?php foreach ($rows as $row) { ?>
                <?php
                  $is_active = (int)($row['is_active'] ?? 0) === 1;
                  $id = (int)($row['id'] ?? 0);
                  $updated_at = trim((string)($row['updated_at'] ?? ''));
                  if ($updated_at === '') {
                      $updated_at = (string)($row['created_at'] ?? '-');
                  }
                ?>
                <tr>
                  <td><?php echo $id; ?></td>
                  <td><?php echo h($group_labels[(string)($row['record_group'] ?? '')] ?? (string)($row['record_group'] ?? '-')); ?></td>
                  <td><code><?php echo h((string)($row['record_code'] ?? '')); ?></code></td>
                  <td><?php echo h((string)($row['record_name_th'] ?? '')); ?></td>
                  <td><?php echo h((string)($row['record_name_en'] ?? '')); ?></td>
                  <td><?php echo h(number_format((float)($row['default_score'] ?? 0), 2)); ?></td>
                  <td><?php echo h((string)($row['sort_order'] ?? '0')); ?></td>
                  <td>
                    <?php if ($is_active) { ?>
                      <span class="badge badge-success"><?php echo h(t('compliance', 'active')); ?></span>
                    <?php } else { ?>
                      <span class="badge badge-secondary"><?php echo h(t('compliance', 'inactive')); ?></span>
                    <?php } ?>
                  </td>
                  <td><?php echo h($updated_at); ?></td>
                  <td>
                    <div class="d-flex align-items-center">
                      <a href="<?php echo url_for('/compliance_record_types/edit.php?id=' . u((string)$id)); ?>" class="text-warning mr-3" title="<?php echo h(t('compliance', 'edit_record_type')); ?>">
                        <i class="fas fa-edit"></i>
                      </a>

                      <form method="post" action="<?php echo url_for('/compliance_record_types/toggle.php'); ?>" class="js-toggle-form mb-0">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                        <input type="hidden" name="action" value="<?php echo $is_active ? 'disable' : 'enable'; ?>">
                        <button type="submit"
                                class="btn btn-link p-0 <?php echo $is_active ? 'text-danger' : 'text-success'; ?>"
                                data-confirm="<?php echo h($is_active ? t('compliance', 'confirm_disable') : t('compliance', 'confirm_enable')); ?>"
                                title="<?php echo h($is_active ? t('compliance', 'disable') : t('compliance', 'enable')); ?>">
                          <i class="fas <?php echo $is_active ? 'fa-ban' : 'fa-check-circle'; ?>"></i>
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php } ?>
            <?php } ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<?php
include SHARED_PATH . '/footer.php';
include SHARED_PATH . '/footer_script.php';
?>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const forms = document.querySelectorAll('.js-toggle-form');

  forms.forEach(function (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      const button = form.querySelector('button[data-confirm]');
      const message = button ? button.getAttribute('data-confirm') : '';

      if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
        Swal.fire({
          title: message,
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: '<?php echo h(t('compliance', 'confirm')); ?>',
          cancelButtonText: '<?php echo h(t('compliance', 'cancel')); ?>'
        }).then(function (result) {
          if (result.isConfirmed) {
            form.submit();
          }
        });
        return;
      }

      if (window.confirm(message)) {
        form.submit();
      }
    });
  });
});
</script>
