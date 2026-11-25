<?php

$root = dirname(__DIR__);
define('WWW_ROOT', PHP_SAPI === 'cli' ? '/urans_test' : '');
require_once $root . '/private/helpers/functions.php';
require_once $root . '/private/helpers/role_theme_helper.php';

$roles = ['admin', 'superuser', 'inspector', 'liaison', 'neighboring', 'executive', 'international'];
$language = 'en';
function t($group, $key)
{
    global $root, $language;
    static $resources = [];
    $resource = $language . '/' . $group;
    if (!isset($resources[$resource])) {
        $resources[$resource] = require $root . '/private/lang/' . $resource . '.php';
    }
    if (!array_key_exists($key, $resources[$resource])) {
        throw new RuntimeException('Missing translation: ' . $resource . '/' . $key);
    }
    return $resources[$resource][$key];
}

function sidebar_grouping_render(string $role, string $route): string
{
    global $root, $session;
    $session = (object) ['role' => $role];
    $_SERVER['REQUEST_URI'] = WWW_ROOT . $route;
    ob_start();
    include $root . '/private/shared/sidebars/sidebar_' . $role . '.php';
    return ob_get_clean();
}

function sidebar_grouping_xpath(string $html): DOMXPath
{
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return new DOMXPath($document);
}

function sidebar_grouping_node(DOMNode $node): array
{
    if ($node instanceof DOMText) {
        $text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
        return $text === '' ? [] : ['text' => $text];
    }
    if (!$node instanceof DOMElement) {
        return [];
    }
    $attributes = [];
    foreach ($node->attributes as $attribute) {
        $attributes[$attribute->name] = $attribute->value;
    }
    ksort($attributes);
    $children = [];
    foreach ($node->childNodes as $child) {
        $value = sidebar_grouping_node($child);
        if ($value !== []) { $children[] = $value; }
    }
    return [$node->tagName, $attributes, $children];
}

function sidebar_grouping_items(DOMXPath $xpath): array
{
    $items = [];
    foreach ($xpath->query('//*[@id="accordionSidebar"]/li') as $item) {
        $items[] = json_encode(sidebar_grouping_node($item), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    sort($items, SORT_STRING);
    return $items;
}

if (PHP_SAPI !== 'cli') {
    $role = $_GET['role'] ?? 'admin';
    $language = $_GET['lang'] ?? 'en';
    if (!in_array($role, $roles, true) || !in_array($language, ['th', 'en'], true)) {
        http_response_code(400);
        exit('Invalid sidebar preview');
    }
    $html = sidebar_grouping_render($role, $_GET['route'] ?? '/' . $role . '/index.php');
    $page_title = 'Sidebar navigation validation';
    include $root . '/private/shared/header.php';
    echo $html;
    echo '<div id="content-wrapper" class="d-flex flex-column"><div id="content"><nav class="navbar topbar bg-white">'
        . '<button id="sidebarToggleTop" class="btn d-md-none" aria-label="Toggle sidebar"><i class="fas fa-bars"></i></button>'
        . '</nav><main class="container-fluid"><h1>Sidebar navigation validation</h1><p>' . h($role . ' / ' . $language) . '</p></main></div></div></div>';
    foreach (['jquery/jquery.min.js', 'bootstrap/js/bootstrap.bundle.min.js', 'jquery-easing/jquery.easing.min.js'] as $script) {
        echo '<script src="/assets/' . h($script) . '"></script>';
    }
    echo '<script src="/assets/js/sb-admin-2.min.js"></script></body></html>';
    return;
}

$baselinePath = __DIR__ . '/fixtures/sidebar_navigation_baseline.json';
$capture = in_array('--capture-baseline', $argv, true);
$expected = $capture ? [] : json_decode(file_get_contents($baselinePath), true, 512, JSON_THROW_ON_ERROR);
if (!$capture) {
    // The superuser port menu now points to the read-only list.
    foreach (['th' => '7a5ef70ecba0497a574d47bdf2fd9c00243505dffb27f0f032d0146813a6d2c5',
              'en' => 'e82c6f64df8736df12aecf77caae62258055a47d2e506d436f77fa34ff5c8e10'] as $lang => $hash) {
        $language = $lang;
        foreach ($expected[$lang]['superuser']['links'] as &$link) {
            if ($link[0] === WWW_ROOT . '/ref_port/index.php') {
                $link[0] = WWW_ROOT . '/port/index.php';
                $link[1] = t('sidebar', 'menu_ports');
            }
        }
        unset($link);
        sort($expected[$lang]['superuser']['links']);
        $routes = &$expected[$lang]['superuser']['routes'];
        $routeIndex = array_search('/ref_port/index.php', $routes, true);
        if ($routeIndex === false) { throw new RuntimeException('Superuser port baseline route missing.'); }
        $routes[$routeIndex] = '/port/index.php';
        sort($routes, SORT_STRING);
        unset($routes);
        $expected[$lang]['superuser']['state_hash'] = $hash;
    }
}
$actual = [];
$groupOrder = ['analytics_risk', 'vessel_management', 'people_access', 'communication', 'master_data', 'system'];
$roleGroups = [
    'admin' => $groupOrder,
    'superuser' => ['analytics_risk', 'vessel_management', 'communication', 'master_data', 'system'],
    'inspector' => ['analytics_risk', 'vessel_management', 'communication', 'master_data'],
    'liaison' => ['analytics_risk', 'vessel_management', 'communication', 'master_data'],
    'neighboring' => ['analytics_risk', 'vessel_management', 'communication'],
    'executive' => ['analytics_risk'],
    'international' => ['analytics_risk', 'system'],
];
foreach (['th', 'en'] as $language) {
    foreach ($roles as $role) {
        $xpath = sidebar_grouping_xpath(sidebar_grouping_render($role, '/__idle__'));
        $links = [];
        $routes = ['/' . $role . '/index.php', '/__idle__', '/vessel/view.php?id=35', '/vessel/edit.php?id=35',
            '/vessel/snapshot.php?batch_id=1', '/pps/data/port_call_view.php?id=1', '/inspector/notification/risk_result.php',
            '/inspector/notification/view.php?id=1', '/compliance_records/view.php?id=1'];
        foreach ($xpath->query('//*[@id="accordionSidebar"]/li//a') as $link) {
            $links[] = [$link->getAttribute('href'), trim(preg_replace('/\s+/u', ' ', $link->textContent))];
            if ($link->getAttribute('href') !== '#') {
                $routes[] = substr($link->getAttribute('href'), strlen(WWW_ROOT));
            }
        }
        sort($links);
        $routes = array_values(array_unique($routes));
        sort($routes, SORT_STRING);
        $states = [];
        foreach ($routes as $route) {
            $states[$route] = sidebar_grouping_items(sidebar_grouping_xpath(sidebar_grouping_render($role, $route)));
        }
        $actual[$language][$role] = [
            'links' => $links,
            'item_count' => $xpath->query('//*[@id="accordionSidebar"]/li')->length,
            'routes' => $routes,
            'state_hash' => hash('sha256', json_encode($states, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
        ];
        if (!$capture) {
            if ($role === 'admin') {
                if ($xpath->query('//*[@id="collapseMachineLearning"] | //*[@id="accordionSidebar"]//a[contains(@href, "/admin/models") or contains(@href, "/transhipment_controls")]')->length !== 0
                    || $actual[$language][$role]['item_count'] !== 10 || count($links) !== 21) {
                    throw new RuntimeException('Admin must hide Machine Learning and Transhipment Control only.');
                }
            }
            if ($role === 'liaison') {
                $masterLinks = $xpath->query('//*[@id="accordionSidebar"]//a[@href="' . WWW_ROOT . '/vessel/vessel_master.php"]');
                $registryLinks = $xpath->query('//*[@id="collapseVesselRegistry"]//a[@href="' . WWW_ROOT . '/vessel/vessel_master.php"]');
                if ($masterLinks->length !== 1 || $registryLinks->length !== 1
                    || $actual[$language][$role]['item_count'] !== 7 || count($links) !== 13) {
                    throw new RuntimeException('Liaison must retain exactly one Vessel Master link inside Vessel Registry.');
                }
            }
            if ($actual[$language][$role] !== $expected[$language][$role]) {
                throw new RuntimeException('Menu/URL/label/active/collapse regression: ' . $role . '/' . $language);
            }
            $groups = [];
            foreach ($xpath->query('//*[@data-sidebar-section]') as $heading) {
                $group = $heading->getAttribute('data-sidebar-section');
                $groups[] = $group;
                $next = $heading->nextSibling;
                while ($next && !$next instanceof DOMElement) { $next = $next->nextSibling; }
                if (!$next instanceof DOMElement || $next->tagName !== 'li') {
                    throw new RuntimeException('Empty group: ' . $role . '/' . $group);
                }
            }
            if ($groups !== $roleGroups[$role]) {
                throw new RuntimeException('Wrong, missing or empty role groups: ' . $role);
            }
            $currentGroup = 'dashboard';
            foreach ($xpath->query('//*[@id="accordionSidebar"]/*') as $child) {
                if ($child->hasAttribute('data-sidebar-section')) {
                    $currentGroup = $child->getAttribute('data-sidebar-section');
                } elseif ($child->tagName === 'li') {
                    $link = $xpath->query('.//a[@href!="#"]', $child)->item(0);
                    $route = substr($link->getAttribute('href'), strlen(WWW_ROOT));
                    if ($route === '/' . $role . '/index.php') {
                        $expectedGroup = 'dashboard';
                    } elseif (strpos($route, '/vessel/') === 0) {
                        $expectedGroup = 'vessel_management';
                    } elseif (strpos($route, '/admin/users/') === 0) {
                        $expectedGroup = 'people_access';
                    } elseif (strpos($route, '/data_correction_message/') === 0) {
                        $expectedGroup = 'communication';
                    } elseif (strpos($route, '/audit_logs/') === 0) {
                        $expectedGroup = 'system';
                    } elseif (preg_match('#^/(ref_person|ref_port|port|pps|pps_vessel_mapping)/#', $route)) {
                        $expectedGroup = 'master_data';
                    } else {
                        $expectedGroup = 'analytics_risk';
                    }
                    if ($currentGroup !== $expectedGroup) {
                        throw new RuntimeException('Menu in wrong group: ' . $role . '/' . $route);
                    }
                }
            }
            foreach ($xpath->query('//*[@id="accordionSidebar"]//a[@data-toggle="collapse"]') as $toggle) {
                $id = ltrim($toggle->getAttribute('data-target'), '#');
                if ($xpath->query('//*[@id="' . $id . '"]')->length !== 1) {
                    throw new RuntimeException('Missing/duplicate collapse target: ' . $id);
                }
            }
            echo 'PASS: ' . $role . '/' . $language . ', ' . count($links) . ' links, '
                . count($routes) . " route states; expected menu and collapse states preserved\n";
        }
    }
}
if ($capture) {
    if (is_file($baselinePath)) { throw new RuntimeException('Refusing to overwrite the pre-change baseline.'); }
    if (!is_dir(dirname($baselinePath))) { mkdir(dirname($baselinePath), 0777, true); }
    file_put_contents($baselinePath, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    echo "Captured pre-change seven-role TH/EN menu and route-state baseline.\n";
}
