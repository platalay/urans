<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';
require_once PRIVATE_PATH . '/helpers/vessel_data.php';

require_login();
require_roles(['superuser', 'admin', 'liaison']);
$is_liaison = (string) ($session->role ?? '') === 'liaison';

$page_title = t('common', 'edit');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();
$id = filter_var($_GET['id'] ?? ($_POST['id'] ?? 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$errors = [];

if ($id <= 0) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

$sql_find = "
    SELECT
        id,
        license_no,
        vessel_name,
        owner_name,
        vessel_type,
        flag_country,
        registry_id,
        length_m,
        width_m,
        gross_tonnage_gt,
        data_status
    FROM vessel_master
    WHERE id = :id
      AND deleted_at IS NULL
    LIMIT 1
";
$stmt_find = $database->prepare($sql_find);
$stmt_find->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_find->execute();
$vessel = $stmt_find->fetch(PDO::FETCH_ASSOC);

if (!$vessel) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

if (is_post_request()) {
    if (!csrf_verify()) {
        $errors[] = t('vessel', 'invalid_csrf');
    }
    if (empty($errors)) {
        try {
            $database->beginTransaction();
            $stmt_current = $database->prepare($sql_find . ' FOR UPDATE');
            $stmt_current->execute([':id' => $id]);
            $current = $stmt_current->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                throw new RuntimeException('Vessel no longer available.');
            }
            $editable_fields = $is_liaison
                ? ['owner_name', 'vessel_type', 'length_m', 'width_m', 'gross_tonnage_gt']
                : array_merge(array_values(array_diff(vessel_data_fields(), ['flag_country'])), ['data_status']);
            foreach ($editable_fields as $field) {
                if (isset($_POST[$field]) && !is_scalar($_POST[$field])) {
                    $errors[] = sprintf(t('vessel', 'invalid_field_value'), t('vessel', $field));
                }
            }
            $effective = vessel_data_manual_values($current, $_POST, (string) $session->role);
            foreach (vessel_data_validation($effective, false) as $field => $message) {
                $errors[] = $message === 'invalid_field_value'
                    ? sprintf(t('vessel', $message), t('vessel', $field))
                    : t('vessel', $message);
            }
            if (empty($errors)) {
                $changes = vessel_data_changes($current, $effective);
                if (!empty($changes)) {
                    $assignments = [];
                    $params = [':id' => $id];
                    foreach ($changes as $field => $change) {
                        $assignments[] = $field . ' = :' . $field;
                        $params[':' . $field] = $change['new'];
                    }
                    $stmt_update = $database->prepare('UPDATE vessel_master SET ' . implode(', ', $assignments) . ', updated_at = NOW() WHERE id = :id AND deleted_at IS NULL LIMIT 1');
                    $stmt_update->execute($params);
                    $description = json_encode(['vessel_name' => $current['vessel_name'], 'changes' => $changes], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    if (!Audit::log('VESSEL_UPDATE', 'vessel_master', $id, $description)) {
                        throw new RuntimeException('Unable to write vessel update audit.');
                    }
                }
                $database->commit();
                $_SESSION['success_message'] = t('vessel', 'updated_success');
                redirect_to(url_for('/vessel/vessel_master.php'));
            }
            $database->rollBack();
            $vessel = $effective;
        } catch (Throwable $exception) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            error_log('Vessel update failed: ' . $exception->getMessage());
            $errors[] = t('vessel', 'update_failed');
        }
    }
}

$stmt_licenses = $database->prepare('SELECT license_no, is_active FROM vessel_licenses WHERE vessel_id = :vessel_id ORDER BY id ASC');
$stmt_licenses->execute([':vessel_id' => $id]);
$license_records = $stmt_licenses->fetchAll(PDO::FETCH_ASSOC);
$display_licenses = [];
if (empty($license_records)) {
    $display_licenses[] = $vessel['license_no'];
} else {
    foreach ($license_records as $license_record) {
        if ((int) $license_record['is_active'] === 1) {
            $display_licenses[] = $license_record['license_no'];
        }
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800"><?= h(t('common', 'edit')); ?>: <?= h(t('vessel', 'menu_vessel_master')); ?></h1>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('common', 'edit')); ?></h6>
        </div>

        <div class="card-body">
            <?php if (!empty($errors)) { ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $error) { ?>
                            <li><?= h($error); ?></li>
                        <?php } ?>
                    </ul>
                </div>
            <?php } ?>

            <form method="post">
                <?= csrf_field(); ?>
                <input type="hidden" name="id" value="<?= h((string) $id); ?>">

                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label><?= h(t('vessel', 'vessel_name')); ?></label>
                        <input type="text" name="vessel_name" class="form-control" value="<?= h((string) ($vessel['vessel_name'] ?? '')); ?>" required <?= $is_liaison ? 'readonly' : ''; ?>>
                    </div>

                    <div class="form-group col-md-4">
                        <label><?= h(t('vessel', 'registry_id')); ?></label>
                        <input type="text" name="registry_id" class="form-control" value="<?= h((string) ($vessel['registry_id'] ?? '')); ?>" <?= $is_liaison ? 'readonly' : ''; ?>>
                    </div>

                    <div class="form-group col-md-4">
                        <label id="vessel_licenses_label"><?= h(t('vessel', 'license_no')); ?></label>
                        <div id="vessel_licenses_display" class="form-control h-auto text-break" role="textbox" aria-readonly="true" aria-multiline="true" aria-labelledby="vessel_licenses_label">
                            <?php foreach ($display_licenses ?: ["\u{2014}"] as $license_no) { ?>
                                <span class="d-block"><?= h((string) $license_no); ?></span>
                            <?php } ?>
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?= h(t('vessel', 'owner_name')); ?></label>
                        <input type="text" name="owner_name" class="form-control" value="<?= h((string) ($vessel['owner_name'] ?? '')); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label><?= h(t('vessel', 'vessel_type')); ?></label>
                        <input type="text" name="vessel_type" class="form-control" value="<?= h((string) ($vessel['vessel_type'] ?? '')); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label><?= h(t('vessel', 'flag_country')); ?></label>
                        <input type="text" name="flag_country" class="form-control" value="<?= h((string) ($vessel['flag_country'] ?? '')); ?>" readonly>
                    </div>

                    <div class="form-group col-md-4">
                        <label><?= h(t('vessel', 'length_m')); ?></label>
                        <input type="text" name="length_m" class="form-control" value="<?= h((string) ($vessel['length_m'] ?? '')); ?>">
                    </div>

                    <div class="form-group col-md-4">
                        <label><?= h(t('vessel', 'width_m')); ?></label>
                        <input type="text" name="width_m" class="form-control" value="<?= h((string) ($vessel['width_m'] ?? '')); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?= h(t('vessel', 'gross_tonnage_gt')); ?></label>
                        <input type="text" name="gross_tonnage_gt" class="form-control" value="<?= h((string) ($vessel['gross_tonnage_gt'] ?? '')); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label><?= h(t('vessel', 'status')); ?></label>
                        <select name="data_status" class="form-control" <?= $is_liaison ? 'disabled' : ''; ?>>
                            <?php
                            $status_options = ['ACTIVE', 'RETIRED', 'NOT_IN_LATEST_FILE'];
                            foreach ($status_options as $status_item) {
                                $selected = ((string) ($vessel['data_status'] ?? 'NOT_IN_LATEST_FILE') === $status_item) ? 'selected' : '';
                                echo '<option value="' . h($status_item) . '" ' . $selected . '>' . h(t('vessel', 'data_status_' . strtolower($status_item))) . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><?= h(t('common', 'save')); ?></button>
                <a href="<?= url_for('/vessel/vessel_master.php'); ?>" class="btn btn-secondary"><?= h(t('common', 'cancel')); ?></a>
            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
