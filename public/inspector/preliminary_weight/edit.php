<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('preliminary_weight', 'edit_title');
$extra_js = [url_for('/assets/js/notification-form-validation.js')];

$database = Database::connect();

function preliminary_has_users_active_column(PDO $database): bool
{
    static $has_column = null;

    if ($has_column !== null) {
        return $has_column;
    }

    $stmt = $database->query("SHOW COLUMNS FROM users LIKE 'is_active'");
    $has_column = (bool) $stmt->fetch(PDO::FETCH_ASSOC);

    return $has_column;
}

function preliminary_fetch_valid_importer_ids(PDO $database, array $ids): array
{
    if (empty($ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $sql = "
        SELECT id
        FROM ref_person
        WHERE id IN ({$placeholders})
          AND person_type = 'OPERATOR'
          AND is_active = 1
    ";

    $stmt = $database->prepare($sql);
    $stmt->execute($ids);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function preliminary_fetch_valid_assessor_ids(PDO $database, array $ids, bool $has_users_active): array
{
    if (empty($ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $sql = "
        SELECT id
        FROM users
        WHERE id IN ({$placeholders})
          AND role = 'inspector'
    ";

    if ($has_users_active) {
        $sql .= ' AND is_active = 1';
    }

    $stmt = $database->prepare($sql);
    $stmt->execute($ids);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

try {
    $id = (int) ($_GET['id'] ?? 0);

    if ($id <= 0) {
        redirect_to(url_for('/inspector/preliminary_weight/index.php'));
    }

    $sql_weight = "
        SELECT
            npw.*,
            n.vessel_name,
            n.registry_no,
            n.notification_status
        FROM notification_preliminary_weight npw
        LEFT JOIN notifications n
            ON n.id = npw.notification_id
        WHERE npw.id = :id
        LIMIT 1
    ";

    $stmt_weight = $database->prepare($sql_weight);
    $stmt_weight->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_weight->execute();

    $weight = $stmt_weight->fetch(PDO::FETCH_ASSOC);

    if (!$weight) {
        redirect_to(url_for('/inspector/preliminary_weight/index.php'));
    }

    $notification_status = strtoupper((string) ($weight['notification_status'] ?? 'ACTIVE'));

    if ($notification_status === 'COMPLETED') {
        $_SESSION['error'] = t('preliminary_weight', 'cannot_modify_completed_notification');
        redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $weight['notification_id'])));
    }

    $users_has_active = preliminary_has_users_active_column($database);

    $sql_importers = "
        SELECT
            id,
            full_name
        FROM ref_person
        WHERE person_type = 'OPERATOR'
          AND is_active = 1
        ORDER BY full_name ASC
    ";

    $stmt_importers = $database->prepare($sql_importers);
    $stmt_importers->execute();

    $importer_options = $stmt_importers->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $sql_assessors = "
        SELECT
            id,
            full_name
        FROM users
        WHERE role = 'inspector'
    ";

    if ($users_has_active) {
        $sql_assessors .= ' AND is_active = 1';
    }

    $sql_assessors .= ' ORDER BY full_name ASC';

    $stmt_assessors = $database->prepare($sql_assessors);
    $stmt_assessors->execute();

    $assessor_options = $stmt_assessors->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $importer_name_map = [];
    $assessor_name_map = [];

    foreach ($importer_options as $importer_option) {
        $importer_name_map[(int) $importer_option['id']] = $importer_option['full_name'];
    }

    foreach ($assessor_options as $assessor_option) {
        $assessor_name_map[(int) $assessor_option['id']] = $assessor_option['full_name'];
    }

    $sql_selected_importers = "
        SELECT person_id
        FROM notification_preliminary_weight_importers
        WHERE notification_preliminary_weight_id = :id
    ";

    $stmt_selected_importers = $database->prepare($sql_selected_importers);
    $stmt_selected_importers->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_selected_importers->execute();

    $selected_importer_ids = array_map('intval', $stmt_selected_importers->fetchAll(PDO::FETCH_COLUMN));

    $sql_selected_assessors = "
        SELECT user_id
        FROM notification_preliminary_weight_assessors
        WHERE notification_preliminary_weight_id = :id
    ";

    $stmt_selected_assessors = $database->prepare($sql_selected_assessors);
    $stmt_selected_assessors->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_selected_assessors->execute();

    $selected_assessor_ids = array_map('intval', $stmt_selected_assessors->fetchAll(PDO::FETCH_COLUMN));

    $selected_importer_ids = array_values(array_unique($selected_importer_ids));
    $selected_assessor_ids = array_values(array_unique($selected_assessor_ids));

    $errors = [];

    $assessment_date = (string) ($weight['assessment_date'] ?? '');
    $cc_weight_kg = (string) ($weight['cc_weight_kg'] ?? '');
    $estimated_weight_kg = (string) ($weight['estimated_weight_kg'] ?? '');
    $remark = (string) ($weight['remark'] ?? '');
    $pending_importer = '';
    $pending_assessor = '';

    if (is_post_request()) {
        if (!csrf_verify()) {
            $errors[] = t('preliminary_weight', 'invalid_csrf');
        }

        $assessment_date = NotificationFormValidation::text($_POST['assessment_date'] ?? '', $errors, 'preliminary_weight');
        $cc_weight_kg = NotificationFormValidation::text($_POST['cc_weight_kg'] ?? '', $errors, 'preliminary_weight');
        $estimated_weight_kg = NotificationFormValidation::text($_POST['estimated_weight_kg'] ?? '', $errors, 'preliminary_weight');
        $remark = NotificationFormValidation::text($_POST['remark'] ?? '', $errors, 'preliminary_weight');
        $pending_importer = NotificationFormValidation::text($_POST['pending_importer'] ?? '', $errors, 'preliminary_weight');
        $pending_assessor = NotificationFormValidation::text($_POST['pending_assessor'] ?? '', $errors, 'preliminary_weight');

        $raw_importer_ids = $_POST['importer_person_ids'] ?? [];
        $raw_assessor_ids = $_POST['assessor_user_ids'] ?? [];

        if ($pending_importer !== '') {
            $errors[] = t('preliminary_weight', 'pending_importer');
        }
        if ($pending_assessor !== '') {
            $errors[] = t('preliminary_weight', 'pending_assessor');
        }

        $selected_importer_ids = NotificationFormValidation::ids($raw_importer_ids, $errors, 'preliminary_weight', 'invalid_importer_selection');
        $selected_assessor_ids = NotificationFormValidation::ids($raw_assessor_ids, $errors, 'preliminary_weight', 'invalid_assessor_selection');

        if (empty($selected_importer_ids)) {
            $errors[] = t('preliminary_weight', 'importer_required');
        }

        if (empty($selected_assessor_ids)) {
            $errors[] = t('preliminary_weight', 'assessor_required');
        }

        $errors = array_merge($errors, NotificationFormValidation::weightErrors(
            $assessment_date, $cc_weight_kg, $estimated_weight_kg, $remark
        ));

        $valid_importer_ids = preliminary_fetch_valid_importer_ids($database, $selected_importer_ids);
        $valid_assessor_ids = preliminary_fetch_valid_assessor_ids(
            $database,
            $selected_assessor_ids,
            $users_has_active
        );

        if (count($valid_importer_ids) !== count($selected_importer_ids)) {
            $errors[] = t('preliminary_weight', 'invalid_importer_selection');
        }

        if (count($valid_assessor_ids) !== count($selected_assessor_ids)) {
            $errors[] = t('preliminary_weight', 'invalid_assessor_selection');
        }

        $selected_importer_ids = $valid_importer_ids;
        $selected_assessor_ids = $valid_assessor_ids;

        if (empty($errors)) {
            $cc_weight_value = (float) $cc_weight_kg;
            $estimated_weight_value = (float) $estimated_weight_kg;
            [$excess_weight_kg, $excess_percent] = NotificationFormValidation::calculateWeight($cc_weight_value, $estimated_weight_value);

            try {
                $database->beginTransaction();

                $sql_guard = "
                    SELECT n.notification_status
                    FROM notification_preliminary_weight npw
                    INNER JOIN notifications n
                        ON n.id = npw.notification_id
                    WHERE npw.id = :id
                    LIMIT 1
                ";
                $stmt_guard = $database->prepare($sql_guard);
                $stmt_guard->bindValue(':id', $id, PDO::PARAM_INT);
                $stmt_guard->execute();

                $guard_status = strtoupper((string) ($stmt_guard->fetchColumn() ?? ''));
                if ($guard_status === 'COMPLETED') {
                    $database->rollBack();
                    $_SESSION['error'] = t('preliminary_weight', 'cannot_modify_completed_notification');
                    redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $weight['notification_id'])));
                    exit;
                }

                $sql_update = "
                    UPDATE notification_preliminary_weight
                    SET
                        assessment_date = :assessment_date,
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
                $stmt_update->bindValue(':assessment_date', $assessment_date, PDO::PARAM_STR);
                $stmt_update->bindValue(':cc_weight_kg', $cc_weight_value);
                $stmt_update->bindValue(':estimated_weight_kg', $estimated_weight_value);
                $stmt_update->bindValue(':excess_weight_kg', $excess_weight_kg);
                $stmt_update->bindValue(':excess_percent', $excess_percent);
                $stmt_update->bindValue(':remark', $remark, PDO::PARAM_STR);
                $stmt_update->bindValue(':updated_by', $session->get_user_id(), PDO::PARAM_INT);
                $stmt_update->bindValue(':updated_ip', $_SERVER['REMOTE_ADDR'] ?? '', PDO::PARAM_STR);
                $stmt_update->bindValue(':id', $id, PDO::PARAM_INT);
                $stmt_update->execute();

                $sql_delete_importers = "
                    DELETE FROM notification_preliminary_weight_importers
                    WHERE notification_preliminary_weight_id = :id
                ";

                $stmt_delete_importers = $database->prepare($sql_delete_importers);
                $stmt_delete_importers->bindValue(':id', $id, PDO::PARAM_INT);
                $stmt_delete_importers->execute();

                $sql_delete_assessors = "
                    DELETE FROM notification_preliminary_weight_assessors
                    WHERE notification_preliminary_weight_id = :id
                ";

                $stmt_delete_assessors = $database->prepare($sql_delete_assessors);
                $stmt_delete_assessors->bindValue(':id', $id, PDO::PARAM_INT);
                $stmt_delete_assessors->execute();

                $sql_insert_importer = "
                    INSERT INTO notification_preliminary_weight_importers (
                        notification_preliminary_weight_id,
                        person_id,
                        created_at
                    ) VALUES (
                        :preliminary_weight_id,
                        :person_id,
                        NOW()
                    )
                ";

                $stmt_insert_importer = $database->prepare($sql_insert_importer);

                foreach ($selected_importer_ids as $importer_id) {
                    $stmt_insert_importer->bindValue(':preliminary_weight_id', $id, PDO::PARAM_INT);
                    $stmt_insert_importer->bindValue(':person_id', $importer_id, PDO::PARAM_INT);
                    $stmt_insert_importer->execute();
                }

                $sql_insert_assessor = "
                    INSERT INTO notification_preliminary_weight_assessors (
                        notification_preliminary_weight_id,
                        user_id,
                        created_at
                    ) VALUES (
                        :preliminary_weight_id,
                        :user_id,
                        NOW()
                    )
                ";

                $stmt_insert_assessor = $database->prepare($sql_insert_assessor);

                foreach ($selected_assessor_ids as $assessor_id) {
                    $stmt_insert_assessor->bindValue(':preliminary_weight_id', $id, PDO::PARAM_INT);
                    $stmt_insert_assessor->bindValue(':user_id', $assessor_id, PDO::PARAM_INT);
                    $stmt_insert_assessor->execute();
                }

                if (!Audit::log(
                    'PRELIMINARY_WEIGHT_UPDATE',
                    'notification_preliminary_weight',
                    $id,
                    'Preliminary weight updated for notification: ' . (string) ($weight['notification_id'] ?? '')
                )) {
                    throw new RuntimeException('Preliminary weight audit failed.');
                }

                NotificationService::dispatch('NOTIFICATION_UPDATE', [
                    'actor_id' => (int) $session->get_user_id(),
                    'title' => 'แก้ไขการประเมินน้ำหนักเบื้องต้น',
                    'message' => 'แก้ไขข้อมูลน้ำหนักเบื้องต้นของ Notification #' . (string) ($weight['notification_id'] ?? '')
                ]);
                $database->commit();

                redirect_to(url_for('/inspector/preliminary_weight/index.php'));
            } catch (Throwable $exception) {
                NotificationFormValidation::logFailure($database, $exception, 'preliminary_weight_edit');
                $errors[] = t('preliminary_weight', 'save_failed');
            }
        }
    }

    $selected_importers_for_ui = [];
    $selected_assessors_for_ui = [];

    foreach ($selected_importer_ids as $selected_importer_id) {
        if (isset($importer_name_map[$selected_importer_id])) {
            $selected_importers_for_ui[] = [
                'id' => $selected_importer_id,
                'full_name' => $importer_name_map[$selected_importer_id],
            ];
        }
    }

    foreach ($selected_assessor_ids as $selected_assessor_id) {
        if (isset($assessor_name_map[$selected_assessor_id])) {
            $selected_assessors_for_ui[] = [
                'id' => $selected_assessor_id,
                'full_name' => $assessor_name_map[$selected_assessor_id],
            ];
        }
    }

    $importer_options_json = json_encode($importer_options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $assessor_options_json = json_encode($assessor_options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $selected_importers_json = json_encode($selected_importers_for_ui, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $selected_assessors_json = json_encode($selected_assessors_for_ui, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (PDOException $exception) {
    NotificationFormValidation::abortDatabaseRequest($exception, 'preliminary_weight');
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

            <?php echo display_errors($errors); ?>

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
                          <label>เลขทะเบียนเรือ</label>

                    <input type="text"
                           class="form-control"
                              value="<?php echo h($weight['registry_no']); ?>"
                           readonly>
                </div>

                <div class="form-group">
                    <label><?php echo h(t('preliminary_weight', 'assessment_date')); ?></label>

                    <input type="date"
                           name="assessment_date"
                           class="form-control"
                           min="1000-01-01" max="9999-12-31" required
                           value="<?php echo h($assessment_date); ?>">
                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'importer')); ?></label>

                    <div class="input-group">
                        <input type="text"
                               id="importer_name"
                               name="pending_importer"
                               value="<?php echo h($pending_importer); ?>"
                               class="form-control"
                               list="importer_list"
                               placeholder="<?php echo h(t('preliminary_weight', 'search_importer')); ?>">

                        <datalist id="importer_list">
                            <?php foreach ($importer_options as $importer_option) { ?>
                                <option value="<?php echo h($importer_option['full_name']); ?>"></option>
                            <?php } ?>
                        </datalist>

                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-primary" id="add_importer_btn">
                                <?php echo h(t('preliminary_weight', 'add_selected')); ?>
                            </button>
                        </div>
                    </div>

                    <small class="form-text text-muted mb-2">
                        <?php echo h(t('preliminary_weight', 'selected_importers')); ?>
                    </small>

                    <div id="selected_importers_badges" class="mb-2"></div>
                    <div id="selected_importers_inputs"></div>

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'assessor')); ?></label>

                    <div class="input-group">
                        <input type="text"
                               id="assessor_name"
                               name="pending_assessor"
                               value="<?php echo h($pending_assessor); ?>"
                               class="form-control"
                               list="assessor_list"
                               placeholder="<?php echo h(t('preliminary_weight', 'search_assessor')); ?>">

                        <datalist id="assessor_list">
                            <?php foreach ($assessor_options as $assessor_option) { ?>
                                <option value="<?php echo h($assessor_option['full_name']); ?>"></option>
                            <?php } ?>
                        </datalist>

                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-primary" id="add_assessor_btn">
                                <?php echo h(t('preliminary_weight', 'add_selected')); ?>
                            </button>
                        </div>
                    </div>

                    <small class="form-text text-muted mb-2">
                        <?php echo h(t('preliminary_weight', 'selected_assessors')); ?>
                    </small>

                    <div id="selected_assessors_badges" class="mb-2"></div>
                    <div id="selected_assessors_inputs"></div>

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'cc_weight_kg')); ?></label>

                    <input type="number"
                           step="0.01"
                           min="0"
                           max="9999999999.99" required
                           name="cc_weight_kg"
                           class="form-control"
                           value="<?php echo h($cc_weight_kg); ?>">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'estimated_weight_kg')); ?></label>

                    <input type="number"
                           step="0.01"
                           min="0"
                           max="9999999999.99" required
                           name="estimated_weight_kg"
                           class="form-control"
                           value="<?php echo h($estimated_weight_kg); ?>">

                </div>

                <div class="form-group">

                    <label><?php echo h(t('preliminary_weight', 'remark')); ?></label>

                    <textarea name="remark"
                              class="form-control"
                              rows="3"><?php echo h($remark); ?></textarea>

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
const importerOptions = <?php echo $importer_options_json ?: '[]'; ?>;
const assessorOptions = <?php echo $assessor_options_json ?: '[]'; ?>;

const selectedImporters = <?php echo $selected_importers_json ?: '[]'; ?>;
const selectedAssessors = <?php echo $selected_assessors_json ?: '[]'; ?>;

function initMultiSelector(config) {
    const input = document.getElementById(config.inputId);
    const addButton = document.getElementById(config.addButtonId);
    const badgesContainer = document.getElementById(config.badgesContainerId);
    const inputsContainer = document.getElementById(config.inputsContainerId);

    const byName = {};
    const byId = {};

    config.options.forEach(function (item) {
        byName[(item.full_name || '').trim()] = item;
        byId[Number(item.id)] = item;
    });

    let selectedIds = [];

    (config.initialSelected || []).forEach(function (item) {
        const id = Number(item.id);

        if (id > 0 && byId[id]) {
            selectedIds.push(id);
        }
    });

    selectedIds = Array.from(new Set(selectedIds));

    function render() {
        badgesContainer.innerHTML = '';
        inputsContainer.innerHTML = '';

        if (selectedIds.length === 0) {
            const empty = document.createElement('span');
            empty.className = 'text-muted small';
            empty.textContent = config.emptyText;
            badgesContainer.appendChild(empty);
            return;
        }

        selectedIds.forEach(function (id) {
            const item = byId[id];

            if (!item) {
                return;
            }

            const badge = document.createElement('span');
            badge.className = 'badge badge-info mr-2 mb-2';
            badge.textContent = item.full_name + ' ';

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-link text-white p-0 ml-1 align-baseline';
            remove.setAttribute('aria-label', config.removeText);
            remove.innerHTML = '&times;';
            remove.addEventListener('click', function () {
                selectedIds = selectedIds.filter(function (selectedId) {
                    return selectedId !== id;
                });
                render();
            });

            badge.appendChild(remove);
            badgesContainer.appendChild(badge);

            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = config.inputName;
            hidden.value = String(id);
            inputsContainer.appendChild(hidden);
        });
    }

    function addFromInput() {
        const name = input.value.trim();

        if (name === '') {
            return;
        }

        const found = byName[name];

        if (!found) {
            input.setCustomValidity(config.invalidText);
            input.reportValidity();
            return;
        }

        const id = Number(found.id);

        if (!selectedIds.includes(id)) {
            selectedIds.push(id);
        }

        input.value = '';
        input.setCustomValidity('');
        render();
    }

    addButton.addEventListener('click', addFromInput);
    input.addEventListener('input', function () { input.setCustomValidity(''); });

    input.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            addFromInput();
        }
    });

    render();
}

initMultiSelector({
    inputId: 'importer_name',
    addButtonId: 'add_importer_btn',
    badgesContainerId: 'selected_importers_badges',
    inputsContainerId: 'selected_importers_inputs',
    options: importerOptions,
    initialSelected: selectedImporters,
    inputName: 'importer_person_ids[]',
    invalidText: <?php echo json_encode(t('preliminary_weight', 'invalid_importer_selection')); ?>,
    emptyText: <?php echo json_encode(t('preliminary_weight', 'no_importers_selected'), JSON_UNESCAPED_UNICODE); ?>,
    removeText: <?php echo json_encode(t('common', 'delete'), JSON_UNESCAPED_UNICODE); ?>
});

initMultiSelector({
    inputId: 'assessor_name',
    addButtonId: 'add_assessor_btn',
    badgesContainerId: 'selected_assessors_badges',
    inputsContainerId: 'selected_assessors_inputs',
    options: assessorOptions,
    initialSelected: selectedAssessors,
    inputName: 'assessor_user_ids[]',
    invalidText: <?php echo json_encode(t('preliminary_weight', 'invalid_assessor_selection')); ?>,
    emptyText: <?php echo json_encode(t('preliminary_weight', 'no_assessors_selected'), JSON_UNESCAPED_UNICODE); ?>,
    removeText: <?php echo json_encode(t('common', 'delete'), JSON_UNESCAPED_UNICODE); ?>
});
NotificationFormValidation.attach(document.querySelector('input[name="assessment_date"]').form, {
    type: 'weight',
    messages: <?php echo NotificationFormValidation::messages('preliminary_weight', ['pending_importer', 'pending_assessor', 'importer_required', 'assessor_required', 'cc_weight_invalid', 'estimated_weight_invalid', 'calculated_weight_out_of_range', 'remark_too_long', 'assessment_date_invalid', 'assessment_date_required']); ?>
});
</script>
