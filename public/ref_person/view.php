<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['superuser', 'admin']);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id <= 0) {
    redirect_to(url_for('/ref_person/index.php'));
}

$database = Database::connect();
$stmt = $database->prepare(
    'SELECT id, person_type, full_name, organization_name, phone_number, remark, is_active, created_at, updated_at
     FROM ref_person
     WHERE id = :id
     LIMIT 1'
);
$stmt->bindValue(':id', $id, PDO::PARAM_INT);
$stmt->execute();
$person = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$person) {
    set_flash_message(t('ref_person', 'record_not_found'));
    redirect_to(url_for('/ref_person/index.php'));
}

$page_title = t('ref_person', 'view_person');
$show_top_search = false;
$show_notifications = true;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('ref_person', 'view_person')); ?></h1>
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
            <li class="breadcrumb-item active" aria-current="page"><?php echo h(t('ref_person', 'view_person')); ?></li>
        </ol>
    </nav>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('ref_person', 'view_person')); ?></h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'id')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) $person['id']); ?></div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'person_type')); ?></div>
                    <div class="font-weight-bold">
                        <?php if ((string) $person['person_type'] === 'OFFICER') { ?>
                            <?php echo h(t('ref_person', 'officer')); ?>
                        <?php } else { ?>
                            <?php echo h(t('ref_person', 'operator')); ?>
                        <?php } ?>
                    </div>
                </div>
                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'status')); ?></div>
                    <div class="font-weight-bold">
                        <?php if ((int) $person['is_active'] === 1) { ?>
                            <span class="badge badge-success"><?php echo h(t('ref_person', 'active')); ?></span>
                        <?php } else { ?>
                            <span class="badge badge-secondary"><?php echo h(t('ref_person', 'inactive')); ?></span>
                        <?php } ?>
                    </div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'full_name')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) $person['full_name']); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'organization_name')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($person['organization_name'] ?? '') !== '' ? $person['organization_name'] : '-')); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'phone_number')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($person['phone_number'] ?? '') !== '' ? $person['phone_number'] : '-')); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'created_at')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) ($person['created_at'] ?? '-')); ?></div>
                </div>
                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'updated_at')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($person['updated_at'] ?? '') !== '' ? $person['updated_at'] : '-')); ?></div>
                </div>
                <div class="col-md-12 mb-3">
                    <div class="small text-muted"><?php echo h(t('ref_person', 'remark')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($person['remark'] ?? '') !== '' ? $person['remark'] : '-')); ?></div>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
