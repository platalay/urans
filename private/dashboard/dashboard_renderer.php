<?php

/**
 * Dashboard Renderer
 *
 * Version : v0.6.1
 * Purpose : Render dashboard widgets from layout configuration.
 */

if (!isset($dashboard_layout) || !is_array($dashboard_layout)) {
    return;
}

foreach ($dashboard_layout as $row) {

    echo '<div class="row">';

    foreach ($row as $widget) {

        $code  = $widget['code'] ?? '';
        $width = (int)($widget['width'] ?? 12);

        $service_file = PRIVATE_PATH . '/dashboard/services/' . $code . '_service.php';
        $widget_file  = PRIVATE_PATH . '/dashboard/widgets/' . $code . '.php';

        echo '<div class="col-xl-' . $width . ' col-lg-' . $width . ' mb-4">';

        if (file_exists($service_file)) {
            require_once $service_file;
        }

        if (file_exists($widget_file)) {
            include $widget_file;
        } else {
            echo '
                <div class="card border-left-danger shadow h-100 py-2">
                    <div class="card-body">
                        <strong>' . t('dashboard', 'widget_not_found') . ':</strong> ' . htmlspecialchars($code) . '
                    </div>
                </div>
            ';
        }

        echo '</div>';
    }

    echo '</div>';
}
