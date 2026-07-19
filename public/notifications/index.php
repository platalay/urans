<?php
require_once dirname(__DIR__, 2) . '/private/initialize.php';

require_login();

global $database;

$user_id = (int)$session->get_user_id();

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 25;
$offset = ($page - 1) * $per_page;

$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'all';

$where = ['r.user_id = ?'];
$params = [$user_id];

if ($status === 'unread') {
    $where[] = 'r.is_read = 0';
} elseif ($status === 'read') {
    $where[] = 'r.is_read = 1';
}

if ($q !== '') {
    $where[] = '(n.title LIKE ? OR n.message LIKE ? OR n.event_code LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$where_sql = implode(' AND ', $where);

$count_sql = "
    SELECT COUNT(*)
    FROM system_notification_reads r
    INNER JOIN system_notifications n
        ON n.id = r.system_notification_id
    WHERE {$where_sql}
";

$stmt = $database->prepare($count_sql);
$stmt->execute($params);

$total_rows = (int)$stmt->fetchColumn();
$total_pages = max(1, (int)ceil($total_rows / $per_page));

$list_sql = "
    SELECT
        n.id,
        n.event_code,
        n.title,
        n.message,
        n.actor_id,
        n.created_at,
        r.is_read,
        r.read_at
    FROM system_notification_reads r
    INNER JOIN system_notifications n
        ON n.id = r.system_notification_id
    WHERE {$where_sql}
    ORDER BY n.created_at DESC, n.id DESC
    LIMIT {$per_page} OFFSET {$offset}
";

$stmt = $database->prepare($list_sql);
$stmt->execute($params);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

$summary_sql = "
    SELECT
        COUNT(*) AS total_count,
        SUM(CASE WHEN r.is_read = 0 THEN 1 ELSE 0 END) AS unread_count,
        SUM(CASE WHEN DATE(n.created_at) = CURDATE() THEN 1 ELSE 0 END) AS today_count,
        SUM(CASE WHEN n.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS week_count
    FROM system_notification_reads r
    INNER JOIN system_notifications n
        ON n.id = r.system_notification_id
    WHERE r.user_id = ?
";

$stmt = $database->prepare($summary_sql);
$stmt->execute([$user_id]);
$summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$page_title = t('notification_history', 'page_title');
$page_title = t('notification_history', 'page_title');

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800">
                <?= h(t('notification_history', 'page_title')) ?>
            </h1>
            <p class="mb-0 text-muted">
                <?= h(t('notification_history', 'page_description')) ?>
            </p>
        </div>

        <button type="button" id="mark-all-read" class="btn btn-primary btn-sm">
            <i class="fas fa-check-double mr-1"></i>
            <?= h(t('notification_history', 'mark_all_read')) ?>
        </button>
    </div>

    <div class="row">
        <?php
        $cards = [
            [
                'label' => t('notification_history', 'unread'),
                'value' => (int)($summary['unread_count'] ?? 0),
                'icon' => 'fa-bell'
            ],
            [
                'label' => t('notification_history', 'today'),
                'value' => (int)($summary['today_count'] ?? 0),
                'icon' => 'fa-calendar-day'
            ],
            [
                'label' => t('notification_history', 'this_week'),
                'value' => (int)($summary['week_count'] ?? 0),
                'icon' => 'fa-calendar-week'
            ],
            [
                'label' => t('notification_history', 'total'),
                'value' => (int)($summary['total_count'] ?? 0),
                'icon' => 'fa-list'
            ],
        ];
        ?>

        <?php foreach ($cards as $card): ?>
            <div class="col-xl-3 col-md-6 mb-4">
                <div class="card border-left-primary shadow h-100 py-2">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                    <?= h($card['label']) ?>
                                </div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">
                                    <?= number_format($card['value']) ?>
                                </div>
                            </div>
                            <div class="col-auto">
                                <i class="fas <?= h($card['icon']) ?> fa-2x text-gray-300"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <form method="get" class="form-row align-items-end">
                <div class="col-md-6 mb-2">
                    <label for="q"><?= h(t('notification_history', 'search')) ?></label>
                    <input
                        type="text"
                        class="form-control"
                        id="q"
                        name="q"
                        value="<?= h($q) ?>"
                        placeholder="<?= h(t('notification_history', 'search_placeholder')) ?>"
                    >
                </div>

                <div class="col-md-3 mb-2">
                    <label for="status"><?= h(t('notification_history', 'status')) ?></label>
                    <select class="form-control" id="status" name="status">
                        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>
                            <?= h(t('notification_history', 'all')) ?>
                        </option>
                        <option value="unread" <?= $status === 'unread' ? 'selected' : '' ?>>
                            <?= h(t('notification_history', 'unread')) ?>
                        </option>
                        <option value="read" <?= $status === 'read' ? 'selected' : '' ?>>
                            <?= h(t('notification_history', 'read')) ?>
                        </option>
                    </select>
                </div>

                <div class="col-md-3 mb-2">
                    <button type="submit" class="btn btn-primary btn-block">
                        <i class="fas fa-search mr-1"></i>
                        <?= h(t('notification_history', 'search_button')) ?>
                    </button>
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <?php if (empty($notifications)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="far fa-bell-slash fa-3x mb-3"></i>
                    <div><?= h(t('notification_history', 'no_notifications')) ?></div>
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($notifications as $item): ?>
                        <?php $is_read = (int)$item['is_read'] === 1; ?>

                        <button
                            type="button"
                            class="list-group-item list-group-item-action text-left notification-item <?= $is_read ? '' : 'bg-light' ?>"
                            data-id="<?= (int)$item['id'] ?>"
                            data-read="<?= $is_read ? '1' : '0' ?>"
                        >
                            <div class="d-flex w-100 justify-content-between">
                                <div class="pr-3">
                                    <div class="<?= $is_read ? '' : 'font-weight-bold' ?>">
                                        <?= h($item['title']) ?>
                                    </div>

                                    <div class="mt-1 text-gray-700">
                                        <?= h($item['message']) ?>
                                    </div>

                                    <small class="text-muted">
                                        <?= h($item['event_code']) ?>
                                    </small>
                                </div>

                                <div class="text-right" style="min-width: 160px;">
                                    <small class="text-muted d-block">
                                        <?= h(date('d/m/Y H:i', strtotime($item['created_at']))) ?>
                                    </small>

                                    <span class="badge badge-<?= $is_read ? 'secondary' : 'warning' ?>">
                                        <?= h(t('notification_history', $is_read ? 'read' : 'unread')) ?>
                                    </span>
                                </div>
                            </div>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($total_pages > 1): ?>
            <div class="card-footer">
                <nav aria-label="Notification pagination">
                    <ul class="pagination justify-content-center mb-0">
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <?php
                            $query_string = http_build_query([
                                'page' => $i,
                                'q' => $q,
                                'status' => $status,
                            ]);
                            ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link" href="?<?= h($query_string) ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = <?= json_encode(csrf_token()) ?>;
    const markReadUrl = <?= json_encode(WWW_ROOT . '/notifications/mark_read.php') ?>;
    const markAllReadUrl = <?= json_encode(WWW_ROOT . '/notifications/mark_all_read.php') ?>;

    document.querySelectorAll('.notification-item').forEach(function (item) {
        item.addEventListener('click', function () {
            if (item.dataset.read === '1') {
                return;
            }

            const body = new URLSearchParams({
                system_notification_id: item.dataset.id,
                csrf_token: csrfToken
            });

            fetch(markReadUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: body.toString()
            })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }

                window.location.reload();
            })
            .catch(function () {
                Swal.fire({
                    title: <?= json_encode(t('notification_history', 'error_title')) ?>,
                    text: <?= json_encode(t('notification_history', 'error_message')) ?>,
                    icon: 'error'
                });
            });
        });
    });

    document.getElementById('mark-all-read').addEventListener('click', function () {
        Swal.fire({
            title: <?= json_encode(t('notification_history', 'mark_all_confirm_title')) ?>,
            text: <?= json_encode(t('notification_history', 'mark_all_confirm_text')) ?>,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: <?= json_encode(t('notification_history', 'confirm')) ?>,
            cancelButtonText: <?= json_encode(t('notification_history', 'cancel')) ?>
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            const body = new URLSearchParams({
                csrf_token: csrfToken
            });

            fetch(markAllReadUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
                body: body.toString()
            })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }

                window.location.reload();
            })
            .catch(function () {
                Swal.fire({
                    title: <?= json_encode(t('notification_history', 'error_title')) ?>,
                    text: <?= json_encode(t('notification_history', 'error_message')) ?>,
                    icon: 'error'
                });
            });
        });
    });
});
</script>

<?php 
include SHARED_PATH . '/footer.php'; 
include(SHARED_PATH . '/footer_script.php');
?>
