
<?php

define('ROOT_PATH', dirname(__DIR__));

require_once ROOT_PATH . '/private/initialize.php';

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="utf-8">

    <meta http-equiv="X-UA-Compatible"
          content="IE=edge">

    <meta name="viewport"
          content="width=device-width, initial-scale=1, shrink-to-fit=no">

    <meta name="description"
          content="Unified Risk Assessment System for Neighboring Fishing Vessels">

    <meta name="author"
          content="">

    <title>
        URANS - Unified Risk Assessment System
    </title>

    <!-- Font Awesome -->
    <link href="<?php echo url_for('/assets/vendor/fontawesome-free/css/all.min.css'); ?>"
          rel="stylesheet"
          type="text/css">

    <!-- Global CSS -->
    <link href="<?php echo url_for('/assets/css/global.css'); ?>"
          rel="stylesheet">

</head>

<body class="landing-bg">

    <div class="landing-card">

        <!-- Logo -->
        <img src="<?php echo url_for('/assets/imgs/logos/png/color/logo-horizontal-color.png'); ?>"
             alt="URANS Logo"
             class="landing-main-logo">

        <!-- Title -->
        <h1 class="landing-title">
            Unified Risk Assessment System
        </h1>

        <!-- Subtitle -->
        <h2 class="landing-title">
            For Neighboring Fishing Vessels
        </h2>

        <!-- Under Text -->
        <p class="landing-subtitle">
            under Port State Measures (Thailand)
        </p>

        <!-- Description -->
        <p class="landing-desc">

            A decision-support system for assessing
            the risk of illegal fishing by neighboring
            vessels landing at Thai ports under
            Port State Measures (PSM).

        </p>

        <!-- Login Button -->
        <a href="<?php echo url_for('/login.php'); ?>"
           class="landing-btn">

            Login

        </a>

        <!-- Support -->
        <p class="landing-support">

            Developed with support from SEAFDEC
            under the BOBLME II Project.

        </p>

        <!-- Logos -->
        <div class="landing-logos">

            <img src="<?php echo url_for('/assets/imgs/seafdec.png'); ?>"
                 alt="SEAFDEC Logo"
                 class="landing-seafdec-logo">

            <img src="<?php echo url_for('/assets/imgs/department_of_fisheries.png'); ?>"
                 alt="Department of Fisheries Logo"
                 class="landing-dof-logo">

        </div>

        <!-- Footer -->
        <p class="landing-footer">

            This system is intended for authorized
            users only. Access to information is
            subject to applicable laws and regulations.

        </p>

    </div>

    <!-- Scripts -->
    <script src="<?php echo url_for('/assets/vendor/jquery/jquery.min.js'); ?>"></script>

    <script src="<?php echo url_for('/assets/vendor/bootstrap/js/bootstrap.bundle.min.js'); ?>"></script>

    <script src="<?php echo url_for('/assets/vendor/jquery-easing/jquery.easing.min.js'); ?>"></script>

    <script src="<?php echo url_for('/assets/js/sb-admin-2.min.js'); ?>"></script>

</body>

</html>