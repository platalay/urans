<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$page_title = t('pps', 'import_title');
$show_top_search = false;
$show_notifications = true;

$extra_js = [
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

?>

<?php include(SHARED_PATH . '/header.php'); ?>
<?php include(SHARED_PATH . '/sidebar.php'); ?>
<?php include(SHARED_PATH . '/topbar.php'); ?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800">
                <?= h(t('pps', 'import_title')); ?>
            </h1>

            <p class="mb-0 text-muted">
                <?= h(t('pps', 'import_description')); ?>
            </p>
        </div>
    </div>

    <div class="row">

        <div class="col-xl-8 col-lg-10">

            <div class="card shadow mb-4">

                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <?= h(t('pps', 'select_file')); ?>
                    </h6>
                </div>

                <div class="card-body">

                    <form
                        action="<?= url_for('/pps/process_import.php'); ?>"
                        method="post"
                        enctype="multipart/form-data"
                        id="pps-import-form"
                    >

                        <?= csrf_field(); ?>

                        <div class="form-group">

                            <label for="pps_file">
                                <?= h(t('pps', 'excel_file')); ?>
                                <span class="text-danger">*</span>
                            </label>

                            <div class="custom-file">

                                <input
                                    type="file"
                                    class="custom-file-input"
                                    id="pps_file"
                                    name="pps_file"
                                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                    required
                                >

                                <label
                                    class="custom-file-label"
                                    for="pps_file"
                                    data-browse="<?= h(t('pps', 'browse')); ?>"
                                >
                                    <?= h(t('pps', 'no_file_selected')); ?>
                                </label>

                            </div>

                            <small class="form-text text-muted">
                                <?= h(t('pps', 'allowed_file_types')); ?>
                            </small>

                        </div>

                        <div class="alert alert-info">

                            <div class="font-weight-bold mb-2">
                                <i class="fas fa-info-circle mr-1"></i>
                                <?= h(t('pps', 'import_note_title')); ?>
                            </div>

                            <ul class="mb-0 pl-3">

                                <li>
                                    <?= h(t('pps', 'import_note_xlsx_only')); ?>
                                </li>

                                <li>
                                    <?= h(t('pps', 'import_note_header')); ?>
                                </li>

                                <li>
                                    <?= h(t('pps', 'import_note_multiple_species')); ?>
                                </li>

                            </ul>

                        </div>

                        <div class="d-flex justify-content-between">

                            <a
                                href="<?= url_for('/pps/batches/index.php'); ?>"
                                class="btn btn-secondary"
                            >
                                <i class="fas fa-arrow-left mr-1"></i>
                                <?= h(t('common', 'back')); ?>
                            </a>

                            <button
                                type="submit"
                                class="btn btn-primary"
                                id="import-submit-button"
                            >
                                <i class="fas fa-file-import mr-1"></i>
                                <?= h(t('pps', 'upload_and_import')); ?>
                            </button>

                        </div>

                    </form>

                </div>

            </div>

        </div>

    </div>

</div>

<input type="hidden" id="pps-msg-no-file-selected" value="<?php echo h(t('pps', 'no_file_selected')); ?>">
<input type="hidden" id="pps-msg-file-required-title" value="<?php echo h(t('pps', 'file_required_title')); ?>">
<input type="hidden" id="pps-msg-file-required-message" value="<?php echo h(t('pps', 'file_required_message')); ?>">
<input type="hidden" id="pps-msg-invalid-file-title" value="<?php echo h(t('pps', 'invalid_file_title')); ?>">
<input type="hidden" id="pps-msg-invalid-xlsx-message" value="<?php echo h(t('pps', 'invalid_xlsx_message')); ?>">
<input type="hidden" id="pps-msg-uploading" value="<?php echo h(t('pps', 'uploading')); ?>">

<script>
document.addEventListener('DOMContentLoaded', function () {

    const fileInput = document.getElementById('pps_file');
    const fileLabel = document.querySelector('.custom-file-label');
    const importForm = document.getElementById('pps-import-form');
    const submitButton = document.getElementById('import-submit-button');
    const noFileSelected = document.getElementById('pps-msg-no-file-selected').value;
    const fileRequiredTitle = document.getElementById('pps-msg-file-required-title').value;
    const fileRequiredMessage = document.getElementById('pps-msg-file-required-message').value;
    const invalidFileTitle = document.getElementById('pps-msg-invalid-file-title').value;
    const invalidXlsxMessage = document.getElementById('pps-msg-invalid-xlsx-message').value;
    const uploadingText = document.getElementById('pps-msg-uploading').value;

    fileInput.addEventListener('change', function () {

        if (fileInput.files.length === 0) {
            fileLabel.textContent = noFileSelected;
            return;
        }

        fileLabel.textContent = fileInput.files[0].name;
    });

    importForm.addEventListener('submit', function (event) {

        if (fileInput.files.length === 0) {
            event.preventDefault();

            Swal.fire({
                icon: 'warning',
                title: fileRequiredTitle,
                html: fileRequiredMessage
            });

            return;
        }

        const file = fileInput.files[0];
        const filename = file.name.toLowerCase();

        if (!filename.endsWith('.xlsx')) {
            event.preventDefault();

            Swal.fire({
                icon: 'error',
                title: invalidFileTitle,
                html: invalidXlsxMessage
            });

            fileInput.value = '';
            fileLabel.textContent = noFileSelected;

            return;
        }

        submitButton.disabled = true;

        submitButton.innerHTML =
            '<span class="spinner-border spinner-border-sm mr-2" ' +
            'role="status" aria-hidden="true"></span>' +
            uploadingText;
    });

});
</script>

<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>