<!-- jQuery -->
<script src="<?php echo url_for('/assets/jquery/jquery.min.js'); ?>"></script>

<!-- Bootstrap -->
<script src="<?php echo url_for('/assets/bootstrap/js/bootstrap.bundle.min.js'); ?>"></script>

<!-- jQuery Easing -->
<script src="<?php echo url_for('/assets/jquery-easing/jquery.easing.min.js'); ?>"></script>

<!-- SB Admin -->
<script src="<?php echo url_for('/assets/js/sb-admin-2.min.js'); ?>"></script>

<?php if(!empty($extra_js)) { ?>

  <?php foreach($extra_js as $js) { ?>

    <script src="<?php echo h($js); ?>"></script>

  <?php } ?>

<?php } ?>

<?php if(!empty($page_script)) { ?>
  <script>
    <?php echo $page_script; ?>
  </script>
<?php } ?>

</body>
</html>