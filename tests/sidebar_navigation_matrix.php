<?php

$_SERVER['SCRIPT_NAME'] = '/urans/public/sidebar_navigation_matrix.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
require_once dirname(__DIR__) . '/private/initialize.php';

$sidebarFiles = [
    'superuser' => 'sidebar_superuser.php',
    'admin' => 'sidebar_admin.php',
    'inspector' => 'sidebar_inspector.php',
    'liaison' => 'sidebar_liaison.php',
    'neighboring' => 'sidebar_neighboring.php',
    'international' => 'sidebar_international.php',
    'executive' => 'sidebar_executive.php',
];

function sidebar_matrix_assert(bool $condition, string $message, array &$failures): void
{
    if (!$condition) {
        $failures[] = $message;
    }
}

function sidebar_matrix_render(string $role, string $file, string $requestUri): DOMXPath
{
    global $session;

    $session = (object) ['role' => $role];
    $_SERVER['REQUEST_URI'] = $requestUri;
    ob_start();
    include dirname(__DIR__) . '/private/shared/sidebars/' . $file;
    $html = ob_get_clean();

    $document = new DOMDocument();
    $previousErrorMode = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previousErrorMode);

    return new DOMXPath($document);
}

function sidebar_matrix_has_class(DOMElement $element, string $class): bool
{
    $classes = preg_split('/\s+/', trim($element->getAttribute('class')));
    return in_array($class, $classes, true);
}

$failures = [];
$roleCounts = [];
$testedRoutes = 0;

foreach ($sidebarFiles as $role => $file) {
    $baseXPath = sidebar_matrix_render($role, $file, '/urans/__sidebar_matrix_idle__');
    $menuLinks = $baseXPath->query(
        "//*[@id='accordionSidebar']//a[contains(concat(' ', normalize-space(@class), ' '), ' nav-link ') or contains(concat(' ', normalize-space(@class), ' '), ' collapse-item ')]"
    );
    $routeableLinks = [];

    foreach ($menuLinks as $menuLink) {
        if (!$menuLink instanceof DOMElement) {
            continue;
        }

        $href = trim($menuLink->getAttribute('href'));
        if ($href === '' || $href === '#') {
            continue;
        }

        $path = (string) parse_url($href, PHP_URL_PATH);
        if ($path === '') {
            continue;
        }

        $routeableLinks[] = [
            'href' => $href,
            'path' => $path,
            'is_submenu' => sidebar_matrix_has_class($menuLink, 'collapse-item'),
            'label' => trim(preg_replace('/\s+/', ' ', $menuLink->textContent)),
        ];
    }

    $roleCounts[$role] = count($routeableLinks);

    foreach ($routeableLinks as $link) {
        $testedRoutes++;
        $requestUri = $link['path'] . '?sidebar_matrix=1';
        $routeXPath = sidebar_matrix_render($role, $file, $requestUri);
        $anchors = $routeXPath->query(
            "//*[@id='accordionSidebar']//a[contains(concat(' ', normalize-space(@class), ' '), ' nav-link ') or contains(concat(' ', normalize-space(@class), ' '), ' collapse-item ')]"
        );
        $matchingLinks = [];

        foreach ($anchors as $anchor) {
            if (!$anchor instanceof DOMElement || $anchor->getAttribute('href') !== $link['href']) {
                continue;
            }
            if (sidebar_matrix_has_class($anchor, 'collapse-item') !== $link['is_submenu']) {
                continue;
            }
            $matchingLinks[] = $anchor;
        }

        $active = count($matchingLinks) > 0;
        $expanded = 'n/a';
        $parentName = '-';

        foreach ($matchingLinks as $matchingLink) {
            if ($link['is_submenu']) {
                $active = $active && sidebar_matrix_has_class($matchingLink, 'active');
            }
            $parent = $matchingLink->parentNode;
            while ($parent instanceof DOMElement && !sidebar_matrix_has_class($parent, 'nav-item')) {
                $parent = $parent->parentNode;
            }

            if ($parent instanceof DOMElement) {
                $active = $active && sidebar_matrix_has_class($parent, 'active');
                $parentLink = $routeXPath->query(".//a[contains(concat(' ', normalize-space(@class), ' '), ' nav-link ')]", $parent)->item(0);
                if ($parentLink instanceof DOMElement && $parentLink->getAttribute('href') === '#') {
                    $expanded = 'false';
                    $collapse = $routeXPath->query(".//div[contains(concat(' ', normalize-space(@class), ' '), ' collapse ')]", $parent)->item(0);
                    if ($collapse instanceof DOMElement) {
                        $expanded = sidebar_matrix_has_class($collapse, 'show') ? 'true' : 'false';
                    }
                    $parentName = trim(preg_replace('/\s+/', ' ', $parentLink->textContent));
                    $active = $active
                        && $expanded === 'true'
                        && $parentLink->getAttribute('aria-expanded') === 'true'
                        && !sidebar_matrix_has_class($parentLink, 'collapsed');
                } elseif ($parentLink instanceof DOMElement) {
                    $parentName = trim(preg_replace('/\s+/', ' ', $parentLink->textContent));
                }
            }
        }

        $collapseToggles = $routeXPath->query("//*[@id='accordionSidebar']//a[@data-toggle='collapse']");
        foreach ($collapseToggles as $collapseToggle) {
            if (!$collapseToggle instanceof DOMElement) {
                continue;
            }

            $toggleParent = $collapseToggle->parentNode;
            while ($toggleParent instanceof DOMElement && !sidebar_matrix_has_class($toggleParent, 'nav-item')) {
                $toggleParent = $toggleParent->parentNode;
            }

            $shouldExpand = false;
            if ($toggleParent instanceof DOMElement) {
                $childLinks = $routeXPath->query(
                    ".//a[contains(concat(' ', normalize-space(@class), ' '), ' collapse-item ')]",
                    $toggleParent
                );
                foreach ($childLinks as $childLink) {
                    if ($childLink instanceof DOMElement && $childLink->getAttribute('href') === $link['href']) {
                        $shouldExpand = true;
                        break;
                    }
                }
            }

            $targetId = ltrim($collapseToggle->getAttribute('data-target'), '#');
            $panel = $targetId !== '' ? $routeXPath->query("//*[@id='" . $targetId . "']")->item(0) : null;
            $isExpanded = $panel instanceof DOMElement && sidebar_matrix_has_class($panel, 'show');
            $stateMatches = $isExpanded === $shouldExpand
                && $collapseToggle->getAttribute('aria-expanded') === ($shouldExpand ? 'true' : 'false')
                && sidebar_matrix_has_class($collapseToggle, 'collapsed') !== $shouldExpand;

            sidebar_matrix_assert(
                $stateMatches,
                $role . ' collapse state mismatch at ' . $requestUri . ' for ' . trim($collapseToggle->textContent),
                $failures
            );
        }

        $state = $link['is_submenu'] ? $expanded : 'n/a';
        $result = $active ? 'PASS' : 'FAIL';
        echo implode('|', [
            'MATRIX',
            $role,
            $parentName,
            $link['is_submenu'] ? $link['label'] : '-',
            $state,
            $active ? 'active' : 'inactive',
            $result,
        ]) . PHP_EOL;

        sidebar_matrix_assert(
            $active,
            $role . ' / ' . $parentName . ' / ' . $link['label'] . ' failed at ' . $requestUri,
            $failures
        );
    }
}

echo 'TOTAL_ROLES=' . count($sidebarFiles) . PHP_EOL;
echo 'TOTAL_MENU_ROUTES=' . $testedRoutes . PHP_EOL;
echo 'ROLE_ROUTE_COUNTS=' . json_encode($roleCounts, JSON_UNESCAPED_UNICODE) . PHP_EOL;

if (!empty($failures)) {
    foreach ($failures as $failure) {
        fwrite(STDERR, 'FAIL: ' . $failure . PHP_EOL);
    }
    exit(1);
}

echo "PASS: all rendered sidebar routes have the expected active and expanded state\n";
