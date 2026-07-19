<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('preliminary_weight', 'edit_title');

$database = Database::connect();

$id = $_GET['id'] ?? '';

if (empty($id)) {
    redirect_to(url_for('/inspector/preliminary_weight/index.php'));
}

/* Load weight record */
$sql_weight = "
    SELECT
        npw.*,
        n.vessel_name,
        n.license_no
    FROM notification_preliminary_weight npw
    LEFT JOIN notifications n
        ON n.id = npw.notification_id
    WHERE npw.id = :id
    LIMIT 1
";

$stmt_weight = $database->prepare($sql_weight);
$stmt_weight->bindValue(':id', $id);
$stmt_weight->execute();

$weight = $stmt_weight->fetch();

if (!$weight) {
    redirect_to(url_for('/inspector/preliminary_weight/index.php'));
}

/* Load persons */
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

/* Get current names */
$importer_name = '';
$assessor_name = '';

foreach ($persons as $person) {
    if ((string)$person['id'] === (string)$weight['importer_person_id']) {
        $importer_name = $person['full_name'];
    }

    if ((string)$person['id'] === (string)$weight['assessor_person_id']) {
        $assessor_name = $person['full_name'];
    }
}

if (is_post_request()) {

    if (!csrf_verify()) {
        $errors[] = t('preliminary_weight', 'invalid_csrf');
    }

    $assessment_date =
        $_POST['assessment_date'] ?? '';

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

    $sql_update = "
        UPDATE notification_preliminary_weight
        SET
            assessment_date = :assessment_date,
            importer_person_id = :importer_person_id,
            assessor_person_id = :assessor_person_id,
            cc_weight_kg = :cc_weight_kg,
            estimated_weight_kg = :estimated_weight_kg,
            excess_weight_kg = :excess_weight_kg,
            excess_percent = :excess_percent,
            remark = :remark,
            updated_by = :updated_by,
            updated_ip = :updated_ip,
            updated_at = NOW()
        WHERE id = :id
        LIMIT 1
    ";

    $stmt_update = $database->prepare($sql_update);

    $stmt_update->bindValue(':assessment_date', $assessment_date);
    $stmt_update->bindValue(':importer_person_id', $importer_person_id);
    $stmt_update->bindValue(':assessor_person_id', $assessor_person_id);
    $stmt_update->bindValue(':cc_weight_kg', $cc_weight_kg);
    $stmt_update->bindValue(':estimated_weight_kg', $estimated_weight_kg);
    $stmt_update->bindValue(':excess_weight_kg', $excess_weight_kg);
    $stmt_update->bindValue(':excess_percent', $excess_percent);
    $stmt_update->bindValue(':remark', $remark);

    $stmt_update->bindValue(':updated_by', $session->get_user_id());
    $stmt_update->bindValue(':updated_ip', $_SERVER['REMOTE_ADDR']);

    $stmt_update->bindValue(':id', $id);

    $stmt_update->execute();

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
        <?php echo h(t('preliminary_weight', 'edit_title')); ?>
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
                           value="<?php echo h($weight['notification_id']); ?>"
                           readonly>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('preliminary_weight', 'vessel_name')); ?></label>

                    <input type="text"
                           class="form-control"
                           value="<?php echo h($weight['vessel_name']); ?>"
                           readonly>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('preliminary_weight', 'license_no')); ?></label>

                    <input type="text"
                           class="form-control"
                           value="<?php echo h($weight['license_no']); ?>"
                           readonly>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('preliminary_weight', 'assessment_date')); ?></label>

                    <input type="date"
                           name="assessment_date"
                           class="form-control"
                           value="<?php echo h($weight['assessment_date']); ?>">
                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'importer')); ?></label>

                    <input type="text"
                           id="importer_name"
                           class="form-control"
                           list="importer_list"
                           placeholder="<?php echo h(t('preliminary_weight', 'search_importer')); ?>"
                           value="<?php echo h($importer_name); ?>">

                    <datalist id="importer_list">

                        <?php foreach ($persons as $person) { ?>

                            <option value="<?php echo h($person['full_name']); ?>"></option>

                        <?php } ?>

                    </datalist>

                    <input type="hidden"
                           name="importer_person_id"
                           id="importer_person_id"
                           value="<?php echo h($weight['importer_person_id']); ?>">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'assessor')); ?></label>

                    <input type="text"
                           id="assessor_name"
                           class="form-control"
                           list="assessor_list"
                           placeholder="<?php echo h(t('preliminary_weight', 'search_assessor')); ?>"
                           value="<?php echo h($assessor_name); ?>">

                    <datalist id="assessor_list">

                        <?php foreach ($persons as $person) { ?>

                            <option value="<?php echo h($person['full_name']); ?>"></option>

                        <?php } ?>

                    </datalist>

                    <input type="hidden"
                           name="assessor_person_id"
                           id="assessor_person_id"
                           value="<?php echo h($weight['assessor_person_id']); ?>">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'cc_weight_kg')); ?></label>

                    <input type="number"
                           step="0.01"
                           name="cc_weight_kg"
                           class="form-control"
                           value="<?php echo h($weight['cc_weight_kg']); ?>">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'estimated_weight_kg')); ?></label>

                    <input type="number"
                           step="0.01"
                           name="estimated_weight_kg"
                           class="form-control"
                           value="<?php echo h($weight['estimated_weight_kg']); ?>">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'remark')); ?></label>

                    <textarea name="remark"
                              class="form-control"
                              rows="3"><?php echo h($weight['remark']); ?></textarea>

                </div>

                <button type="submit"
                        class="btn btn-primary">
                    <?php echo h(t('notification', 'update')); ?>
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