<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['neighboring','admin','liaison','superuser','inspector']);

$page_title = 'Add Vessel';
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

$errors = [];

if (is_post_request()) {

    if (!csrf_verify()) {
        $errors[] = 'Invalid CSRF token.';
    }

    $license_no        = trim($_POST['license_no'] ?? '');
    $vessel_name       = trim($_POST['vessel_name'] ?? '');
    $owner_name        = trim($_POST['owner_name'] ?? '');
    $vessel_type       = trim($_POST['vessel_type'] ?? '');
    $flag_country      = trim($_POST['flag_country'] ?? '');
    $registry_id       = trim($_POST['registry_id'] ?? '');
    $imo_number        = trim($_POST['imo_number'] ?? '');
    $call_sign         = trim($_POST['call_sign'] ?? '');
    $length_m          = trim($_POST['length_m'] ?? '');
    $width_m           = trim($_POST['width_m'] ?? '');
    $gross_tonnage_gt  = trim($_POST['gross_tonnage_gt'] ?? '');
    $data_status       = $_POST['data_status'] ?? 'ACTIVE';

    if ($license_no === '') {
        $errors[] = 'กรุณาระบุ License No';
    }

    if ($vessel_name === '') {
        $errors[] = 'กรุณาระบุชื่อเรือ';
    }

    if ($vessel_type === '') {
        $vessel_type = 'Carrier';
    }

    if ($flag_country === '') {
        $flag_country = 'Myanmar';
    }

    if (empty($errors)) {

        $sql_check = "
            SELECT id
            FROM vessel_master
            WHERE license_no = :license_no
            LIMIT 1
        ";

        $stmt_check = $database->prepare($sql_check);
        $stmt_check->bindValue(':license_no', $license_no);
        $stmt_check->execute();

        if ($stmt_check->fetch()) {
            $errors[] = 'License No นี้มีอยู่แล้วในระบบ';
        }
    }

    if (empty($errors)) {

        $sql_insert = "
            INSERT INTO vessel_master (
                license_no,
                vessel_name,
                owner_name,
                vessel_type,
                flag_country,
                registry_id,
                imo_number,
                call_sign,
                length_m,
                width_m,
                gross_tonnage_gt,
                data_status,
                last_edit_source,
                is_active,
                locked_by_th,
                created_by,
                created_ip,
                updated_by,
                updated_ip
            ) VALUES (
                :license_no,
                :vessel_name,
                :owner_name,
                :vessel_type,
                :flag_country,
                :registry_id,
                :imo_number,
                :call_sign,
                :length_m,
                :width_m,
                :gross_tonnage_gt,
                :data_status,
                'TH_MANUAL',
                1,
                0,
                :created_by,
                :created_ip,
                :updated_by,
                :updated_ip
            )
        ";

        $stmt_insert = $database->prepare($sql_insert);

        $user_id = $session->get_user_id();
        $user_ip = $_SERVER['REMOTE_ADDR'] ?? '';

        $stmt_insert->bindValue(':license_no', $license_no);
        $stmt_insert->bindValue(':vessel_name', $vessel_name);
        $stmt_insert->bindValue(':owner_name', $owner_name !== '' ? $owner_name : null);
        $stmt_insert->bindValue(':vessel_type', $vessel_type);
        $stmt_insert->bindValue(':flag_country', $flag_country);
        $stmt_insert->bindValue(':registry_id', $registry_id !== '' ? $registry_id : null);
        $stmt_insert->bindValue(':imo_number', $imo_number !== '' ? $imo_number : null);
        $stmt_insert->bindValue(':call_sign', $call_sign !== '' ? $call_sign : null);
        $stmt_insert->bindValue(':length_m', $length_m !== '' ? $length_m : null);
        $stmt_insert->bindValue(':width_m', $width_m !== '' ? $width_m : null);
        $stmt_insert->bindValue(':gross_tonnage_gt', $gross_tonnage_gt !== '' ? $gross_tonnage_gt : null);
        $stmt_insert->bindValue(':data_status', $data_status);
        $stmt_insert->bindValue(':created_by', $user_id);
        $stmt_insert->bindValue(':created_ip', $user_ip);
        $stmt_insert->bindValue(':updated_by', $user_id);
        $stmt_insert->bindValue(':updated_ip', $user_ip);

        $stmt_insert->execute();

        $_SESSION['message'] = 'เพิ่มข้อมูลเรือเรียบร้อยแล้ว';

        redirect_to(url_for('/vessel/vessel_master.php'));
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            Add Vessel
        </h1>

        <a href="<?php echo url_for('/vessel/vessel_master.php'); ?>"
           class="btn btn-sm btn-secondary">
            <i class="fas fa-arrow-left"></i> Back
        </a>
    </div>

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
                Add Single Vessel
            </h6>
        </div>

        <div class="card-body">

            <form action="<?php echo url_for('/vessel/add.php'); ?>" method="post">

                <?php echo csrf_field(); ?>

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label>License No <span class="text-danger">*</span></label>
                        <input type="text"
                               name="license_no"
                               class="form-control"
                               value="<?php echo h($_POST['license_no'] ?? ''); ?>"
                               required>
                    </div>

                    <div class="form-group col-md-6">
                        <label>Vessel Name <span class="text-danger">*</span></label>
                        <input type="text"
                               name="vessel_name"
                               class="form-control"
                               value="<?php echo h($_POST['vessel_name'] ?? ''); ?>"
                               required>
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label>Owner Name</label>
                        <input type="text"
                               name="owner_name"
                               class="form-control"
                               value="<?php echo h($_POST['owner_name'] ?? ''); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label>Vessel Type</label>
                        <input type="text"
                               name="vessel_type"
                               class="form-control"
                               value="<?php echo h($_POST['vessel_type'] ?? 'Carrier'); ?>">
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label>Flag Country</label>
                        <input type="text"
                               name="flag_country"
                               class="form-control"
                               value="<?php echo h($_POST['flag_country'] ?? 'Myanmar'); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label>Registry ID</label>
                        <input type="text"
                               name="registry_id"
                               class="form-control"
                               value="<?php echo h($_POST['registry_id'] ?? ''); ?>">
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group col-md-6">
                        <label>IMO Number</label>
                        <input type="text"
                               name="imo_number"
                               class="form-control"
                               value="<?php echo h($_POST['imo_number'] ?? ''); ?>">
                    </div>

                    <div class="form-group col-md-6">
                        <label>Call Sign</label>
                        <input type="text"
                               name="call_sign"
                               class="form-control"
                               value="<?php echo h($_POST['call_sign'] ?? ''); ?>">
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group col-md-4">
                        <label>Length (m)</label>
                        <input type="number"
                               step="0.01"
                               name="length_m"
                               class="form-control"
                               value="<?php echo h($_POST['length_m'] ?? ''); ?>">
                    </div>

                    <div class="form-group col-md-4">
                        <label>Width (m)</label>
                        <input type="number"
                               step="0.01"
                               name="width_m"
                               class="form-control"
                               value="<?php echo h($_POST['width_m'] ?? ''); ?>">
                    </div>

                    <div class="form-group col-md-4">
                        <label>Gross Tonnage (GT)</label>
                        <input type="number"
                               step="0.01"
                               name="gross_tonnage_gt"
                               class="form-control"
                               value="<?php echo h($_POST['gross_tonnage_gt'] ?? ''); ?>">
                    </div>

                </div>

                <div class="form-group">
                    <label>Data Status</label>
                    <select name="data_status" class="form-control">
                        <?php
                            $selected_status = $_POST['data_status'] ?? 'ACTIVE';
                        ?>
                        <option value="ACTIVE" <?php echo ($selected_status === 'ACTIVE') ? 'selected' : ''; ?>>
                            ACTIVE
                        </option>
                        <option value="NOT_IN_LATEST_FILE" <?php echo ($selected_status === 'NOT_IN_LATEST_FILE') ? 'selected' : ''; ?>>
                            NOT_IN_LATEST_FILE
                        </option>
                        <option value="RETIRED" <?php echo ($selected_status === 'RETIRED') ? 'selected' : ''; ?>>
                            RETIRED
                        </option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save
                </button>

                <a href="<?php echo url_for('/vessel/vessel_master.php'); ?>"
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