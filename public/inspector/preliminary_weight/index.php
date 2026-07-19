<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('preliminary_weight', 'page_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js')
];

$database = Database::connect();

$sql = "
    SELECT
        npw.id,
        npw.notification_id,
        npw.assessment_date,
        npw.cc_weight_kg,
        npw.estimated_weight_kg,
        npw.excess_weight_kg,
        npw.excess_percent,
        npw.remark,

        n.vessel_name,
        n.license_no,

        importer.full_name AS importer_name,
        assessor.full_name AS assessor_name

    FROM notification_preliminary_weight npw

    LEFT JOIN notifications n
        ON n.id = npw.notification_id

    LEFT JOIN ref_person importer
        ON importer.id = npw.importer_person_id

    LEFT JOIN ref_person assessor
        ON assessor.id = npw.assessor_person_id

    ORDER BY npw.id ASC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$weights = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('preliminary_weight', 'page_title')); ?></h1>

        <a href="<?php echo url_for('/inspector/preliminary_weight/add.php'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            <?php echo h(t('notification_port', 'add_new')); ?>
        </a>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('preliminary_weight', 'list_title')); ?>
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($weights)) { ?>

                <div class="alert alert-warning mb-0">
                    <?php echo h(t('preliminary_weight', 'empty_state')); ?>
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover"
                           id="preliminaryWeightTable"
                           width="100%"
                           cellspacing="0">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Notification</th>
                                <th><?php echo h(t('preliminary_weight', 'assessment_date')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'vessel_name')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'license_no')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'importer')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'cc_weight_kg')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'estimated_weight_kg')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'excess_weight_kg')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'excess_percent')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'assessor')); ?></th>
                                <th><?php echo h(t('preliminary_weight', 'remark')); ?></th>
                                <th style="width:140px;"><?php echo h(t('common', 'actions')); ?></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($weights as $row) { ?>

                                <?php
                                $percent = (float)$row['excess_percent'];

                                $row_class = 'table-success';

                                if ($percent > 10) {
                                    $row_class = 'table-danger';
                                } elseif ($percent > 5) {
                                    $row_class = 'table-warning';
                                }
                                ?>
                                <tr class="<?php echo $row_class; ?>">
                                    <td><?php echo h($row['id']); ?></td>
                                    <td><?php echo h($row['notification_id']); ?></td>
                                    <td><?php echo h($row['assessment_date']); ?></td>
                                    <td><?php echo h($row['vessel_name']); ?></td>
                                    <td><?php echo h($row['license_no']); ?></td>
                                    <td><?php echo h($row['importer_name']); ?></td>
                                    <td><?php echo h($row['cc_weight_kg']); ?></td>
                                    <td><?php echo h($row['estimated_weight_kg']); ?></td>
                                    <td><?php echo h($row['excess_weight_kg']); ?></td>
                                    <td>
                                        <?php if ((float)$row['excess_percent'] > 10) { ?>
                                            <span class="badge badge-danger">
                                                <?php echo h($row['excess_percent']); ?> %
                                            </span>
                                        <?php } else { ?>
                                            <?php echo h($row['excess_percent']); ?> %
                                        <?php } ?>
                                    </td>
                                    <td><?php echo h($row['assessor_name']); ?></td>
                                    <td><?php echo h($row['remark']); ?></td>

                                        <td class="text-nowrap">

                                        <div class="d-flex flex-wrap align-items-center">

                                            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['notification_id'])); ?>"
                                            class="text-primary me-2"
                                            style="cursor:pointer;"
                                            title="<?php echo h(t('preliminary_weight', 'risk_assessment')); ?>">
                                                <i class="fas fa-chart-line fa-fw"></i>
                                            </a>

                                            <a href="<?php echo url_for('/inspector/preliminary_weight/edit.php?id=' . urlencode($row['id'])); ?>"
                                            class="text-warning me-2"
                                            style="cursor:pointer;"
                                            title="<?php echo h(t('common', 'edit')); ?>">
                                                <i class="fas fa-edit fa-fw"></i>
                                            </a>

                                            <form method="post" action="<?php echo url_for('/inspector/preliminary_weight/delete.php'); ?>" class="d-inline delete-weight-form">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                                <a href="#"
                                                   class="delete-link text-danger"
                                                   style="cursor:pointer;"
                                                   title="<?php echo h(t('common', 'delete')); ?>">
                                                    <i class="fas fa-trash-alt fa-fw"></i>
                                                </a>
                                            </form>

                                        </div>

                                        </td>
                                </tr>
                            <?php } ?>
                        </tbody>

                    </table>

                </div>

            <?php } ?>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(document).ready(function () {
    $('#preliminaryWeightTable').DataTable({
        order: [[0, 'asc']],
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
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

    $('.delete-weight-form .delete-link').on('click', function (e) {
        e.preventDefault();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?php echo h(t('preliminary_weight', 'delete_confirm_title')); ?>",
            html: "<?php echo h(t('preliminary_weight', 'delete_confirm')); ?>",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: "<?php echo h(t('preliminary_weight', 'delete_confirm_button')); ?>",
            cancelButtonText: "<?php echo h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>