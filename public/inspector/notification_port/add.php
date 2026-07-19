<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);
$extra_css = [
    url_for('/assets/sweetalert2/sweetalert2.min.css')
];

$extra_js = [
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];
$page_title = t('notification_port', 'add_title');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

$errors = [];

$notification_id = $_GET['notification_id'] ?? ($_POST['notification_id'] ?? '');

if ($notification_id === '') {
    $_SESSION['message'] = t('notification_port', 'notification_id_missing');
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* =========================
   Load Notification
========================= */
$sql_notification = "
    SELECT
        id,
        vessel_name,
        license_no
    FROM notifications
    WHERE id = :id
    LIMIT 1
";

$stmt = $database->prepare($sql_notification);
$stmt->bindValue(':id', $notification_id, PDO::PARAM_INT);
$stmt->execute();
$notification = $stmt->fetch();

if (!$notification) {
    $_SESSION['message'] = t('notification_port', 'notification_not_found');
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* =========================
   Load Existing Ports
========================= */
$sql_existing_ports = "
    SELECT
        np.id,
        np.port_order,
        np.arrival_date,
        np.arrival_time,
        np.unloading_date,
        np.unloading_time,
        np.remark,

        rp.port_name_th,
        rp.port_name_en,
        rp.license_no AS port_license_no,
        rp.province

    FROM notification_port np

    LEFT JOIN ref_port rp
        ON rp.id = np.port_id

    WHERE np.notification_id = :notification_id

    ORDER BY np.port_order ASC, np.id ASC
";

$stmt = $database->prepare($sql_existing_ports);
$stmt->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
$stmt->execute();
$existing_ports = $stmt->fetchAll();

/* =========================
   Load Ref Ports
========================= */
$sql_ports = "
    SELECT
        id,
        port_name_th,
        port_name_en,
        license_no,
        province
    FROM ref_port
    ORDER BY province ASC, port_name_th ASC
";

$stmt = $database->prepare($sql_ports);
$stmt->execute();
$ref_ports = $stmt->fetchAll();

/* =========================
   Suggest Next Port Order
========================= */
$next_port_order = count($existing_ports) + 1;

/* =========================
   Insert
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_verify()) {
        $errors[] = t('notification_port', 'invalid_csrf');
    }

    $port_id = $_POST['port_id'] ?? '';
    $port_order = $_POST['port_order'] ?? '';
    $arrival_date = $_POST['arrival_date'] ?? '';
    $arrival_time = $_POST['arrival_time'] ?? '';
    $unloading_date = $_POST['unloading_date'] ?? '';
    $unloading_time = $_POST['unloading_time'] ?? '';
    $remark = trim($_POST['remark'] ?? '');

    if ($port_id === '') {
        $errors[] = t('notification_port', 'port_required');
    }

    if ($port_order === '') {
        $errors[] = t('notification_port', 'port_order_required');
    }

    if (empty($errors)) {

        $sql_insert = "
            INSERT INTO notification_port (
                notification_id,
                port_id,
                port_order,
                arrival_date,
                arrival_time,
                unloading_date,
                unloading_time,
                remark
            ) VALUES (
                :notification_id,
                :port_id,
                :port_order,
                :arrival_date,
                :arrival_time,
                :unloading_date,
                :unloading_time,
                :remark
            )
        ";

        $stmt = $database->prepare($sql_insert);

        $stmt->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
        $stmt->bindValue(':port_id', $port_id, PDO::PARAM_INT);
        $stmt->bindValue(':port_order', $port_order, PDO::PARAM_INT);
        $stmt->bindValue(':arrival_date', $arrival_date !== '' ? $arrival_date : null);
        $stmt->bindValue(':arrival_time', $arrival_time !== '' ? $arrival_time : null);
        $stmt->bindValue(':unloading_date', $unloading_date !== '' ? $unloading_date : null);
        $stmt->bindValue(':unloading_time', $unloading_time !== '' ? $unloading_time : null);
        $stmt->bindValue(':remark', $remark);

        $stmt->execute();

        $_SESSION['message'] = t('notification_port', 'save_success');

        redirect_to(url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)));
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('notification_port', 'page_title')); ?></h1>

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?php echo h(t('notification_port', 'back_to_notification')); ?>
        </a>
    </div>

    <?php if (!empty($_SESSION['message'])) { ?>
        <div class="alert alert-success">
            <?php
                echo h($_SESSION['message']);
                unset($_SESSION['message']);
            ?>
        </div>
    <?php } ?>

    <?php if (!empty($errors)) { ?>
        <div class="alert alert-danger">
            <strong><?php echo h(t('notification', 'warning_title')); ?></strong>
            <ul class="mb-0">
                <?php foreach ($errors as $error) { ?>
                    <li><?php echo h($error); ?></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'notification_information')); ?>
            </h6>
        </div>

        <div class="card-body">
            <div class="row">

                <div class="col-md-4">
                    <strong><?php echo h(t('notification_port', 'notification_id')); ?>:</strong><br>
                    <?php echo h($notification['id']); ?>
                </div>

                <div class="col-md-4">
                    <strong><?php echo h(t('notification_port', 'vessel_name')); ?>:</strong><br>
                    <?php echo h($notification['vessel_name']); ?>
                </div>

                <div class="col-md-4">
                    <strong><?php echo h(t('notification_port', 'license_no')); ?>:</strong><br>
                    <?php echo h($notification['license_no']); ?>
                </div>

            </div>
        </div>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'list_title')); ?>
            </h6>

            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($notification_id)); ?>"
               class="btn btn-info btn-sm">
                <?php echo h(t('notification_port', 'risk_result')); ?>
            </a>
        </div>

        <div class="card-body">

            <?php if (empty($existing_ports)) { ?>

                <div class="alert alert-warning mb-0">
                    <?php echo h(t('notification_port', 'empty_for_notification')); ?>
                </div>

            <?php } else { ?>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th><?php echo h(t('notification_port', 'order')); ?></th>
                                <th><?php echo h(t('notification_port', 'port')); ?></th>
                                <th><?php echo h(t('notification_port', 'province')); ?></th>
                                <th><?php echo h(t('notification_port', 'arrival_date')); ?></th>
                                <th><?php echo h(t('notification_port', 'arrival_time')); ?></th>
                                <th><?php echo h(t('notification_port', 'unloading_date')); ?></th>
                                <th><?php echo h(t('notification_port', 'unloading_time')); ?></th>
                                <th><?php echo h(t('notification_port', 'remark')); ?></th>
                                <th style="width:130px;"><?php echo h(t('common', 'actions')); ?></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($existing_ports as $row) { ?>
                                <tr>
                                    <td><?php echo h($row['port_order']); ?></td>

                                    <td>
                                        <?php echo h($row['port_name_th']); ?>

                                        <?php if (!empty($row['port_name_en'])) { ?>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo h($row['port_name_en']); ?>
                                            </small>
                                        <?php } ?>

                                        <?php if (!empty($row['port_license_no'])) { ?>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo h($row['port_license_no']); ?>
                                            </small>
                                        <?php } ?>
                                    </td>

                                    <td><?php echo h($row['province']); ?></td>
                                    <td><?php echo h($row['arrival_date']); ?></td>
                                    <td><?php echo h($row['arrival_time']); ?></td>
                                    <td><?php echo h($row['unloading_date']); ?></td>
                                    <td><?php echo h($row['unloading_time']); ?></td>
                                    <td><?php echo h($row['remark']); ?></td>

                                    <td class="text-nowrap">

                                        <div class="d-flex flex-wrap align-items-center">

                                            <a href="<?php echo url_for('/inspector/notification_port/edit.php?id=' . urlencode($row['id'])); ?>"
                                            class="text-warning me-2"
                                            style="cursor:pointer;"
                                            title="<?php echo h(t('common', 'edit')); ?>">
                                                <i class="fas fa-edit fa-fw"></i>
                                            </a>

                                            <form method="post" action="<?php echo url_for('/inspector/notification_port/delete.php'); ?>" class="d-inline delete-port-form">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                                <input type="hidden" name="notification_id" value="<?php echo h($notification_id); ?>">
                                                <a href="#"
                                                   class="delete-link text-danger"
                                                   style="cursor:pointer;"
                                                   title="<?php echo h(t('common', 'delete')); ?>">
                                                    <i class="fas fa-trash-alt fa-fw"></i>
                                                </a>
                                            </form>

                                        </div>

                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>

            <?php } ?>

        </div>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'add_form_title')); ?>
            </h6>
        </div>

        <div class="card-body">

            <form action="<?php echo url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)); ?>"
                  method="post">

                <?php echo csrf_field(); ?>

                <input type="hidden"
                       name="notification_id"
                       value="<?php echo h($notification_id); ?>">

                <div class="form-group">
                    <label><?php echo h(t('notification_port', 'select_port')); ?></label>
                    <select name="port_id" class="form-control" required>
                        <option value=""><?php echo h(t('notification_port', 'select_port_placeholder')); ?></option>

                        <?php foreach ($ref_ports as $p) { ?>
                            <option value="<?php echo h($p['id']); ?>"
                                <?php echo (($_POST['port_id'] ?? '') == $p['id']) ? 'selected' : ''; ?>>
                                <?php
                                    echo h($p['port_name_th']);

                                    if (!empty($p['province'])) {
                                        echo ' - ' . h($p['province']);
                                    }

                                    if (!empty($p['license_no'])) {
                                        echo ' / ' . h($p['license_no']);
                                    }
                                ?>
                            </option>
                        <?php } ?>

                    </select>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('notification_port', 'port_order')); ?></label>
                    <input type="number"
                           name="port_order"
                           class="form-control"
                           min="1"
                           value="<?php echo h($_POST['port_order'] ?? $next_port_order); ?>"
                           required>
                </div>

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label><?php echo h(t('notification_port', 'arrival_date')); ?></label>
                        <input type="date"
                               name="arrival_date"
                               class="form-control"
                               value="<?php echo h($_POST['arrival_date'] ?? ''); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label><?php echo h(t('notification_port', 'arrival_time')); ?></label>
                        <input type="time"
                               name="arrival_time"
                               class="form-control"
                               value="<?php echo h($_POST['arrival_time'] ?? ''); ?>">
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label><?php echo h(t('notification_port', 'unloading_date')); ?></label>
                        <input type="date"
                               name="unloading_date"
                               class="form-control"
                               value="<?php echo h($_POST['unloading_date'] ?? ''); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label><?php echo h(t('notification_port', 'unloading_time')); ?></label>
                        <input type="time"
                               name="unloading_time"
                               class="form-control"
                               value="<?php echo h($_POST['unloading_time'] ?? ''); ?>">
                    </div>

                </div>

                <div class="form-group">
                    <label><?php echo h(t('notification_port', 'remark')); ?></label>
                    <textarea name="remark"
                              class="form-control"
                              rows="3"><?php echo h($_POST['remark'] ?? ''); ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i>
                    <?php echo h(t('common', 'save')); ?>
                </button>

                <a href="<?php echo url_for('/inspector/notification_port/index.php'); ?>"
                   class="btn btn-secondary">
                    <?php echo h(t('notification_port', 'view_all_ports')); ?>
                </a>

            </form>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(document).ready(function () {
    $('.delete-port-form .delete-link').on('click', function (e) {
        e.preventDefault();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?php echo h(t('notification_port', 'delete_confirm_title')); ?>",
            html: "<?php echo h(t('notification_port', 'delete_confirm')); ?>",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: "<?php echo h(t('notification_port', 'delete_confirm_button')); ?>",
            cancelButtonText: "<?php echo h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>