<?php require_once('../../private/initialize.php'); ?>

<?php
require_login();

$allowed_roles = ['superuser', 'admin', 'international'];
if (!in_array($session->role, $allowed_roles, true)) {
  redirect_to(url_for('/index.php'));
}

function audit_badge_class($action) {
  $action_text = strtoupper((string)($action ?? ''));

  if ($action_text === 'LOGIN') {
    return 'badge-success';
  }
  if ($action_text === 'LOGOUT') {
    return 'badge-secondary';
  }
  if ($action_text === 'CREATE' || substr($action_text, -7) === '_CREATE') {
    return 'badge-primary';
  }
  if ($action_text === 'UPDATE' || substr($action_text, -7) === '_UPDATE') {
    return 'badge-warning';
  }
  if ($action_text === 'DELETE' || substr($action_text, -7) === '_DELETE') {
    return 'badge-danger';
  }

  return 'badge-info';
}

function audit_datetime_display($value) {
  if (empty($value)) {
    return '-';
  }

  $timestamp = strtotime((string)$value);
  if ($timestamp === false) {
    return h((string)$value);
  }

  return date('d/m/Y H:i', $timestamp);
}

function audit_datetime_parts($value) {
  if (empty($value)) {
    return ['date' => '-', 'time' => ''];
  }

  $timestamp = strtotime((string)$value);
  if ($timestamp === false) {
    return ['date' => h((string)$value), 'time' => ''];
  }

  return [
    'date' => date('d/m/Y', $timestamp),
    'time' => date('H:i', $timestamp)
  ];
}

$page_title = 'Audit Logs';

$filters = [
  'q' => $_GET['q'] ?? '',
  'user_id' => $_GET['user_id'] ?? '',
  'action' => $_GET['action'] ?? '',
  'module' => $_GET['module'] ?? '',
  'date_from' => $_GET['date_from'] ?? '',
  'date_to' => $_GET['date_to'] ?? ''
];

$audit_logs = Auditlog::search($filters);
$users = Auditlog::distinct_users();
$actions = Auditlog::distinct_actions();
$modules = Auditlog::distinct_modules();
?>

<?php include(SHARED_PATH . '/header.php'); ?>
<?php include(SHARED_PATH . '/sidebar.php'); ?>
<?php include(SHARED_PATH . '/topbar.php'); ?>

<div class="container-fluid">

  <div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">
      <i class="fas fa-clipboard-list"></i> Audit Logs
    </h1>
  </div>

  <div class="card shadow mb-4">
    <div class="card-header py-3 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center">
      <div>
        <h6 class="m-0 font-weight-bold text-primary">Audit Logs</h6>
        <small class="text-muted">System activity records</small>
      </div>
    </div>

    <div class="card-body">
      <form method="get" class="row mb-3 align-items-end">
        <div class="col-xl-2 col-lg-4 col-md-6 col-sm-12 mb-3">
          <label class="small text-muted mb-1">Search</label>
          <input type="text" name="q" class="form-control form-control-sm"
                 placeholder="ค้นหาข้อความ..."
                 value="<?= h($filters['q']); ?>">
        </div>

        <div class="col-xl-2 col-lg-4 col-md-6 col-sm-12 mb-3">
          <label class="small text-muted mb-1">User</label>
          <select name="user_id" class="form-control form-control-sm" aria-label="User filter">
            <option value="">ผู้ใช้ทั้งหมด</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= h($u['user_id'] ?? ''); ?>"
                <?= ($filters['user_id'] == ($u['user_id'] ?? '')) ? 'selected' : ''; ?>>
                <?= h($u['username'] ?? ''); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-xl-2 col-lg-4 col-md-6 col-sm-12 mb-3">
          <label class="small text-muted mb-1">Action</label>
          <select name="action" class="form-control form-control-sm" aria-label="Action filter">
            <option value="">ทุก Action</option>
            <?php foreach ($actions as $a): ?>
              <option value="<?= h($a['action'] ?? ''); ?>"
                <?= ($filters['action'] == ($a['action'] ?? '')) ? 'selected' : ''; ?>>
                <?= h($a['action'] ?? ''); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-xl-2 col-lg-4 col-md-6 col-sm-12 mb-3">
          <label class="small text-muted mb-1">Module</label>
          <select name="module" class="form-control form-control-sm" aria-label="Module filter">
            <option value="">ทุก Module</option>
            <?php foreach ($modules as $m): ?>
              <option value="<?= h($m['target_table'] ?? ''); ?>"
                <?= ($filters['module'] == ($m['target_table'] ?? '')) ? 'selected' : ''; ?>>
                <?= h($m['target_table'] ?? ''); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-xl-2 col-lg-4 col-md-6 col-sm-12 mb-3">
          <label class="small text-muted mb-1">วันที่เริ่มต้น</label>
          <input type="date" name="date_from" class="form-control form-control-sm"
                 value="<?= h($filters['date_from']); ?>">
        </div>

        <div class="col-xl-2 col-lg-4 col-md-6 col-sm-12 mb-3">
          <label class="small text-muted mb-1">วันที่สิ้นสุด</label>
          <input type="date" name="date_to" class="form-control form-control-sm"
                 value="<?= h($filters['date_to']); ?>">
        </div>

        <div class="col-12 mt-1 d-flex flex-wrap gap-2">
          <button class="btn btn-primary btn-sm">
            <i class="fas fa-search"></i> ค้นหา
          </button>
          <a href="index.php" class="btn btn-secondary btn-sm">
            <i class="fas fa-undo"></i> Reset
          </a>
        </div>
      </form>

      <div class="table-responsive">
        <table class="table table-bordered table-sm table-hover" id="auditLogsTable" width="100%" cellspacing="0">
          <thead>
            <tr>
              <th style="width: 120px;">Date/Time</th>
              <th style="width: 120px;">User</th>
              <th style="width: 90px;">Role</th>
              <th style="width: 90px;" class="text-center">Action</th>
              <th style="width: 100px;">Module</th>
              <th style="width: 80px;" class="text-center">Record ID</th>
              <th style="min-width: 280px;">Description</th>
              <th style="width: 90px;" class="text-center">IP</th>
              <th style="width: 90px;" class="text-center">Detail</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($audit_logs as $log): ?>
              <?php
                $detail_fields = [
                  'Date/Time' => audit_datetime_display($log['created_at'] ?? ''),
                  'User' => $log['username'] ?? '',
                  'Role' => $log['role'] ?? '',
                  'Action' => $log['action'] ?? '',
                  'Module' => $log['target_table'] ?? '',
                  'Record ID' => $log['record_id'] ?? '',
                  'Description' => $log['description'] ?? '',
                  'IP Address' => $log['ip_address'] ?? ''
                ];

                if (!empty($log['user_agent'] ?? '')) {
                  $detail_fields['User Agent'] = $log['user_agent'];
                }
                if (!empty($log['old_value'] ?? '') || !empty($log['new_value'] ?? '')) {
                  if (!empty($log['old_value'] ?? '')) {
                    $detail_fields['Old Value'] = $log['old_value'];
                  }
                  if (!empty($log['new_value'] ?? '')) {
                    $detail_fields['New Value'] = $log['new_value'];
                  }
                }

                $detail_payload = json_encode($detail_fields, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
              ?>
              <tr>
                <td>
                  <?php $date_parts = audit_datetime_parts($log['created_at'] ?? ''); ?>
                  <div><?= h($date_parts['date']); ?></div>
                  <small class="text-muted d-block">
                    <?= h($date_parts['time']); ?>
                  </small>
                </td>
                <td><?= h($log['username'] ?? ''); ?></td>
                <td><?= h($log['role'] ?? ''); ?></td>
                <td class="text-center">
                  <span class="badge <?= audit_badge_class($log['action'] ?? ''); ?>">
                    <?= h($log['action'] ?? ''); ?>
                  </span>
                </td>
                <td><?= h($log['target_table'] ?? ''); ?></td>
                <td class="text-center"><?= h($log['record_id'] ?? ''); ?></td>
                <td style="max-width: 420px;" class="text-truncate" title="<?= h($log['description'] ?? ''); ?>"><?= h($log['description'] ?? ''); ?></td>
                <td class="text-center"><?= h($log['ip_address'] ?? ''); ?></td>
                <td class="text-center">
                  <button type="button" class="btn btn-sm btn-outline-info detail-btn p-1 px-2"
                          data-log="<?= h($detail_payload); ?>"
                          title="View details" aria-label="View details">
                    <i class="fas fa-eye"></i>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<?php include(SHARED_PATH . '/footer.php'); ?>

<link href="<?= url_for('/assets/datatables/dataTables.bootstrap4.min.css'); ?>" rel="stylesheet">

<?php
$extra_js = [
  url_for('/assets/datatables/jquery.dataTables.min.js'),
  url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
  url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$page_script = <<<'JS'
function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/\"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

$(document).ready(function() {
  $('#auditLogsTable').DataTable({
    pageLength: 25,
    lengthMenu: [10, 25, 50, 100],
    order: [[0, 'desc']],
    searching: false,
    dom: 'lrtip',
    columnDefs: [
      { orderable: false, targets: [2, 4, 5, 6, 7, 8] },
      { orderable: true, targets: [0, 1, 3] }
    ]
  });

  $('.detail-btn').on('click', function() {
    const details = JSON.parse(this.getAttribute('data-log'));
    const rows = [];

    Object.entries(details).forEach(([label, value]) => {
      const safeValue = (value === null || value === undefined || value === '') ? '-' : escapeHtml(String(value));
      rows.push('<div class="row mb-2"><div class="col-4 font-weight-bold text-right">' + escapeHtml(label) + '</div><div class="col-8">' + safeValue.replace(/\n/g, '<br>') + '</div></div>');
    });

    Swal.fire({
      title: 'Audit Log Details',
      html: rows.join(''),
      icon: 'info',
      width: 750,
      customClass: {
        popup: 'text-left'
      }
    });
  });
});
JS;
?>

<?php if (!empty($page_script)) { ?>
  <script>
    <?= $page_script; ?>
  </script>
<?php } ?>

<?php include(SHARED_PATH . '/footer_script.php'); ?>


