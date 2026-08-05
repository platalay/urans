<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$page_title = t('common', 'edit');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();
$id = (int) ($_GET['id'] ?? ($_POST['id'] ?? 0));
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

    $vessel_name = trim((string) ($_POST['vessel_name'] ?? ''));
    $owner_name = trim((string) ($_POST['owner_name'] ?? ''));
    $vessel_type = trim((string) ($_POST['vessel_type'] ?? ''));
    $flag_country = trim((string) ($_POST['flag_country'] ?? ''));
    $registry_id = trim((string) ($_POST['registry_id'] ?? ''));
    $length_m = trim((string) ($_POST['length_m'] ?? ''));
    $width_m = trim((string) ($_POST['width_m'] ?? ''));
    $gross_tonnage_gt = trim((string) ($_POST['gross_tonnage_gt'] ?? ''));
    $data_status = trim((string) ($_POST['data_status'] ?? 'NOT_IN_LATEST_FILE'));

    if ($vessel_name === '') {
        $errors[] = t('vessel', 'dqf_002_message');
    }

    $allowed_status = ['ACTIVE', 'INACTIVE', 'RETIRED', 'NOT_IN_LATEST_FILE'];
    if (!in_array($data_status, $allowed_status, true)) {
        $data_status = 'NOT_IN_LATEST_FILE';
    }

    if (empty($errors)) {
        $sql_update = "
            UPDATE vessel_master
            SET
                vessel_name = :vessel_name,
                owner_name = :owner_name,
                vessel_type = :vessel_type,
                flag_country = :flag_country,
                registry_id = :registry_id,
                length_m = :length_m,
                width_m = :width_m,
                gross_tonnage_gt = :gross_tonnage_gt,
                data_status = :data_status,
                updated_at = NOW()
            WHERE id = :id
              AND deleted_at IS NULL
            LIMIT 1
        ";

        $stmt_update = $database->prepare($sql_update);
        $stmt_update->bindValue(':vessel_name', $vessel_name);
        $stmt_update->bindValue(':owner_name', $owner_name !== '' ? $owner_name : null);
        $stmt_update->bindValue(':vessel_type', $vessel_type !== '' ? $vessel_type : null);
        $stmt_update->bindValue(':flag_country', $flag_country !== '' ? $flag_country : null);
        $stmt_update->bindValue(':registry_id', $registry_id !== '' ? $registry_id : null);
        $stmt_update->bindValue(':length_m', $length_m !== '' ? $length_m : null);
        $stmt_update->bindValue(':width_m', $width_m !== '' ? $width_m : null);
        $stmt_update->bindValue(':gross_tonnage_gt', $gross_tonnage_gt !== '' ? $gross_tonnage_gt : null);
        $stmt_update->bindValue(':data_status', $data_status);
        $stmt_update->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt_update->execute();

        Audit::log(
            'VESSEL_UPDATE',
            'vessel_master',
            $id,
            'Vessel updated: ' . ($vessel_name !== '' ? $vessel_name : (string) $id)
        );

        $_SESSION['success_message'] = t('vessel', 'updated_success');
        redirect_to(url_for('/vessel/vessel_master.php'));
    }

    $vessel['vessel_name'] = $vessel_name;
    $vessel['owner_name'] = $owner_name;
    $vessel['vessel_type'] = $vessel_type;
    $vessel['flag_country'] = $flag_country;
    $vessel['registry_id'] = $registry_id;
    $vessel['length_m'] = $length_m;
    $vessel['width_m'] = $width_m;
    $vessel['gross_tonnage_gt'] = $gross_tonnage_gt;
    $vessel['data_status'] = $data_status;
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
                    <div class="form-group col-md-6">
                        <label><?= h(t('vessel', 'vessel_name')); ?></label>
                        <input type="text" name="vessel_name" class="form-control" value="<?= h((string) ($vessel['vessel_name'] ?? '')); ?>" required>
                    </div>

                    <div class="form-group col-md-6">
                        <label><?= h(t('vessel', 'registry_id')); ?></label>
                        <input type="text" name="registry_id" class="form-control" value="<?= h((string) ($vessel['registry_id'] ?? '')); ?>">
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
                        <input type="text" name="flag_country" class="form-control" value="<?= h((string) ($vessel['flag_country'] ?? '')); ?>">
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
                        <select name="data_status" class="form-control">
                            <?php
                            $status_options = ['ACTIVE', 'INACTIVE', 'RETIRED', 'NOT_IN_LATEST_FILE'];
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
