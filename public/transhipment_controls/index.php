<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'admin', 'superuser']);
require_operational_records_read_request(isset($_POST['draw']));

$page_title = t('transhipment_controls', 'page_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/sweetalert2/sweetalert2.min.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

function tc_index_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function tc_index_bind(PDOStatement $stmt, array $params): void
{
    foreach ($params as $key => $value) {
        if (is_int($value)) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }
}

function tc_index_text($value): string
{
    $text = trim((string) ($value ?? ''));
    return $text === '' ? '-' : h($text);
}

function tc_index_weight($value): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    return number_format((float) $value, 2);
}

if (is_post_request() && isset($_POST['draw'])) {
    $draw = (int) ($_POST['draw'] ?? 0);

    if (!isset($session) || !$session->is_logged_in() || !in_array((string) $session->role, ['inspector', 'admin', 'superuser'], true)) {
        tc_index_json([
            'draw' => $draw,
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
            'data' => [],
            'error' => 'Unauthorized'
        ], 401);
    }

    try {
        $database = Database::connect();

        $start = max(0, (int) ($_POST['start'] ?? 0));
        $length = (int) ($_POST['length'] ?? 25);
        if ($length < 1) {
            $length = 25;
        }
        if ($length > 100) {
            $length = 100;
        }

        $search = trim((string) ($_POST['search']['value'] ?? ''));

        $from_sql = "
            FROM transhipment_controls tc
            INNER JOIN notifications n
                ON n.id = tc.notification_id
            LEFT JOIN notification_port np
                ON np.id = tc.notification_port_id
            LEFT JOIN ref_port np_port
                ON np_port.id = np.port_id
            LEFT JOIN ref_port ap
                ON ap.id = tc.port_id
            LEFT JOIN (
                SELECT
                    tci.transhipment_control_id,
                    GROUP_CONCAT(DISTINCT COALESCE(rp.full_name, tci.importer_name_snapshot) ORDER BY COALESCE(rp.full_name, tci.importer_name_snapshot) SEPARATOR ', ') AS importer_names
                FROM transhipment_control_importers tci
                LEFT JOIN ref_person rp
                    ON rp.id = tci.person_id
                WHERE tci.is_active = 1
                GROUP BY tci.transhipment_control_id
            ) im
                ON im.transhipment_control_id = tc.id
            LEFT JOIN (
                SELECT
                    tcs.transhipment_control_id,
                    GROUP_CONCAT(DISTINCT COALESCE(u.full_name, tcs.inspector_name_snapshot) ORDER BY COALESCE(u.full_name, tcs.inspector_name_snapshot) SEPARATOR ', ') AS inspector_names
                FROM transhipment_control_inspectors tcs
                LEFT JOIN users u
                    ON u.id = tcs.user_id
                WHERE tcs.is_active = 1
                GROUP BY tcs.transhipment_control_id
            ) ins
                ON ins.transhipment_control_id = tc.id
        ";

        $where = [];
        $params = [];

        if ($search !== '') {
            $where[] = '(
                CAST(tc.id AS CHAR) LIKE :search_id
                OR CAST(tc.notification_id AS CHAR) LIKE :search_notification_id
                OR n.vessel_name LIKE :search_vessel
                OR n.registry_no LIKE :search_registry
                OR COALESCE(np_port.port_name_th, np_port.port_name_en, tc.port_name_snapshot) LIKE :search_notification_port
                OR COALESCE(ap.port_name_th, ap.port_name_en, tc.port_name_snapshot, tc.port_raw_text) LIKE :search_actual_port
                OR DATE_FORMAT(tc.control_date, "%Y-%m-%d") LIKE :search_control_date
                OR im.importer_names LIKE :search_importers
                OR ins.inspector_names LIKE :search_inspectors
                OR tc.control_status LIKE :search_status
            )';
            foreach ([
                ':search_id', ':search_notification_id', ':search_vessel', ':search_registry',
                ':search_notification_port', ':search_actual_port', ':search_control_date',
                ':search_importers', ':search_inspectors', ':search_status'
            ] as $placeholder) {
                $params[$placeholder] = '%' . $search . '%';
            }
        }

        $where_sql = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);

        $records_total = (int) $database->query('SELECT COUNT(*) FROM transhipment_controls')->fetchColumn();

        if ($where_sql === '') {
            $records_filtered = $records_total;
        } else {
            $stmt_filtered = $database->prepare("SELECT COUNT(*) {$from_sql} {$where_sql}");
            tc_index_bind($stmt_filtered, $params);
            $stmt_filtered->execute();
            $records_filtered = (int) $stmt_filtered->fetchColumn();
        }

        $orderable_columns = [
            0 => 'tc.id',
            1 => 'tc.notification_id',
            2 => 'n.vessel_name',
            3 => 'n.registry_no',
            4 => 'np_port.port_name_th',
            5 => 'ap.port_name_th',
            6 => 'tc.control_date',
            7 => 'tc.control_start_time',
            8 => 'im.importer_names',
            9 => 'tc.estimated_weight_kg',
            10 => 'tc.actual_weight_kg',
            11 => 'tc.difference_weight_kg',
            12 => 'tc.difference_percent',
            13 => 'ins.inspector_names',
            14 => 'tc.control_status'
        ];

        $order_column = (int) ($_POST['order'][0]['column'] ?? 0);
        $order_dir = strtoupper((string) ($_POST['order'][0]['dir'] ?? 'DESC'));
        if ($order_dir !== 'ASC' && $order_dir !== 'DESC') {
            $order_dir = 'DESC';
        }

        $order_sql = 'tc.id DESC';
        if (isset($orderable_columns[$order_column])) {
            $order_sql = $orderable_columns[$order_column] . ' ' . $order_dir . ', tc.id DESC';
        }

        $sql_data = "
            SELECT
                tc.id,
                tc.notification_id,
                tc.control_date,
                tc.control_start_time,
                tc.control_end_time,
                tc.estimated_weight_kg,
                tc.actual_weight_kg,
                tc.difference_weight_kg,
                tc.difference_percent,
                tc.control_status,
                tc.unloading_status,
                n.vessel_name,
                n.registry_no,
                COALESCE(np_port.port_name_th, np_port.port_name_en, tc.port_name_snapshot, tc.port_raw_text) AS notification_port_name,
                COALESCE(ap.port_name_th, ap.port_name_en, tc.port_name_snapshot, tc.port_raw_text) AS actual_port_name,
                im.importer_names,
                ins.inspector_names
            {$from_sql}
            {$where_sql}
            ORDER BY {$order_sql}
            LIMIT :start, :length
        ";

        $stmt_data = $database->prepare($sql_data);
        tc_index_bind($stmt_data, $params);
        $stmt_data->bindValue(':start', $start, PDO::PARAM_INT);
        $stmt_data->bindValue(':length', $length, PDO::PARAM_INT);
        $stmt_data->execute();

        $rows = $stmt_data->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $data = [];

        $is_inspector = ((string) $session->role) === 'inspector';

        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);

            $actions = '<div class="d-flex flex-wrap align-items-center">'
                . '<a href="' . url_for('/transhipment_controls/view.php?id=' . $id) . '" class="text-info mr-2" title="' . h(t('common', 'view')) . '"><i class="fas fa-eye fa-fw"></i></a>';

            if ($is_inspector) {
                $actions .= '<a href="' . url_for('/transhipment_controls/edit.php?id=' . $id) . '" class="text-warning mr-2" title="' . h(t('common', 'edit')) . '"><i class="fas fa-edit fa-fw"></i></a>';
                $actions .= '<form method="post" action="' . url_for('/transhipment_controls/delete.php') . '" class="d-inline tc-delete-form">'
                    . csrf_field()
                    . '<input type="hidden" name="id" value="' . h((string) $id) . '">'
                    . '<a href="#" class="text-danger tc-delete-link" title="' . h(t('common', 'delete')) . '"><i class="fas fa-trash-alt fa-fw"></i></a>'
                    . '</form>';
            }

            $actions .= '</div>';

            $status_text = strtoupper((string) ($row['control_status'] ?? 'DRAFT'));
            $status_badge = 'badge-secondary';
            if ($status_text === 'COMPLETED') {
                $status_badge = 'badge-success';
            } elseif ($status_text === 'NOT_USED') {
                $status_badge = 'badge-dark';
            }

            $time_text = trim((string) ($row['control_start_time'] ?? ''));
            $end_time = trim((string) ($row['control_end_time'] ?? ''));
            if ($time_text !== '' && $end_time !== '') {
                $time_text .= ' - ' . $end_time;
            }
            if ($time_text === '') {
                $time_text = '-';
            }

            $difference_percent = $row['difference_percent'];
            $difference_percent_text = '-';
            if ($difference_percent !== null && $difference_percent !== '') {
                $difference_percent_text = number_format((float) $difference_percent, 2) . ' %';
            }

            $data[] = [
                'id' => $id,
                'notification' => tc_index_text($row['notification_id'] ?? null),
                'vessel' => tc_index_text($row['vessel_name'] ?? null),
                'registry' => tc_index_text($row['registry_no'] ?? null),
                'notification_port' => tc_index_text($row['notification_port_name'] ?? null),
                'actual_port' => tc_index_text($row['actual_port_name'] ?? null),
                'control_date' => tc_index_text($row['control_date'] ?? null),
                'time' => tc_index_text($time_text),
                'importers' => tc_index_text($row['importer_names'] ?? null),
                'estimated_weight_kg' => tc_index_weight($row['estimated_weight_kg'] ?? null),
                'actual_weight_kg' => tc_index_weight($row['actual_weight_kg'] ?? null),
                'difference_weight_kg' => tc_index_weight($row['difference_weight_kg'] ?? null),
                'difference_percent' => $difference_percent_text,
                'inspectors' => tc_index_text($row['inspector_names'] ?? null),
                'status' => '<span class="badge ' . $status_badge . '">' . h($status_text) . '</span>',
                'actions' => $actions
            ];
        }

        tc_index_json([
            'draw' => $draw,
            'recordsTotal' => $records_total,
            'recordsFiltered' => $records_filtered,
            'data' => $data
        ]);
    } catch (Throwable $exception) {
        error_log('[TRANSHIPMENT_CONTROL_INDEX] ' . $exception->getMessage());
        tc_index_json([
            'draw' => $draw,
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
            'data' => [],
            'error' => 'Unable to load transhipment controls.'
        ], 500);
    }
}

$table_language = [
    'lengthMenu' => t('datatable', 'length_menu'),
    'zeroRecords' => t('datatable', 'zero_records'),
    'info' => t('datatable', 'info'),
    'infoEmpty' => t('datatable', 'info_empty'),
    'infoFiltered' => t('datatable', 'info_filtered'),
    'search' => t('datatable', 'search'),
    'paginate' => [
        'first' => t('datatable', 'first'),
        'last' => t('datatable', 'last'),
        'next' => t('datatable', 'next'),
        'previous' => t('datatable', 'previous')
    ]
];

$table_language_js = json_encode(
    $table_language,
    JSON_UNESCAPED_UNICODE
    | JSON_UNESCAPED_SLASHES
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
);

$is_inspector = ((string) $session->role) === 'inspector';

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <?php if (!empty($_SESSION['success'])) { ?>
        <div class="alert alert-success"><?php echo h((string) $_SESSION['success']); ?></div>
        <?php unset($_SESSION['success']); ?>
    <?php } ?>

    <?php if (!empty($_SESSION['error'])) { ?>
        <div class="alert alert-danger"><?php echo h((string) $_SESSION['error']); ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php } ?>

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('transhipment_controls', 'page_title')); ?></h1>

        <?php if ($is_inspector) { ?>
            <a href="<?php echo url_for('/inspector/notification/select_task.php?task=transhipment_control'); ?>" class="btn btn-primary btn-sm shadow-sm">
                <i class="fas fa-plus fa-sm text-white-50"></i>
                <?php echo h(t('notification_task_selection', 'add')); ?>
            </a>
        <?php } ?>
    </div>

    <?php if (!$is_inspector) { ?>
        <div class="alert alert-info">
            <?php echo h(t('transhipment_controls', 'view_only_role_note')); ?>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'list_title')); ?></h6>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="transhipmentControlTable" data-internal-id-column="0" data-actions-column="15" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th><?php echo h(t('transhipment_controls', 'notification')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'vessel')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'registry')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'notification_port')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'actual_port')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'control_date')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'time')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'importers')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'estimated_weight_kg')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'actual_weight_kg')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'difference_weight_kg')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'difference_percent')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'inspectors')); ?></th>
                            <th><?php echo h(t('transhipment_controls', 'status')); ?></th>
                            <th style="width: 140px;"><?php echo h(t('common', 'actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(function () {
    const tableLanguage = <?php echo $table_language_js; ?>;

    const table = UransDataTables.create('#transhipmentControlTable', {
        processing: true,
        serverSide: true,
        searchDelay: 350,
        ajax: {
            url: "<?php echo url_for('/transhipment_controls/index.php'); ?>",
            type: 'POST'
        },
        order: [[0, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        columns: [
            { data: 'id' },
            { data: 'notification' },
            { data: 'vessel' },
            { data: 'registry' },
            { data: 'notification_port' },
            { data: 'actual_port' },
            { data: 'control_date' },
            { data: 'time' },
            { data: 'importers' },
            { data: 'estimated_weight_kg' },
            { data: 'actual_weight_kg' },
            { data: 'difference_weight_kg' },
            { data: 'difference_percent' },
            { data: 'inspectors' },
            { data: 'status' },
            { data: 'actions', orderable: false, searchable: false }
        ],
        language: tableLanguage
    });

    $('#transhipmentControlTable').on('click', '.tc-delete-link', function (e) {
        e.preventDefault();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?php echo h(t('transhipment_controls', 'delete_confirm_title')); ?>",
            html: "<?php echo h(t('transhipment_controls', 'delete_confirm')); ?>",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: "<?php echo h(t('transhipment_controls', 'delete_confirm_button')); ?>",
            cancelButtonText: "<?php echo h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });

    $(window).on('focus', function () {
        table.ajax.reload(null, false);
    });
});
</script>
