<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('notification', 'add_notification');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

$errors = [];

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

            $sql_insert = "
                INSERT INTO notifications (
                    vessel_master_id,
                    vessel_name,
                    license_no,
                    activity_type,
                    notification_date,
                    notification_time,
                    remark
                ) VALUES (
                    :vessel_master_id,
                    :vessel_name,
                    :license_no,
                    :activity_type,
                    :notification_date,
                    :notification_time,
                    :remark
                )
            ";

            $stmt = $database->prepare($sql_insert);
            $stmt->execute([
                ':vessel_master_id'  => !empty($vessel_master_id) ? $vessel_master_id : null,
                ':vessel_name'       => $vessel_name,
                ':license_no'        => $license_no !== '' ? $license_no : null,
                ':activity_type'     => $activity_type,
                ':notification_date' => $notification_date,
                ':notification_time' => $notification_time,
                ':remark'            => $remark !== '' ? $remark : null
            ]);

            $notification_id = $database->lastInsertId();

            /* Insert CC */
            $sql_cc = "
                INSERT INTO notification_cc (
                    notification_id,
                    cc_no
                ) VALUES (
                    :notification_id,
                    :cc_no
                )
            ";
            $stmt_cc = $database->prepare($sql_cc);

            foreach ($cc_numbers as $cc_no) {
                $cc_no = trim($cc_no);

                if ($cc_no !== '') {
                    $stmt_cc->execute([
                        ':notification_id' => $notification_id,
                        ':cc_no' => $cc_no
                    ]);
                }
            }

            /* Insert Species */
            $sql_ns = "
                INSERT INTO notification_species (
                    notification_id,
                    species_id
                ) VALUES (
                    :notification_id,
                    :species_id
                )
            ";
            $stmt_ns = $database->prepare($sql_ns);

            foreach ($species_ids as $species_id) {
                if (!empty($species_id)) {
                    $stmt_ns->execute([
                        ':notification_id' => $notification_id,
                        ':species_id' => $species_id
                    ]);
                }
            }

            $database->commit();

            $notification_label = (string) $notification_id;

            if ($vessel_name !== '') {
                $notification_label = $vessel_name;
            } elseif ($license_no !== '') {
                $notification_label = $license_no;
            }

            audit_log(
                'NOTIFICATION_CREATE',
                'notifications',
                $notification_id,
                'Notification created'
            );
            NotificationService::dispatch('NOTIFICATION_CREATE', [
                'actor_id' => $session->get_user_id(),
                'message'  => sprintf(
                    t('notification', 'notification_created_message'),
                    $notification_label
                )
            ]);

            redirect_to(
                url_for('/inspector/notification/index.php?notification_id=' . urlencode($notification_id))
            );

        } catch (Exception $e) {
            $database->rollBack();
            $errors[] = sprintf(t('notification', 'save_failed'), $e->getMessage());
        }
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo t('notification', 'add_notification'); ?></h1>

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

                <input type="hidden" name="vessel_master_id" id="vessel_master_id">

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label><?php echo t('notification', 'vessel_name'); ?></label>
                        <input type="text"
                               name="vessel_name"
                               id="vessel_name"
                               list="vesselList"
                               class="form-control"
                               autocomplete="off"
                               required>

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
                               class="form-control">
                    </div>

                    <div class="form-group col-md-3">
                        <label><?php echo t('notification', 'activity_type'); ?></label>
                        <select name="activity_type" class="form-control">
                            <option value="TRANSSHIPMENT"><?php echo t('notification', 'transshipment'); ?></option>
                            <option value="ICE_SUPPLY"><?php echo t('notification', 'ice_supply'); ?></option>
                            <option value="OTHER"><?php echo t('notification', 'other'); ?></option>
                        </select>
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group col-md-3">
                        <label><?php echo t('notification', 'notification_date'); ?></label>
                        <input type="date"
                               name="notification_date"
                               class="form-control">
                    </div>

                    <div class="form-group col-md-3">
                        <label><?php echo t('notification', 'notification_time'); ?></label>
                        <input type="time"
                               name="notification_time"
                               class="form-control">
                    </div>

                    <div class="form-group col-md-6">
                        <label>หมายเหตุ</label>
                        <input type="text"
                               name="remark"
                               class="form-control">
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

                <?php for ($i = 1; $i <= 5; $i++) { ?>
                    <div class="form-group">
                        <label><?php echo t('notification', 'cc_number_label'); ?> <?php echo $i; ?></label>
                        <input type="text"
                               name="cc_no[]"
                               class="form-control">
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

                <?php for ($i = 1; $i <= 5; $i++) { ?>
                    <div class="form-group">
                        <label><?php echo t('notification', 'species_label'); ?> <?php echo $i; ?></label>

                        <select name="species_id[]" class="form-control">
                            <option value=""><?php echo t('notification', 'select_species'); ?></option>

                            <?php foreach ($species_list as $species) { ?>
                                <option value="<?php echo h($species['id']); ?>">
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
                <?php echo t('common', 'save'); ?>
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