<?php
$page_title = t('operational_records', 'risk');
$show_top_search = false;
$show_notifications = true;
$database = Database::connect();
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    http_response_code(404);
    exit(h(t('operational_records', 'record_not_found')));
}
$statement = $database->prepare('SELECT * FROM notifications WHERE id=?');
$statement->execute([$id]);
$notification = $statement->fetch(PDO::FETCH_ASSOC);
if (!$notification) {
    http_response_code(404);
    exit(h(t('operational_records', 'record_not_found')));
}
$vessel_risk_state = (new VesselRiskAssessmentService($database))->current((int) $id);
$vessel_risk = $vessel_risk_state['result'];
$vessel_risk_error = null;
$vessel_risk_read_only = true;
$recorded_level = strtolower((string) $notification['risk_status']);
$recorded_label = in_array($recorded_level, ['low', 'medium', 'high'], true) ? $recorded_level : 'pending';

include SHARED_PATH . '/header.php';
include SHARED_PATH . '/sidebar.php';
include SHARED_PATH . '/topbar.php';
?>
<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?= h($page_title); ?></h1>
        <a class="btn btn-secondary btn-sm" href="<?= h(url_for('/inspector/notification/index.php?records=risk')); ?>"><?= h(t('common', 'back')); ?></a>
    </div>
    <div class="alert alert-info"><?= h(t('operational_records', 'saved_only_notice')); ?></div>
    <div class="card shadow mb-4"><div class="card-body">
        <dl class="row mb-0">
            <?php foreach ([
                ['notification_port', 'notification_id', $notification['id']],
                ['notification', 'vessel_name', $notification['vessel_name']],
                ['operational_records', 'registry_no', $notification['registry_no']],
                ['notification', 'date', $notification['notification_date']],
                ['notification', 'time', $notification['notification_time']],
                ['operational_records', 'recorded_risk_status', t('notification', $recorded_label)],
                ['operational_records', 'recorded_risk_at', $notification['risk_assessed_at']],
            ] as [$group, $key, $value]): ?>
                <dt class="col-sm-4"><?= h(t($group, $key)); ?></dt>
                <dd class="col-sm-8"><?= h((string) ($value ?? '-')); ?></dd>
            <?php endforeach; ?>
        </dl>
    </div></div>
    <?php include SHARED_PATH . '/vessel_risk_panel.php'; ?>
    <div class="alert alert-warning"><?= h(t('operational_records', 'no_snapshot')); ?></div>
</div>
<?php
include SHARED_PATH . '/footer.php';
include SHARED_PATH . '/footer_script.php';
