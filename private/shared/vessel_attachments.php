<?php
$document_groups = [['license_id'=>null,'document_type'=>'VESSEL_REGISTRATION','label'=>t('vessel','VESSEL_REGISTRATION'),'inactive_license'=>false]];
foreach ($licenses as $license) {
    $document_groups[] = ['license_id'=>(int)$license['id'],'document_type'=>'FISHING_LICENSE','label'=>t('vessel','FISHING_LICENSE') . ' | ' . $license['license_no'] . ' (ID ' . $license['id'] . ')','inactive_license'=>(int)$license['is_active'] !== 1];
}
?>
<div class="card shadow mb-4" id="vessel-documents">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary"><?= h(t('vessel','vessel_documents')); ?></h6>
    </div>
    <div class="card-body">
        <?php if ($attachment_error) { ?>
            <div class="alert alert-warning"><?= h(t('vessel','attachment_unavailable')); ?></div>
        <?php } else { ?>
            <?php foreach ($document_groups as $group) { ?>
                <section class="mb-4" data-document-license="<?= h($group['license_id'] === null ? '' : (string)$group['license_id']); ?>">
                    <h6 class="font-weight-bold text-primary border-bottom pb-2 text-break">
                        <?= h($group['label']); ?>
                        <?php if ($group['inactive_license']) { ?><span class="badge badge-secondary"><?= h(t('vessel','license_inactive')); ?></span><?php } ?>
                    </h6>
                    <?php $group_documents = array_filter($vessel_attachments, static function ($document) use ($group): bool { return $document['document_type'] === $group['document_type'] && ($document['license_id'] === null ? null : (int)$document['license_id']) === $group['license_id']; }); ?>
                    <?php if (!$group_documents) { ?><div class="small text-muted mb-2"><?= h(t('vessel','attachment_empty')); ?></div><?php } ?>
                    <?php foreach ($group_documents as $document) { ?>
                        <?php
                        $preview_url = url_for('/vessel/attachments/download.php?id=' . (int)$document['id'] . '&mode=preview');
                        $is_image = in_array($document['mime_type'], ['image/jpeg', 'image/png'], true);
                        ?>
                        <div class="d-flex flex-wrap align-items-start justify-content-between border-bottom py-2" id="attachment-<?= h((string)$document['id']); ?>" data-attachment-id="<?= h((string)$document['id']); ?>">
                            <?php if ($is_image) { ?>
                                <button type="button" class="vessel-document-thumbnail mr-3"
                                        data-toggle="modal" data-target="#vessel-document-image-modal"
                                        data-image-url="<?= h($preview_url); ?>" data-image-name="<?= h($document['original_file_name']); ?>"
                                        title="<?= h(t('vessel','attachment_preview')); ?>" aria-label="<?= h(t('vessel','attachment_preview') . ': ' . $document['original_file_name']); ?>">
                                    <img src="<?= h($preview_url); ?>" alt="<?= h($document['original_file_name']); ?>" loading="lazy" referrerpolicy="no-referrer">
                                </button>
                            <?php } elseif ($document['mime_type'] === 'application/pdf') { ?>
                                <a class="vessel-document-pdf mr-3" href="<?= h($preview_url); ?>" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"
                                   title="<?= h(t('vessel','attachment_preview')); ?>" aria-label="<?= h(t('vessel','attachment_preview') . ': ' . $document['original_file_name']); ?>">
                                    <i class="fas fa-file-pdf text-danger" aria-hidden="true"></i>
                                    <span class="small">PDF</span>
                                </a>
                            <?php } ?>
                            <div class="vessel-document-details text-break mr-2">
                                <div><?= h($document['original_file_name']); ?> <span class="badge <?= (int)$document['is_active'] === 1 ? 'badge-success' : 'badge-secondary'; ?>"><?= h(t('vessel',(int)$document['is_active'] === 1 ? 'attachment_active' : 'attachment_inactive')); ?></span></div>
                                <div class="small text-muted"><?= h((string)$document['uploaded_at']); ?> | <?= h((string)($document['uploader_name'] ?: $document['uploader_username'] ?: "\u{2014}")); ?> | <?= h(number_format((int)$document['file_size'] / 1024,1)); ?> KB</div>
                                <?php if ($document['description']) { ?><div class="small"><?= h($document['description']); ?></div><?php } ?>
                            </div>
                            <div class="d-inline-flex align-items-center my-1">
                                <a class="btn btn-outline-primary btn-sm mr-2" href="<?= url_for('/vessel/attachments/download.php?id=' . (int)$document['id'] . '&mode=preview'); ?>" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer" title="<?= h(t('vessel','attachment_preview')); ?>" aria-label="<?= h(t('vessel','attachment_preview')); ?>"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                <a class="btn btn-outline-primary btn-sm mr-2" href="<?= url_for('/vessel/attachments/download.php?id=' . (int)$document['id']); ?>" title="<?= h(t('vessel','attachment_download')); ?>" aria-label="<?= h(t('vessel','attachment_download')); ?>"><i class="fas fa-download" aria-hidden="true"></i></a>
                                <?php if ((int)$document['is_active'] === 1 && VesselAttachmentService::canDeactivate($current_role,$current_user_id,$document)) { ?>
                                    <form method="post" action="<?= url_for('/vessel/attachments/deactivate.php'); ?>" class="js-document-deactivate">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="vessel_id" value="<?= h((string)$id); ?>">
                                        <input type="hidden" name="attachment_id" value="<?= h((string)$document['id']); ?>">
                                        <button type="submit" class="btn btn-outline-secondary btn-sm" title="<?= h(t('vessel','attachment_deactivate')); ?>" aria-label="<?= h(t('vessel','attachment_deactivate')); ?>"><i class="fas fa-ban" aria-hidden="true"></i></button>
                                    </form>
                                <?php } elseif ((int)$document['is_active'] !== 1 && VesselAttachmentService::canDeactivate($current_role,$current_user_id,$document)) { ?>
                                    <form method="post" action="<?= url_for('/vessel/attachments/reactivate.php'); ?>" class="js-document-reactivate">
                                        <?= csrf_field(); ?>
                                        <input type="hidden" name="vessel_id" value="<?= h((string)$id); ?>">
                                        <input type="hidden" name="attachment_id" value="<?= h((string)$document['id']); ?>">
                                        <button type="submit" class="btn btn-outline-success btn-sm" title="<?= h(t('vessel','attachment_reactivate')); ?>" aria-label="<?= h(t('vessel','attachment_reactivate')); ?>"><i class="fas fa-undo" aria-hidden="true"></i></button>
                                    </form>
                                <?php } ?>
                            </div>
                        </div>
                    <?php } ?>
                    <?php if (VesselAttachmentService::canUpload($current_role)) { ?>
                        <form method="post" enctype="multipart/form-data" action="<?= url_for('/vessel/attachments/upload.php'); ?>" class="mt-3" data-attachment-upload>
                            <?= csrf_field(); ?>
                            <input type="hidden" name="vessel_id" value="<?= h((string)$id); ?>">
                            <input type="hidden" name="license_id" value="<?= h($group['license_id'] === null ? '' : (string)$group['license_id']); ?>">
                            <input type="hidden" name="document_type" value="<?= h($group['document_type']); ?>">
                            <div class="form-row">
                                <div class="form-group col-md-7"><label class="small"><?= h(t('vessel','attachment_files')); ?><input type="file" name="documents[]" class="form-control-file mt-1" accept=".pdf,.jpg,.jpeg,.png" multiple required></label></div>
                                <div class="form-group col-md-5"><label class="small d-block"><?= h(t('vessel','attachment_description')); ?><input type="text" name="description" maxlength="255" class="form-control form-control-sm mt-1"></label></div>
                            </div>
                            <button type="submit" class="btn btn-outline-primary btn-sm"><i class="fas fa-upload mr-1" aria-hidden="true"></i><?= h(t('vessel','attachment_upload')); ?></button>
                        </form>
                    <?php } ?>
                </section>
            <?php } ?>
        <?php } ?>
    </div>
</div>
<div class="modal fade" id="vessel-document-image-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="vessel-document-image-title">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-break" id="vessel-document-image-title"><?= h(t('vessel','attachment_preview')); ?></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="<?= h(t('vessel','attachment_close')); ?>"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body text-center">
                <img class="vessel-document-full-image" alt="" referrerpolicy="no-referrer">
                <div class="alert alert-warning d-none" role="alert" data-image-error><?= h(t('vessel','attachment_image_failed')); ?></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal"><?= h(t('vessel','attachment_close')); ?></button>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const imageModal = document.getElementById('vessel-document-image-modal');
    const fullImage = imageModal.querySelector('img');
    const imageError = imageModal.querySelector('[data-image-error]');
    fullImage.addEventListener('error', function () {
        if (fullImage.hasAttribute('src')) {
            fullImage.classList.add('d-none');
            imageError.classList.remove('d-none');
        }
    });
    $('#vessel-document-image-modal').on('show.bs.modal', function (event) {
        const trigger = event.relatedTarget;
        imageError.classList.add('d-none');
        fullImage.classList.remove('d-none');
        document.getElementById('vessel-document-image-title').textContent = trigger.dataset.imageName;
        fullImage.alt = trigger.dataset.imageName;
        fullImage.src = trigger.dataset.imageUrl;
    }).on('hidden.bs.modal', function () {
        fullImage.removeAttribute('src');
        fullImage.alt = '';
    });
    document.querySelectorAll('.js-document-deactivate').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            Swal.fire({text: <?= json_encode(t('vessel','attachment_deactivate_confirm')); ?>, icon: 'question', showCancelButton: true, confirmButtonText: <?= json_encode(t('topbar','confirm')); ?>, cancelButtonText: <?= json_encode(t('common','cancel')); ?>}).then(function (result) {
                if (result.isConfirmed) { form.querySelector('button').disabled = true; form.submit(); }
            });
        });
    });
    document.querySelectorAll('.js-document-reactivate').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            Swal.fire({text: <?= json_encode(t('vessel','attachment_reactivate_confirm')); ?>, icon: 'question', showCancelButton: true, confirmButtonText: <?= json_encode(t('topbar','confirm')); ?>, cancelButtonText: <?= json_encode(t('common','cancel')); ?>}).then(function (result) {
                if (result.isConfirmed) { form.querySelector('button').disabled = true; form.submit(); }
            });
        });
    });
});
</script>