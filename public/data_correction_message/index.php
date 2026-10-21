<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(DataCorrectionRecipient::ROLES);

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
$can_submit = in_array($current_role, DataCorrectionRecipient::ROLES, true);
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
                        <div class="form-group col-md-12">
                            <label for="recipientRole"><?php echo h(t('data_correction_message', 'recipient_role')); ?> <span class="text-danger">*</span></label>
                            <select name="recipient_role" id="recipientRole" class="form-control" required>
                                <option value=""><?php echo h(t('data_correction_message', 'recipient_select')); ?></option>
                                <?php foreach (DataCorrectionRecipient::options($current_role) as $recipient_role) { ?>
                                <option value="<?php echo h($recipient_role); ?>"><?php echo h(DataCorrectionRecipient::label($recipient_role)); ?></option>
                                <?php } ?>
                            </select>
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
                            <ul id="evidenceFileSelection" class="list-unstyled d-flex flex-wrap mt-2 mb-0" aria-live="polite"></ul>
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
            <form id="dcmManageForm" method="post" enctype="multipart/form-data" novalidate>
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
                        <div class="col-md-12"><strong><?php echo h(t('data_correction_message', 'recipient_role')); ?>:</strong> <span id="viewRecipient">-</span></div>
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
                            <label for="adminReply"><?php echo h(t('data_correction_message', 'recipient_reply')); ?></label>
                            <textarea name="admin_reply" id="adminReply" class="form-control" rows="4" placeholder="<?php echo h(t('data_correction_message', 'admin_reply_placeholder')); ?>"></textarea>
                        </div>
                    </div>

                    <div id="replyUploadGroup" class="d-none">
                        <?php if ($attachments_available) { ?>
                        <div class="form-group">
                            <label for="replyFiles"><?php echo h(t('data_correction_message', 'reply_files')); ?></label>
                            <input type="file" name="reply_files[]" id="replyFiles" class="form-control-file" accept=".pdf,.jpg,.jpeg,.png" multiple disabled>
                            <ul id="replyFileSelection" class="list-unstyled d-flex flex-wrap mt-2 mb-0" aria-live="polite"></ul>
                            <small class="form-text text-muted"><?php echo h(t('data_correction_message', 'evidence_files_help')); ?></small>
                            <small class="form-text text-muted"><?php echo h(sprintf(t('data_correction_message', 'evidence_upload_limits'), $attachment_limits['max_files'], $attachment_limits['max_post_bytes'] > 0 ? (string)floor($attachment_limits['max_post_bytes'] / 1048576) : '-')); ?></small>
                        </div>
                        <?php } else { ?>
                        <p class="text-muted" role="status"><?php echo h(t('data_correction_message', 'evidence_unavailable')); ?></p>
                        <?php } ?>
                    </div>
                    <div class="row mb-2">
                        <div class="col-md-12">
                            <strong><?php echo h(t('data_correction_message', 'reply_files')); ?>:</strong>
                            <div class="mt-1" id="viewReplyFiles">-</div>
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
                        <button type="submit" id="dcmManageSaveBtn" class="btn btn-primary d-none">
                            <span class="btn-label"><?php echo h(t('data_correction_message', 'save')); ?></span>
                        </button>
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
    let canManage = false;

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

    function validateAttachmentSelection(files, showError) {
        const limits = <?php echo json_encode($attachment_limits); ?>;
        if (files.length > limits.max_files
            || (limits.max_post_bytes > 0 && files.reduce(function (total, file) { return total + file.size; }, 0) >= limits.max_post_bytes)) {
            showError(<?php echo json_encode(t('data_correction_message', 'evidence_request_limit')); ?>);
            return false;
        }
        if (files.some(function (file) { return file.size <= 0 || file.size > 10 * 1024 * 1024; })) {
            showError(<?php echo json_encode(t('data_correction_message', 'evidence_invalid_size')); ?>);
            return false;
        }
        if (files.some(function (file) { return !/\.(pdf|jpe?g|png)$/i.test(file.name); })) {
            showError(<?php echo json_encode(t('data_correction_message', 'evidence_invalid_file')); ?>);
            return false;
        }
        return true;
    }

    const attachmentSelections = {};

    function setupAttachmentSelection(inputId, listId, modalId, showError) {
        const input = document.getElementById(inputId);
        if (!input) {
            return;
        }
        const $list = $('#' + listId);
        let entries = [];

        function render() {
            $list.empty();
            entries.forEach(function (entry) {
                const $item = $('<li class="border rounded p-2 mr-2 mb-2 position-relative bg-white"></li>').css('width', '140px');
                const $remove = $('<button type="button" class="btn btn-sm btn-light border position-absolute"></button>')
                    .css({ top: '2px', right: '2px', zIndex: 1 })
                    .attr('aria-label', <?php echo json_encode(t('data_correction_message', 'evidence_remove')); ?> + ': ' + entry.file.name)
                    .attr('title', <?php echo json_encode(t('data_correction_message', 'evidence_remove')); ?>)
                    .html('<span aria-hidden="true">&times;</span>')
                    .on('click', function () {
                        if (entry.url) {
                            URL.revokeObjectURL(entry.url);
                        }
                        entries = entries.filter(function (selected) { return selected !== entry; });
                        render();
                    });
                const $preview = $('<div class="d-flex align-items-center justify-content-center mb-2"></div>').css('height', '88px');
                if (entry.url) {
                    $preview.append($('<img class="mw-100" />')
                        .attr({ src: entry.url, alt: entry.file.name })
                        .css({ height: '88px', objectFit: 'contain' }));
                } else {
                    $preview.append('<i class="fas fa-file-pdf fa-3x text-danger" aria-hidden="true"></i><span class="sr-only">PDF</span>');
                }
                $item.append($remove, $preview, $('<div class="small text-break"></div>').text(entry.file.name));
                $list.append($item);
            });
        }

        function reset() {
            entries.forEach(function (entry) {
                if (entry.url) {
                    URL.revokeObjectURL(entry.url);
                }
            });
            entries = [];
            input.value = '';
            render();
        }

        attachmentSelections[inputId] = {
            files: function () { return entries.map(function (entry) { return entry.file; }); },
            reset: reset
        };
        $(input).on('change', function () {
            const added = Array.from(input.files || []);
            input.value = '';
            if (added.length === 0 || !validateAttachmentSelection(attachmentSelections[inputId].files().concat(added), showError)) {
                return;
            }
            added.forEach(function (file) {
                entries.push({
                    file: file,
                    url: /\.(jpe?g|png)$/i.test(file.name) ? URL.createObjectURL(file) : null
                });
            });
            render();
        });
        $(input.form).on('reset', reset);
        $('#' + modalId).on('hidden.bs.modal', reset);
        $(window).on('pagehide', reset);
    }

    setupAttachmentSelection('replyFiles', 'replyFileSelection', 'dcmDetailModal', showManageError);

    function attachmentFormData(form, inputId, countField, showError) {
        const input = document.getElementById(inputId);
        const selection = attachmentSelections[inputId];
        const files = input && !input.disabled && selection ? selection.files() : [];
        if (!validateAttachmentSelection(files, showError)) {
            return null;
        }
        const formData = new FormData(form);
        if (input) {
            formData.delete(input.name);
            files.forEach(function (file) { formData.append(input.name, file, file.name); });
        }
        formData.set(countField, String(files.length));
        return formData;
    }

    function renderAttachments($container, attachments, available) {
        $container.empty();
        if (!Array.isArray(attachments) || attachments.length === 0) {
            $container.text(available === false
                ? <?php echo json_encode(t('data_correction_message', 'evidence_unavailable')); ?> : '-');
            return;
        }
        const $grid = $('<div class="d-grid"></div>').css({
            display: 'grid',
            gridTemplateColumns: 'repeat(auto-fill, minmax(min(140px, 100%), 1fr))',
            gap: '12px'
        });
        attachments.forEach(function (attachment) {
            const name = String(attachment.original_file_name || '');
            const $item = $('<div class="border rounded p-2 d-flex flex-column bg-white"></div>').css('minWidth', 0);
            const $name = $('<div class="small text-break my-2"></div>').text(name);
            const $preview = $('<a class="d-flex align-items-center justify-content-center border rounded bg-light" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"></a>')
                .css({ height: '112px', overflow: 'hidden' })
                .attr('href', attachment.preview_url)
                .attr('aria-label', <?php echo json_encode(t('data_correction_message', 'evidence_preview')); ?> + ': ' + name)
                .attr('title', <?php echo json_encode(t('data_correction_message', 'evidence_preview')); ?>);
            if (['image/jpeg', 'image/png'].includes(attachment.mime_type)) {
                $preview.append($('<img class="mw-100" />')
                    .attr({ src: attachment.preview_url, alt: name, referrerpolicy: 'no-referrer' })
                    .css({ height: '112px', objectFit: 'contain' }));
            } else {
                $preview.append('<i class="fas fa-file-pdf fa-3x text-danger" aria-hidden="true"></i><span class="sr-only">PDF</span>');
            }
            const $download = $('<a class="btn btn-sm btn-outline-secondary mt-auto align-self-start"></a>')
                .attr('href', attachment.download_url)
                .attr('aria-label', <?php echo json_encode(t('data_correction_message', 'evidence_download')); ?> + ': ' + name)
                .attr('title', <?php echo json_encode(t('data_correction_message', 'evidence_download')); ?>)
                .append('<i class="fas fa-download" aria-hidden="true"></i>');
            $grid.append($item.append($preview, $name, $download));
        });
        $container.append($grid);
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

        setupAttachmentSelection('evidenceFiles', 'evidenceFileSelection', 'dcmCreateModal', showCreateError);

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

            const formData = attachmentFormData(this, 'evidenceFiles', 'evidence_file_count', showCreateError);
            if (formData === null) {
                return;
            }
            setCreateLoading(true);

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
                setHtmlSafe($('#viewRecipient'), data.recipient_label);
                canManage = data.can_manage === true;
                $('#dcmManageSaveBtn').toggleClass('d-none', !canManage);
                setHtmlSafe($('#viewSender'), data.sender_name);
                setHtmlSafe($('#viewCreatedAt'), data.created_at);
                setHtmlSafe($('#viewDataType'), data.data_type);
                setHtmlSafe($('#viewReference'), data.reference_value);
                setHtmlSafe($('#viewStatus'), data.status);
                setHtmlSafe($('#viewCurrentData'), data.current_data_detail);
                setHtmlSafe($('#viewRequestedData'), data.requested_data_detail);
                setHtmlSafe($('#viewNote'), data.note);
                renderAttachments($('#viewEvidenceFiles'), data.attachments, data.attachments_available);
                renderAttachments($('#viewReplyFiles'), data.reply_attachments, data.attachments_available);
                $('#replyUploadGroup').toggleClass('d-none', !canManage);
                if (attachmentSelections.replyFiles) {
                    attachmentSelections.replyFiles.reset();
                }
                $('#replyFiles').prop('disabled', !canManage || data.attachments_available === false);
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

        $('#dcmManageForm').on('submit', function (event) {
            event.preventDefault();
            if (!canManage) {
                return;
            }

            $('#dcmManageErrorBox').addClass('d-none').text('');
            const formData = attachmentFormData(this, 'replyFiles', 'reply_file_count', showManageError);
            if (formData === null) {
                return;
            }
            setManageLoading(true);

            $.ajax({
                url: "<?php echo url_for('/data_correction_message/process.php'); ?>",
                method: 'POST',
                dataType: 'json',
                data: formData,
                processData: false,
                contentType: false,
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
});
</script>
