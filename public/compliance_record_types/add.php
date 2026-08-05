<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

$current_role = (string)($session->role ?? '');
if (!CompliancePermissionService::canManageTypes($current_role)) {
    set_flash_message(t('compliance', 'no_permission'));
    redirect_to(url_for('/index.php'));
}

$page_title = t('compliance', 'add_record_type');
$show_top_search = false;
$show_notifications = true;

$allowed_groups = ['LEGAL_VIOLATION', 'ADMINISTRATIVE_ACTION', 'ABNORMAL_EVENT'];

$form_data = [
    'record_group' => 'LEGAL_VIOLATION',
    'record_code' => '',
    'record_name_th' => '',
    'record_name_en' => '',
    'description_th' => '',
    'description_en' => '',
    'default_score' => '0',
    'sort_order' => '0',
    'is_active' => '1',
];

$errors = [];

if (is_post_request()) {
    if (!csrf_verify()) {
        $errors[] = t('compliance', 'invalid_request');
    }

    $form_data['record_group'] = strtoupper(trim((string)($_POST['record_group'] ?? '')));
    $form_data['record_code'] = strtoupper(trim((string)($_POST['record_code'] ?? '')));
    $form_data['record_name_th'] = trim((string)($_POST['record_name_th'] ?? ''));
    $form_data['record_name_en'] = trim((string)($_POST['record_name_en'] ?? ''));
    $form_data['description_th'] = trim((string)($_POST['description_th'] ?? ''));
    $form_data['description_en'] = trim((string)($_POST['description_en'] ?? ''));
    $form_data['default_score'] = trim((string)($_POST['default_score'] ?? '0'));
    $form_data['sort_order'] = trim((string)($_POST['sort_order'] ?? '0'));
    $form_data['is_active'] = trim((string)($_POST['is_active'] ?? '1'));

    if (!in_array($form_data['record_group'], $allowed_groups, true)) {
        $errors[] = t('compliance', 'invalid_record_group');
    }

    if ($form_data['record_code'] === '') {
        $errors[] = t('compliance', 'record_code_required');
    } elseif (!preg_match('/^[A-Z0-9]+(?:_[A-Z0-9]+)*$/', $form_data['record_code'])) {
        $errors[] = t('compliance', 'invalid_record_code');
    }

    if ($form_data['record_name_th'] === '') {
        $errors[] = t('compliance', 'record_name_th_required');
    }

    if ($form_data['record_name_en'] === '') {
        $errors[] = t('compliance', 'record_name_en_required');
    }

    if (!is_numeric($form_data['default_score']) || (float)$form_data['default_score'] < 0) {
        $errors[] = t('compliance', 'invalid_default_score');
    }

    $sort_order = filter_var($form_data['sort_order'], FILTER_VALIDATE_INT);
    if ($sort_order === false || $sort_order < 0) {
        $errors[] = t('compliance', 'invalid_sort_order');
    }

    if ($form_data['is_active'] !== '0' && $form_data['is_active'] !== '1') {
        $errors[] = t('compliance', 'invalid_active_status');
    }

    if (empty($errors)) {
        $stmt_dup = $database->prepare('SELECT id FROM ref_compliance_record_types WHERE record_code = :record_code LIMIT 1');
        $stmt_dup->bindValue(':record_code', $form_data['record_code'], PDO::PARAM_STR);
        $stmt_dup->execute();

        if ($stmt_dup->fetch(PDO::FETCH_ASSOC)) {
            $errors[] = t('compliance', 'duplicate_record_code');
        }
    }

    if (empty($errors)) {
        try {
            $stmt_insert = $database->prepare(
                'INSERT INTO ref_compliance_record_types (
                    record_group,
                    record_code,
                    record_name_th,
                    record_name_en,
                    description_th,
                    description_en,
                    default_score,
                    sort_order,
                    is_active,
                    created_by,
                    created_at
                ) VALUES (
                    :record_group,
                    :record_code,
                    :record_name_th,
                    :record_name_en,
                    :description_th,
                    :description_en,
                    :default_score,
                    :sort_order,
                    :is_active,
                    :created_by,
                    NOW()
                )'
            );

            $stmt_insert->bindValue(':record_group', $form_data['record_group'], PDO::PARAM_STR);
            $stmt_insert->bindValue(':record_code', $form_data['record_code'], PDO::PARAM_STR);
            $stmt_insert->bindValue(':record_name_th', $form_data['record_name_th'], PDO::PARAM_STR);
            $stmt_insert->bindValue(':record_name_en', $form_data['record_name_en'], PDO::PARAM_STR);
            $stmt_insert->bindValue(':description_th', $form_data['description_th'] === '' ? null : $form_data['description_th'], $form_data['description_th'] === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt_insert->bindValue(':description_en', $form_data['description_en'] === '' ? null : $form_data['description_en'], $form_data['description_en'] === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt_insert->bindValue(':default_score', (float)$form_data['default_score']);
            $stmt_insert->bindValue(':sort_order', (int)$sort_order, PDO::PARAM_INT);
            $stmt_insert->bindValue(':is_active', (int)$form_data['is_active'], PDO::PARAM_INT);
            $stmt_insert->bindValue(':created_by', (int)($session->get_user_id() ?? 0), PDO::PARAM_INT);
            $stmt_insert->execute();

            $new_id = (int)$database->lastInsertId();

            $stmt_new = $database->prepare('SELECT * FROM ref_compliance_record_types WHERE id = :id LIMIT 1');
            $stmt_new->bindValue(':id', $new_id, PDO::PARAM_INT);
            $stmt_new->execute();
            $new_row = $stmt_new->fetch(PDO::FETCH_ASSOC) ?: [];

            try {
                Audit::log(
                    'COMPLIANCE_TYPE_CREATE',
                    'ref_compliance_record_types',
                    $new_id,
                    t('compliance', 'audit_create')
                    . ' | before=' . json_encode(new stdClass(), JSON_UNESCAPED_UNICODE)
                    . ' | after=' . json_encode($new_row, JSON_UNESCAPED_UNICODE)
                );
            } catch (Throwable $audit_exception) {
                error_log('[COMPLIANCE_TYPE_CREATE_AUDIT] ' . $audit_exception->getMessage());
            }

            set_flash_message(t('compliance', 'create_success'));
            redirect_to(url_for('/compliance_record_types/index.php'));
        } catch (Throwable $exception) {
            error_log('[COMPLIANCE_TYPE_CREATE] ' . $exception->getMessage());
            $errors[] = t('compliance', 'invalid_request');
        }
    }
}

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
      <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('compliance', 'add_record_type')); ?></h1>
      <p class="mb-0 text-muted"><?php echo h(t('compliance', 'record_type_management')); ?></p>
    </div>
    <a href="<?php echo url_for('/compliance_record_types/index.php'); ?>" class="btn btn-secondary btn-sm">
      <i class="fas fa-arrow-left mr-1"></i><?php echo h(t('compliance', 'back_to_types')); ?>
    </a>
  </div>

  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb bg-white shadow-sm py-2 px-3">
      <li class="breadcrumb-item"><a href="<?php echo url_for('/index.php'); ?>"><?php echo h(t('compliance', 'breadcrumb_home')); ?></a></li>
      <li class="breadcrumb-item"><a href="<?php echo url_for('/compliance_records/index.php'); ?>"><?php echo h(t('compliance', 'breadcrumb_module')); ?></a></li>
      <li class="breadcrumb-item"><a href="<?php echo url_for('/compliance_record_types/index.php'); ?>"><?php echo h(t('compliance', 'record_type_management')); ?></a></li>
      <li class="breadcrumb-item active" aria-current="page"><?php echo h(t('compliance', 'add_record_type')); ?></li>
    </ol>
  </nav>

  <?php echo display_errors($errors); ?>

  <div class="card shadow mb-4">
    <div class="card-header py-3">
      <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('compliance', 'add_record_type')); ?></h6>
    </div>
    <div class="card-body">
      <form method="post" novalidate>
        <?php echo csrf_field(); ?>

        <div class="form-row">
          <div class="form-group col-md-4">
            <label for="record_group"><?php echo h(t('compliance', 'record_group')); ?></label>
            <select id="record_group" name="record_group" class="form-control" required>
              <?php foreach ($allowed_groups as $group) { ?>
                <option value="<?php echo h($group); ?>" <?php echo $form_data['record_group'] === $group ? 'selected' : ''; ?>><?php echo h($group_labels[$group] ?? $group); ?></option>
              <?php } ?>
            </select>
          </div>

          <div class="form-group col-md-4">
            <label for="record_code"><?php echo h(t('compliance', 'record_code')); ?></label>
            <input id="record_code" type="text" name="record_code" class="form-control" value="<?php echo h($form_data['record_code']); ?>" maxlength="100" placeholder="<?php echo h(t('compliance', 'record_code_placeholder')); ?>" required>
          </div>

          <div class="form-group col-md-4">
            <label for="is_active"><?php echo h(t('compliance', 'active_status')); ?></label>
            <select id="is_active" name="is_active" class="form-control">
              <option value="1" <?php echo $form_data['is_active'] === '1' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'active')); ?></option>
              <option value="0" <?php echo $form_data['is_active'] === '0' ? 'selected' : ''; ?>><?php echo h(t('compliance', 'inactive')); ?></option>
            </select>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group col-md-6">
            <label for="record_name_th"><?php echo h(t('compliance', 'record_name_th')); ?></label>
            <input id="record_name_th" type="text" name="record_name_th" class="form-control" value="<?php echo h($form_data['record_name_th']); ?>" maxlength="255" required>
          </div>
          <div class="form-group col-md-6">
            <label for="record_name_en"><?php echo h(t('compliance', 'record_name_en')); ?></label>
            <input id="record_name_en" type="text" name="record_name_en" class="form-control" value="<?php echo h($form_data['record_name_en']); ?>" maxlength="255" required>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group col-md-6">
            <label for="description_th"><?php echo h(t('compliance', 'description_th')); ?></label>
            <textarea id="description_th" name="description_th" class="form-control" rows="3"><?php echo h($form_data['description_th']); ?></textarea>
          </div>
          <div class="form-group col-md-6">
            <label for="description_en"><?php echo h(t('compliance', 'description_en')); ?></label>
            <textarea id="description_en" name="description_en" class="form-control" rows="3"><?php echo h($form_data['description_en']); ?></textarea>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group col-md-3">
            <label for="default_score"><?php echo h(t('compliance', 'default_score')); ?></label>
            <input id="default_score" type="number" name="default_score" class="form-control" value="<?php echo h($form_data['default_score']); ?>" min="0" step="0.01" required>
          </div>
          <div class="form-group col-md-3">
            <label for="sort_order"><?php echo h(t('compliance', 'sort_order')); ?></label>
            <input id="sort_order" type="number" name="sort_order" class="form-control" value="<?php echo h($form_data['sort_order']); ?>" min="0" step="1" required>
          </div>
        </div>

        <button type="submit" class="btn btn-primary"><?php echo h(t('compliance', 'save')); ?></button>
        <a href="<?php echo url_for('/compliance_record_types/index.php'); ?>" class="btn btn-secondary"><?php echo h(t('compliance', 'cancel')); ?></a>
      </form>
    </div>
  </div>

</div>

<?php
include SHARED_PATH . '/footer.php';
include SHARED_PATH . '/footer_script.php';
