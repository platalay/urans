<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('preliminary_weight', 'add_title');

$database = Database::connect();

$notification_id = $_GET['notification_id'] ?? '';

if (empty($notification_id)) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

$sql_notification = "
    SELECT
        n.*,
        vm.gross_tonnage_gt

    FROM notifications n

    LEFT JOIN vessel_master vm
        ON vm.id = n.vessel_master_id

    WHERE n.id = :notification_id

    LIMIT 1
";

$stmt_notification = $database->prepare($sql_notification);
$stmt_notification->bindValue(':notification_id', $notification_id);
$stmt_notification->execute();

$notification = $stmt_notification->fetch();

if (!$notification) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

$sql_existing_weight = "
    SELECT
        pw.*,
        importer.full_name AS importer_name,
        assessor.full_name AS assessor_name
    FROM notification_preliminary_weight pw
    LEFT JOIN ref_person importer
        ON importer.id = pw.importer_person_id
    LEFT JOIN ref_person assessor
        ON assessor.id = pw.assessor_person_id
    WHERE pw.notification_id = :notification_id
    LIMIT 1
";

$stmt_existing_weight = $database->prepare($sql_existing_weight);
$stmt_existing_weight->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
$stmt_existing_weight->execute();

$existing_weight = $stmt_existing_weight->fetch();

if ($existing_weight) {
    redirect_to(
        url_for('/inspector/preliminary_weight/edit.php?id=' . urlencode($existing_weight['id']))
    );
}

$errors = [];

$sql_person = "
    SELECT
        id,
        person_type,
        full_name

    FROM ref_person

    WHERE is_active = 1

    ORDER BY full_name ASC
";

$stmt_person = $database->prepare($sql_person);
$stmt_person->execute();

$persons = $stmt_person->fetchAll();

if (is_post_request()) {

    if (!csrf_verify()) {
        $errors[] = t('preliminary_weight', 'invalid_csrf');
    }

    $assessment_date = $_POST['assessment_date'] ?? '';

    $importer_person_id =
        $_POST['importer_person_id'] ?? '';

    $assessor_person_id =
        $_POST['assessor_person_id'] ?? '';

    $cc_weight_kg =
        $_POST['cc_weight_kg'] ?? '';

    $estimated_weight_kg =
        $_POST['estimated_weight_kg'] ?? '';

    $remark =
        $_POST['remark'] ?? '';

    $excess_weight_kg = 0;
    $excess_percent = 0;

    if (
        is_numeric($cc_weight_kg) &&
        is_numeric($estimated_weight_kg)
    ) {

        $excess_weight_kg =
            $estimated_weight_kg - $cc_weight_kg;

        if ($cc_weight_kg > 0) {

            $excess_percent =
                ($excess_weight_kg / $cc_weight_kg) * 100;
        }
    }

    $sql_insert = "
        INSERT INTO notification_preliminary_weight (
            notification_id,
            assessment_date,
            importer_person_id,
            assessor_person_id,
            cc_weight_kg,
            estimated_weight_kg,
            excess_weight_kg,
            excess_percent,
            remark,
            created_by,
            created_ip
        ) VALUES (
            :notification_id,
            :assessment_date,
            :importer_person_id,
            :assessor_person_id,
            :cc_weight_kg,
            :estimated_weight_kg,
            :excess_weight_kg,
            :excess_percent,
            :remark,
            :created_by,
            :created_ip
        )
    ";

    $stmt_insert = $database->prepare($sql_insert);

    $stmt_insert->bindValue(
        ':notification_id',
        $notification_id
    );

    $stmt_insert->bindValue(
        ':assessment_date',
        $assessment_date
    );

    $stmt_insert->bindValue(
        ':importer_person_id',
        $importer_person_id
    );

    $stmt_insert->bindValue(
        ':assessor_person_id',
        $assessor_person_id
    );

    $stmt_insert->bindValue(
        ':cc_weight_kg',
        $cc_weight_kg
    );

    $stmt_insert->bindValue(
        ':estimated_weight_kg',
        $estimated_weight_kg
    );

    $stmt_insert->bindValue(
        ':excess_weight_kg',
        $excess_weight_kg
    );

    $stmt_insert->bindValue(
        ':excess_percent',
        $excess_percent
    );

    $stmt_insert->bindValue(
        ':remark',
        $remark
    );

    $stmt_insert->bindValue(
        ':created_by',
        $session->get_user_id()
    );

    $stmt_insert->bindValue(
        ':created_ip',
        $_SERVER['REMOTE_ADDR']
    );

    $stmt_insert->execute();

    redirect_to(
        url_for('/inspector/preliminary_weight/index.php')
    );
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        <?php echo h(t('preliminary_weight', 'add_title')); ?>
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('preliminary_weight', 'form_title')); ?>
            </h6>

        </div>

        <div class="card-body">

            <form action="" method="post">

                <?php echo csrf_field(); ?>

                <div class="form-group">
                    <label><?php echo h(t('preliminary_weight', 'notification_id')); ?></label>

                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['id']); ?>"
                           readonly>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('preliminary_weight', 'vessel_name')); ?></label>

                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['vessel_name']); ?>"
                           readonly>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('preliminary_weight', 'license_no')); ?></label>

                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['license_no']); ?>"
                           readonly>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('preliminary_weight', 'assessment_date')); ?></label>

                    <input type="date"
                           name="assessment_date"
                           class="form-control"
                           value="<?php echo date('Y-m-d'); ?>">
                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'importer')); ?></label>

                    <input type="text"
                           id="importer_name"
                           class="form-control"
                           list="importer_list"
                           placeholder="<?php echo h(t('preliminary_weight', 'search_importer')); ?>">

                    <datalist id="importer_list">

                        <?php foreach ($persons as $person) { ?>

                            <option
                                value="<?php echo h($person['full_name']); ?>">
                            </option>

                        <?php } ?>

                    </datalist>

                    <input type="hidden"
                           name="importer_person_id"
                           id="importer_person_id">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'assessor')); ?></label>

                    <input type="text"
                           id="assessor_name"
                           class="form-control"
                           list="assessor_list"
                           placeholder="<?php echo h(t('preliminary_weight', 'search_assessor')); ?>">

                    <datalist id="assessor_list">

                        <?php foreach ($persons as $person) { ?>

                            <option
                                value="<?php echo h($person['full_name']); ?>">
                            </option>

                        <?php } ?>

                    </datalist>

                    <input type="hidden"
                           name="assessor_person_id"
                           id="assessor_person_id">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'cc_weight_kg')); ?></label>

                    <input type="number"
                           step="0.01"
                           name="cc_weight_kg"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'estimated_weight_kg')); ?></label>

                    <input type="number"
                           step="0.01"
                           name="estimated_weight_kg"
                           class="form-control">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'remark')); ?></label>

                    <textarea name="remark"
                              class="form-control"
                              rows="3"></textarea>

                </div>

                <button type="submit"
                        class="btn btn-primary">

                    <?php echo h(t('common', 'save')); ?>

                </button>

                <a href="<?php echo url_for('/inspector/preliminary_weight/index.php'); ?>"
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

<script>

const persons =
<?php echo json_encode($persons, JSON_UNESCAPED_UNICODE); ?>;

function setupPersonAutoFill(
    inputId,
    hiddenId
) {

    $('#' + inputId).on('change', function () {

        let value = $(this).val();

        let found = persons.find(function (p) {

            return p.full_name === value;

        });

        if (found) {

            $('#' + hiddenId).val(found.id);

        } else {

            $('#' + hiddenId).val('');

        }

    });

}

setupPersonAutoFill(
    'importer_name',
    'importer_person_id'
);

setupPersonAutoFill(
    'assessor_name',
    'assessor_person_id'
);

</script>