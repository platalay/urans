<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['superuser','admin']);

$page_title = t('port', 'add_title');

$extra_js = [
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$database = Database::connect();

$errors = [];

if (is_post_request()) {

    if (!csrf_verify()) {
        $errors[] = t('port', 'invalid_csrf');
    }

    $port_name_th =
        trim($_POST['port_name_th'] ?? '');

    $port_name_en =
        trim($_POST['port_name_en'] ?? '');

    $license_no =
        trim($_POST['license_no'] ?? '');

    $pipo_center =
        trim($_POST['pipo_center'] ?? '');

    $operator_name =
        trim($_POST['operator_name'] ?? '');

    $province =
        trim($_POST['province'] ?? '');

    $port_activity_type =
        trim($_POST['port_activity_type'] ?? '');

    $is_active =
        $_POST['is_active'] ?? 1;

    if (empty($errors)) {
        $sql = "
        INSERT INTO ref_port (

            port_name_th,
            port_name_en,
            license_no,
            pipo_center,
            operator_name,
            province,
            port_activity_type,
            is_active,
            created_at

        ) VALUES (

            :port_name_th,
            :port_name_en,
            :license_no,
            :pipo_center,
            :operator_name,
            :province,
            :port_activity_type,
            :is_active,
            NOW()

        )
    ";

        $stmt = $database->prepare($sql);

        $stmt->bindValue(':port_name_th', $port_name_th);
        $stmt->bindValue(':port_name_en', $port_name_en);

        $stmt->bindValue(':license_no', $license_no);

        $stmt->bindValue(':pipo_center', $pipo_center);

        $stmt->bindValue(':operator_name', $operator_name);

        $stmt->bindValue(':province', $province);

        $stmt->bindValue(':port_activity_type', $port_activity_type);

        $stmt->bindValue(':is_active', $is_active);

        $stmt->execute();

        $new_port_id = (int) $database->lastInsertId();
        Audit::log(
            'PORT_CREATE',
            'ref_port',
            $new_port_id,
            'Port created: ' . ($port_name_th !== '' ? $port_name_th : (string) $new_port_id)
        );

        $_SESSION['success_message'] = t('port', 'created_success');

        redirect_to(url_for('/port/index.php'));
    }

}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        <?php echo h(t('port', 'add_title')); ?>
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('port', 'add_title')); ?>
            </h6>

        </div>

        <div class="card-body">

            <form method="post">

                <?php echo csrf_field(); ?>

                <div class="form-group">

                    <label><?php echo h(t('port', 'port_name_th')); ?></label>

                    <input type="text"
                           name="port_name_th"
                           class="form-control"
                           required>

                </div>

                <div class="form-group">

                    <label><?php echo h(t('port', 'port_name_en')); ?></label>

                    <input type="text"
                           name="port_name_en"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('port', 'license_no')); ?></label>

                    <input type="text"
                           name="license_no"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('port', 'pipo_center')); ?></label>

                    <input type="text"
                           name="pipo_center"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('port', 'operator_name')); ?></label>

                    <input type="text"
                           name="operator_name"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('port', 'province')); ?></label>

                    <input type="text"
                           name="province"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('port', 'port_activity_type')); ?></label>

                    <input type="text"
                           name="port_activity_type"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('port', 'status')); ?></label>

                    <select name="is_active"
                            class="form-control">

                        <option value="1">
                            <?php echo h(t('port', 'active')); ?>
                        </option>

                        <option value="0">
                            <?php echo h(t('port', 'inactive')); ?>
                        </option>

                    </select>

                </div>

                <button type="submit"
                        class="btn btn-primary">

                    <?php echo h(t('common', 'save')); ?>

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