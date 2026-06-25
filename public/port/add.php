<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);

$page_title = 'Add Port';

$extra_js = [
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$database = Database::connect();

$errors = [];

if (is_post_request()) {

    if (!csrf_verify()) {
        $errors[] = 'Invalid CSRF token.';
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

        $_SESSION['success_message'] = 'เพิ่มข้อมูลท่าเทียบเรือเรียบร้อยแล้ว';

        redirect_to(url_for('/port/index.php'));
    }

}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        เพิ่มข้อมูลท่าเทียบเรือ
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold text-primary">
                Add Port
            </h6>

        </div>

        <div class="card-body">

            <form method="post">

                <?php echo csrf_field(); ?>

                <div class="form-group">

                    <label>ชื่อท่าเทียบเรือ (TH)</label>

                    <input type="text"
                           name="port_name_th"
                           class="form-control"
                           required>

                </div>

                <div class="form-group">

                    <label>ชื่อท่าเทียบเรือ (EN)</label>

                    <input type="text"
                           name="port_name_en"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label>License No</label>

                    <input type="text"
                           name="license_no"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label>PIPO Center</label>

                    <input type="text"
                           name="pipo_center"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label>ผู้ประกอบการ</label>

                    <input type="text"
                           name="operator_name"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label>จังหวัด</label>

                    <input type="text"
                           name="province"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label>ประเภทกิจกรรม</label>

                    <input type="text"
                           name="port_activity_type"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label>สถานะ</label>

                    <select name="is_active"
                            class="form-control">

                        <option value="1">
                            Active
                        </option>

                        <option value="0">
                            Inactive
                        </option>

                    </select>

                </div>

                <button type="submit"
                        class="btn btn-primary">

                    Save

                </button>

                <a href="<?php echo url_for('/port/index.php'); ?>"
                   class="btn btn-secondary">

                    Cancel

                </a>

            </form>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>