<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['superuser','admin']);

$page_title = t('port', 'edit_title');

$database = Database::connect();

$id = $_GET['id'] ?? '';

$errors = [];

if (empty($id)) {
    redirect_to(url_for('/port/index.php'));
}

$sql_find = "
    SELECT *
    FROM ref_port
    WHERE id = :id
    LIMIT 1
";

$stmt_find = $database->prepare($sql_find);
$stmt_find->bindValue(':id', $id);
$stmt_find->execute();

$port = $stmt_find->fetch();

if (!$port) {
    redirect_to(url_for('/port/index.php'));
}

if (is_post_request()) {

    if (!csrf_verify()) {
        $errors[] = t('port', 'invalid_csrf');
    }

    $port_name_th = trim($_POST['port_name_th'] ?? '');
    $port_name_en = trim($_POST['port_name_en'] ?? '');
    $license_no = trim($_POST['license_no'] ?? '');
    $pipo_center = trim($_POST['pipo_center'] ?? '');
    $operator_name = trim($_POST['operator_name'] ?? '');
    $province = trim($_POST['province'] ?? '');
    $port_activity_type = trim($_POST['port_activity_type'] ?? '');
    $is_active = $_POST['is_active'] ?? 1;

    $sql_update = "
        UPDATE ref_port
        SET
            port_name_th = :port_name_th,
            port_name_en = :port_name_en,
            license_no = :license_no,
            pipo_center = :pipo_center,
            operator_name = :operator_name,
            province = :province,
            port_activity_type = :port_activity_type,
            is_active = :is_active,
            updated_at = NOW()
        WHERE id = :id
        LIMIT 1
    ";

    if (empty($errors)) {
        $stmt_update = $database->prepare($sql_update);

        $stmt_update->bindValue(':port_name_th', $port_name_th);
        $stmt_update->bindValue(':port_name_en', $port_name_en);
        $stmt_update->bindValue(':license_no', $license_no);
        $stmt_update->bindValue(':pipo_center', $pipo_center);
        $stmt_update->bindValue(':operator_name', $operator_name);
        $stmt_update->bindValue(':province', $province);
        $stmt_update->bindValue(':port_activity_type', $port_activity_type);
        $stmt_update->bindValue(':is_active', $is_active);
        $stmt_update->bindValue(':id', $id);

        $stmt_update->execute();

        Audit::log(
            'PORT_UPDATE',
            'ref_port',
            (int) $id,
            'Port updated: ' . ($port_name_th !== '' ? $port_name_th : (string) $id)
        );

        $_SESSION['success_message'] = t('port', 'updated_success');

        redirect_to(url_for('/port/index.php'));
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        <?php echo h(t('port', 'edit_title')); ?>
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('port', 'edit_title')); ?>
            </h6>
        </div>

        <div class="card-body">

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

                <div class="form-group">
                    <label><?php echo h(t('port', 'port_name_th')); ?></label>
                    <input type="text"
                           name="port_name_th"
                           class="form-control"
                           value="<?php echo h($port['port_name_th']); ?>"
                           required>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('port', 'port_name_en')); ?></label>
                    <input type="text"
                           name="port_name_en"
                           class="form-control"
                           value="<?php echo h($port['port_name_en']); ?>">
                </div>

                <div class="form-group">
                    <label><?php echo h(t('port', 'license_no')); ?></label>
                    <input type="text"
                           name="license_no"
                           class="form-control"
                           value="<?php echo h($port['license_no']); ?>">
                </div>

                <div class="form-group">
                    <label><?php echo h(t('port', 'pipo_center')); ?></label>
                    <input type="text"
                           name="pipo_center"
                           class="form-control"
                           value="<?php echo h($port['pipo_center']); ?>">
                </div>

                <div class="form-group">
                    <label><?php echo h(t('port', 'operator_name')); ?></label>
                    <input type="text"
                           name="operator_name"
                           class="form-control"
                           value="<?php echo h($port['operator_name']); ?>">
                </div>

                <div class="form-group">
                    <label><?php echo h(t('port', 'province')); ?></label>
                    <input type="text"
                           name="province"
                           class="form-control"
                           value="<?php echo h($port['province']); ?>">
                </div>

                <div class="form-group">
                    <label><?php echo h(t('port', 'port_activity_type')); ?></label>
                    <input type="text"
                           name="port_activity_type"
                           class="form-control"
                           value="<?php echo h($port['port_activity_type']); ?>">
                </div>

                <div class="form-group">
                    <label><?php echo h(t('port', 'status')); ?></label>

                    <select name="is_active"
                            class="form-control">

                        <option value="1"
                            <?php if ((int)$port['is_active'] === 1) echo 'selected'; ?>>
                            <?php echo h(t('port', 'active')); ?>
                        </option>

                        <option value="0"
                            <?php if ((int)$port['is_active'] === 0) echo 'selected'; ?>>
                            <?php echo h(t('port', 'inactive')); ?>
                        </option>

                    </select>
                </div>

                <button type="submit"
                        class="btn btn-primary">
                    <?php echo h(t('common', 'edit')); ?>
                </button>

                <a href="<?php echo url_for('/port/index.php'); ?>"
                   class="btn btn-secondary">
                    <?php echo h(t('common', 'cancel')); ?>
                </a>

            </form>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>