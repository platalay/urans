<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);

$page_title = 'Add Notification Port';
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

$errors = [];

$notification_id = $_GET['notification_id'] ?? ($_POST['notification_id'] ?? '');

if ($notification_id === '') {
    $_SESSION['message'] = 'ไม่พบ Notification ID';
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
    $_SESSION['message'] = 'ไม่พบข้อมูล Notification';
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
        $errors[] = 'Invalid CSRF token.';
    }

    $port_id = $_POST['port_id'] ?? '';
    $port_order = $_POST['port_order'] ?? '';
    $arrival_date = $_POST['arrival_date'] ?? '';
    $arrival_time = $_POST['arrival_time'] ?? '';
    $unloading_date = $_POST['unloading_date'] ?? '';
    $unloading_time = $_POST['unloading_time'] ?? '';
    $remark = trim($_POST['remark'] ?? '');

    if ($port_id === '') {
        $errors[] = 'กรุณาเลือกท่าเทียบเรือ';
    }

    if ($port_order === '') {
        $errors[] = 'กรุณาระบุลำดับท่า';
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

        $_SESSION['message'] = 'เพิ่มข้อมูลท่าเทียบเรือหลังตรวจเรียบร้อยแล้ว';

        redirect_to(url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)));
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Notification Ports</h1>

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            Back to Notification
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
            <strong>พบข้อผิดพลาด</strong>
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
                ข้อมูล Notification
            </h6>
        </div>

        <div class="card-body">
            <div class="row">

                <div class="col-md-4">
                    <strong>Notification ID:</strong><br>
                    <?php echo h($notification['id']); ?>
                </div>

                <div class="col-md-4">
                    <strong>ชื่อเรือ:</strong><br>
                    <?php echo h($notification['vessel_name']); ?>
                </div>

                <div class="col-md-4">
                    <strong>License No:</strong><br>
                    <?php echo h($notification['license_no']); ?>
                </div>

            </div>
        </div>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                ท่าเทียบเรือหลังตรวจที่บันทึกแล้ว
            </h6>

            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($notification_id)); ?>"
               class="btn btn-info btn-sm">
                Risk Result
            </a>
        </div>

        <div class="card-body">

            <?php if (empty($existing_ports)) { ?>

                <div class="alert alert-warning mb-0">
                    ยังไม่มีข้อมูลท่าเทียบเรือหลังตรวจของ Notification นี้
                </div>

            <?php } else { ?>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th>ลำดับ</th>
                                <th>ท่าเทียบเรือ</th>
                                <th>จังหวัด</th>
                                <th>วันที่เข้าท่า</th>
                                <th>เวลาเข้าท่า</th>
                                <th>วันที่ขึ้นสัตว์น้ำ</th>
                                <th>เวลาขึ้นสัตว์น้ำ</th>
                                <th>หมายเหตุ</th>
                                <th style="width:130px;">จัดการ</th>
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
                                            title="Edit">
                                                <i class="fas fa-edit fa-fw"></i>
                                            </a>

                                            <form method="post" action="<?php echo url_for('/inspector/notification_port/delete.php'); ?>" class="d-inline">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                                <input type="hidden" name="notification_id" value="<?php echo h($notification_id); ?>">
                                                <a href="#"
                                                   class="delete-link text-danger"
                                                   style="cursor:pointer;"
                                                   title="Delete"
                                                   onclick="if(confirm('ยืนยันการลบข้อมูลนี้หรือไม่?')) { this.closest('form').submit(); } return false;">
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
                เพิ่มท่าเทียบเรือหลังตรวจ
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
                    <label>ท่าเทียบเรือ</label>
                    <select name="port_id" class="form-control" required>
                        <option value="">-- เลือกท่าเทียบเรือ --</option>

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
                    <label>ลำดับท่า</label>
                    <input type="number"
                           name="port_order"
                           class="form-control"
                           min="1"
                           value="<?php echo h($_POST['port_order'] ?? $next_port_order); ?>"
                           required>
                </div>

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label>วันที่เข้าท่า</label>
                        <input type="date"
                               name="arrival_date"
                               class="form-control"
                               value="<?php echo h($_POST['arrival_date'] ?? ''); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label>เวลาเข้าท่า</label>
                        <input type="time"
                               name="arrival_time"
                               class="form-control"
                               value="<?php echo h($_POST['arrival_time'] ?? ''); ?>">
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label>วันที่ขึ้นสัตว์น้ำ</label>
                        <input type="date"
                               name="unloading_date"
                               class="form-control"
                               value="<?php echo h($_POST['unloading_date'] ?? ''); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label>เวลาขึ้นสัตว์น้ำ</label>
                        <input type="time"
                               name="unloading_time"
                               class="form-control"
                               value="<?php echo h($_POST['unloading_time'] ?? ''); ?>">
                    </div>

                </div>

                <div class="form-group">
                    <label>หมายเหตุ</label>
                    <textarea name="remark"
                              class="form-control"
                              rows="3"><?php echo h($_POST['remark'] ?? ''); ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i>
                    Save
                </button>

                <a href="<?php echo url_for('/inspector/notification_port/index.php'); ?>"
                   class="btn btn-secondary">
                    View All Ports
                </a>

            </form>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>