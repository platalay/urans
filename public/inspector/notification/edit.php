<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('notification', 'edit_notification');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

$errors = [];
$vessel_validation_error = 'ชื่อเรือและเลขทะเบียนไม่ตรงกับข้อมูลในระบบ กรุณาเลือกเรือจากรายการค้นหาใหม่';

$id = $_GET['id'] ?? null;

if (!$id) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* Load notification */
$sql_notification = "
    SELECT *
    FROM notifications
    WHERE id = :id
    LIMIT 1
";

$stmt_notification = $database->prepare($sql_notification);
$stmt_notification->execute([
    ':id' => $id
]);

$notification = $stmt_notification->fetch();

if (!$notification) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

$notification_status = strtoupper((string) ($notification['notification_status'] ?? 'ACTIVE'));

if ($notification_status === 'COMPLETED') {
    $_SESSION['error'] = t('notification', 'cannot_modify_completed_notification');
    redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $id)));
}

if ($notification_status === 'CANCELLED') {
    $_SESSION['error'] = t('notification', 'cannot_modify_cancelled_notification');
    redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $id)));
}

$display_licenses = [];

if (!empty($notification['vessel_master_id'])) {
    $sql_licenses = "
        SELECT license_no
        FROM vessel_licenses
        WHERE vessel_id = :vessel_id
        ORDER BY id ASC
    ";
    $stmt_licenses = $database->prepare($sql_licenses);
    $stmt_licenses->execute([
        ':vessel_id' => (int) $notification['vessel_master_id']
    ]);

    $license_rows = $stmt_licenses->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($license_rows as $license_row) {
        $license_no = trim((string) ($license_row['license_no'] ?? ''));
        if ($license_no !== '') {
            $display_licenses[] = $license_no;
        }
    }
}

/* Load vessel master */
VesselLicenseStatusService::syncAll($database, 'notification_edit_options');
$sql_vessels = "
    SELECT id, vessel_name, registry_id
    FROM vessel_master
    WHERE (deleted_at IS NULL AND is_active = 1)
       OR id = :current_vessel_id
    ORDER BY vessel_name ASC
";

$stmt_vessels = $database->prepare($sql_vessels);
$stmt_vessels->execute([':current_vessel_id' => (int) ($notification['vessel_master_id'] ?? 0)]);
$vessels = $stmt_vessels->fetchAll();

/* Load species */
$sql_species = "
    SELECT id, th_name, en_name
    FROM ref_species
    WHERE is_active = 1
    ORDER BY th_name ASC
";

$stmt_species = $database->prepare($sql_species);
$stmt_species->execute();
$species_list = $stmt_species->fetchAll();

/* Existing CC */
$sql_cc = "
    SELECT cc_no
    FROM notification_cc
    WHERE notification_id = :notification_id
    ORDER BY id ASC
";

$stmt_cc = $database->prepare($sql_cc);
$stmt_cc->execute([
    ':notification_id' => $id
]);

$existing_cc_rows = $stmt_cc->fetchAll();

$existing_cc = [];

foreach ($existing_cc_rows as $row) {
    $existing_cc[] = $row['cc_no'];
}

/* Existing Species */
$sql_existing_species = "
    SELECT species_id
    FROM notification_species
    WHERE notification_id = :notification_id
    ORDER BY id ASC
";

$stmt_existing_species = $database->prepare($sql_existing_species);
$stmt_existing_species->execute([
    ':notification_id' => $id
]);

$existing_species_rows = $stmt_existing_species->fetchAll();

$existing_species = [];

foreach ($existing_species_rows as $row) {
    $existing_species[] = $row['species_id'];
}

/* Submit update */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sql_status_guard = "
        SELECT notification_status
        FROM notifications
        WHERE id = :id
        LIMIT 1
    ";
    $stmt_status_guard = $database->prepare($sql_status_guard);
    $stmt_status_guard->execute([':id' => $id]);
    $live_status = strtoupper((string) ($stmt_status_guard->fetchColumn() ?? 'ACTIVE'));

    if ($live_status === 'COMPLETED') {
        $_SESSION['error'] = t('notification', 'cannot_modify_completed_notification');
        redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $id)));
    }

    if ($live_status === 'CANCELLED') {
        $_SESSION['error'] = t('notification', 'cannot_modify_cancelled_notification');
        redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $id)));
    }

    if (!csrf_verify()) {
        $errors[] = t('notification', 'invalid_csrf');
    }

    $vessel_master_id  = $_POST['vessel_master_id'] ?? null;
    $vessel_name       = trim($_POST['vessel_name'] ?? '');
    $registry_no       = trim($_POST['registry_no'] ?? '');
    $activity_type     = $_POST['activity_type'] ?? 'TRANSSHIPMENT';
    $notification_date = $_POST['notification_date'] ?? null;
    $notification_time = $_POST['notification_time'] ?? null;
    $remark            = trim($_POST['remark'] ?? '');

    $cc_numbers = $_POST['cc_no'] ?? [];
    $species_ids = $_POST['species_id'] ?? [];

    if ($notification_date === '') {
        $notification_date = null;
    }

    if ($notification_time === '') {
        $notification_time = null;
    }

    $validated_vessel = null;

    if (empty($errors)) {
        $vessel_master_id_int = filter_var($vessel_master_id, FILTER_VALIDATE_INT);

        if ($vessel_master_id_int === false || $vessel_master_id_int === null || $vessel_master_id_int <= 0) {
            $errors[] = $vessel_validation_error;
        } else {
            $sql_validate_vessel = "
                SELECT id, vessel_name, registry_id
                FROM vessel_master
                WHERE id = :id
                LIMIT 1
            ";
            $stmt_validate_vessel = $database->prepare($sql_validate_vessel);
            $stmt_validate_vessel->execute([
                ':id' => (int) $vessel_master_id_int
            ]);

            $validated_vessel = $stmt_validate_vessel->fetch(PDO::FETCH_ASSOC) ?: null;

            $changing_vessel = (int) $vessel_master_id_int !== (int) ($notification['vessel_master_id'] ?? 0);
            if (!$validated_vessel || ($changing_vessel && !VesselLicenseStatusService::hasActiveLicenseWithValidExpiry($database, (int) $vessel_master_id_int))) {
                $errors[] = $vessel_validation_error;
            } else {
                $db_vessel_name = trim((string) ($validated_vessel['vessel_name'] ?? ''));
                $db_registry_id = trim((string) ($validated_vessel['registry_id'] ?? ''));

                if (trim($vessel_name) !== $db_vessel_name || trim($registry_no) !== $db_registry_id) {
                    $errors[] = $vessel_validation_error;
                }
            }
        }
    }

    $display_licenses = [];
    if (!empty($vessel_master_id)) {
        $sql_licenses = "
            SELECT license_no
            FROM vessel_licenses
            WHERE vessel_id = :vessel_id
              AND (:keep_history = 1 OR is_active = 1)
            ORDER BY id ASC
        ";
        $stmt_licenses = $database->prepare($sql_licenses);
        $stmt_licenses->execute([
            ':vessel_id' => (int) $vessel_master_id,
            ':keep_history' => (int) ((int) $vessel_master_id === (int) ($notification['vessel_master_id'] ?? 0)),
        ]);
        $license_rows = $stmt_licenses->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($license_rows as $license_row) {
            $license_no = trim((string) ($license_row['license_no'] ?? ''));
            if ($license_no !== '') {
                $display_licenses[] = $license_no;
            }
        }
    }

    if (empty($errors)) {

        try {

            $database->beginTransaction();
            if ((int) $validated_vessel['id'] !== (int) ($notification['vessel_master_id'] ?? 0)
                && !VesselLicenseStatusService::hasActiveLicenseWithValidExpiry($database, (int) $validated_vessel['id'], true)) {
                throw new DomainException($vessel_validation_error);
            }

            /* Update notification */
            $v2_revision = VesselRiskFeature::LIVE_ENABLED
                ? ", vessel_risk_revision = REPLACE(UUID(), '-', ''), vessel_risk_reference_at = NOW(6)" : '';
            $sql_update = "
                UPDATE notifications
                SET
                    vessel_master_id = :vessel_master_id,
                    vessel_name = :vessel_name,
                    registry_no = :registry_no,
                    activity_type = :activity_type,
                    notification_date = :notification_date,
                    notification_time = :notification_time,
                    remark = :remark,
                    updated_at = NOW()
                    {$v2_revision}
                WHERE id = :id
                LIMIT 1
            ";

            $stmt_update = $database->prepare($sql_update);

            $stmt_update->execute([
                ':vessel_master_id'  => (int) $validated_vessel['id'],
                ':vessel_name'       => trim((string) ($validated_vessel['vessel_name'] ?? '')),
                ':registry_no'       => trim((string) ($validated_vessel['registry_id'] ?? '')) !== ''
                    ? trim((string) $validated_vessel['registry_id'])
                    : null,
                ':activity_type'     => $activity_type,
                ':notification_date' => $notification_date,
                ':notification_time' => $notification_time,
                ':remark'            => $remark !== '' ? $remark : null,
                ':id'                => $id
            ]);

            /* Reset CC */
            $sql_delete_cc = "
                DELETE FROM notification_cc
                WHERE notification_id = :notification_id
            ";

            $stmt_delete_cc = $database->prepare($sql_delete_cc);
            $stmt_delete_cc->execute([
                ':notification_id' => $id
            ]);

            $sql_insert_cc = "
                INSERT INTO notification_cc (
                    notification_id,
                    cc_no
                ) VALUES (
                    :notification_id,
                    :cc_no
                )
            ";

            $stmt_insert_cc = $database->prepare($sql_insert_cc);

            foreach ($cc_numbers as $cc_no) {
                $cc_no = trim($cc_no);

                if ($cc_no !== '') {
                    $stmt_insert_cc->execute([
                        ':notification_id' => $id,
                        ':cc_no' => $cc_no
                    ]);
                }
            }

            /* Reset Species */
            $sql_delete_species = "
                DELETE FROM notification_species
                WHERE notification_id = :notification_id
            ";

            $stmt_delete_species = $database->prepare($sql_delete_species);
            $stmt_delete_species->execute([
                ':notification_id' => $id
            ]);

            $sql_insert_species = "
                INSERT INTO notification_species (
                    notification_id,
                    species_id
                ) VALUES (
                    :notification_id,
                    :species_id
                )
            ";

            $stmt_insert_species = $database->prepare($sql_insert_species);

            foreach ($species_ids as $species_id) {
                if (!empty($species_id)) {
                    $stmt_insert_species->execute([
                        ':notification_id' => $id,
                        ':species_id' => $species_id
                    ]);
                }
            }

            $vessel_risk_service = new VesselRiskAssessmentService($database);
            $vessel_risk_token = VesselRiskFeature::LIVE_ENABLED
                ? null : $vessel_risk_service->markPending((int) $id);
            $database->commit();
            if ($vessel_risk_token !== null) {
                $vessel_risk_service->attempt((int) $id, (int) $session->get_user_id(), $vessel_risk_token);
            }
            
            $notification_label = (string)$id;

            if (!empty($vessel_name)) {
                $notification_label = $vessel_name;
            } elseif (!empty($registry_no)) {
                $notification_label = $registry_no;
            }
            audit_log(
                'NOTIFICATION_UPDATE',
                'notifications',
                $id,
                'Notification updated'
            );

            NotificationService::dispatch('NOTIFICATION_UPDATE', [
                'actor_id' => $session->get_user_id(),
                'message'  => sprintf(
                    t('notification', 'notification_updated_message'),
                    $notification_label
                )
            ]);

            if (VesselRiskFeature::LIVE_ENABLED) {
                try {
                    (new VesselRiskAssessmentV2Service($database))->startAfterCommit((int) $id, (int) $session->get_user_id());
                } catch (Throwable $e) {
                    error_log('Unable to start Vessel Risk V2 for committed Notification ' . $id . ': ' . $e);
                }
            }
            redirect_to(
                url_for('/inspector/notification/view.php?id=' . urlencode($id) . '#vessel-risk')
            );

        } catch (Throwable $e) {

            if ($database->inTransaction()) {
                $database->rollBack();
            }

            $errors[] = sprintf(t('notification', 'update_failed'), $e->getMessage());
        }
    }

    /* Keep POST value on error */
    $notification['vessel_master_id']  = $vessel_master_id;
    $notification['vessel_name']       = $vessel_name;
    $notification['registry_no']       = $registry_no;
    $notification['activity_type']     = $activity_type;
    $notification['notification_date'] = $notification_date;
    $notification['notification_time'] = $notification_time;
    $notification['remark']            = $remark;

    $existing_cc = $cc_numbers;
    $existing_species = $species_ids;
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">

        <h1 class="h3 mb-0 text-gray-800">
            <?php echo t('notification', 'edit_notification'); ?>
        </h1>

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary btn-sm">
            <?php echo t('notification', 'back'); ?>
        </a>

    </div>

    <?php if (!empty($errors)) { ?>

        <div class="alert alert-danger">

            <ul class="mb-0">

                <?php foreach ($errors as $error) { ?>
                    <li><?php echo h($error); ?></li>
                <?php } ?>

            </ul>

        </div>

    <?php } ?>

    <form method="post">

        <?php echo csrf_field(); ?>

        <div class="card shadow mb-4">

            <div class="card-header py-3">

                <h6 class="m-0 font-weight-bold text-primary">
                    <?php echo t('notification', 'notification_information'); ?>
                </h6>

            </div>

            <div class="card-body">

                <input type="hidden"
                       name="vessel_master_id"
                       id="vessel_master_id"
                       value="<?php echo h($notification['vessel_master_id']); ?>">

                <div class="form-row">

                    <div class="form-group col-md-6">

                        <label><?php echo t('notification', 'vessel_name'); ?></label>

                        <input type="text"
                               name="vessel_name"
                               id="vessel_name"
                               list="vesselList"
                               class="form-control"
                               autocomplete="off"
                               value="<?php echo h($notification['vessel_name']); ?>">

                        <datalist id="vesselList">

                            <?php foreach ($vessels as $vessel) { ?>
                                <option value="<?php echo h($vessel['vessel_name']); ?>">
                            <?php } ?>

                        </datalist>

                    </div>

                    <div class="form-group col-md-3">

                           <label>เลขทะเบียนเรือ / Registry No.</label>

                        <input type="text"
                               name="registry_no"
                               id="registry_no"
                               list="registryList"
                               class="form-control"
                               autocomplete="off"
                               value="<?php echo h($notification['registry_no']); ?>">

                           <datalist id="registryList"></datalist>

                    </div>

                    <div class="form-group col-md-3">

                        <label><?php echo t('notification', 'activity_type'); ?></label>

                        <select name="activity_type" class="form-control">

                            <option value="TRANSSHIPMENT"
                                <?php if ($notification['activity_type'] === 'TRANSSHIPMENT') echo 'selected'; ?>>
                                <?php echo t('notification', 'transshipment'); ?>
                            </option>

                            <option value="ICE_SUPPLY"
                                <?php if ($notification['activity_type'] === 'ICE_SUPPLY') echo 'selected'; ?>>
                                <?php echo t('notification', 'ice_supply'); ?>
                            </option>

                            <option value="OTHER"
                                <?php if ($notification['activity_type'] === 'OTHER') echo 'selected'; ?>>
                                <?php echo t('notification', 'other'); ?>
                            </option>

                        </select>

                    </div>

                </div>

                <div class="form-row">
                    <div class="form-group col-md-12">
                        <label>เลขใบอนุญาต / License No.</label>
                        <div class="form-control bg-light" style="min-height: 44px; height: auto;" id="license_display_box">
                            <div id="license_display_empty" class="text-muted"><?php echo empty($display_licenses) ? 'ไม่พบข้อมูลใบอนุญาต' : ''; ?></div>
                            <ul id="license_display_list" class="mb-0 pl-3">
                                <?php foreach ($display_licenses as $license_no) { ?>
                                    <li><?php echo h($license_no); ?></li>
                                <?php } ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <div class="form-row">

                    <div class="form-group col-md-3">

                        <label><?php echo t('notification', 'notification_date'); ?></label>

                        <input type="date"
                               name="notification_date"
                               class="form-control"
                               value="<?php echo h($notification['notification_date']); ?>">

                    </div>

                    <div class="form-group col-md-3">

                        <label><?php echo t('notification', 'notification_time'); ?></label>

                        <input type="time"
                               name="notification_time"
                               class="form-control"
                               value="<?php echo h(substr((string)$notification['notification_time'], 0, 5)); ?>">

                    </div>

                    <div class="form-group col-md-6">

                        <label>หมายเหตุ</label>

                        <input type="text"
                               name="remark"
                               class="form-control"
                               value="<?php echo h($notification['remark']); ?>">

                    </div>

                </div>

            </div>

        </div>

        <div class="card shadow mb-4">

            <div class="card-header py-3">

                <h6 class="m-0 font-weight-bold text-primary">
                    <?php echo t('notification', 'cc_numbers'); ?>
                </h6>

            </div>

            <div class="card-body">

                <?php for ($i = 0; $i < 5; $i++) { ?>

                    <div class="form-group">

                        <label><?php echo t('notification', 'cc_number_label'); ?> <?php echo $i + 1; ?></label>

                        <input type="text"
                               name="cc_no[]"
                               class="form-control"
                               value="<?php echo h($existing_cc[$i] ?? ''); ?>">

                    </div>

                <?php } ?>

            </div>

        </div>

        <div class="card shadow mb-4">

            <div class="card-header py-3">

                <h6 class="m-0 font-weight-bold text-primary">
                    <?php echo t('notification', 'species_information'); ?>
                </h6>

            </div>

            <div class="card-body">

                <?php for ($i = 0; $i < 5; $i++) { ?>

                    <div class="form-group">

                        <label><?php echo t('notification', 'species_label'); ?> <?php echo $i + 1; ?></label>

                        <select name="species_id[]" class="form-control">

                            <option value=""><?php echo t('notification', 'select_species'); ?></option>

                            <?php foreach ($species_list as $species) { ?>

                                <option value="<?php echo h($species['id']); ?>"
                                    <?php if (($existing_species[$i] ?? '') == $species['id']) echo 'selected'; ?>>

                                    <?php echo h($species['th_name']); ?>

                                    <?php if (!empty($species['en_name'])) { ?>
                                        (<?php echo h($species['en_name']); ?>)
                                    <?php } ?>

                                </option>

                            <?php } ?>

                        </select>

                    </div>

                <?php } ?>

            </div>

        </div>

        <div class="mb-4">

            <button type="submit" class="btn btn-primary">
                <?php echo t('notification', 'update'); ?>
            </button>

            <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
               class="btn btn-secondary">
                    <?php echo t('common', 'cancel'); ?>
            </a>

        </div>

    </form>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
const vessels = <?php echo json_encode($vessels, JSON_UNESCAPED_UNICODE); ?>;
const vesselLookupUrl = <?php echo json_encode(url_for('/inspector/notification/vessel_lookup.php')); ?>;
const mismatchMessage = <?php echo json_encode($vessel_validation_error); ?>;

const vesselNameInput = document.getElementById('vessel_name');
const registryInput = document.getElementById('registry_no');
const vesselMasterIdInput = document.getElementById('vessel_master_id');
const vesselList = document.getElementById('vesselList');
const registryList = document.getElementById('registryList');
const licenseDisplayList = document.getElementById('license_display_list');
const licenseDisplayEmpty = document.getElementById('license_display_empty');

let isProgrammaticUpdate = false;
let nameSearchTimer = null;
let registrySearchTimer = null;
const knownVessels = Array.isArray(vessels) ? vessels.slice() : [];

function clearNodeChildren(node) {
    while (node.firstChild) {
        node.removeChild(node.firstChild);
    }
}

function clearSelection() {
    vesselMasterIdInput.value = '';
    renderLicenses([]);
}

function renderLicenses(licenses) {
    clearNodeChildren(licenseDisplayList);

    if (!Array.isArray(licenses) || licenses.length === 0) {
        licenseDisplayEmpty.textContent = 'ไม่พบข้อมูลใบอนุญาต';
        return;
    }

    licenseDisplayEmpty.textContent = '';

    licenses.forEach(function (licenseNo) {
        const item = document.createElement('li');
        item.textContent = licenseNo;
        licenseDisplayList.appendChild(item);
    });
}

function loadLicenses(vesselId) {
    if (!vesselId) {
        renderLicenses([]);
        return;
    }

    fetch(vesselLookupUrl + '?action=licenses&vessel_master_id=' + encodeURIComponent(String(vesselId)), {
        credentials: 'same-origin'
    })
        .then(function (response) {
            return response.json();
        })
        .then(function (payload) {
            const licenses = payload && payload.success && payload.data && Array.isArray(payload.data.licenses)
                ? payload.data.licenses
                : [];
            renderLicenses(licenses);
        })
        .catch(function () {
            renderLicenses([]);
        });
}

function upsertKnownVessels(items) {
    if (!Array.isArray(items)) {
        return;
    }

    items.forEach(function (item) {
        const id = String(item.id || '');

        if (id === '') {
            return;
        }

        const idx = knownVessels.findIndex(function (existing) {
            return String(existing.id) === id;
        });

        if (idx === -1) {
            knownVessels.push(item);
        } else {
            knownVessels[idx] = item;
        }
    });
}

function fillNameDatalist(items) {
    clearNodeChildren(vesselList);

    items.forEach(function (item) {
        if (!item.vessel_name) {
            return;
        }

        const option = document.createElement('option');
        option.value = item.vessel_name;
        vesselList.appendChild(option);
    });
}

function fillRegistryDatalist(items) {
    clearNodeChildren(registryList);

    items.forEach(function (item) {
        if (!item.registry_id) {
            return;
        }

        const option = document.createElement('option');
        option.value = item.registry_id;
        registryList.appendChild(option);
    });
}

function searchVessels(searchType, query, onDone) {
    const q = String(query || '').trim();

    if (q === '') {
        onDone([]);
        return;
    }

    const url = vesselLookupUrl
        + '?search_type=' + encodeURIComponent(searchType)
        + '&q=' + encodeURIComponent(q);

    fetch(url, {
        credentials: 'same-origin'
    })
        .then(function (response) {
            return response.json();
        })
        .then(function (payload) {
            const items = payload && payload.success && Array.isArray(payload.data)
                ? payload.data
                : [];

            upsertKnownVessels(items);
            onDone(items);
        })
        .catch(function () {
            onDone([]);
        });
}

function applySelectedVessel(vessel) {
    if (!vessel) {
        clearSelection();
        return;
    }

    isProgrammaticUpdate = true;
    vesselMasterIdInput.value = String(vessel.id || '');
    vesselNameInput.value = vessel.vessel_name || '';
    registryInput.value = vessel.registry_id || '';
    isProgrammaticUpdate = false;

    loadLicenses(vessel.id);
}

function findVesselByName(name) {
    return knownVessels.find(function (item) {
        return String(item.vessel_name || '') === String(name || '');
    }) || null;
}

function findVesselByRegistry(registry) {
    return knownVessels.find(function (item) {
        return String(item.registry_id || '') === String(registry || '');
    }) || null;
}

vesselNameInput.addEventListener('input', function () {
    if (isProgrammaticUpdate) {
        return;
    }

    clearSelection();

    if (nameSearchTimer) {
        clearTimeout(nameSearchTimer);
    }

    const currentValue = vesselNameInput.value;
    nameSearchTimer = setTimeout(function () {
        searchVessels('name', currentValue, fillNameDatalist);
    }, 200);
});

registryInput.addEventListener('input', function () {
    if (isProgrammaticUpdate) {
        return;
    }

    clearSelection();

    if (registrySearchTimer) {
        clearTimeout(registrySearchTimer);
    }

    const currentValue = registryInput.value;
    registrySearchTimer = setTimeout(function () {
        searchVessels('registry', currentValue, fillRegistryDatalist);
    }, 200);
});

vesselNameInput.addEventListener('change', function () {

    const found = findVesselByName(vesselNameInput.value.trim());

    if (found) {
        applySelectedVessel(found);
    } else {
        vesselMasterIdInput.value = '';
        registryInput.value = '';
        renderLicenses([]);
    }
});

registryInput.addEventListener('change', function () {

    const found = findVesselByRegistry(registryInput.value.trim());

    if (found) {
        applySelectedVessel(found);
    } else {
        vesselMasterIdInput.value = '';
        vesselNameInput.value = '';
        renderLicenses([]);
    }
});

document.querySelector('form[method="post"]').addEventListener('submit', function (event) {
    if (String(vesselMasterIdInput.value || '').trim() === '') {
        event.preventDefault();
        alert(mismatchMessage);
    }
});

if (String(vesselMasterIdInput.value || '').trim() !== '') {
    loadLicenses(vesselMasterIdInput.value);
} else {
    renderLicenses([]);
}
</script>