<?php

$root = dirname(__DIR__);
define('WWW_ROOT', '/urans_test');
require_once $root . '/private/helpers/functions.php';

class User
{
    public static array $calls = [];

    public static function find_by_id(int $id): array
    {
        self::$calls[] = $id;
        return ['id' => $id, 'profile_image' => 'inspector.png'];
    }
}

class NotificationService
{
    public static array $items = [];
    public static array $calls = [];

    public static function unread_count(int $id): int
    {
        self::$calls[] = ['count', $id];
        return count(self::$items);
    }

    public static function latest(int $id, int $limit): array
    {
        self::$calls[] = ['latest', $id, $limit];
        return array_slice(self::$items, 0, $limit);
    }
}

function t(string $section, string $key): string
{
    global $root;
    $messages = require $root . '/private/lang/' . $_SESSION['lang'] . '/' . $section . '.php';
    return $messages[$key];
}

function topbar_scope_render(array $caller): array
{
    extract($caller, EXTR_SKIP);
    ob_start();
    include dirname(__DIR__) . '/private/shared/topbar.php';
    $html = ob_get_clean();
    $after = get_defined_vars();
    $preserved = true;
    foreach ($caller as $key => $value) {
        if (!array_key_exists($key, $after) || $after[$key] !== $value) {
            $preserved = false;
        }
    }
    foreach (['show_top_search', 'show_notifications'] as $key) {
        if (array_key_exists($key, $caller) !== array_key_exists($key, $after)) {
            $preserved = false;
        }
    }
    return [$html, $preserved];
}

function topbar_scope_xpath(string $html): DOMXPath
{
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return new DOMXPath($document);
}

$failures = 0;
$assertions = 0;
function topbar_scope_check(bool $condition, string $label): void
{
    global $assertions, $failures;
    $assertions++;
    if (!$condition) {
        $failures++;
    }
    echo ($condition ? 'PASS: ' : 'FAIL: ') . $label . PHP_EOL;
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

foreach (['th', 'en'] as $language) {
    $_SESSION = ['lang' => $language];
    foreach (['unread', 'empty', 'disabled', 'anonymous'] as $context) {
        NotificationService::$items = $context === 'unread' ? array_map(static fn(int $id): array => [
            'id' => $id,
            'title' => 'Title <' . $id . '>',
            'message' => 'Message & ' . $id,
            'created_at' => '2026-12-02 02:51:00',
            'is_read' => 0,
        ], [236, 193, 194, 191, 192, 190, 189]) : [];
        NotificationService::$calls = [];
        User::$calls = [];
        $session = new class($context !== 'anonymous') {
            public string $full_name = 'Inspector <Scope>';
            public string $role = 'inspector';

            public function __construct(private bool $loggedIn) {}

            public function get_user_id(): int
            {
                return $this->loggedIn ? 4 : 0;
            }
        };
        $caller = [
            'session' => $session,
            'notification_id' => 11585,
            'notification_item' => ['caller' => true],
            'notification_title' => 'caller title',
            'notification_message' => 'caller message',
            'notification_created_at' => 'caller date',
            'notification_is_unread' => false,
            'notification_user_id' => 11585,
            'initial_notifications' => ['caller notifications'],
            'initial_unread_count' => 11585,
            'current_user' => ['id' => 11585],
            'current_lang' => 'caller language',
            'display_name' => 'caller name',
            'user_role' => 'caller role',
            'default_image' => 'caller default',
            'profile_image' => 'caller image',
            'profile_image_name' => 'caller image name',
        ];
        if ($context !== 'empty') {
            $caller['show_top_search'] = $context === 'unread';
            $caller['show_notifications'] = $context !== 'disabled';
        }
        [$html, $preserved] = topbar_scope_render($caller);
        $xpath = topbar_scope_xpath($html);
        $label = $language . '-' . $context;
        topbar_scope_check($preserved, $label . ' preserves caller variables, IDs and optional input presence');
        $items = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " topbar-notification-item ")]');
        $ids = [];
        foreach ($items as $item) {
            $ids[] = (int) $item->getAttribute('data-id');
        }
        topbar_scope_check($ids === ($context === 'unread' ? [236, 193, 194, 191, 192] : []), $label . ' keeps system notification IDs and five-item limit');
        topbar_scope_check(NotificationService::$calls === (
            in_array($context, ['unread', 'empty'], true) ? [['count', 4], ['latest', 4, 5]] : []
        ), $label . ' preserves notification query policy');
        topbar_scope_check($xpath->query('//*[@id="topSearch"]')->length === (int) ($context === 'unread'), $label . ' preserves search visibility');
        topbar_scope_check($xpath->query('//*[@id="alertsDropdown"]')->length === (int) ($context !== 'disabled'), $label . ' preserves notification visibility');
        topbar_scope_check($xpath->evaluate('normalize-space(//*[@id="languageDropdown"])') === strtoupper($language)
            && $xpath->query('//a[@aria-current="true" and contains(@href, "lang=' . $language . '")]')->length === 1,
            $label . ' preserves language state');
        $profile = $xpath->query('//*[@id="show_user_picture"]')->item(0);
        topbar_scope_check($profile instanceof DOMElement && $profile->getAttribute('src') === url_for(
            $context === 'anonymous' ? '/assets/imgs/default-user.svg' : '/uploads/profile/inspector.png'
        ) && User::$calls === ($context === 'anonymous' ? [] : [4]), $label . ' preserves profile lookup and image');
        topbar_scope_check($xpath->evaluate('normalize-space(//*[@id="userDropdown"])') === 'Inspector <Scope> (inspector)'
            && !str_contains($html, 'Inspector <Scope>'), $label . ' preserves escaped display name and role');
        if ($context !== 'disabled') {
            topbar_scope_check($xpath->evaluate('normalize-space(//*[@id="alert-count"])') === ($context === 'unread' ? '7' : '')
                && $xpath->query('//*[@id="alert-count" and contains(@style, "' . ($context === 'unread' ? 'display:inline-block' : 'display:none') . '")]')->length === 1,
                $label . ' preserves unread badge and visibility');
            topbar_scope_check($context === 'unread'
                ? (str_contains($html, 'Title &lt;192&gt;') && str_contains($html, 'Message &amp; 192'))
                : str_contains($html, t('topbar', 'no_notifications')), $label . ' preserves escaped items or empty state');
        }
        echo 'RENDER: ' . $label . ' ' . hash('sha256', $html) . PHP_EOL;
    }
}

restore_error_handler();
echo 'Assertions: ' . $assertions . '; failures: ' . $failures . PHP_EOL;
exit($failures === 0 ? 0 : 1);
