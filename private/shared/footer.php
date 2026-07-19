    </div>
    <!-- End of Main Content -->

    <!-- Footer -->
    <footer class="sticky-footer bg-white">

      <div class="container my-auto">

        <div class="copyright text-center my-auto">

          <span>
          <?php if (current_lang() === 'th') { ?>
            <?= h(sprintf(t('footer', 'copyright'), date('Y'))); ?>
          <?php } else { ?>
            <?= h(sprintf(t('footer', 'copyright'), date('Y'))); ?>
          <?php } ?>
      </span>

        </div>

      </div>

    </footer>
    <!-- End of Footer -->

  </div>
  <!-- End of Content Wrapper -->

</div>
<!-- End of Page Wrapper -->


<!-- Scroll To Top -->
<a class="scroll-to-top rounded" href="#page-top">
  <i class="fas fa-angle-up"></i>
</a>


<!-- Logout Modal -->
<div class="modal fade"
     id="logoutModal"
     tabindex="-1"
     role="dialog"
     aria-labelledby="logoutModalLabel"
     aria-hidden="true">

  <div class="modal-dialog"
       role="document">

    <div class="modal-content">

      <!-- Modal Header -->
      <div class="modal-header">

        <h5 class="modal-title"
            id="logoutModalLabel">

          <?php echo t('footer', 'logout'); ?>

        </h5>

        <button class="close"
                type="button"
                data-dismiss="modal"
          aria-label="<?php echo t('common', 'close'); ?>">

          <span aria-hidden="true">&times;</span>

        </button>

      </div>

      <!-- Modal Body -->
      <div class="modal-body">

        <?php echo t('footer', 'logout_confirm_message'); ?>

      </div>

      <!-- Modal Footer -->
      <div class="modal-footer">

        <button class="btn btn-secondary"
                type="button"
                data-dismiss="modal">

          <?php echo t('footer', 'cancel'); ?>

        </button>

        <a class="btn btn-primary"
           href="<?php echo url_for('/logout.php'); ?>">

          <?php echo t('footer', 'logout'); ?>

        </a>

      </div>

    </div>

  </div>

</div>