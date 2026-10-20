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
        <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between">
            <h6 class="m-0 mr-3 py-1 font-weight-bold text-primary">
                <?= h(t('vessel', 'upload_xlsx_file')); ?>
            </h6>
            <a href="<?= url_for('/vessel/download_import_template.php'); ?>"
               class="btn btn-outline-primary btn-sm ml-auto my-1">
                <i class="fas fa-download mr-1" aria-hidden="true"></i>
                <?= h(t('vessel', 'download_template')); ?>
            </a>
        </div>

        <div class="card-body">
            <form action="<?= url_for('/vessel/import/process.php'); ?>"
                  method="post"
                  enctype="multipart/form-data">

                <?= csrf_field(); ?>

                <div class="form-group">
                    <label for="vessel_file" class="d-flex flex-wrap align-items-baseline">
                        <span class="mr-2"><?= h(t('vessel', 'xlsx_file')); ?></span>
                        <small class="text-muted">
                            <?= h(t('vessel', 'accepted_format_note')); ?>
                        </small>
                    </label>

                    <input type="file"
                           id="vessel_file"
                           name="vessel_file"
                           class="form-control"
                           accept=".xlsx"
                           required>

                    <div class="small text-primary mt-2"
                        id="selectedFileName"
                        data-selected-label="<?= h(t('vessel', 'selected_file_label')); ?>"></div>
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    var fileInput = document.getElementById('vessel_file');
    var selectedFileName = document.getElementById('selectedFileName');

    if (!fileInput || !selectedFileName) {
        return;
    }

    var selectedFileLabel = selectedFileName.getAttribute('data-selected-label') || 'Selected file';

    fileInput.addEventListener('change', function () {
        if (!fileInput.files || !fileInput.files.length) {
            selectedFileName.textContent = '';
            return;
        }

        selectedFileName.textContent = selectedFileLabel + ': ' + fileInput.files[0].name;
    });
});
</script>