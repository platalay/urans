<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin']);

$page_title = t('ref_port', 'page_title');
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

$province_options = [];
$activity_type_options = [];
$filter_options_failed = false;

try {
    foreach (PortAuditPortRepository::connect()->getPortMasterRows() as $source_port) {
        $province = trim((string) ($source_port['province_name'] ?? ''));
        $activity_type = trim((string) ($source_port['port_type_name'] ?? ''));
        if ($province !== '' && !in_array($province, $province_options, true)) {
            $province_options[] = $province;
        }
        if ($activity_type !== '' && !in_array($activity_type, $activity_type_options, true)) {
            $activity_type_options[] = $activity_type;
        }
    }
    sort($province_options);
    sort($activity_type_options);
} catch (Throwable $exception) {
    $filter_options_failed = true;
    error_log('Ref port index filter options failed | ' . $exception->getMessage());
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('ref_port', 'page_title')); ?></h1>
            <p class="mb-0 text-muted"><?php echo h(t('ref_port', 'page_subtitle')); ?></p>
        </div>
    </div>

    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb bg-white shadow-sm py-2 px-3">
            <li class="breadcrumb-item"><a href="<?php echo url_for('/index.php'); ?>"><?php echo h(t('ref_port', 'breadcrumb_home')); ?></a></li>
            <li class="breadcrumb-item"><?php echo h(t('ref_port', 'breadcrumb_master_data')); ?></li>
            <li class="breadcrumb-item active" aria-current="page"><?php echo h(t('ref_port', 'page_title')); ?></li>
        </ol>
    </nav>

    <div class="row">
        <div class="col-md-6 mb-4">
            <div class="card shadow h-100">
                <div class="card-body">
                    <div class="text-primary font-weight-bold"><?php echo h(t('ref_port', 'summary_pipo_total')); ?></div>
                    <div class="h3" id="summaryPipoTotal">—</div>
                    <div><?php echo h(t('ref_port', 'summary_pipo_unmatched')); ?>: <strong id="summaryPipoUnmatched">—</strong></div>
                    <div><?php echo h(t('ref_port', 'summary_no_license')); ?>: <strong id="summaryPipoNoLicense">—</strong></div>
                </div>
            </div>
        </div>
        <div class="col-md-6 mb-4">
            <div class="card shadow h-100">
                <div class="card-body">
                    <div class="text-primary font-weight-bold"><?php echo h(t('ref_port', 'summary_urans_total')); ?></div>
                    <div class="h3" id="summaryUransTotal">—</div>
                    <div><?php echo h(t('ref_port', 'summary_urans_unmatched')); ?>: <strong id="summaryUransUnmatched">—</strong></div>
                    <div><?php echo h(t('ref_port', 'summary_no_license')); ?>: <strong id="summaryUransNoLicense">—</strong></div>
                </div>
            </div>
        </div>
    </div>
    <p class="text-muted small"><?php echo h(t('ref_port', 'summary_note')); ?></p>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('ref_port', 'filter')); ?></h6>
        </div>
        <div class="card-body">
            <?php if ($filter_options_failed) { ?>
                <div class="alert alert-danger"><?php echo h(t('ref_port', 'load_failed')); ?></div>
            <?php } ?>
            <form id="refPortFilterForm" class="mb-0" onsubmit="return false;">
                <div class="form-row">
                    <div class="form-group col-md-3">
                        <label for="filterStatus"><?php echo h(t('ref_port', 'status')); ?></label>
                        <select id="filterStatus" class="form-control form-control-sm">
                            <option value=""><?php echo h(t('ref_port', 'all_status')); ?></option>
                            <option value="using"><?php echo h(t('ref_port', 'source_using')); ?></option>
                            <option value="not using"><?php echo h(t('ref_port', 'source_not_using')); ?></option>
                            <option value="other"><?php echo h(t('ref_port', 'source_other')); ?></option>
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="filterProvince"><?php echo h(t('ref_port', 'province')); ?></label>
                        <select id="filterProvince" class="form-control form-control-sm">
                            <option value=""><?php echo h(t('ref_port', 'all_provinces')); ?></option>
                            <?php foreach ($province_options as $province) { ?>
                                <option value="<?php echo h((string) $province); ?>"><?php echo h((string) $province); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="filterActivityType"><?php echo h(t('ref_port', 'source_port_type')); ?></label>
                        <select id="filterActivityType" class="form-control form-control-sm">
                            <option value=""><?php echo h(t('ref_port', 'all_activity_types')); ?></option>
                            <?php foreach ($activity_type_options as $activity_type) { ?>
                                <option value="<?php echo h((string) $activity_type); ?>"><?php echo h((string) $activity_type); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="filterKeyword"><?php echo h(t('ref_port', 'keyword')); ?></label>
                        <input
                            type="text"
                            id="filterKeyword"
                            class="form-control form-control-sm"
                            placeholder="<?php echo h(t('ref_port', 'keyword_placeholder')); ?>"
                        >
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-3 d-flex align-items-end">
                        <button type="button" id="btnFilter" class="btn btn-primary btn-sm mr-2 w-50"><?php echo h(t('ref_port', 'filter')); ?></button>
                        <button type="button" id="btnReset" class="btn btn-light btn-sm border w-50"><?php echo h(t('ref_port', 'reset')); ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('ref_port', 'page_title')); ?></h6>
        </div>
        <div class="card-body">
            <p class="text-muted small"><?php echo h(t('ref_port', 'reference_fields_note')); ?></p>
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="refPortTable" data-internal-id-column="0" data-actions-column="9" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th><?php echo h(t('ref_port', 'id')); ?></th>
                            <th><?php echo h(t('ref_port', 'port_name_th')); ?></th>
                            <th><?php echo h(t('ref_port', 'license_no')); ?></th>
                            <th><?php echo h(t('ref_port', 'operator_name')); ?></th>
                            <th><?php echo h(t('ref_port', 'province')); ?></th>
                            <th><?php echo h(t('ref_port', 'source_port_type')); ?></th>
                            <th><?php echo h(t('ref_port', 'status')); ?></th>
                            <th><?php echo h(t('ref_port', 'updated_at')); ?></th>
                            <th><?php echo h(t('ref_port', 'urans_presence')); ?></th>
                            <th><?php echo h(t('ref_port', 'actions')); ?></th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    <form id="refPortCsrfHolder" class="d-none">
        <?php echo csrf_field(); ?>
    </form>

</div>

<div class="modal fade" id="refPortFormModal" tabindex="-1" role="dialog" aria-labelledby="refPortFormModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <form id="refPortForm" method="post" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="refPortFormModalLabel"><?php echo h(t('ref_port', 'add_port')); ?></h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div id="portFormErrorBox" class="alert alert-danger d-none"></div>
                    <div id="portFormWarningBox" class="alert alert-warning d-none" role="alert"></div>

                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" id="portFormAction" value="create_from_source">
                    <input type="hidden" name="id" id="portId" value="">
                    <input type="hidden" name="source_id" id="sourcePortId" value="">

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="portNameTh"><?php echo h(t('ref_port', 'port_name_th')); ?> <span class="text-danger">*</span></label>
                            <input type="text" name="port_name_th" id="portNameTh" class="form-control" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="portNameEn"><?php echo h(t('ref_port', 'port_name_en')); ?></label>
                            <input type="text" name="port_name_en" id="portNameEn" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="licenseNo"><?php echo h(t('ref_port', 'license_no')); ?></label>
                            <input type="text" name="license_no" id="licenseNo" class="form-control">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="pipoCenter"><?php echo h(t('ref_port', 'pipo_center')); ?></label>
                            <input type="text" name="pipo_center" id="pipoCenter" class="form-control">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="operatorName"><?php echo h(t('ref_port', 'operator_name')); ?></label>
                            <input type="text" name="operator_name" id="operatorName" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="phoneNumber"><?php echo h(t('ref_port', 'phone_number')); ?></label>
                            <input type="text" name="phone_number" id="phoneNumber" class="form-control">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="addressNo"><?php echo h(t('ref_port', 'address_no')); ?></label>
                            <input type="text" name="address_no" id="addressNo" class="form-control">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="villageNo"><?php echo h(t('ref_port', 'village_no')); ?></label>
                            <input type="text" name="village_no" id="villageNo" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="subdistrict"><?php echo h(t('ref_port', 'subdistrict')); ?></label>
                            <input type="text" name="subdistrict" id="subdistrict" class="form-control">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="district"><?php echo h(t('ref_port', 'district')); ?></label>
                            <input type="text" name="district" id="district" class="form-control">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="province"><?php echo h(t('ref_port', 'province')); ?></label>
                            <input type="text" name="province" id="province" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="postalCode"><?php echo h(t('ref_port', 'postal_code')); ?></label>
                            <input type="text" name="postal_code" id="postalCode" class="form-control">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="portActivityType"><?php echo h(t('ref_port', 'port_activity_type')); ?></label>
                            <input type="text" name="port_activity_type" id="portActivityType" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal"><?php echo h(t('ref_port', 'cancel')); ?></button>
                    <button type="submit" id="portSaveBtn" class="btn btn-primary">
                        <span class="btn-label"><?php echo h(t('ref_port', 'save')); ?></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="refPortViewModal" tabindex="-1" role="dialog" aria-labelledby="refPortViewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="refPortViewModalLabel"><?php echo h(t('ref_port', 'view_port')); ?></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'port_name_th')); ?>:</strong> <span id="viewPortNameTh">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'port_name_en')); ?>:</strong> <span id="viewPortNameEn">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'license_no')); ?>:</strong> <span id="viewLicenseNo">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'pipo_center')); ?>:</strong> <span id="viewPipoCenter">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'operator_name')); ?>:</strong> <span id="viewOperatorName">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'phone_number')); ?>:</strong> <span id="viewPhoneNumber">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'address_no')); ?>:</strong> <span id="viewAddressNo">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'village_no')); ?>:</strong> <span id="viewVillageNo">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'subdistrict')); ?>:</strong> <span id="viewSubdistrict">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'district')); ?>:</strong> <span id="viewDistrict">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'province')); ?>:</strong> <span id="viewProvince">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'postal_code')); ?>:</strong> <span id="viewPostalCode">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'port_activity_type')); ?>:</strong> <span id="viewPortActivityType">-</span></div>
                    <div class="col-md-6 mb-2"><strong><?php echo h(t('ref_port', 'status')); ?>:</strong> <span id="viewStatus">-</span></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal"><?php echo h(t('common', 'close')); ?></button>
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
    const $csrfInput = $('#refPortCsrfHolder').find('input[type="hidden"]');
    const csrfName = $csrfInput.attr('name');
    const csrfValue = $csrfInput.val();

    function fallbackText(value) {
        const text = String(value || '').trim();
        return text === '' ? '-' : text;
    }

    function getUrlRequest() {
        const params = new URLSearchParams(window.location.search);
        const open = String(params.get('open') || '').toLowerCase();
        const idRaw = params.get('id');
        const id = idRaw ? parseInt(idRaw, 10) : 0;

        return {
            open: open,
            id: Number.isInteger(id) && id > 0 ? id : 0,
            hasRequest: (open === 'edit' || open === 'view') && id > 0
        };
    }

    function clearUrlRequest() {
        const url = new URL(window.location.href);
        url.searchParams.delete('open');
        url.searchParams.delete('id');
        window.history.replaceState({}, document.title, url.pathname + url.search);
    }

    const table = $.fn.dataTable.isDataTable('#refPortTable')
        ? $('#refPortTable').DataTable()
        : UransDataTables.create('#refPortTable', {
            processing: true,
            serverSide: true,
            searching: false,
            order: [[1, 'asc'], [0, 'asc']],
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            ajax: {
                url: "<?php echo url_for('/ref_port/datatables.php'); ?>",
                type: 'POST',
                dataSrc: function (json) {
                    const summary = json.summary;
                    $('#summaryPipoTotal').text(summary.pipo_total);
                    $('#summaryUransTotal').text(summary.urans_total);
                    $('#summaryPipoUnmatched').text(summary.pipo_unmatched);
                    $('#summaryUransUnmatched').text(summary.urans_unmatched);
                    $('#summaryPipoNoLicense').text(summary.pipo_no_license);
                    $('#summaryUransNoLicense').text(summary.urans_no_license);
                    return json.data;
                },
                data: function (d) {
                    d.source_status = $('#filterStatus').val();
                    d.province = $('#filterProvince').val();
                    d.port_activity_type = $('#filterActivityType').val();
                    d.search = d.search || {};
                    d.search.value = $('#filterKeyword').val();
                },
                error: function () {
                    $('#summaryPipoTotal, #summaryUransTotal, #summaryPipoUnmatched, #summaryUransUnmatched, #summaryPipoNoLicense, #summaryUransNoLicense').text('—');
                    Swal.fire({
                        icon: 'error',
                        title: <?php echo json_encode(t('ref_port', 'load_failed')); ?>
                    });
                }
            },
            columns: [
                { data: 'id' },
                { data: 'port_name_th' },
                { data: 'license_no' },
                { data: 'operator_name' },
                { data: 'province' },
                { data: 'port_activity_type' },
                { data: 'status', orderable: false, searchable: false },
                { data: 'updated_at' },
                { data: 'presence', orderable: false, searchable: false },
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

    function resetForm() {
        $('#refPortForm')[0].reset();
        $('#portId').val('');
        $('#sourcePortId').val('');
        $('#licenseNo').prop('readonly', false);
        $('#portFormErrorBox').addClass('d-none').text('');
        $('#portFormWarningBox').addClass('d-none').text('');
    }

    function setLoading(isLoading) {
        const $saveBtn = $('#portSaveBtn');

        if (isLoading) {
            $saveBtn.prop('disabled', true);
            $saveBtn.find('.btn-label').text(<?php echo json_encode(t('ref_port', 'save')); ?> + '...');
            return;
        }

        $saveBtn.prop('disabled', false);
        $saveBtn.find('.btn-label').text(<?php echo json_encode(t('ref_port', 'save')); ?>);
    }

    function showFormError(message) {
        $('#portFormErrorBox').removeClass('d-none').text(message);
    }

    function populateForm(data) {
        $('#portId').val(String(data.id || ''));
        $('#portNameTh').val(String(data.port_name_th || ''));
        $('#portNameEn').val(String(data.port_name_en || ''));
        $('#licenseNo').val(String(data.license_no || ''));
        $('#pipoCenter').val(String(data.pipo_center || ''));
        $('#operatorName').val(String(data.operator_name || ''));
        $('#phoneNumber').val(String(data.phone_number || ''));
        $('#addressNo').val(String(data.address_no || ''));
        $('#villageNo').val(String(data.village_no || ''));
        $('#subdistrict').val(String(data.subdistrict || ''));
        $('#district').val(String(data.district || ''));
        $('#province').val(String(data.province || ''));
        $('#postalCode').val(String(data.postal_code || ''));
        $('#portActivityType').val(String(data.port_activity_type || ''));
    }

    function populateView(data) {
        $('#viewPortNameTh').text(fallbackText(data.port_name_th));
        $('#viewPortNameEn').text(fallbackText(data.port_name_en));
        $('#viewLicenseNo').text(fallbackText(data.license_no));
        $('#viewPipoCenter').text(fallbackText(data.pipo_center));
        $('#viewOperatorName').text(fallbackText(data.operator_name));
        $('#viewPhoneNumber').text(fallbackText(data.phone_number));
        $('#viewAddressNo').text(fallbackText(data.address_no));
        $('#viewVillageNo').text(fallbackText(data.village_no));
        $('#viewSubdistrict').text(fallbackText(data.subdistrict));
        $('#viewDistrict').text(fallbackText(data.district));
        $('#viewProvince').text(fallbackText(data.province));
        $('#viewPostalCode').text(fallbackText(data.postal_code));
        $('#viewPortActivityType').text(fallbackText(data.port_activity_type));
        $('#viewStatus').text(parseInt(data.is_active, 10) === 1
            ? <?php echo json_encode(t('ref_port', 'active')); ?>
            : <?php echo json_encode(t('ref_port', 'inactive')); ?>);
    }

    function fetchPort(id, onSuccess) {
        const payload = {
            action: 'fetch',
            id: id
        };
        payload[csrfName] = csrfValue;

        $.ajax({
            url: "<?php echo url_for('/ref_port/process.php'); ?>",
            method: 'POST',
            dataType: 'json',
            data: payload,
            success: function (response) {
                if (response && response.success && response.data) {
                    onSuccess(response.data);
                    return;
                }

                Swal.fire({
                    icon: 'warning',
                    title: (response && response.message)
                        ? response.message
                        : <?php echo json_encode(t('ref_port', 'record_not_found')); ?>
                });
            },
            error: function (xhr) {
                let message = <?php echo json_encode(t('ref_port', 'load_failed')); ?>;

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

    $(document).on('click', '.js-add-source-port', function () {
        const sourceId = String($(this).attr('data-source-id') || '');
        const payload = { action: 'fetch_source', source_id: sourceId };
        payload[csrfName] = csrfValue;
        $.ajax({
            url: "<?php echo url_for('/ref_port/process.php'); ?>",
            method: 'POST',
            dataType: 'json',
            data: payload,
            success: function (response) {
                if (!response || !response.success || !response.data) {
                    Swal.fire({ icon: 'error', title: (response && response.message) || <?php echo json_encode(t('ref_port', 'load_failed')); ?> });
                    return;
                }
                resetForm();
                $('#portFormAction').val('create_from_source');
                $('#sourcePortId').val(sourceId);
                $('#portNameTh').val(response.data.port_name_th);
                $('#licenseNo').val(response.data.license_no).prop('readonly', true);
                $('#province').val(response.data.province || '');
                $('#district').val(response.data.district || '');
                $('#subdistrict').val(response.data.subdistrict || '');
                $('#villageNo').val(response.data.village_no || '');
                $('#postalCode').val(response.data.postal_code || '');
                $('#pipoCenter').val(response.data.pipo_center || '');
                $('#portActivityType').val(response.data.port_activity_type || '');
                if (Array.isArray(response.warnings) && response.warnings.length > 0) {
                    $('#portFormWarningBox').text(response.warnings.join(' ')).removeClass('d-none');
                }
                $('#refPortFormModalLabel').text(<?php echo json_encode(t('ref_port', 'add_to_urans')); ?>);
                $('#refPortFormModal').modal('show');
            },
            error: function (xhr) {
                Swal.fire({ icon: 'error', title: (xhr.responseJSON && xhr.responseJSON.message) || <?php echo json_encode(t('ref_port', 'load_failed')); ?> });
            }
        });
    });

    $(document).on('click', '.js-open-edit-port-modal', function (event) {
        event.preventDefault();

        const id = parseInt($(this).data('id'), 10) || 0;
        if (id <= 0) {
            return;
        }

        fetchPort(id, function (data) {
            resetForm();
            $('#portFormAction').val('update');
            $('#refPortFormModalLabel').text(<?php echo json_encode(t('ref_port', 'edit_port')); ?>);
            populateForm(data);
            $('#refPortFormModal').modal('show');
        });
    });

    $(document).on('click', '.js-open-view-port-modal', function (event) {
        event.preventDefault();

        const id = parseInt($(this).data('id'), 10) || 0;
        if (id <= 0) {
            return;
        }

        fetchPort(id, function (data) {
            populateView(data);
            $('#refPortViewModal').modal('show');
        });
    });

    $('#refPortForm').on('submit', function (event) {
        event.preventDefault();

        $('#portFormErrorBox').addClass('d-none').text('');
        setLoading(true);

        $.ajax({
            url: "<?php echo url_for('/ref_port/process.php'); ?>",
            method: 'POST',
            dataType: 'json',
            data: $('#refPortForm').serialize(),
            success: function (response) {
                if (response && response.success) {
                    $('#refPortFormModal').modal('hide');

                    Swal.fire({
                        icon: 'success',
                        title: response.message || <?php echo json_encode(t('common', 'save')); ?>,
                        timer: 1500,
                        showConfirmButton: false
                    });

                    table.ajax.reload(null, false);
                    return;
                }

                showFormError((response && response.message)
                    ? response.message
                    : <?php echo json_encode(t('ref_port', 'save_failed')); ?>);
            },
            error: function (xhr) {
                let message = <?php echo json_encode(t('ref_port', 'save_failed')); ?>;

                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }

                showFormError(message);
            },
            complete: function () {
                setLoading(false);
            }
        });
    });

    $('#btnFilter').on('click', function () {
        table.ajax.reload(null, false);
    });

    $('#filterKeyword').on('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            table.ajax.reload(null, false);
        }
    });

    $('#btnReset').on('click', function () {
        $('#filterStatus').val('');
        $('#filterProvince').val('');
        $('#filterActivityType').val('');
        $('#filterKeyword').val('');
        table.ajax.reload(null, false);
    });

    $(document).on('click', '.js-toggle-port-status', function (event) {
        event.preventDefault();

        const id = parseInt($(this).data('id'), 10) || 0;
        const action = String($(this).data('action') || '');
        const isDeactivate = action === 'deactivate';

        if (id <= 0 || (action !== 'deactivate' && action !== 'reactivate')) {
            return;
        }

        Swal.fire({
            title: isDeactivate
                ? <?php echo json_encode(t('ref_port', 'confirm_deactivate_title')); ?>
                : <?php echo json_encode(t('ref_port', 'confirm_reactivate_title')); ?>,
            text: isDeactivate
                ? <?php echo json_encode(t('ref_port', 'confirm_deactivate_text')); ?>
                : <?php echo json_encode(t('ref_port', 'confirm_reactivate_text')); ?>,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: isDeactivate ? '#d33' : '#28a745',
            cancelButtonColor: '#6c757d',
            confirmButtonText: isDeactivate
                ? <?php echo json_encode(t('ref_port', 'confirm_button_deactivate')); ?>
                : <?php echo json_encode(t('ref_port', 'confirm_button_reactivate')); ?>,
            cancelButtonText: <?php echo json_encode(t('ref_port', 'cancel')); ?>
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            const payload = {
                action: action,
                id: id
            };
            payload[csrfName] = csrfValue;

            $.ajax({
                url: "<?php echo url_for('/ref_port/process.php'); ?>",
                method: 'POST',
                dataType: 'json',
                data: payload,
                success: function (response) {
                    if (response && response.success) {
                        Swal.fire({
                            icon: 'success',
                            title: response.message || <?php echo json_encode(t('common', 'save')); ?>,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        table.ajax.reload(null, false);
                        return;
                    }

                    Swal.fire({
                        icon: 'warning',
                        title: (response && response.message)
                            ? response.message
                            : <?php echo json_encode(t('ref_port', 'invalid_request')); ?>
                    });
                },
                error: function (xhr) {
                    let message = <?php echo json_encode(t('ref_port', 'invalid_request')); ?>;

                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }

                    Swal.fire({
                        icon: 'error',
                        title: message
                    });
                }
            });
        });
    });

    const urlRequest = getUrlRequest();
    if (urlRequest.hasRequest) {
        if (urlRequest.open === 'edit') {
            fetchPort(urlRequest.id, function (data) {
                resetForm();
                $('#portFormAction').val('update');
                $('#refPortFormModalLabel').text(<?php echo json_encode(t('ref_port', 'edit_port')); ?>);
                populateForm(data);
                $('#refPortFormModal').modal('show');
            });
        } else if (urlRequest.open === 'view') {
            fetchPort(urlRequest.id, function (data) {
                populateView(data);
                $('#refPortViewModal').modal('show');
            });
        }

        clearUrlRequest();
    }
});
</script>
