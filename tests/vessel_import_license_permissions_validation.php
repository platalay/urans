<?php

function run_vessel_import_license_permissions_validation(string $address): void
{
    $cookie = '';
    $token = '';
    $request = static function (string $route, string $role, string $language, ?array $post = null) use ($address, &$cookie, &$token): array {
        $headers = ['Cookie: ' . $cookie];
        if ($post !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $post['ui_test_token'] = $token;
        }
        $context = stream_context_create(['http' => [
            'method' => $post === null ? 'GET' : 'POST', 'header' => implode("\r\n", $headers),
            'content' => $post === null ? '' : http_build_query($post),
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15,
        ]]);
        $body = file_get_contents('http://' . $address . '/vessel/' . $route
            . (strpos($route, '?') === false ? '?' : '&')
            . http_build_query(['test_role' => $role, 'test_lang' => $language]), false, $context);
        foreach ($http_response_header as $header) {
            if (stripos($header, 'Set-Cookie: ') === 0) { $cookie = explode(';', substr($header, 12))[0]; }
        }
        return ['headers' => implode("\n", $http_response_header), 'body' => $body];
    };
    $initial = $request('view.php?id=35', 'liaison', 'en');
    preg_match('/name="ui_test_token" value="([^"]+)"/', $initial['body'], $matches);
    $token = $matches[1] ?? '';
    vessel_ui_assert($token !== '', 'A valid session CSRF token is required for direct requests.');
    $deny = static function (array $response, string $message): void {
        vessel_ui_assert(strpos($response['headers'], '302') !== false
            && strpos($response['headers'], 'Location: /index.php') !== false, $message);
    };
    foreach (['th', 'en'] as $language) {
        foreach (['liaison', 'inspector', 'admin', 'neighboring', 'superuser', 'executive', 'international'] as $role) {
            $manage = $role === 'liaison';
            $canImport = in_array($role, ['liaison', 'neighboring'], true);
            $read = !in_array($role, ['executive', 'international'], true);
            $menu = $request('permission_menu.php', $role, $language);
            vessel_ui_assert((strpos($menu['body'], 'href="/vessel/import.php"') !== false) === $canImport, 'Import menu mismatch: ' . $role);
            vessel_ui_assert((strpos($menu['body'], 'href="/vessel/batches/index.php"') !== false) === $read, 'History menu mismatch: ' . $role);
            foreach (['batches/index.php', 'batches/view.php?id=1', 'view.php?id=35'] as $route) {
                $response = $request($route, $role, $language);
                if (!$read) {
                    $deny($response, 'Read access was not denied: ' . $role . '/' . $route);
                    vessel_ui_assert(strpos($response['body'], 'permission-test.xlsx') === false
                        && strpos($response['body'], 'RELATED-TEST') === false, 'Denied page exposed history/License.');
                    continue;
                }
                vessel_ui_assert(strpos($response['headers'], '200') !== false, 'History/License view failed: ' . $role . '/' . $route);
                $dom = new DOMDocument();
                @$dom->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
                $xpath = new DOMXPath($dom);
                if ($route === 'view.php?id=35') {
                    vessel_ui_assert($xpath->query('//*[@data-license-id]')->length === 4, 'License history changed.');
                    vessel_ui_assert($xpath->query('//form[contains(@class,"js-license-status-form")]')->length === ($manage ? 4 : 0), 'License switch permission mismatch: ' . $role);
                } else {
                    vessel_ui_assert(($xpath->query('//a[@href="/vessel/import.php"]')->length > 0) === $canImport, 'Import button permission mismatch: ' . $role);
                }
            }
            foreach (['batch_history.php', 'snapshot.php?batch_id=1', 'warnings.php?batch_id=1', 'errors.php?batch_id=1'] as $route) {
                $response = $request($route, $role, $language);
                if ($read) {
                    vessel_ui_assert(strpos($response['headers'], 'Location: /vessel/batches/') !== false, 'History alias denied: ' . $role);
                } else {
                    $deny($response, 'History alias bypass: ' . $role);
                }
            }
            foreach (['import.php', 'import/process.php', 'upload_registry.php', 'download_import_template.php'] as $route) {
                foreach ([null, ['action' => 'merge_master', 'batch_id' => '1']] as $input) {
                    if ($canImport && $input !== null && $route === 'import/process.php') { continue; }
                    $response = $request($route, $role, $language, $input);
                    if (!$canImport) {
                        $deny($response, 'Direct Import bypass: ' . $role . '/' . $route);
                    } elseif ($route === 'import.php') {
                        vessel_ui_assert(strpos($response['headers'], '200') !== false
                            && strpos($response['body'], 'type="file"') !== false, 'Import upload form lost: ' . $role);
                    } elseif ($route === 'download_import_template.php') {
                        vessel_ui_assert(substr($response['body'], 0, 2) === 'PK', 'Import template download failed: ' . $role);
                    } elseif ($route === 'upload_registry.php' && $input !== null) {
                        vessel_ui_assert(strpos($response['headers'], '410') !== false, 'Retired merge behavior changed.');
                    } else {
                        vessel_ui_assert(strpos($response['headers'], 'Location: /vessel/import.php') !== false, 'Import routing changed: ' . $role);
                    }
                }
            }
            foreach (['0', '1'] as $active) {
                $response = $request('license_status.php', $role, $language, [
                    'vessel_id' => '35', 'license_id' => 'invalid', 'is_active' => $active,
                ]);
                if ($manage) {
                    vessel_ui_assert(strpos($response['headers'], '422') !== false, 'Liaison License request did not reach existing validation.');
                } else {
                    $deny($response, 'Direct License status bypass: ' . $role);
                    $valid = $request('license_status.php', $role, $language, [
                        'vessel_id' => '35', 'license_id' => '1', 'is_active' => $active,
                    ]);
                    $deny($valid, 'Valid direct License write bypass: ' . $role);
                }
            }
            $response = $request('license_status.php', $role, $language);
            if ($manage) {
                vessel_ui_assert(strpos($response['headers'], '405') !== false, 'Liaison License endpoint must remain POST-only.');
            } else {
                $deny($response, 'License GET bypass: ' . $role);
            }
            echo 'PASS: ' . $language . ' ' . $role . ' Import/History/License menu, UI and direct GET/POST permissions' . PHP_EOL;
        }
    }
    echo "PASS: seven-role Import/License permission matrix; valid session CSRF; synthetic in-memory SQLite, no Development database or migrations\n";
}
