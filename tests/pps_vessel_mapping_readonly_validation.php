<?php

function pps_mapping_readonly_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$projectRoot = dirname(__DIR__);
$indexPage = file_get_contents($projectRoot . '/public/pps_vessel_mapping/index.php');
$editPage = file_get_contents($projectRoot . '/public/pps_vessel_mapping/edit.php');

pps_mapping_readonly_assert(is_string($indexPage), 'Unable to read mapping index page.');
pps_mapping_readonly_assert(is_string($editPage), 'Unable to read mapping edit page.');

$managePermission = "in_array((string) (\$session->role ?? ''), ['superuser', 'admin'], true)";
pps_mapping_readonly_assert(
    substr_count($indexPage, $managePermission) === 1
    && substr_count($editPage, $managePermission) === 1,
    'Write controls must be limited to superuser and admin.'
);

foreach (['index' => $indexPage, 'edit' => $editPage] as $pageName => $page) {
    $postStart = strpos($page, 'if (is_post_request())');
    $writeRoleGuard = strpos($page, "require_roles(['superuser', 'admin']);", $postStart);
    $csrfCheck = strpos($page, 'if (!csrf_verify())', $postStart);

    pps_mapping_readonly_assert(
        $postStart !== false
        && $writeRoleGuard !== false
        && $csrfCheck !== false
        && $writeRoleGuard < $csrfCheck,
        ucfirst($pageName) . ' POST requests must require a write role before processing.'
    );
    pps_mapping_readonly_assert(
        strpos($page, "require_roles(['superuser', 'admin', 'liaison']);") !== false,
        ucfirst($pageName) . ' must continue allowing Liaison to view the page.'
    );
}

pps_mapping_readonly_assert(
    preg_match('/<\?php if \(\$can_manage_mapping\) \{\s*\?>\s*<form method="post" class="mt-3">/', $indexPage) === 1,
    'The Sync form must only render for write-authorized roles.'
);
pps_mapping_readonly_assert(
    strpos($indexPage, "t('common', \$can_manage_mapping ? 'edit' : 'view')") !== false,
    'The mapping list must show a view action instead of Edit for Liaison.'
);
pps_mapping_readonly_assert(
    preg_match('/<\?php if \(\$can_manage_mapping\) \{\s*\?>\s*<form method="post" class="border-top pt-3">/', $editPage) === 1,
    'The mapping change form must only render for write-authorized roles.'
);
pps_mapping_readonly_assert(
    substr_count($editPage, '<?php if ($can_manage_mapping && $show_confirm_button) { ?>') === 2,
    'The Confirm form and its script must only render for write-authorized roles.'
);
pps_mapping_readonly_assert(
    strpos($editPage, "\$can_manage_mapping ? 'vessel_mapping_edit_title' : 'vessel_mapping_view_title'") !== false,
    'Liaison must receive the read-only detail page title.'
);

echo "PASS: Liaison retains GET access and all PPS mapping POST requests require superuser/admin\n";
echo "PASS: Sync, Edit, mapping-change, and Confirm controls are restricted to superuser/admin\n";
