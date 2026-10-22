<?php

function run_vessel_attachment_preview_validation(string $address): void
{
    $cookie = '';
    $token = '';
    $request = static function (string $route, string $role, string $lang, ?array $post = null, string $method = 'GET') use ($address, &$cookie, &$token): array {
        $headers = ['Cookie: ' . $cookie];
        if ($post !== null) {
            $method = 'POST';
            $post['ui_test_token'] = $token;
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $context = stream_context_create(['http' => [
            'method' => $method, 'header' => implode("\r\n", $headers),
            'content' => $post === null ? '' : http_build_query($post),
            'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15,
        ]]);
        $url = 'http://' . $address . '/vessel/' . $route
            . (strpos($route, '?') === false ? '?' : '&')
            . http_build_query(['test_role' => $role, 'test_lang' => $lang, 'test_documents' => '1', 'test_preview' => '1']);
        $body = file_get_contents($url, false, $context);
        foreach ($http_response_header as $header) {
            if (stripos($header, 'Set-Cookie: ') === 0) { $cookie = explode(';', substr($header, 12))[0]; }
        }
        return ['headers' => implode("\n", $http_response_header), 'body' => $body];
    };
    $page = $request('view.php?id=35', 'liaison', 'en');
    preg_match('/name="ui_test_token" value="([^"]+)"/', $page['body'], $matches);
    $token = $matches[1] ?? '';
    vessel_ui_assert($token !== '', 'Direct file requests require a valid session token.');
    foreach (['th', 'en'] as $lang) {
        foreach (['liaison', 'inspector', 'admin', 'neighboring', 'superuser', 'executive', 'international'] as $role) {
            $read = !in_array($role, ['executive', 'international'], true);
            $page = $request('view.php?id=35', $role, $lang);
            if ($read) {
                vessel_ui_assert(strpos($page['headers'], '200') !== false, 'View failed: ' . $role);
                $dom = new DOMDocument();
                @$dom->loadHTML('<?xml encoding="UTF-8">' . $page['body']);
                $xpath = new DOMXPath($dom);
                vessel_ui_assert($xpath->query('//button[contains(@class,"vessel-document-thumbnail")]/img')->length === 3, 'JPG/JPEG/PNG thumbnails missing.');
                vessel_ui_assert($xpath->query('//a[contains(@class,"vessel-document-pdf")]//i[contains(@class,"fa-file-pdf")]')->length === 1, 'PDF icon missing.');
                vessel_ui_assert($xpath->query('//*[@id="vessel-document-image-modal"]//button[@data-dismiss="modal"]')->length === 2, 'Modal close controls missing.');
                vessel_ui_assert($xpath->query('//form[@data-attachment-upload]')->length === ($role === 'liaison' ? 5 : 0), 'Upload UI permission incorrect.');
                vessel_ui_assert($xpath->query('//form[contains(@class,"js-document-deactivate")]')->length === ($role === 'liaison' ? 2 : 0), 'Owner deactivation permission incorrect.');
                vessel_ui_assert($xpath->query('//form[contains(@class,"js-document-reactivate")]')->length === ($role === 'liaison' ? 1 : 0), 'Owner reactivation permission incorrect.');
                foreach ($xpath->query('//button[@data-image-url]') as $button) {
                    vessel_ui_assert(strpos($button->getAttribute('data-image-url'), '/vessel/attachments/download.php?id=') === 0, 'Thumbnail bypasses authenticated endpoint.');
                }
                vessel_ui_assert(strpos($page['body'], 'attachments/vessels') === false && strpos($page['body'], 'resolved_path') === false, 'Storage path exposed.');
            } else {
                vessel_ui_assert(strpos($page['headers'], 'Location: /index.php') !== false, 'Denied role accessed view.');
            }
            foreach ([1 => 'image/png', 2 => 'image/jpeg', 3 => 'image/jpeg', 4 => 'application/pdf'] as $id => $mime) {
                foreach (['preview', 'download'] as $mode) {
                    $response = $request('attachments/download.php?id=' . $id . '&mode=' . $mode, $role, $lang);
                    if ($read) {
                        vessel_ui_assert(strpos($response['headers'], '200') !== false && strpos($response['headers'], 'Content-Type: ' . $mime) !== false, 'Direct document access failed: ' . $role);
                        vessel_ui_assert(strpos($response['headers'], 'Content-Disposition: ' . ($mode === 'preview' ? 'inline' : 'attachment')) !== false
                            && strpos($response['headers'], 'X-Content-Type-Options: nosniff') !== false, 'File response headers changed.');
                        vessel_ui_assert($mime === 'application/pdf' ? substr($response['body'], 0, 5) === '%PDF-' : getimagesizefromstring($response['body']) !== false, 'Invalid document bytes.');
                    } else {
                        vessel_ui_assert(strpos($response['headers'], 'Location: /index.php') !== false && $response['body'] === '', 'Unauthorized file exposure.');
                    }
                }
            }
            foreach (['upload', 'deactivate', 'reactivate'] as $action) {
                $response = $request('attachments/' . $action . '.php', $role, $lang, [
                    'vessel_id' => '35', 'attachment_id' => $role === 'liaison' ? 'invalid' : '1', 'document_type' => 'VESSEL_REGISTRATION',
                ]);
                if ($role !== 'liaison') {
                    vessel_ui_assert(strpos($response['headers'], 'Location: /index.php') !== false, 'Direct document write bypass: ' . $role . '/' . $action);
                } else {
                    vessel_ui_assert(strpos($response['headers'], '422') !== false, 'Liaison did not reach existing document validation.');
                }
            }
            echo 'PASS: ' . $lang . ' ' . $role . ' Thumbnail/PDF UI, Modal controls, ownership permissions and direct file access' . PHP_EOL;
        }
    }
    foreach (['id=../1', 'id=999', 'id=1&mode=invalid'] as $query) {
        $response = $request('attachments/download.php?' . $query, 'liaison', 'en');
        vessel_ui_assert(strpos($response['headers'], '404') !== false || strpos($response['headers'], '400') !== false, 'Invalid file request accepted.');
    }
    $head = $request('attachments/download.php?id=1&mode=preview', 'neighboring', 'en', null, 'HEAD');
    vessel_ui_assert(strpos($head['headers'], '200') !== false && $head['body'] === '', 'HEAD file access incorrect.');
    echo "PASS: direct JPG/JPEG/PNG/PDF responses, invalid IDs/mode, HEAD and seven-role matrix; synthetic private storage only\n";
}
