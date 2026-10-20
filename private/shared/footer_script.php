<!-- jQuery -->
<script src="<?php echo url_for('/assets/jquery/jquery.min.js'); ?>"></script>

<!-- Bootstrap -->
<script src="<?php echo url_for('/assets/bootstrap/js/bootstrap.bundle.min.js'); ?>"></script>

<!-- jQuery Easing -->
<script src="<?php echo url_for('/assets/jquery-easing/jquery.easing.min.js'); ?>"></script>

<!-- SB Admin -->
<script src="<?php echo url_for('/assets/js/sb-admin-2.min.js'); ?>"></script>

<!-- SweetAlert2 -->
<script src="<?php echo url_for('/assets/sweetalert2/sweetalert2.all.min.js'); ?>"></script>

<!-- notifications -->
<script>
  const NOTIFICATION_FETCH_URL = "<?= url_for('/notifications/fetch.php'); ?>";
  const NOTIFICATION_MARK_READ_URL = "<?= url_for('/notifications/mark_read.php'); ?>";
  const NOTIFICATION_MARK_ALL_READ_URL = "<?= url_for('/notifications/mark_all_read.php'); ?>";
  const NOTIFICATION_CSRF_TOKEN = "<?= csrf_token(); ?>";

  const LANG = {
    topbar: {
      notification: "<?= t('topbar', 'notification'); ?>",
      no_notifications: "<?= t('topbar', 'no_notifications'); ?>",
      no_new_notifications: "<?= t('topbar', 'no_new_notifications'); ?>",
      mark_all_read: "<?= t('topbar', 'mark_all_read'); ?>",
      mark_all_confirm_title: "<?= t('topbar', 'mark_all_confirm_title'); ?>",
      mark_all_confirm_text: "<?= t('topbar', 'mark_all_confirm_text'); ?>",
      confirm: "<?= t('topbar', 'confirm'); ?>",
      cancel: "<?= t('topbar', 'cancel'); ?>",
      success_title: "<?= t('topbar', 'success_title'); ?>",
      mark_all_success_message: "<?= t('topbar', 'mark_all_success_message'); ?>",
      error_title: "<?= t('topbar', 'error_title'); ?>",
      error_message: "<?= t('topbar', 'error_message'); ?>"
    },
    common: {
      search: "<?= t('common', 'search'); ?>"
    }
  };
</script>
<script src="<?php echo url_for('/assets/js/notifications.js'); ?>"></script>


<?php if(!empty($extra_js)) { ?>

  <?php foreach($extra_js as $js) { ?>

    <script src="<?php echo h($js); ?>"></script>

  <?php } ?>

<?php } ?>

<script src="<?php echo url_for('/assets/js/urans-datatables.js'); ?>"></script>

<?php if(!empty($page_script)) { ?>
  <script>
    <?php echo $page_script; ?>
  </script>
<?php } ?>

</body>
</html>