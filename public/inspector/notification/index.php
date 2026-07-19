<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('notification', 'notifications');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/css/custom.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$highlight_id = $_GET['highlight'] ?? '';
$database = Database::connect();

$sql = "
    SELECT
        n.id,
        n.vessel_master_id,
        n.vessel_name,
        n.license_no,
        n.activity_type,
        n.risk_status,
        n.notification_date,
        n.notification_time,

        GROUP_CONCAT(DISTINCT rs.th_name ORDER BY rs.th_name SEPARATOR ' / ') AS species_list,

        EXISTS (
            SELECT 1
            FROM notification_preliminary_weight pw
            WHERE pw.notification_id = n.id
        ) AS has_weight,

        EXISTS (
            SELECT 1
            FROM notification_port np
            WHERE np.notification_id = n.id
        ) AS has_port

    FROM notifications n

    LEFT JOIN notification_species ns
        ON ns.notification_id = n.id

    LEFT JOIN ref_species rs
        ON rs.id = ns.species_id

    GROUP BY
        n.id,
        n.vessel_master_id,
        n.vessel_name,
        n.license_no,
        n.activity_type,
        n.risk_status,
        n.notification_date,
        n.notification_time

    ORDER BY n.id DESC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$notifications = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<?php if (!empty($_SESSION['success'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    Swal.fire({
        icon: 'success',
        title: '<?php echo t('notification', 'success_title'); ?>',
        html: '<?php echo h($_SESSION['success']); ?>'
    });
});
</script>
<?php unset($_SESSION['success']); ?>
<?php endif; ?>

<?php if (!empty($_SESSION['error'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    Swal.fire({
        icon: 'warning',
        title: '<?php echo t('notification', 'warning_title'); ?>',
        html: '<?php echo h($_SESSION['error']); ?>'
    });
});
</script>
<?php unset($_SESSION['error']); ?>
<?php endif; ?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo t('notification', 'notifications'); ?></h1>

        <a href="<?php echo url_for('/inspector/notification/add.php'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            <?php echo t('notification', 'add_notification'); ?>
        </a>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'notification_list'); ?>
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($notifications)) { ?>

                <div class="alert alert-warning mb-0">
                    <?php echo t('notification', 'no_notifications'); ?>
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover"
                           id="notificationsTable"
                           width="100%"
                           cellspacing="0">

                        <thead>
                            <tr>
                                <th><?php echo t('notification', 'date'); ?></th>
                                <th><?php echo t('notification', 'time'); ?></th>
                                <th><?php echo t('notification', 'vessel_name'); ?></th>
                                <th><?php echo t('notification', 'license'); ?></th>
                                <th><?php echo t('notification', 'activity'); ?></th>
                                <th><?php echo t('notification', 'species'); ?></th>
                                <th><?php echo t('notification', 'risk'); ?></th>
                                <th><?php echo t('notification', 'weight'); ?></th>
                                <th><?php echo t('notification', 'port'); ?></th>
                                <th><?php echo t('notification', 'status'); ?></th>
                                <th style="width:150px;"><?php echo t('notification', 'actions'); ?></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($notifications as $row) { ?>
                                <?php
                                    $has_weight = (int)$row['has_weight'] === 1;
                                    $has_port = (int)$row['has_port'] === 1;
                                    $is_complete = $has_weight && $has_port;
                                ?>

                                <tr id="row-<?php echo h($row['id']); ?>" <?php if ($highlight_id == $row['id']) echo 'class="table-warning"'; ?>>
                                    <td><?php echo h($row['notification_date']); ?></td>
                                    <td><?php echo h($row['notification_time']); ?></td>
                                    <td><?php echo h($row['vessel_name']); ?></td>
                                    <td><?php echo h($row['license_no']); ?></td>

                                    <td>
                                        <?php if ($row['activity_type'] === 'TRANSSHIPMENT') { ?>
                                            <span class="badge badge-primary"><?php echo t('notification', 'transshipment'); ?></span>
                                        <?php } elseif ($row['activity_type'] === 'ICE_SUPPLY') { ?>
                                            <span class="badge badge-info"><?php echo t('notification', 'ice_supply'); ?></span>
                                        <?php } else { ?>
                                            <span class="badge badge-secondary"><?php echo t('notification', 'other'); ?></span>
                                        <?php } ?>
                                    </td>

                                    <td title="<?php echo h($row['species_list']); ?>">
                                        <?php
                                        $species = $row['species_list'] ?? '-';

                                        if (mb_strlen($species, 'UTF-8') > 30) {
                                            echo h(mb_substr($species, 0, 30, 'UTF-8') . '...');
                                        } else {
                                            echo h($species);
                                        }
                                        ?>
                                    </td>

                                    <td>
                                        <?php if (!$is_complete) { ?>

                                            <span class="badge badge-secondary">
                                                <i class="fas fa-clock"></i> <?php echo t('notification', 'pending'); ?>
                                            </span>

                                        <?php } elseif ($row['risk_status'] === 'PENDING') { ?>

                                            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['id'])); ?>"
                                               class="badge badge-info">
                                                <i class="fas fa-play-circle"></i> <?php echo t('notification', 'assess'); ?>
                                            </a>

                                        <?php } elseif ($row['risk_status'] === 'HIGH') { ?>

                                            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['id'])); ?>"
                                               class="badge badge-danger">
                                                <i class="fas fa-exclamation-triangle"></i> <?php echo t('notification', 'high'); ?>
                                            </a>

                                        <?php } elseif ($row['risk_status'] === 'MEDIUM') { ?>

                                            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['id'])); ?>"
                                               class="badge badge-warning">
                                                <i class="fas fa-exclamation-circle"></i> <?php echo t('notification', 'medium'); ?>
                                            </a>

                                        <?php } elseif ($row['risk_status'] === 'LOW') { ?>

                                            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['id'])); ?>"
                                               class="badge badge-success">
                                                <i class="fas fa-check-circle"></i> <?php echo t('notification', 'low'); ?>
                                            </a>

                                        <?php } else { ?>

                                            <span class="badge badge-secondary"><?php echo t('notification', 'pending'); ?></span>

                                        <?php } ?>
                                    </td>

                                    <td>
                                        <a href="<?php echo url_for('/inspector/preliminary_weight/add.php?notification_id=' . urlencode($row['id'])); ?>"
                                           class="badge <?php echo $has_weight ? 'badge-success' : 'badge-secondary'; ?>">
                                            <i class="fas <?php echo $has_weight ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                                            <?php echo $has_weight ? t('notification', 'done') : t('notification', 'pending'); ?>
                                        </a>
                                    </td>

                                    <td>
                                        <a href="<?php echo url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($row['id'])); ?>"
                                           class="badge <?php echo $has_port ? 'badge-success' : 'badge-secondary'; ?>">
                                            <i class="fas <?php echo $has_port ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                                            <?php echo $has_port ? t('notification', 'done') : t('notification', 'pending'); ?>
                                        </a>
                                    </td>

                                    <td>
                                        <?php if ($is_complete) { ?>
                                            <span class="badge badge-success">
                                                <i class="fas fa-check-circle"></i> <?php echo t('notification', 'complete'); ?>
                                            </span>
                                        <?php } else { ?>
                                            <span class="badge badge-warning">
                                                <i class="fas fa-clock"></i> <?php echo t('notification', 'pending'); ?>
                                            </span>
                                        <?php } ?>
                                    </td>

                                    <td class="text-nowrap">
                                        <div class="d-flex flex-wrap align-items-center">

                                            <a href="<?php echo url_for('/inspector/notification/view.php?id=' . urlencode($row['id'])); ?>"
                                               class="text-secondary me-2"
                                               style="cursor:pointer;"
                                               title="<?php echo t('notification', 'view'); ?>">
                                                <i class="fas fa-eye fa-fw"></i>
                                            </a>

                                            <a href="<?php echo url_for('/inspector/notification/edit.php?id=' . urlencode($row['id'])); ?>"
                                               class="text-warning me-2"
                                               style="cursor:pointer;"
                                               title="<?php echo t('notification', 'edit'); ?>">
                                                <i class="fas fa-edit fa-fw"></i>
                                            </a>

                                            <form method="post"
                                                action="<?php echo url_for('/inspector/notification/delete.php'); ?>"
                                                class="d-inline delete-form">

                                                <?php echo csrf_field(); ?>

                                                <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">

                                                <a href="#"
                                                   class="delete-link text-danger"
                                                   style="cursor:pointer;"
                                                   onclick="event.preventDefault(); $(this).closest('form').trigger('submit');"
                                                   title="<?php echo t('notification', 'delete'); ?>">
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
    $('#notificationsTable').DataTable({
        order: [[0, 'desc']],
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
});

$(function () {

    const highlightId = "<?php echo h($highlight_id); ?>";

    if (highlightId !== "") {

        const row = $("#row-" + highlightId);

        if (row.length) {

            row[0].scrollIntoView({
                behavior: "smooth",
                block: "center"
            });

            setTimeout(function () {
                row.removeClass("table-warning");
            }, 3000);

        }

    }

});


$('.delete-form').on('submit', function (e) {
    e.preventDefault();

    const form = this;

    Swal.fire({
        title: "<?php echo t('notification', 'confirm_delete_title'); ?>",
        html: "<?php echo t('notification', 'confirm_delete_text'); ?>",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "<?php echo t('notification', 'confirm_delete_confirm'); ?>",
        cancelButtonText: "<?php echo t('notification', 'confirm_delete_cancel'); ?>",
        confirmButtonColor: "#dc3545",
        cancelButtonColor: "#6c757d",
        reverseButtons: true,
        focusCancel: true
    }).then((result) => {
        if (result.isConfirmed) {
            form.submit();
        }
    });
});
</script>