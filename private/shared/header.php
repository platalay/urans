<!DOCTYPE html>
<html lang="th">
<head>

  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">

  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta name="description" content="Unified Risk Assessment System for Neighboring Fishing Vessels">
  <meta name="author" content="Department of Fisheries">

  <link rel="icon" type="image/x-icon" href="<?php echo url_for('/assets/imgs/icon/32-logo-color.ico'); ?>">

  <title><?php echo h($page_title ?? 'URANS'); ?></title>

  <!-- Font Awesome -->
  <link href="<?php echo url_for('/assets/fontawesome-free/css/all.min.css'); ?>" rel="stylesheet" type="text/css">
  <!-- custom Css -->
  <link href="<?php echo url_for('/assets/css/custom.css'); ?>" rel="stylesheet" type="text/css">
  <!-- Google Font / Local Font can be replaced later -->
  <link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">

  <!-- SB Admin 2 -->
  <link href="<?php echo url_for('/assets/css/sb-admin-2.min.css'); ?>" rel="stylesheet">
  <link href="<?php echo url_for('/assets/css/theme.css'); ?>" rel="stylesheet">
  <link href="<?php echo url_for('/assets/css/sidebar-navigation.css'); ?>" rel="stylesheet">

  <?php if(!empty($extra_css)) { ?>
    <?php foreach($extra_css as $css) { ?>
      <link href="<?php echo h($css); ?>" rel="stylesheet">
    <?php } ?>
  <?php } ?>

</head>

<body id="page-top" class="<?php echo h(role_theme()); ?>">