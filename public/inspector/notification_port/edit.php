<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'superuser', 'admin']);
require_operational_records_write_access();

$extra_js = [
    url_for('/assets/js/notification-form-validation.js')
];

$page_title = t('notification_port', 'edit_title');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();
try {
    $errors = [];

    $id = $_GET['id'] ?? ($_POST['id'] ?? '');

    if ($id === '') {
        $_SESSION['message'] = t('notification_port', 'port_id_missing');
        redirect_to(url_for('/inspector/notification/index.php'));
    }

    /* =========================
       Load Existing Port Record
    ========================= */
    $sql_record = "
        SELECT
            np.id,
            np.notification_id,
            np.port_id,
            np.port_order,
            np.arrival_date,
            np.arrival_time,
            np.unloading_date,
            np.unloading_time,
            np.remark
        FROM notification_port np
        WHERE np.id = :id
        LIMIT 1
    ";

    $stmt = $database->prepare($sql_record);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $port_record = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$port_record) {
        $_SESSION['message'] = t('notification_port', 'port_not_found');
        redirect_to(url_for('/inspector/notification/index.php'));
    }

    $notification_id = (int)$port_record['notification_id'];

    /* =========================
       Load Notification
    ========================= */
    $sql_notification = "
        SELECT
            id,
            vessel_name,
            registry_no,
            notification_status
        FROM notifications
        WHERE id = :id
        LIMIT 1
    ";

    $stmt = $database->prepare($sql_notification);
    $stmt->bindValue(':id', $notification_id, PDO::PARAM_INT);
    $stmt->execute();
    $notification = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$notification) {
        $_SESSION['message'] = t('notification_port', 'notification_not_found');
        redirect_to(url_for('/inspector/notification/index.php'));
    }

    $notification_status = strtoupper((string) ($notification['notification_status'] ?? 'ACTIVE'));

    if ($notification_status === 'COMPLETED') {
        $_SESSION['error'] = t('notification_port', 'cannot_modify_completed_notification');
        redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $notification_id)));
    }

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
    $ref_ports = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       Update
    ========================= */
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $sql_guard = "
            SELECT notification_status
            FROM notifications
            WHERE id = :id
            LIMIT 1
        ";
        $stmt_guard = $database->prepare($sql_guard);
        $stmt_guard->bindValue(':id', $notification_id, PDO::PARAM_INT);
        $stmt_guard->execute();
        $guard_status = strtoupper((string) ($stmt_guard->fetchColumn() ?? ''));

        if ($guard_status === 'COMPLETED') {
            $_SESSION['error'] = t('notification_port', 'cannot_modify_completed_notification');
            redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $notification_id)));
        }

        if (!csrf_verify()) {
            $errors[] = t('notification_port', 'invalid_csrf');
        }

        $port_id = NotificationFormValidation::text($_POST['port_id'] ?? '', $errors, 'notification_port');
        $port_order = NotificationFormValidation::text($_POST['port_order'] ?? '', $errors, 'notification_port');
        $arrival_date = NotificationFormValidation::text($_POST['arrival_date'] ?? '', $errors, 'notification_port');
        $arrival_time = NotificationFormValidation::text($_POST['arrival_time'] ?? '', $errors, 'notification_port');
        $unloading_date = NotificationFormValidation::text($_POST['unloading_date'] ?? '', $errors, 'notification_port');
        $unloading_time = NotificationFormValidation::text($_POST['unloading_time'] ?? '', $errors, 'notification_port');
        $remark = NotificationFormValidation::text($_POST['remark'] ?? '', $errors, 'notification_port');

        if ($port_id === '') {
            $errors[] = t('notification_port', 'port_required');
        } elseif (!NotificationFormValidation::positiveInteger($port_id)) {
            $errors[] = t('notification_port', 'invalid_port_selection');
        } else {
            $stmt_port_exists = $database->prepare('SELECT id FROM ref_port WHERE id = :id LIMIT 1');
            $stmt_port_exists->bindValue(':id', (int) $port_id, PDO::PARAM_INT);
            $stmt_port_exists->execute();
            if ($stmt_port_exists->fetchColumn() === false) {
                $errors[] = t('notification_port', 'invalid_port_selection');
            }
        }

        if ($port_order === '') {
            $errors[] = t('notification_port', 'port_order_required');
        }

        if ($port_order !== '' && !NotificationFormValidation::positiveInteger($port_order, NotificationFormValidation::MAX_PORT_ORDER)) {
            $errors[] = t('notification_port', 'port_order_invalid');
        }

        $errors = array_merge($errors, NotificationFormValidation::portErrors([
            'arrival_date' => $arrival_date,
            'arrival_time' => $arrival_time,
            'unloading_date' => $unloading_date,
            'unloading_time' => $unloading_time,
            'remark' => $remark,
        ], NotificationFormValidation::positiveInteger($port_order, NotificationFormValidation::MAX_PORT_ORDER) ? (int) $port_order : 1));

        if (empty($errors)) {
            try {
                $database->beginTransaction();
                $sql_update = "
                    UPDATE notification_port
                    SET
                        port_id = :port_id,
                        port_order = :port_order,
                        arrival_date = :arrival_date,
                        arrival_time = :arrival_time,
                        unloading_date = :unloading_date,
                        unloading_time = :unloading_time,
                        remark = :remark
                    WHERE id = :id
                      AND notification_id = :notification_id
                ";

                $stmt = $database->prepare($sql_update);

                $stmt->bindValue(':port_id', $port_id, PDO::PARAM_INT);
                $stmt->bindValue(':port_order', $port_order, PDO::PARAM_INT);
                $stmt->bindValue(':arrival_date', $arrival_date !== '' ? $arrival_date : null);
                $stmt->bindValue(':arrival_time', $arrival_time !== '' ? $arrival_time : null);
                $stmt->bindValue(':unloading_date', $unloading_date !== '' ? $unloading_date : null);
                $stmt->bindValue(':unloading_time', $unloading_time !== '' ? $unloading_time : null);
                $stmt->bindValue(':remark', $remark);
                $stmt->bindValue(':id', $id, PDO::PARAM_INT);
                $stmt->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);

                $stmt->execute();

                $notification_label = (string) $notification_id;
                if (!empty($notification['vessel_name'])) {
                    $notification_label = (string) $notification['vessel_name'];
                } elseif (!empty($notification['registry_no'])) {
                    $notification_label = (string) $notification['registry_no'];
                }

                if (!Audit::log(
                    'NOTIFICATION_PORT_UPDATE',
                    'notification_port',
                    (int) $id,
                    'Notification port updated'
                )) {
                    throw new RuntimeException('Notification port audit failed.');
                }

                NotificationService::dispatch('NOTIFICATION_UPDATE', [
                    'actor_id' => $session->get_user_id(),
                    'message'  => sprintf(
                        t('notification', 'notification_updated_message'),
                        $notification_label
                    )
                ]);
                $database->commit();

                $_SESSION['message'] = t('notification_port', 'update_success');

                redirect_to(
                    url_for(
                        '/inspector/notification_port/add.php?notification_id=' .
                        urlencode($notification_id)
                    )
                );
            } catch (Throwable $exception) {
                NotificationFormValidation::logFailure($database, $exception, 'notification_port_edit');
                $errors[] = t('notification_port', 'save_failed');
            }
        }

        // Preserve submitted values when validation fails.
        $port_record['port_id'] = $port_id;
        $port_record['port_order'] = $port_order;
        $port_record['arrival_date'] = $arrival_date;
        $port_record['arrival_time'] = $arrival_time;
        $port_record['unloading_date'] = $unloading_date;
        $port_record['unloading_time'] = $unloading_time;
        $port_record['remark'] = $remark;
    }
} catch (PDOException $exception) {
    NotificationFormValidation::abortDatabaseRequest($exception, 'notification_port');
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<style>
.notification-port-collapsible-header {
    cursor: pointer;
    user-select: none;
}

.notification-port-collapsible-header .section-toggle-icon {
    font-size: 1rem;
    color: #4e73df;
}

.notification-port-collapsible-body.is-collapsed {
    display: none;
}

.notification-port-item-header {
    cursor: pointer;
    user-select: none;
}

.notification-port-item-body.is-collapsed {
    display: none;
}
</style>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">
            <?php echo h(t('notification_port', 'edit_title')); ?>
        </h1>

        <a href="<?php echo url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)); ?>"
           class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?php echo h(t('notification_port', 'back_to_port_list')); ?>
        </a>
    </div>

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
                    <strong>เลขทะเบียนเรือ:</strong><br>
                    <?php echo h($notification['registry_no']); ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <div class="d-flex justify-content-between align-items-center notification-port-collapsible-header"
                 data-target="edit-port-body"
                 role="button"
                 tabindex="0"
                 aria-expanded="true">
                <h6 class="m-0 font-weight-bold text-primary mb-0">
                    <?php echo h(t('notification_port', 'edit_form_title')); ?>
                </h6>
                <i class="fas fa-caret-down section-toggle-icon"></i>
            </div>
        </div>

        <div class="card-body">
            <div id="edit-port-body" class="notification-port-collapsible-body">
                <form id="edit-port-form"
                      action="<?php echo url_for('/inspector/notification_port/edit.php?id=' . urlencode($id)); ?>"
                      method="post">

                    <?php echo csrf_field(); ?>

                    <input type="hidden" name="id" value="<?php echo h($id); ?>">
                    <input type="hidden" name="notification_id" value="<?php echo h($notification_id); ?>">

                    <div class="form-group">
                        <label><?php echo h(t('notification_port', 'select_port')); ?></label>

                        <select name="port_id" class="form-control" required>
                            <option value="">
                                <?php echo h(t('notification_port', 'select_port_placeholder')); ?>
                            </option>

                            <?php foreach ($ref_ports as $p) { ?>
                                <option value="<?php echo h($p['id']); ?>"
                                    <?php echo ((string)$port_record['port_id'] === (string)$p['id']) ? 'selected' : ''; ?>>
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
                               max="2147483647" step="1"
                               value="<?php echo h($port_record['port_order']); ?>"
                               required>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label><?php echo h(t('notification_port', 'arrival_date')); ?></label>

                            <input type="date"
                                   name="arrival_date"
                                   class="form-control"
                                   value="<?php echo h($port_record['arrival_date']); ?>">
                        </div>

                        <div class="form-group col-md-6">
                            <label><?php echo h(t('notification_port', 'arrival_time')); ?></label>

                            <input type="time" step="1"
                                   name="arrival_time"
                                   class="form-control"
                                   value="<?php echo h($port_record['arrival_time']); ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label><?php echo h(t('notification_port', 'unloading_date')); ?></label>

                            <input type="date"
                                   name="unloading_date"
                                   class="form-control"
                                   value="<?php echo h($port_record['unloading_date']); ?>">
                        </div>

                        <div class="form-group col-md-6">
                            <label><?php echo h(t('notification_port', 'unloading_time')); ?></label>

                            <input type="time" step="1"
                                   name="unloading_time"
                                   class="form-control"
                                   value="<?php echo h($port_record['unloading_time']); ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label><?php echo h(t('notification_port', 'remark')); ?></label>

                        <textarea name="remark"
                                  class="form-control"
                                  rows="3"><?php echo h($port_record['remark']); ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        <?php echo h(t('common', 'save')); ?>
                    </button>

                    <a href="<?php echo url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)); ?>"
                       class="btn btn-secondary">
                        <?php echo h(t('common', 'cancel')); ?>
                    </a>
                </form>
            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(document).ready(function () {
    NotificationFormValidation.attach(document.getElementById('edit-port-form'), {
        type: 'port',
        messages: <?php echo NotificationFormValidation::messages('notification_port', ['arrival_date_invalid', 'unloading_date_invalid', 'arrival_time_invalid', 'unloading_time_invalid', 'arrival_time_requires_date', 'unloading_time_requires_date', 'unloading_before_arrival_datetime', 'remark_too_long', 'port_order_invalid', 'port_row_requires_port']); ?>
    });
    $('.notification-port-collapsible-header').on('click', function (e) {
        e.preventDefault();

        const header = $(this);
        const targetId = header.data('target');
        const body = $('#' + targetId);
        const icon = header.find('.section-toggle-icon');
        const isCollapsed = body.hasClass('is-collapsed');

        body.toggleClass('is-collapsed', !isCollapsed);
        header.attr('aria-expanded', isCollapsed ? 'true' : 'false');
        icon.toggleClass('fa-caret-down', !isCollapsed).toggleClass('fa-caret-up', isCollapsed);
    });

    $('.notification-port-collapsible-header').on('keydown', function (e) {
        if (e.which === 13 || e.which === 32) {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    $('#edit-port-form').on('submit', function (e) {
        e.preventDefault();

        const form = this;

        Swal.fire({
            title: "<?php echo h(t('notification_port', 'update_confirm_title')); ?>",
            text: "<?php echo h(t('notification_port', 'update_confirm')); ?>",
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: "<?php echo h(t('notification_port', 'update_confirm_button')); ?>",
            cancelButtonText: "<?php echo h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>
