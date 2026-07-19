<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('notification', 'edit_notification');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

$errors = [];

$id = $_GET['id'] ?? null;

if (!$id) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* Load notification */
$sql_notification = "
    SELECT *
    FROM notifications
    WHERE id = :id
    LIMIT 1
";

$stmt_notification = $database->prepare($sql_notification);
$stmt_notification->execute([
    ':id' => $id
]);

$notification = $stmt_notification->fetch();

if (!$notification) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* Load vessel master */
$sql_vessels = "
    SELECT id, vessel_name, license_no
    FROM vessel_master
    ORDER BY vessel_name ASC
";

$stmt_vessels = $database->prepare($sql_vessels);
$stmt_vessels->execute();
$vessels = $stmt_vessels->fetchAll();

/* Load species */
$sql_species = "
    SELECT id, th_name, en_name
    FROM ref_species
    WHERE is_active = 1
    ORDER BY th_name ASC
";

$stmt_species = $database->prepare($sql_species);
$stmt_species->execute();
$species_list = $stmt_species->fetchAll();

/* Existing CC */
$sql_cc = "
    SELECT cc_no
    FROM notification_cc
    WHERE notification_id = :notification_id
    ORDER BY id ASC
";

$stmt_cc = $database->prepare($sql_cc);
$stmt_cc->execute([
    ':notification_id' => $id
]);

$existing_cc_rows = $stmt_cc->fetchAll();

$existing_cc = [];

foreach ($existing_cc_rows as $row) {
    $existing_cc[] = $row['cc_no'];
}

/* Existing Species */
$sql_existing_species = "
    SELECT species_id
    FROM notification_species
    WHERE notification_id = :notification_id
    ORDER BY id ASC
";

$stmt_existing_species = $database->prepare($sql_existing_species);
$stmt_existing_species->execute([
    ':notification_id' => $id
]);

$existing_species_rows = $stmt_existing_species->fetchAll();

$existing_species = [];

foreach ($existing_species_rows as $row) {
    $existing_species[] = $row['species_id'];
}

/* Submit update */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_verify()) {
        $errors[] = t('notification', 'invalid_csrf');
    }

    $vessel_master_id  = $_POST['vessel_master_id'] ?? null;
    $vessel_name       = trim($_POST['vessel_name'] ?? '');
    $license_no        = trim($_POST['license_no'] ?? '');
    $activity_type     = $_POST['activity_type'] ?? 'TRANSSHIPMENT';
    $notification_date = $_POST['notification_date'] ?? null;
    $notification_time = $_POST['notification_time'] ?? null;
    $remark            = trim($_POST['remark'] ?? '');

    $cc_numbers = $_POST['cc_no'] ?? [];
    $species_ids = $_POST['species_id'] ?? [];

    if ($vessel_name === '') {
        $errors[] = t('notification', 'vessel_name_required');
    }

    if ($notification_date === '') {
        $notification_date = null;
    }

    if ($notification_time === '') {
        $notification_time = null;
    }

    if (empty($errors)) {

        try {

            $database->beginTransaction();

            /* Update notification */
            $sql_update = "
                UPDATE notifications
                SET
                    vessel_master_id = :vessel_master_id,
                    vessel_name = :vessel_name,
                    license_no = :license_no,
                    activity_type = :activity_type,
                    notification_date = :notification_date,
                    notification_time = :notification_time,
                    remark = :remark,
                    updated_at = NOW()
                WHERE id = :id
                LIMIT 1
            ";

            $stmt_update = $database->prepare($sql_update);

            $stmt_update->execute([
                ':vessel_master_id'  => !empty($vessel_master_id) ? $vessel_master_id : null,
                ':vessel_name'       => $vessel_name,
                ':license_no'        => $license_no !== '' ? $license_no : null,
                ':activity_type'     => $activity_type,
                ':notification_date' => $notification_date,
                ':notification_time' => $notification_time,
                ':remark'            => $remark !== '' ? $remark : null,
                ':id'                => $id
            ]);

            /* Reset CC */
            $sql_delete_cc = "
                DELETE FROM notification_cc
                WHERE notification_id = :notification_id
            ";

            $stmt_delete_cc = $database->prepare($sql_delete_cc);
            $stmt_delete_cc->execute([
                ':notification_id' => $id
            ]);

            $sql_insert_cc = "
                INSERT INTO notification_cc (
                    notification_id,
                    cc_no
                ) VALUES (
                    :notification_id,
                    :cc_no
                )
            ";

            $stmt_insert_cc = $database->prepare($sql_insert_cc);

            foreach ($cc_numbers as $cc_no) {
                $cc_no = trim($cc_no);

                if ($cc_no !== '') {
                    $stmt_insert_cc->execute([
                        ':notification_id' => $id,
                        ':cc_no' => $cc_no
                    ]);
                }
            }

            /* Reset Species */
            $sql_delete_species = "
                DELETE FROM notification_species
                WHERE notification_id = :notification_id
            ";

            $stmt_delete_species = $database->prepare($sql_delete_species);
            $stmt_delete_species->execute([
                ':notification_id' => $id
            ]);

            $sql_insert_species = "
                INSERT INTO notification_species (
                    notification_id,
                    species_id
                ) VALUES (
                    :notification_id,
                    :species_id
                )
            ";

            $stmt_insert_species = $database->prepare($sql_insert_species);

            foreach ($species_ids as $species_id) {
                if (!empty($species_id)) {
                    $stmt_insert_species->execute([
                        ':notification_id' => $id,
                        ':species_id' => $species_id
                    ]);
                }
            }

            $database->commit();
            
            $notification_label = (string)$id;

            if (!empty($vessel_name)) {
                $notification_label = $vessel_name;
            } elseif (!empty($license_no)) {
                $notification_label = $license_no;
            }
            audit_log(
                'NOTIFICATION_UPDATE',
                'notifications',
                $id,
                'Notification updated'
            );

            NotificationService::dispatch('NOTIFICATION_UPDATE', [
                'actor_id' => $session->get_user_id(),
                'message'  => sprintf(
                    t('notification', 'notification_updated_message'),
                    $notification_label
                )
            ]);

            redirect_to(
                url_for('/inspector/notification/risk_result.php?id=' . urlencode($id))
            );

        } catch (Exception $e) {

            if ($database->inTransaction()) {
                $database->rollBack();
            }

            $errors[] = sprintf(t('notification', 'update_failed'), $e->getMessage());
        }
    }

    /* Keep POST value on error */
    $notification['vessel_master_id']  = $vessel_master_id;
    $notification['vessel_name']       = $vessel_name;
    $notification['license_no']        = $license_no;
    $notification['activity_type']     = $activity_type;
    $notification['notification_date'] = $notification_date;
    $notification['notification_time'] = $notification_time;
    $notification['remark']            = $remark;

    $existing_cc = $cc_numbers;
    $existing_species = $species_ids;
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">

        <h1 class="h3 mb-0 text-gray-800">
            <?php echo t('notification', 'edit_notification'); ?>
        </h1>

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary btn-sm">
            <?php echo t('notification', 'back'); ?>
        </a>

    </div>

    <?php if (!empty($errors)) { ?>

        <div class="alert alert-danger">

            <ul class="mb-0">

                <?php foreach ($errors as $error) { ?>
                    <li><?php echo h($error); ?></li>
                <?php } ?>

            </ul>

        </div>

    <?php } ?>

    <form method="post">

        <?php echo csrf_field(); ?>

        <div class="card shadow mb-4">

            <div class="card-header py-3">

                <h6 class="m-0 font-weight-bold text-primary">
                    <?php echo t('notification', 'notification_information'); ?>
                </h6>

            </div>

            <div class="card-body">

                <input type="hidden"
                       name="vessel_master_id"
                       id="vessel_master_id"
                       value="<?php echo h($notification['vessel_master_id']); ?>">

                <div class="form-row">

                    <div class="form-group col-md-6">

                        <label><?php echo t('notification', 'vessel_name'); ?></label>

                        <input type="text"
                               name="vessel_name"
                               id="vessel_name"
                               list="vesselList"
                               class="form-control"
                               autocomplete="off"
                               value="<?php echo h($notification['vessel_name']); ?>">

                        <datalist id="vesselList">

                            <?php foreach ($vessels as $vessel) { ?>
                                <option value="<?php echo h($vessel['vessel_name']); ?>">
                            <?php } ?>

                        </datalist>

                    </div>

                    <div class="form-group col-md-3">

                        <label><?php echo t('notification', 'license_no'); ?></label>

                        <input type="text"
                               name="license_no"
                               id="license_no"
                               class="form-control"
                               value="<?php echo h($notification['license_no']); ?>">

                    </div>

                    <div class="form-group col-md-3">

                        <label><?php echo t('notification', 'activity_type'); ?></label>

                        <select name="activity_type" class="form-control">

                            <option value="TRANSSHIPMENT"
                                <?php if ($notification['activity_type'] === 'TRANSSHIPMENT') echo 'selected'; ?>>
                                <?php echo t('notification', 'transshipment'); ?>
                            </option>

                            <option value="ICE_SUPPLY"
                                <?php if ($notification['activity_type'] === 'ICE_SUPPLY') echo 'selected'; ?>>
                                <?php echo t('notification', 'ice_supply'); ?>
                            </option>

                            <option value="OTHER"
                                <?php if ($notification['activity_type'] === 'OTHER') echo 'selected'; ?>>
                                <?php echo t('notification', 'other'); ?>
                            </option>

                        </select>

                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group col-md-3">

                        <label><?php echo t('notification', 'notification_date'); ?></label>

                        <input type="date"
                               name="notification_date"
                               class="form-control"
                               value="<?php echo h($notification['notification_date']); ?>">

                    </div>

                    <div class="form-group col-md-3">

                        <label><?php echo t('notification', 'notification_time'); ?></label>

                        <input type="time"
                               name="notification_time"
                               class="form-control"
                               value="<?php echo h(substr((string)$notification['notification_time'], 0, 5)); ?>">

                    </div>

                    <div class="form-group col-md-6">

                        <label>หมายเหตุ</label>

                        <input type="text"
                               name="remark"
                               class="form-control"
                               value="<?php echo h($notification['remark']); ?>">

                    </div>

                </div>

            </div>

        </div>

        <div class="card shadow mb-4">

            <div class="card-header py-3">

                <h6 class="m-0 font-weight-bold text-primary">
                    <?php echo t('notification', 'cc_numbers'); ?>
                </h6>

            </div>

            <div class="card-body">

                <?php for ($i = 0; $i < 5; $i++) { ?>

                    <div class="form-group">

                        <label><?php echo t('notification', 'cc_number_label'); ?> <?php echo $i + 1; ?></label>

                        <input type="text"
                               name="cc_no[]"
                               class="form-control"
                               value="<?php echo h($existing_cc[$i] ?? ''); ?>">

                    </div>

                <?php } ?>

            </div>

        </div>

        <div class="card shadow mb-4">

            <div class="card-header py-3">

                <h6 class="m-0 font-weight-bold text-primary">
                    <?php echo t('notification', 'species_information'); ?>
                </h6>

            </div>

            <div class="card-body">

                <?php for ($i = 0; $i < 5; $i++) { ?>

                    <div class="form-group">

                        <label><?php echo t('notification', 'species_label'); ?> <?php echo $i + 1; ?></label>

                        <select name="species_id[]" class="form-control">

                            <option value=""><?php echo t('notification', 'select_species'); ?></option>

                            <?php foreach ($species_list as $species) { ?>

                                <option value="<?php echo h($species['id']); ?>"
                                    <?php if (($existing_species[$i] ?? '') == $species['id']) echo 'selected'; ?>>

                                    <?php echo h($species['th_name']); ?>

                                    <?php if (!empty($species['en_name'])) { ?>
                                        (<?php echo h($species['en_name']); ?>)
                                    <?php } ?>

                                </option>

                            <?php } ?>

                        </select>

                    </div>

                <?php } ?>

            </div>

        </div>

        <div class="mb-4">

            <button type="submit" class="btn btn-primary">
                <?php echo t('notification', 'update'); ?>
            </button>

            <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
               class="btn btn-secondary">
                    <?php echo t('common', 'cancel'); ?>
            </a>

        </div>

    </form>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
const vessels = <?php echo json_encode($vessels, JSON_UNESCAPED_UNICODE); ?>;

document.getElementById('vessel_name').addEventListener('change', function () {

    const vesselName = this.value.trim();

    const found = vessels.find(function (v) {
        return v.vessel_name === vesselName;
    });

    if (found) {
        document.getElementById('vessel_master_id').value = found.id;
        document.getElementById('license_no').value = found.license_no ?? '';
    } else {
        document.getElementById('vessel_master_id').value = '';
        document.getElementById('license_no').value = '';
    }

});
</script>