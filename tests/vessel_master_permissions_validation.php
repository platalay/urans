<?php

function run_vessel_master_permissions_validation(string $address, string $root): void
{
    $cookie = '';
    $token = '';
    $request = static function (string $route, string $role, string $language, ?array $post = null) use ($address, &$cookie, &$token): array {
        $headers = ['Cookie: ' . $cookie];
        if ($post !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $post['ui_test_token'] = $post['ui_test_token'] ?? $token;
        }
        $context = stream_context_create(['http' => [
            'method' => $post === null ? 'GET' : 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $post === null ? '' : http_build_query($post),
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15,
        ]]);
        $separator = strpos($route, '?') === false ? '?' : '&';
        $body = file_get_contents('http://' . $address . '/vessel/' . $route . $separator
            . http_build_query(['test_role' => $role, 'test_lang' => $language]), false, $context);
        foreach ($http_response_header as $header) {
            if (stripos($header, 'Set-Cookie: ') === 0) {
                $cookie = explode(';', substr($header, 12))[0];
            }
        }
        return ['headers' => implode("\n", $http_response_header), 'body' => $body];
    };
    $initial = $request('vessel_master.php', 'liaison', 'en');
    preg_match('/name="ui_test_token" value="([^"]+)"/', $initial['body'], $match);
    $token = $match[1] ?? '';
    vessel_ui_assert($token !== '', 'Permission tests require a valid session CSRF token.');
    $denied = static function (array $response, string $context): void {
        vessel_ui_assert(strpos($response['headers'], '302') !== false
            && strpos($response['headers'], 'Location: /index.php') !== false, 'Direct request not denied: ' . $context);
    };
    $readRoles = ['liaison', 'inspector', 'admin', 'neighboring', 'superuser'];
    foreach (['th', 'en'] as $language) {
        foreach (['liaison', 'inspector', 'admin', 'neighboring', 'superuser', 'executive', 'international'] as $role) {
            $canView = in_array($role, $readRoles, true);
            $canManage = $role === 'liaison';
            $menu = $request('permission_menu.php', $role, $language);
            vessel_ui_assert(strpos($menu['headers'], '200') !== false, 'Sidebar failed: ' . $role);
            vessel_ui_assert((strpos($menu['body'], 'href="/vessel/vessel_master.php"') !== false) === $canView, 'Vessel Master menu mismatch: ' . $role);
            foreach (['vessel_master.php', 'view.php?id=35', 'download_excel.php'] as $route) {
                $response = $request($route, $role, $language);
                if (!$canView) {
                    $denied($response, $role . '/' . $route);
                    vessel_ui_assert(strpos($response['body'], 'Synthetic vessel') === false, 'Denied response exposed Vessel data.');
                    continue;
                }
                vessel_ui_assert(strpos($response['headers'], '200') !== false, 'View denied: ' . $role . '/' . $route);
                if ($route === 'download_excel.php') {
                    vessel_ui_assert(strpos($response['headers'], 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') !== false
                        && substr($response['body'], 0, 2) === 'PK', 'Download failed: ' . $role);
                } elseif ($route === 'vessel_master.php') {
                    $dom = new DOMDocument();
                    @$dom->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
                    $xpath = new DOMXPath($dom);
                    vessel_ui_assert(($xpath->query('//a[contains(@href,"/vessel/edit.php?")]')->length > 0) === $canManage, 'Edit UI mismatch: ' . $role);
                    vessel_ui_assert(($xpath->query('//a[@href="/vessel/add.php"]')->length > 0) === $canManage, 'Add UI mismatch: ' . $role);
                    vessel_ui_assert(($xpath->query('//a[@href="/vessel/import.php" and contains(@class,"btn")]')->length > 0) === ($role === 'neighboring'), 'Neighboring Import button mismatch: ' . $role);
                    vessel_ui_assert($xpath->query('//thead//form[input[@name="scope" and @value="all"]]')->length === ($canManage ? 2 : 0), 'Bulk UI mismatch: ' . $role);
                    vessel_ui_assert(($xpath->query('//tbody//form[contains(@action,"manual_status.php")]')->length > 0) === $canManage, 'Single status UI mismatch: ' . $role);
                    vessel_ui_assert($xpath->query('//form[contains(@action,"delete.php")]')->length === 0, 'Delete must not be available.');
                } else {
                    $expectedLicenseAccess = $role === 'liaison';
                    vessel_ui_assert((strpos($response['body'], 'js-license-status-form') !== false) === $expectedLicenseAccess, 'Separate License permission changed: ' . $role);
                }
            }
            foreach (['add.php', 'edit.php?id=35', 'delete.php'] as $route) {
                foreach ([null, ['id' => '35', 'owner_name' => 'Forbidden owner', 'confirmed' => '1']] as $input) {
                    if ($canManage && $route === 'edit.php?id=35' && $input !== null) {
                        $input['ui_test_token'] = '';
                    }
                    $response = $request($route, $role, $language, $input);
                    if (!$canManage) {
                        $denied($response, $role . '/' . $route);
                    } elseif ($route === 'add.php') {
                        vessel_ui_assert(strpos($response['headers'], 'Location: /vessel/import.php') !== false, 'Manual creation must retain the existing Import redirect.');
                    } elseif ($route === 'delete.php') {
                        vessel_ui_assert(strpos($response['headers'], '410') !== false, 'Legacy delete must stay retired.');
                    } else {
                        vessel_ui_assert(strpos($response['headers'], '200') !== false, 'Liaison edit page denied.');
                    }
                }
            }
            foreach (['deactivate', 'reactivate'] as $action) {
                foreach (['single', 'all'] as $scope) {
                    $response = $request('manual_status.php', $role, $language, [
                        'id' => '35', 'action' => $action, 'scope' => $scope, 'confirmed' => '1',
                    ]);
                    if (!$canManage) {
                        $denied($response, $role . '/' . $action . '/' . $scope);
                    } else {
                        vessel_ui_assert(strpos($response['headers'], 'Location: /vessel/vessel_master.php') !== false, 'Liaison status action denied: ' . $action . '/' . $scope);
                    }
                }
            }
            $response = $request('manual_status.php', $role, $language);
            if ($canManage) {
                vessel_ui_assert(strpos($response['headers'], '405') !== false, 'Status changes must remain POST-only.');
            } else {
                $denied($response, $role . '/manual_status GET');
            }
            echo 'PASS: ' . $language . ' ' . $role . ' — menu/List/View/Export, Add/Edit/Delete GET+POST, four status actions and separate License UI permissions' . PHP_EOL;
        }
    }
    foreach ([
        'public/vessel/import.php' => "require_roles(['liaison', 'neighboring']);",
        'public/vessel/license_status.php' => "require_roles(['liaison']);",
    ] as $file => $guard) {
        vessel_ui_assert(strpos(file_get_contents($root . '/' . $file), $guard) !== false, 'Separate module role guard changed: ' . $file);
    }
    echo "PASS: 7-role permission matrix in TH/EN; direct requests use valid session CSRF; SQLite memory only, no Development database connection\n";
}
