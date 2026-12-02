<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'admin', 'superuser']);
require_operational_records_write_access();

$selection_tasks = [
    'preliminary_weight' => [
        'roles' => ['inspector'],
        'title' => t('preliminary_weight', 'page_title'),
        'list' => '/inspector/preliminary_weight/index.php',
        'form' => '/inspector/preliminary_weight/add.php',
    ],
    'notification_port' => [
        'roles' => ['inspector', 'admin', 'superuser'],
        'title' => t('notification_port', 'page_title'),
        'list' => '/inspector/notification_port/index.php',
        'form' => '/inspector/notification_port/add.php',
    ],
    'transhipment_control' => [
        'roles' => ['inspector'],
        'title' => t('transhipment_controls', 'page_title'),
        'list' => '/transhipment_controls/index.php',
        'form' => '/transhipment_controls/create.php',
    ],
];
$selection_task = $_GET['task'] ?? '';
if (!is_string($selection_task) || !isset($selection_tasks[$selection_task])) {
    http_response_code(404);
    echo h(t('notification_task_selection', 'invalid_task'));
    exit;
}
$selection_config = $selection_tasks[$selection_task];
require_role($selection_config['roles']);

$page_title = t('notification_task_selection', 'title') . ' - ' . $selection_config['title'];
$show_top_search = false;
$show_notifications = true;
$selection_date = $_GET['date'] ?? '';
$selection_id = $_GET['notification_id'] ?? '';
$selection_errors = [];
$selection_rows = [];
$selection_loaded = false;
$selection_open = isset($_GET['open']);

$selection_valid_date = is_string($selection_date)
    && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $selection_date) === 1
    && checkdate((int) substr($selection_date, 5, 2), (int) substr($selection_date, 8, 2), (int) substr($selection_date, 0, 4));

if (isset($_GET['date']) || $selection_open) {
    if (!$selection_valid_date) {
        http_response_code(400);
        $selection_errors[] = t('notification_task_selection', 'invalid_date');
    } else {
        try {
            $selection_stmt = Database::connect()->prepare(
                'SELECT id, vessel_name, registry_no, notification_time
                 FROM notifications
                 WHERE notification_date = :date
                 ORDER BY vessel_name ASC, registry_no ASC, notification_time ASC, id ASC'
            );
            $selection_stmt->execute([':date' => $selection_date]);
            $selection_rows = $selection_stmt->fetchAll(PDO::FETCH_ASSOC);
            $selection_loaded = true;
        } catch (PDOException $exception) {
            error_log('[NOTIFICATION_TASK_SELECTION] ' . $exception->getMessage());
            http_response_code(500);
            $selection_errors[] = t('notification_task_selection', 'load_failed');
        }
    }
}

if ($selection_open && $selection_loaded) {
    $selection_match = false;
    if (is_string($selection_id) && ctype_digit($selection_id)) {
        foreach ($selection_rows as $selection_row) {
            if ((string) $selection_row['id'] === $selection_id) {
                $selection_match = true;
                break;
            }
        }
    }
    if (!$selection_match) {
        http_response_code(400);
        $selection_errors[] = t('notification_task_selection', 'invalid_notification');
    } else {
        $selection_query = ['notification_id' => $selection_id];
        if ($selection_task === 'transhipment_control') {
            $selection_query['return_to'] = 'transhipment_control_list';
        }
        redirect_to(url_for($selection_config['form'] . '?' . http_build_query($selection_query)));
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h($page_title); ?></h1>
        <a href="<?php echo url_for($selection_config['list']); ?>" class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?php echo h(t('notification_task_selection', 'back')); ?>
        </a>
    </div>

    <?php echo display_errors($selection_errors); ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('notification_task_selection', 'date_step')); ?></h6>
        </div>
        <div class="card-body">
            <form method="get" action="<?php echo url_for('/inspector/notification/select_task.php'); ?>">
                <input type="hidden" name="task" value="<?php echo h($selection_task); ?>">
                <div class="form-row align-items-end">
                    <div class="form-group col-md-5">
                        <label for="selection-date"><?php echo h(t('notification_task_selection', 'date')); ?></label>
                        <input type="date" id="selection-date" name="date" class="form-control" required
                               value="<?php echo h($selection_valid_date ? $selection_date : ''); ?>">
                    </div>
                    <div class="form-group col-md-auto">
                        <button type="submit" class="btn btn-primary"><?php echo h(t('notification_task_selection', 'show_vessels')); ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if ($selection_loaded) { ?>
        <div class="card shadow mb-4" id="selection-vessels">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('notification_task_selection', 'vessel_step')); ?></h6>
            </div>
            <div class="card-body">
                <?php if ($selection_rows === []) { ?>
                    <div class="alert alert-info mb-0" role="status"><?php echo h(t('notification_task_selection', 'no_notifications')); ?></div>
                <?php } else { ?>
                    <p class="text-muted"><?php echo h(t('notification_task_selection', 'vessel_hint')); ?></p>
                    <form method="get" action="<?php echo url_for('/inspector/notification/select_task.php'); ?>">
                        <input type="hidden" name="task" value="<?php echo h($selection_task); ?>">
                        <input type="hidden" name="date" value="<?php echo h($selection_date); ?>">
                        <div class="form-group">
                            <label for="selection-notification"><?php echo h(t('notification_task_selection', 'vessel')); ?></label>
                            <select id="selection-notification" name="notification_id" class="form-control" required aria-describedby="selection-details">
                                <option value=""><?php echo h(t('notification_task_selection', 'choose_vessel')); ?></option>
                                <?php foreach ($selection_rows as $selection_row) { ?>
                                    <option value="<?php echo h((string) $selection_row['id']); ?>">
                                        <?php echo h(implode(' | ', [
                                            (string) $selection_row['vessel_name'],
                                            t('notification_task_selection', 'registry') . ': ' . ($selection_row['registry_no'] ?: '-'),
                                            t('notification_task_selection', 'time') . ': ' . ($selection_row['notification_time'] ?: '-'),
                                            'Notification #' . $selection_row['id'],
                                        ])); ?>
                                    </option>
                                <?php } ?>
                            </select>
                            <small id="selection-details" class="form-text text-muted text-break" role="status" aria-live="polite"></small>
                        </div>
                        <button type="submit" name="open" value="1" class="btn btn-primary">
                            <?php echo h(t('notification_task_selection', 'continue')); ?>
                        </button>
                    </form>
                <?php } ?>
            </div>
        </div>
    <?php } ?>
</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
<script>
document.getElementById('selection-date').addEventListener('input', function () {
    const vessels = document.getElementById('selection-vessels');
    if (vessels) {
        vessels.remove();
    }
});
const selectionNotification = document.getElementById('selection-notification');
if (selectionNotification) {
    selectionNotification.addEventListener('change', function () {
        document.getElementById('selection-details').textContent = this.value === ''
            ? '' : this.options[this.selectedIndex].textContent.trim();
    });
}
</script>
