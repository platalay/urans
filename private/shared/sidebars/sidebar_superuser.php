<!-- Page Wrapper -->
<div id="wrapper">

<!-- Sidebar -->
<ul class="navbar-nav sidebar sidebar-dark accordion"
    id="accordionSidebar">

  <!-- Sidebar Brand -->
  <a class="sidebar-brand d-flex align-items-center justify-content-center"
     href="<?php echo url_for('/superuser/index.php'); ?>">

    <div class="sidebar-brand-icon">

      <img src="<?php echo url_for('/assets/imgs/logos/png/white/logo-white.png'); ?>"
         alt="<?php echo h(t('sidebar', 'brand_logo_alt')); ?>"
           style="width:48px;height:48px;object-fit:contain;">

    </div>

    <div class="sidebar-brand-text mx-3">

      URANS <br>

      <small style="font-size:0.75rem;letter-spacing:1px;">
        <?php echo h(t('sidebar', 'brand_role_superuser')); ?>
      </small>

    </div>

  </a>

  <!-- Divider -->
  <hr class="sidebar-divider my-0">

  <li class="nav-item <?php echo is_active(['/superuser/index.php']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/superuser/index.php'); ?>">

      <i class="fas fa-fw fa-tachometer-alt"></i>

      <span><?php echo t('sidebar', 'menu_dashboard'); ?></span>

    </a>

  </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="analytics_risk">
    <i class="fas fa-fw fa-chart-line" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_analytics_risk')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/superuser/vessel_risk']); ?>">
    <a class="nav-link" href="<?php echo url_for('/superuser/vessel_risk/index.php'); ?>">
      <i class="fas fa-fw fa-ship"></i>
      <span><?php echo h(t('sidebar', 'menu_vessel_risk_configuration')); ?></span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active(['/statistics/index.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/statistics/index.php'); ?>">
      <i class="fas fa-fw fa-chart-bar"></i>
      <span><?php echo t('sidebar', 'menu_statistics_page'); ?></span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active(['/admin/models']); ?>">
      <a class="nav-link <?php echo is_menu_expanded(['/admin/models']) ? '' : 'collapsed'; ?>"
         href="#"
         data-toggle="collapse"
         data-target="#collapseMachineLearning"
         aria-expanded="<?php echo is_menu_expanded(['/admin/models']) ? 'true' : 'false'; ?>"
         aria-controls="collapseMachineLearning">
        <i class="fas fa-fw fa-brain"></i>
        <span><?= h(t('sidebar', 'menu_machine_learning')); ?></span>
      </a>

      <div id="collapseMachineLearning"
           class="collapse <?php echo is_active(['/admin/models'], true); ?>">

        <div class="bg-white py-2 collapse-inner rounded">

          <h6 class="collapse-header"><?= h(t('sidebar', 'menu_machine_learning')); ?></h6>

          <a class="collapse-item <?php echo is_active(['/admin/models/index.php']); ?>"
             href="<?php echo url_for('/admin/models/index.php'); ?>">
            <?= h(t('sidebar', 'menu_models')); ?>
          </a>

          <a class="collapse-item <?php echo is_active(['/admin/models/train.php']); ?>"
             href="<?php echo url_for('/admin/models/train.php'); ?>">
            <?= h(t('sidebar', 'menu_ml_train')); ?>
          </a>

        <a class="collapse-item <?php echo is_active(['/admin/models/definitions.php']); ?>"
           href="<?php echo url_for('/admin/models/definitions.php'); ?>">
          <?= h(t('sidebar', 'menu_ml_definitions')); ?>
        </a>
        </div>
      </div>
    </li>

  <li class="nav-item <?php echo is_active(['/compliance_records', '/compliance_record_types']); ?>">

      <a class="nav-link <?php echo is_menu_expanded(['/compliance_records', '/compliance_record_types']) ? '' : 'collapsed'; ?>"
         href="#"
         data-toggle="collapse"
         data-target="#collapseComplianceRecords"
         aria-expanded="<?php echo is_menu_expanded(['/compliance_records', '/compliance_record_types']) ? 'true' : 'false'; ?>"
         aria-controls="collapseComplianceRecords">

        <i class="fas fa-fw fa-balance-scale"></i>
        <span><?= h(t('sidebar', 'menu_compliance_records')); ?></span>

      </a>

       <div id="collapseComplianceRecords"
         class="collapse <?php echo is_active(['/compliance_records', '/compliance_record_types'], true); ?>">

        <div class="bg-white py-2 collapse-inner rounded">

          <h6 class="collapse-header"><?= h(t('sidebar', 'menu_compliance_records')); ?></h6>

          <a class="collapse-item <?php echo is_active(['/compliance_records']); ?>"
             href="<?php echo url_for('/compliance_records/index.php'); ?>">
            <?= h(t('compliance', 'all_records')); ?>
          </a>

          <a class="collapse-item <?php echo is_active(['/compliance_record_types']); ?>"
             href="<?php echo url_for('/compliance_record_types/index.php'); ?>">
            <?= h(t('compliance', 'record_type_management')); ?>
          </a>

        </div>
      </div>

    </li>

  <li class="nav-item <?php echo is_active(['/transhipment_controls']); ?>">
      <a class="nav-link" href="<?php echo url_for('/transhipment_controls/index.php'); ?>">
        <i class="fas fa-fw fa-exchange-alt"></i>
        <span><?php echo t('sidebar', 'menu_transhipment_controls'); ?></span>
      </a>
    </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="vessel_management">
    <i class="fas fa-fw fa-ship" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_vessel_management')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active([
      '/vessel/import.php',
        '/vessel/upload_registry.php',
        '/vessel/batch_history.php',
        '/vessel/batches',
        '/vessel/vessel_master.php',
        '/vessel/statistics'
    ]); ?>">

      <a class="nav-link <?php echo is_menu_expanded([
        '/vessel/import.php', '/vessel/upload_registry.php', '/vessel/batch_history.php',
        '/vessel/batches', '/vessel/vessel_master.php', '/vessel/statistics'
      ]) ? '' : 'collapsed'; ?>"
         href="#"
         data-toggle="collapse"
         data-target="#collapseVesselRegistry"
         aria-expanded="<?php echo is_menu_expanded([
           '/vessel/import.php', '/vessel/upload_registry.php', '/vessel/batch_history.php',
           '/vessel/batches', '/vessel/vessel_master.php', '/vessel/statistics'
         ]) ? 'true' : 'false'; ?>"
         aria-controls="collapseVesselRegistry">

        <i class="fas fa-fw fa-ship"></i>
        <span><?= h(t('vessel', 'menu_registry')); ?></span>

      </a>

      <div id="collapseVesselRegistry"
           class="collapse <?php echo is_active([
             '/vessel/import.php',
               '/vessel/upload_registry.php',
               '/vessel/batch_history.php',
               '/vessel/batches',
               '/vessel/vessel_master.php',
               '/vessel/statistics'
           ], true); ?>">

        <div class="bg-white py-2 collapse-inner rounded">

          <h6 class="collapse-header">
            <?= h(t('vessel', 'menu_registry')); ?>
          </h6>

          <a class="collapse-item <?php echo is_active(['/vessel/batches', '/vessel/batch_history.php']); ?>"
             href="<?php echo url_for('/vessel/batches/index.php'); ?>">
            <?= h(t('vessel', 'menu_batch_history')); ?>
          </a>

          <a class="collapse-item <?php echo is_active(['/vessel/vessel_master.php', '/vessel/view.php', '/vessel/edit.php']); ?>"
             href="<?php echo url_for('/vessel/vessel_master.php'); ?>">
            <?= h(t('vessel', 'menu_vessel_master')); ?>
          </a>

          <a class="collapse-item <?php echo is_active(['/vessel/statistics']); ?>"
             href="<?php echo url_for('/vessel/statistics/index.php'); ?>">
            <?= h(t('vessel', 'menu_statistics')); ?>
          </a>

        </div>
      </div>

    </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="communication">
    <i class="fas fa-fw fa-comment-dots" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_communication')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/data_correction_message']); ?>">
      <a class="nav-link" href="<?php echo url_for('/data_correction_message/index.php'); ?>">
        <i class="fas fa-fw fa-comment-dots"></i>
        <span><?php echo t('sidebar', 'menu_data_correction_message'); ?></span>
      </a>
    </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="master_data">
    <i class="fas fa-fw fa-database" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_master_data')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/ref_person']); ?>">
      <a class="nav-link" href="<?php echo url_for('/ref_person/index.php'); ?>">
        <i class="fas fa-fw fa-id-card"></i>
        <span><?php echo t('sidebar', 'menu_ref_person'); ?></span>
      </a>
    </li>

  <li class="nav-item <?php echo is_active(['/port']); ?>">
      <a class="nav-link" href="<?php echo url_for('/port/index.php'); ?>">
        <i class="fas fa-fw fa-anchor"></i>
        <span><?php echo t('sidebar', 'menu_ports'); ?></span>
      </a>
    </li>

  <li class="nav-item <?php echo is_active(['/pps', '/pps_vessel_mapping']); ?>">

      <a class="nav-link <?php echo is_menu_expanded(['/pps', '/pps_vessel_mapping']) ? '' : 'collapsed'; ?>"
         href="#"
         data-toggle="collapse"
         data-target="#collapsePPS"
         aria-expanded="<?php echo is_menu_expanded(['/pps', '/pps_vessel_mapping']) ? 'true' : 'false'; ?>"
         aria-controls="collapsePPS">

        <i class="fas fa-fw fa-file-excel"></i>
        <span><?= h(t('sidebar', 'menu_pps_data')); ?></span>

      </a>

      <div id="collapsePPS"
             class="collapse <?php echo is_active(['/pps', '/pps_vessel_mapping'], true); ?>">

        <div class="bg-white py-2 collapse-inner rounded">

          <h6 class="collapse-header">
            <?= h(t('sidebar', 'menu_pps_data')); ?>
          </h6>

          <a class="collapse-item <?php echo is_active(['/pps/import.php']); ?>"
             href="<?php echo url_for('/pps/import.php'); ?>">
            <?= h(t('pps', 'import_title')); ?>
          </a>

          <a class="collapse-item <?php echo is_active(['/pps/batches']); ?>"
             href="<?php echo url_for('/pps/batches/index.php'); ?>">
            <?= h(t('pps', 'batch_history')); ?>
          </a>

          <a class="collapse-item <?php echo is_active(['/pps/statistics']); ?>"
             href="<?php echo url_for('/pps/statistics/index.php'); ?>">
            <?= h(t('pps', 'statistics_title')); ?>
          </a>

           <a class="collapse-item <?php echo is_active(['/pps/data/port_calls.php', '/pps/data/port_call_view.php']); ?>"
             href="<?php echo url_for('/pps/data/port_calls.php'); ?>">
            <?= h(t('pps', 'pps_port_calls')); ?>
           </a>

           <a class="collapse-item <?php echo is_active(['/pps/data/catch_items.php']); ?>"
             href="<?php echo url_for('/pps/data/catch_items.php'); ?>">
            <?= h(t('pps', 'pps_catch_items')); ?>
           </a>

          <a class="collapse-item <?php echo is_active(['/pps_vessel_mapping']); ?>"
             href="<?php echo url_for('/pps_vessel_mapping/index.php'); ?>">
            <?= h(t('pps', 'pps_vessel_mapping')); ?>
          </a>

        </div>
      </div>

    </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="system">
    <i class="fas fa-fw fa-cogs" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_system')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/audit_logs']); ?>">
      <a class="nav-link" href="<?= url_for('/audit_logs/index.php'); ?>">
        <i class="fas fa-clipboard-list"></i>
        <span><?= h(t('sidebar', 'menu_audit_logs')); ?></span>
      </a>
    </li>

<!--
  <li class="nav-item <?php echo is_active(['/superuser/users']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/superuser/users/index.php'); ?>">

      <i class="fas fa-fw fa-users"></i>

      <span><?php echo t('sidebar', 'menu_users'); ?></span>

    </a>

  </li>-->

<!--
  <li class="nav-item <?php echo is_active(['/superuser/countries']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/superuser/countries/index.php'); ?>">

      <i class="fas fa-fw fa-globe"></i>

      <span><?php echo t('sidebar', 'menu_countries'); ?></span>

    </a>

  </li>-->

<!--
  <li class="nav-item <?php echo is_active(['/superuser/models']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/superuser/models/index.php'); ?>">

      <i class="fas fa-fw fa-brain"></i>

      <span><?php echo t('sidebar', 'menu_models'); ?></span>

    </a>

  </li>
  -->

  <hr class="sidebar-divider d-none d-md-block">

  <!-- Sidebar Toggler -->
  <div class="text-center d-none d-md-inline">

    <button class="rounded-circle border-0"
            id="sidebarToggle"></button>

  </div>

</ul>
<!-- End of Sidebar -->
