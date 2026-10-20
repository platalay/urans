<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['inspector', 'liaison', 'neighboring', 'international', 'executive', 'admin', 'superuser']);

$page_title = t('data_correction_message', 'page_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js'),
];

$current_role = (string) ($session->role ?? '');
$can_submit = in_array($current_role, ['inspector', 'liaison', 'neighboring', 'international', 'executive'], true);
$can_manage = in_array($current_role, ['admin', 'superuser'], true);
$attachments_available = DataCorrectionAttachmentService::isAvailable($database);
$attachment_limits = DataCorrectionAttachmentService::uploadLimits();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('data_correction_message', 'page_title')); ?></h1>
            <p class="mb-0 text-muted"><?php echo h(t('data_correction_message', 'page_subtitle')); ?></p>
        </div>
        <?php if ($can_submit) { ?>
            <button type="button" class="btn btn-primary btn-sm shadow-sm" id="btnOpenCreateMessageModal">
                <i class="fas fa-plus fa-sm text-white-50"></i>
                <?php echo h(t('data_correction_message', 'add_message')); ?>
            </button>
        <?php } ?>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('data_correction_message', 'filter')); ?></h6>
        </div>
        <div class="card-body">
            <form id="dcmFilterForm" class="mb-0" onsubmit="return false;">
                <div class="form-row">
                    <div class="form-group col-md-3">
                        <label for="filterStatus"><?php echo h(t('data_correction_message', 'status')); ?></label>
                        <select id="filterStatus" class="form-control form-control-sm">
                            <option value=""><?php echo h(t('data_correction_message', 'all_status')); ?></option>
                            <option value="NEW">NEW</option>
                            <option value="IN_PROGRESS">IN_PROGRESS</option>
                            <option value="RESOLVED">RESOLVED</option>
                            <option value="REJECTED">REJECTED</option>
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="filterDataType"><?php echo h(t('data_correction_message', 'data_type')); ?></label>
                        <input type="text" id="filterDataType" class="form-control form-control-sm" placeholder="<?php echo h(t('data_correction_message', 'data_type_placeholder')); ?>">
                    </div>
                    <div class="form-group col-md-4">
                        <label for="filterKeyword"><?php echo h(t('data_correction_message', 'keyword')); ?></label>
                        <input type="text" id="filterKeyword" class="form-control form-control-sm" placeholder="<?php echo h(t('data_correction_message', 'keyword_placeholder')); ?>">
                    </div>
                    <div class="form-group col-md-2 d-flex align-items-end">
                        <button type="button" id="btnFilter" class="btn btn-primary btn-sm mr-2 w-50"><?php echo h(t('data_correction_message', 'filter')); ?></button>
                        <button type="button" id="btnReset" class="btn btn-light btn-sm border w-50"><?php echo h(t('data_correction_message', 'reset')); ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('data_correction_message', 'page_title')); ?></h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="dcmTable" data-internal-id-column="0" data-actions-column="8" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th><?php echo h(t('data_correction_message', 'id')); ?></th>
                            <th><?php echo h(t('data_correction_message', 'subject')); ?></th>
                            <th><?php echo h(t('data_correction_message', 'data_type')); ?></th>
                            <th><?php echo h(t('data_correction_message', 'reference_or_url')); ?></th>
                            <th><?php echo h(t('data_correction_message', 'sender')); ?></th>
                            <th><?php echo h(t('data_correction_message', 'status')); ?></th>
                            <th><?php echo h(t('data_correction_message', 'created_at')); ?></th>
                            <th><?php echo h(t('data_correction_message', 'updated_at')); ?></th>
                            <th><?php echo h(t('data_correction_message', 'actions')); ?></th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    <form id="dcmCsrfHolder" class="d-none">
        <?php echo csrf_field(); ?>
    </form>

</div>

<?php if ($can_submit) { ?>
<div class="modal fade" id="dcmCreateModal" tabindex="-1" role="dialog" aria-labelledby="dcmCreateModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <form id="dcmCreateForm" method="post" enctype="multipart/form-data" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="dcmCreateModalLabel"><?php echo h(t('data_correction_message', 'add_message')); ?></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="dcmCreateErrorBox" class="alert alert-danger d-none"></div>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="create">

                    <div class="form-row">
                        <div class="form-group col-md-12">
                            <label for="subject"><?php echo h(t('data_correction_message', 'subject')); ?> <span class="text-danger">*</span></label>
                            <input type="text" name="subject" id="subject" class="form-control" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-12">
                            <label for="categoryCode"><?php echo h(t('data_correction_message', 'category')); ?> <span class="text-danger">*</span></label>
                            <select name="category_code" id="categoryCode" class="form-control" aria-describedby="categoryHelp" required>
                                <option value=""><?php echo h(t('data_correction_message', 'category_select')); ?></option>
                                <?php foreach (DataCorrectionCategory::CODES as $category_code) { ?>
                                <option value="<?php echo h($category_code); ?>"><?php echo h(DataCorrectionCategory::label($category_code)); ?></option>
                                <?php } ?>
                            </select>
                            <small id="categoryHelp" class="form-text text-muted"><?php echo h(t('data_correction_message', 'category_help')); ?></small>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="dataType"><?php echo h(t('data_correction_message', 'data_type')); ?> <span class="text-danger">*</span></label>
                            <input type="text" name="data_type" id="dataType" class="form-control" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="referenceValue"><?php echo h(t('data_correction_message', 'reference_or_url')); ?></label>
                            <input type="text" name="reference_value" id="referenceValue" class="form-control" placeholder="<?php echo h(t('data_correction_message', 'reference_placeholder')); ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-12">
                            <label for="currentDataDetail"><?php echo h(t('data_correction_message', 'current_data_detail')); ?> <span class="text-danger">*</span></label>
                            <textarea name="current_data_detail" id="currentDataDetail" class="form-control" rows="4" placeholder="<?php echo h(t('data_correction_message', 'current_data_detail_placeholder')); ?>" required></textarea>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-12">
                            <label for="requestedDataDetail"><?php echo h(t('data_correction_message', 'requested_data_detail')); ?></label>
                            <textarea name="requested_data_detail" id="requestedDataDetail" class="form-control" rows="4" placeholder="<?php echo h(t('data_correction_message', 'requested_data_detail_placeholder')); ?>"></textarea>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-12">
                            <label for="note"><?php echo h(t('data_correction_message', 'note')); ?></label>
                            <textarea name="note" id="note" class="form-control" rows="3" placeholder="<?php echo h(t('data_correction_message', 'note_placeholder')); ?>"></textarea>
                        </div>
                    </div>

                    <?php if ($attachments_available) { ?>
                    <div class="form-row">
                        <div class="form-group col-md-12 mb-0">
                            <label for="evidenceFiles"><?php echo h(t('data_correction_message', 'evidence_files')); ?></label>
                            <input type="file" name="evidence_files[]" id="evidenceFiles" class="form-control-file" accept=".pdf,.jpg,.jpeg,.png" multiple>
                            <small class="form-text text-muted"><?php echo h(t('data_correction_message', 'evidence_files_help')); ?></small>
                            <small class="form-text text-muted"><?php echo h(sprintf(t('data_correction_message', 'evidence_upload_limits'), $attachment_limits['max_files'], $attachment_limits['max_post_bytes'] > 0 ? (string)floor($attachment_limits['max_post_bytes'] / 1048576) : '-')); ?></small>
                        </div>
                    </div>
                    <?php } else { ?>
                    <p class="text-muted mb-0" role="status"><?php echo h(t('data_correction_message', 'evidence_unavailable')); ?></p>
                    <?php } ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><?php echo h(t('data_correction_message', 'cancel')); ?></button>
                    <button type="submit" id="dcmCreateSaveBtn" class="btn btn-primary">
                        <span class="btn-label"><?php echo h(t('data_correction_message', 'save')); ?></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php } ?>

<div class="modal fade" id="dcmDetailModal" tabindex="-1" role="dialog" aria-labelledby="dcmDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <form id="dcmManageForm" method="post" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="dcmDetailModalLabel"><?php echo h(t('data_correction_message', 'message_detail')); ?></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="dcmManageErrorBox" class="alert alert-danger d-none"></div>

                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="admin_update">
                    <input type="hidden" name="id" id="manageMessageId" value="">

                    <div class="row mb-2">
                        <div class="col-md-6"><strong><?php echo h(t('data_correction_message', 'subject')); ?>:</strong> <span id="viewSubject">-</span></div>
                        <div class="col-md-3"><strong><?php echo h(t('data_correction_message', 'sender')); ?>:</strong> <span id="viewSender">-</span></div>
                        <div class="col-md-3"><strong><?php echo h(t('data_correction_message', 'created_at')); ?>:</strong> <span id="viewCreatedAt">-</span></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-4"><strong><?php echo h(t('data_correction_message', 'data_type')); ?>:</strong> <span id="viewDataType">-</span></div>
                        <div class="col-md-4"><strong><?php echo h(t('data_correction_message', 'reference_or_url')); ?>:</strong> <span id="viewReference">-</span></div>
                        <div class="col-md-4"><strong><?php echo h(t('data_correction_message', 'status')); ?>:</strong> <span id="viewStatus">-</span></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-12">
                            <strong><?php echo h(t('data_correction_message', 'category')); ?>:</strong> <span id="viewCategory">-</span>
                            <small class="d-block text-muted"><?php echo h(t('data_correction_message', 'category_help')); ?></small>
                        </div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-12"><strong><?php echo h(t('data_correction_message', 'current_data_detail')); ?>:</strong><div class="border rounded p-2 mt-1" id="viewCurrentData">-</div></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-12"><strong><?php echo h(t('data_correction_message', 'requested_data_detail')); ?>:</strong><div class="border rounded p-2 mt-1" id="viewRequestedData">-</div></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-12"><strong><?php echo h(t('data_correction_message', 'note')); ?>:</strong><div class="border rounded p-2 mt-1" id="viewNote">-</div></div>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-12">
                            <strong><?php echo h(t('data_correction_message', 'evidence_files')); ?>:</strong>
                            <div class="mt-1" id="viewEvidenceFiles">-</div>
                        </div>
                    </div>

                    <hr>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="manageStatus"><?php echo h(t('data_correction_message', 'status')); ?></label>
                            <select name="status" id="manageStatus" class="form-control">
                                <option value="NEW">NEW</option>
                                <option value="IN_PROGRESS">IN_PROGRESS</option>
                                <option value="RESOLVED">RESOLVED</option>
                                <option value="REJECTED">REJECTED</option>
                            </select>
                        </div>
                        <div class="form-group col-md-8">
                            <label for="adminReply"><?php echo h(t('data_correction_message', 'admin_reply')); ?></label>
                            <textarea name="admin_reply" id="adminReply" class="form-control" rows="4" placeholder="<?php echo h(t('data_correction_message', 'admin_reply_placeholder')); ?>"></textarea>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6"><strong><?php echo h(t('data_correction_message', 'last_responded_by')); ?>:</strong> <span id="viewRespondedBy">-</span></div>
                        <div class="col-md-6"><strong><?php echo h(t('data_correction_message', 'last_responded_at')); ?>:</strong> <span id="viewRespondedAt">-</span></div>
                    </div>

                    <div class="row mt-2">
                        <div class="col-md-12"><strong><?php echo h(t('data_correction_message', 'latest_reply')); ?>:</strong><div class="border rounded p-2 mt-1" id="viewAdminReply">-</div></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><?php echo h(t('data_correction_message', 'close')); ?></button>
                    <?php if ($can_manage) { ?>
                        <button type="submit" id="dcmManageSaveBtn" class="btn btn-primary">
                            <span class="btn-label"><?php echo h(t('data_correction_message', 'save')); ?></span>
                        </button>
                    <?php } ?>
                </div>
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
    const canSubmit = <?php echo $can_submit ? 'true' : 'false'; ?>;
    const canManage = <?php echo $can_manage ? 'true' : 'false'; ?>;

    const $csrfInput = $('#dcmCsrfHolder').find('input[type="hidden"]');
    const csrfName = $csrfInput.attr('name');
    const csrfValue = $csrfInput.val();

    function fallbackText(value) {
        const text = String(value || '').trim();
        return text === '' ? '-' : text;
    }

    function setHtmlSafe($el, value) {
        $el.text(fallbackText(value));
    }

    const table = $.fn.dataTable.isDataTable('#dcmTable')
        ? $('#dcmTable').DataTable()
        : UransDataTables.create('#dcmTable', {
            processing: true,
            serverSide: true,
            searching: false,
            order: [[0, 'desc']],
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            ajax: {
                url: "<?php echo url_for('/data_correction_message/datatables.php'); ?>",
                type: 'POST',
                data: function (d) {
                    d.status = $('#filterStatus').val();
                    d.data_type = $('#filterDataType').val();
                    d.search = d.search || {};
                    d.search.value = $('#filterKeyword').val();
                },
                error: function () {
                    Swal.fire({
                        icon: 'error',
                        title: <?php echo json_encode(t('data_correction_message', 'load_failed')); ?>
                    });
                }
            },
            columns: [
                { data: 'id' },
                { data: 'subject' },
                { data: 'data_type' },
                { data: 'reference_value' },
                { data: 'sender_name' },
                { data: 'status' },
                { data: 'created_at' },
                { data: 'updated_at' },
                { data: 'actions', orderable: false, searchable: false }
            ],
            language: {
                search: "<?php echo t('datatable', 'search'); ?>",
                lengthMenu: "<?php echo t('datatable', 'length_menu'); ?>",
                info: "<?php echo t('datatable', 'info'); ?>",
                infoEmpty: "<?php echo t('datatable', 'info_empty'); ?>",
                zeroRecords: "<?php echo t('datatable', 'zero_records'); ?>",
                paginate: {
                    first: "<?php echo t('datatable', 'first'); ?>",
                    last: "<?php echo t('datatable', 'last'); ?>",
                    next: "<?php echo t('datatable', 'next'); ?>",
                    previous: "<?php echo t('datatable', 'previous'); ?>"
                }
            }
        });

    $('#btnFilter').on('click', function () {
        table.ajax.reload(null, false);
    });

    $('#btnReset').on('click', function () {
        $('#filterStatus').val('');
        $('#filterDataType').val('');
        $('#filterKeyword').val('');
        table.ajax.reload(null, false);
    });

    $('#filterKeyword').on('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            table.ajax.reload(null, false);
        }
    });

    if (canSubmit) {
        function setCreateLoading(isLoading) {
            const $btn = $('#dcmCreateSaveBtn');

            if (isLoading) {
                $btn.prop('disabled', true);
                $btn.find('.btn-label').text(<?php echo json_encode(t('data_correction_message', 'save')); ?> + '...');
                return;
            }

            $btn.prop('disabled', false);
            $btn.find('.btn-label').text(<?php echo json_encode(t('data_correction_message', 'save')); ?>);
        }

        function showCreateError(message) {
            $('#dcmCreateErrorBox').removeClass('d-none').text(message);
        }

        $('#btnOpenCreateMessageModal').on('click', function () {
            $('#dcmCreateForm')[0].reset();
            $('#dcmCreateErrorBox').addClass('d-none').text('');
            $('#dcmCreateModal').modal('show');
        });

        $('#dcmCreateForm').on('submit', function (event) {
            event.preventDefault();
            $('#dcmCreateErrorBox').addClass('d-none').text('');
            if (!this.reportValidity()) {
                return;
            }

            const evidenceInput = document.getElementById('evidenceFiles');
            const evidenceFiles = Array.from(evidenceInput ? evidenceInput.files : []);
            const uploadLimits = <?php echo json_encode($attachment_limits); ?>;
            if (evidenceFiles.length > uploadLimits.max_files) {
                showCreateError(<?php echo json_encode(t('data_correction_message', 'evidence_request_limit')); ?>);
                return;
            }
            if (evidenceFiles.some(function (file) { return file.size <= 0 || file.size > 10 * 1024 * 1024; })) {
                showCreateError(<?php echo json_encode(t('data_correction_message', 'evidence_invalid_size')); ?>);
                return;
            }
            if (evidenceFiles.some(function (file) { return !/\.(pdf|jpe?g|png)$/i.test(file.name); })) {
                showCreateError(<?php echo json_encode(t('data_correction_message', 'evidence_invalid_file')); ?>);
                return;
            }

            setCreateLoading(true);
            const formData = new FormData(this);
            formData.set('evidence_file_count', String(evidenceFiles.length));
            if (uploadLimits.max_post_bytes > 0 && evidenceFiles.reduce(function (total, file) { return total + file.size; }, 0) >= uploadLimits.max_post_bytes) {
                showCreateError(<?php echo json_encode(t('data_correction_message', 'evidence_request_limit')); ?>);
                setCreateLoading(false);
                return;
            }

            $.ajax({
                url: "<?php echo url_for('/data_correction_message/process.php'); ?>",
                method: 'POST',
                dataType: 'json',
                data: formData,
                processData: false,
                contentType: false,
                success: function (response) {
                    if (response && response.success) {
                        $('#dcmCreateModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: response.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        table.ajax.reload(null, false);
                        return;
                    }

                    showCreateError((response && response.message)
                        ? response.message
                        : <?php echo json_encode(t('data_correction_message', 'save_failed')); ?>);
                },
                error: function (xhr) {
                    let message = <?php echo json_encode(t('data_correction_message', 'save_failed')); ?>;

                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }

                    showCreateError(message);
                },
                complete: function () {
                    setCreateLoading(false);
                }
            });
        });
    }

    function setManageLoading(isLoading) {
        const $btn = $('#dcmManageSaveBtn');

        if ($btn.length === 0) {
            return;
        }

        if (isLoading) {
            $btn.prop('disabled', true);
            $btn.find('.btn-label').text(<?php echo json_encode(t('data_correction_message', 'save')); ?> + '...');
            return;
        }

        $btn.prop('disabled', false);
        $btn.find('.btn-label').text(<?php echo json_encode(t('data_correction_message', 'save')); ?>);
    }

    function showManageError(message) {
        $('#dcmManageErrorBox').removeClass('d-none').text(message);
    }

    function loadMessageDetail(id) {
        const payload = {
            action: 'fetch',
            id: id
        };
        payload[csrfName] = csrfValue;

        $.ajax({
            url: "<?php echo url_for('/data_correction_message/process.php'); ?>",
            method: 'POST',
            dataType: 'json',
            data: payload,
            success: function (response) {
                if (!(response && response.success && response.data)) {
                    Swal.fire({
                        icon: 'warning',
                        title: (response && response.message)
                            ? response.message
                            : <?php echo json_encode(t('data_correction_message', 'record_not_found')); ?>
                    });
                    return;
                }

                const data = response.data;

                $('#manageMessageId').val(String(data.id || ''));
                setHtmlSafe($('#viewSubject'), data.subject);
                setHtmlSafe($('#viewCategory'), data.category_label);
                setHtmlSafe($('#viewSender'), data.sender_name);
                setHtmlSafe($('#viewCreatedAt'), data.created_at);
                setHtmlSafe($('#viewDataType'), data.data_type);
                setHtmlSafe($('#viewReference'), data.reference_value);
                setHtmlSafe($('#viewStatus'), data.status);
                setHtmlSafe($('#viewCurrentData'), data.current_data_detail);
                setHtmlSafe($('#viewRequestedData'), data.requested_data_detail);
                setHtmlSafe($('#viewNote'), data.note);
                const $evidence = $('#viewEvidenceFiles').empty();
                if (Array.isArray(data.attachments) && data.attachments.length > 0) {
                    data.attachments.forEach(function (attachment) {
                        const $item = $('<div class="d-flex flex-wrap align-items-center mb-1"></div>');
                        const $name = $('<span class="mr-2"></span>').text(String(attachment.original_file_name || ''));
                        const $preview = $('<a class="btn btn-sm btn-outline-primary mr-1" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"></a>')
                            .attr('href', attachment.preview_url)
                            .attr('aria-label', <?php echo json_encode(t('data_correction_message', 'evidence_preview')); ?>)
                            .attr('title', <?php echo json_encode(t('data_correction_message', 'evidence_preview')); ?>)
                            .append('<i class="fas fa-eye" aria-hidden="true"></i>');
                        const $download = $('<a class="btn btn-sm btn-outline-secondary"></a>')
                            .attr('href', attachment.download_url)
                            .attr('aria-label', <?php echo json_encode(t('data_correction_message', 'evidence_download')); ?>)
                            .attr('title', <?php echo json_encode(t('data_correction_message', 'evidence_download')); ?>)
                            .append('<i class="fas fa-download" aria-hidden="true"></i>');
                        $item.append($name, $preview, $download);
                        $evidence.append($item);
                    });
                } else {
                    $evidence.text(data.attachments_available === false
                        ? <?php echo json_encode(t('data_correction_message', 'evidence_unavailable')); ?>
                        : '-');
                }
                setHtmlSafe($('#viewRespondedBy'), data.responded_by_name);
                setHtmlSafe($('#viewRespondedAt'), data.responded_at);
                setHtmlSafe($('#viewAdminReply'), data.admin_reply);

                $('#manageStatus').val(String(data.status || 'NEW'));
                $('#adminReply').val(String(data.admin_reply || ''));
                $('#dcmManageErrorBox').addClass('d-none').text('');

                if (!canManage) {
                    $('#manageStatus').prop('disabled', true);
                    $('#adminReply').prop('readonly', true);
                } else {
                    $('#manageStatus').prop('disabled', false);
                    $('#adminReply').prop('readonly', false);
                }

                $('#dcmDetailModal').modal('show');
            },
            error: function (xhr) {
                let message = <?php echo json_encode(t('data_correction_message', 'load_failed')); ?>;

                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }

                Swal.fire({
                    icon: 'error',
                    title: message
                });
            }
        });
    }

    $(document).on('click', '.js-view-dcm', function (event) {
        event.preventDefault();

        const id = parseInt($(this).data('id'), 10) || 0;
        if (id <= 0) {
            return;
        }

        loadMessageDetail(id);
    });

    if (canManage) {
        $('#dcmManageForm').on('submit', function (event) {
            event.preventDefault();

            $('#dcmManageErrorBox').addClass('d-none').text('');
            setManageLoading(true);

            $.ajax({
                url: "<?php echo url_for('/data_correction_message/process.php'); ?>",
                method: 'POST',
                dataType: 'json',
                data: $('#dcmManageForm').serialize(),
                success: function (response) {
                    if (response && response.success) {
                        $('#dcmDetailModal').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: response.message,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        table.ajax.reload(null, false);
                        return;
                    }

                    showManageError((response && response.message)
                        ? response.message
                        : <?php echo json_encode(t('data_correction_message', 'update_failed')); ?>);
                },
                error: function (xhr) {
                    let message = <?php echo json_encode(t('data_correction_message', 'update_failed')); ?>;

                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }

                    showManageError(message);
                },
                complete: function () {
                    setManageLoading(false);
                }
            });
        });
    }
});
</script>
