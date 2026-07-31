<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['superuser', 'admin']);

$page_title = t('ref_person', 'add_person');
$show_top_search = false;
$show_notifications = true;

$extra_js = [
    url_for('/assets/sweetalert2/sweetalert2.all.min.js'),
];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('ref_person', 'add_person')); ?></h1>
            <p class="mb-0 text-muted"><?php echo h(t('ref_person', 'page_subtitle')); ?></p>
        </div>
        <a href="<?php echo url_for('/ref_person/index.php'); ?>" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left mr-1"></i><?php echo h(t('ref_person', 'back_to_list')); ?>
        </a>
    </div>

    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb bg-white shadow-sm py-2 px-3">
            <li class="breadcrumb-item"><a href="<?php echo url_for('/index.php'); ?>"><?php echo h(t('ref_person', 'breadcrumb_home')); ?></a></li>
            <li class="breadcrumb-item"><a href="<?php echo url_for('/ref_person/index.php'); ?>"><?php echo h(t('ref_person', 'page_title')); ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?php echo h(t('ref_person', 'add_person')); ?></li>
        </ol>
    </nav>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('ref_person', 'add_person')); ?></h6>
        </div>
        <div class="card-body">
            <div id="formErrorBox" class="alert alert-danger d-none"></div>

            <form id="createRefPersonForm" method="post" novalidate>
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="create">

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="personType"><?php echo h(t('ref_person', 'person_type')); ?></label>
                        <select name="person_type" id="personType" class="form-control" required>
                            <option value="OFFICER"><?php echo h(t('ref_person', 'officer')); ?></option>
                            <option value="OPERATOR"><?php echo h(t('ref_person', 'operator')); ?></option>
                        </select>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="fullName"><?php echo h(t('ref_person', 'full_name')); ?></label>
                        <input type="text" name="full_name" id="fullName" class="form-control" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="organizationName"><?php echo h(t('ref_person', 'organization_name')); ?></label>
                        <input type="text" name="organization_name" id="organizationName" class="form-control">
                    </div>
                    <div class="form-group col-md-6">
                        <label for="phoneNumber"><?php echo h(t('ref_person', 'phone_number')); ?></label>
                        <input type="text" name="phone_number" id="phoneNumber" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label for="remark"><?php echo h(t('ref_person', 'remark')); ?></label>
                    <textarea name="remark" id="remark" rows="3" class="form-control"></textarea>
                </div>

                <button type="submit" id="saveBtn" class="btn btn-primary">
                    <span class="btn-label"><?php echo h(t('ref_person', 'save')); ?></span>
                </button>
                <a href="<?php echo url_for('/ref_person/index.php'); ?>" class="btn btn-secondary"><?php echo h(t('ref_person', 'cancel')); ?></a>
            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(document).ready(function () {
    const $form = $('#createRefPersonForm');
    const $saveBtn = $('#saveBtn');
    const $errorBox = $('#formErrorBox');

    function setLoading(isLoading) {
        if (isLoading) {
            $saveBtn.prop('disabled', true);
            $saveBtn.find('.btn-label').text(<?php echo json_encode(t('ref_person', 'save')); ?> + '...');
            return;
        }

        $saveBtn.prop('disabled', false);
        $saveBtn.find('.btn-label').text(<?php echo json_encode(t('ref_person', 'save')); ?>);
    }

    function showError(message) {
        $errorBox.removeClass('d-none').text(message);
    }

    function hideError() {
        $errorBox.addClass('d-none').text('');
    }

    $form.on('submit', function (event) {
        event.preventDefault();

        hideError();
        setLoading(true);

        $.ajax({
            url: <?php echo json_encode(url_for('/ref_person/process.php')); ?>,
            method: 'POST',
            dataType: 'json',
            data: $form.serialize(),
            success: function (response) {
                if (response && response.success) {
                    Swal.fire({
                        icon: 'success',
                        title: response.message || <?php echo json_encode(t('ref_person', 'create_success')); ?>,
                        confirmButtonText: <?php echo json_encode(t('common', 'close')); ?>
                    }).then(function () {
                        window.location.href = <?php echo json_encode(url_for('/ref_person/index.php')); ?>;
                    });
                    return;
                }

                showError((response && response.message)
                    ? response.message
                    : <?php echo json_encode(t('ref_person', 'save_failed')); ?>);
            },
            error: function (xhr) {
                let message = <?php echo json_encode(t('ref_person', 'save_failed')); ?>;

                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }

                showError(message);
            },
            complete: function () {
                setLoading(false);
            }
        });
    });
});
</script>
