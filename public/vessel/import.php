<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

$page_title = t('vessel', 'upload_registry_title');
$show_top_search = false;
$show_notifications = true;

$flash_message = $_SESSION['message'] ?? '';
$flash_message_type = $_SESSION['message_type'] ?? 'info';
$duplicate_batch_notice = $_SESSION['duplicate_batch_notice'] ?? null;

if (!in_array($flash_message_type, ['success', 'info', 'warning', 'danger'], true)) {
    $flash_message_type = 'info';
}

unset($_SESSION['message'], $_SESSION['message_type']);
unset($_SESSION['duplicate_batch_notice']);

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800">
                <?= h(t('vessel', 'upload_registry_title')); ?>
            </h1>

            <p class="mb-0 text-muted">
                <?= h(t('vessel', 'upload_registry_description')); ?>
            </p>
        </div>

        <a href="<?= url_for('/vessel/batches/index.php'); ?>"
           class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-history fa-sm mr-1"></i>
            <?= h(t('vessel', 'menu_batch_history')); ?>
        </a>
    </div>

    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-<?= h($flash_message_type); ?>">
            <?= h($flash_message); ?>

            <?php if (is_array($duplicate_batch_notice)) { ?>
                <hr>
                <div class="font-weight-bold mb-1">
                    <?= h(t('vessel', 'duplicate_file_title')); ?>
                </div>

                <div class="mb-2">
                    <?= h(t('vessel', 'duplicate_file_message')); ?>
                </div>

                <div class="mb-2">
                    <?= h(sprintf(
                        t('vessel', 'duplicate_file_detail'),
                        (int) ($duplicate_batch_notice['id'] ?? 0),
                        (string) ($duplicate_batch_notice['imported_at'] ?? '-')
                    )); ?>
                </div>

                <div class="mb-2">
                    <strong><?= h(t('vessel', 'source_file_name')); ?>:</strong>
                    <?= h((string) ($duplicate_batch_notice['source_file_name'] ?? '-')); ?>
                </div>

                <a href="<?= url_for('/vessel/batches/view.php?id=' . (int) ($duplicate_batch_notice['id'] ?? 0)); ?>"
                   class="alert-link">
                    <?= h(t('vessel', 'view_existing_batch')); ?>
                </a>
            <?php } ?>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?= h(t('vessel', 'upload_csv_file')); ?>
            </h6>
        </div>

        <div class="card-body">
            <form action="<?= url_for('/vessel/import/process.php'); ?>"
                  method="post"
                  enctype="multipart/form-data">

                <?= csrf_field(); ?>

                <div class="form-group">
                    <label for="vessel_file">
                        <?= h(t('vessel', 'csv_file')); ?>
                    </label>

                    <input type="file"
                           id="vessel_file"
                           name="vessel_file"
                           class="form-control"
                           accept=".csv"
                           required>

                    <small class="form-text text-muted">
                        <?= h(t('vessel', 'csv_column_format_note')); ?>
                    </small>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-upload mr-1"></i>
                    <?= h(t('vessel', 'upload')); ?>
                </button>
            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>