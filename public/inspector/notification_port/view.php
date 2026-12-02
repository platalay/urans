<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';
require_role(['inspector', 'superuser', 'admin']);
require_operational_records_read_request();

$page_title = t('operational_records', 'view_port');
$show_top_search = false;
$show_notifications = true;
$database = Database::connect();
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(404);
    exit(h(t('operational_records', 'record_not_found')));
}
$statement = $database->prepare('
    SELECT np.*, n.vessel_name, n.registry_no,
           rp.port_name_th, rp.port_name_en, rp.license_no, rp.province
    FROM notification_port np
    LEFT JOIN notifications n ON n.id=np.notification_id
    LEFT JOIN ref_port rp ON rp.id=np.port_id
    WHERE np.id=?
');
$statement->execute([$id]);
$port = $statement->fetch(PDO::FETCH_ASSOC);
if (!$port) {
    http_response_code(404);
    exit(h(t('operational_records', 'record_not_found')));
}
$statement = $database->prepare('
    SELECT ni.importer_order, ni.remark, rp.full_name
    FROM notification_importer ni
    LEFT JOIN ref_person rp ON rp.id=ni.person_id
    WHERE ni.notification_id=?
    ORDER BY ni.importer_order, ni.id
');
$statement->execute([$port['notification_id']]);
$importers = $statement->fetchAll(PDO::FETCH_ASSOC);

include SHARED_PATH . '/header.php';
include SHARED_PATH . '/sidebar.php';
include SHARED_PATH . '/topbar.php';
?>
<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?= h($page_title); ?></h1>
        <a class="btn btn-secondary btn-sm" href="<?= h(url_for('/inspector/notification_port/index.php')); ?>"><?= h(t('common', 'back')); ?></a>
    </div>
    <div class="card shadow mb-4"><div class="card-body">
        <dl class="row mb-0">
            <?php foreach ([
                ['operational_records', 'record_id', $port['id']],
                ['notification_port', 'notification_id', $port['notification_id']],
                ['notification_port', 'vessel_name', $port['vessel_name']],
                ['operational_records', 'registry_no', $port['registry_no']],
                ['notification_port', 'order', $port['port_order']],
                ['notification_port', 'port', trim(($port['port_name_th'] ?? '') . ' / ' . ($port['port_name_en'] ?? ''), ' /')],
                ['notification_port', 'license_no', $port['license_no']],
                ['notification_port', 'province', $port['province']],
                ['notification_port', 'arrival_date', $port['arrival_date']],
                ['notification_port', 'arrival_time', $port['arrival_time']],
                ['notification_port', 'unloading_date', $port['unloading_date']],
                ['notification_port', 'unloading_time', $port['unloading_time']],
                ['notification_port', 'remark', $port['remark']],
            ] as [$group, $key, $value]): ?>
                <dt class="col-sm-4"><?= h(t($group, $key)); ?></dt>
                <dd class="col-sm-8"><?= nl2br(h((string) ($value ?? '-'))); ?></dd>
            <?php endforeach; ?>
        </dl>
    </div></div>
    <div class="card shadow mb-4">
        <div class="card-header"><?= h(t('notification_port', 'existing_importers_title')); ?></div>
        <div class="card-body">
            <?php if (!$importers): ?>
                <p class="mb-0"><?= h(t('notification_port', 'empty_existing_importers')); ?></p>
            <?php else: ?>
                <table class="table table-bordered mb-0">
                    <thead><tr>
                        <th><?= h(t('notification_port', 'order')); ?></th>
                        <th><?= h(t('notification_port', 'importer')); ?></th>
                        <th><?= h(t('notification_port', 'remark')); ?></th>
                    </tr></thead>
                    <tbody><?php foreach ($importers as $importer): ?><tr>
                        <td><?= h((string) $importer['importer_order']); ?></td>
                        <td><?= h($importer['full_name']); ?></td>
                        <td><?= nl2br(h($importer['remark'])); ?></td>
                    </tr><?php endforeach; ?></tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
include SHARED_PATH . '/footer.php';
include SHARED_PATH . '/footer_script.php';
