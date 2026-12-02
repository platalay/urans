<?php
declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__) . '/private/config/config.php');
$keys = ['APP_ENV', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_CHARSET', 'SESSION_NAME', 'CSRF_TOKEN_NAME'];
$defaults = ['development', 'localhost', 'urans', 'root', '', 'utf8mb4', 'URANS_SESSION', 'csrf_token'];
$values = ['production', '127.0.0.1', 'synthetic_config', 'synthetic_user', 'synthetic-only-secret', 'utf8mb4', 'SYNTHETIC_SESSION', 'synthetic_csrf'];
$directory = sys_get_temp_dir() . '/urans_config_test_' . bin2hex(random_bytes(6));
mkdir($directory . '/private/config', 0777, true);
$config = $directory . '/private/config/config.php';
$envFile = $directory . '/.env';
$child = $directory . '/worker.php';
$bootstrap = $directory . '/private/initialize.php';
$legacyBootstrap = $directory . '/public/notifications/datatable.php';
$webRootHelper = $directory . '/private/helpers/www_root.php';
mkdir(dirname($webRootHelper), 0777, true);
mkdir(dirname($legacyBootstrap), 0777, true);
copy(dirname(__DIR__) . '/private/helpers/www_root.php', $webRootHelper);
try {
    foreach (['missing-process', 'conflicting-process', 'process-only', 'defaults', 'empty-request'] as $scenario) {
        $fixture = '';
        if (in_array($scenario, ['missing-process', 'conflicting-process', 'empty-request'], true)) {
            foreach ($keys as $index => $key) {
                $fixture .= $key . '=' . ($scenario === 'empty-request' ? '' : $values[$index]) . "\n";
            }
            file_put_contents($envFile, $fixture);
        } elseif (is_file($envFile)) {
            unlink($envFile);
        }
        $interruption = '';
        if ($scenario === 'missing-process' || $scenario === 'conflicting-process') {
            foreach ($keys as $key) {
                $interruption .= 'putenv(' . var_export($key . ($scenario === 'conflicting-process' ? '=conflicting-process-value' : ''), true) . ");\n";
            }
        } elseif ($scenario === 'empty-request') {
            foreach ($keys as $key) { $interruption .= 'putenv(' . var_export($key . '=must-not-override-empty-request', true) . ");\n"; }
        }
        // Inject only in the isolated copy, at the observed race boundary after loading .env.
        $copied = str_replace('// Application environment', $interruption . '// Application environment', $source, $count);
        if ($count !== 1) { throw new RuntimeException('Configuration test boundary changed.'); }
        file_put_contents($config, $copied);
        $expected = in_array($scenario, ['defaults', 'empty-request'], true) ? $defaults : $values;
        $processValues = $scenario === 'process-only' ? array_combine($keys, $values) : [];
        file_put_contents($child, '<?php
$keys = ' . var_export($keys, true) . ';
foreach ($keys as $key) { unset($_ENV[$key], $_SERVER[$key]); putenv($key); }
foreach (' . var_export($processValues, true) . ' as $key => $value) { putenv($key . "=" . $value); }
require ' . var_export($config, true) . ';
$expected = ' . var_export(array_combine($keys, $expected), true) . ';
foreach ($expected as $key => $value) {
    if (constant($key) !== $value) { fwrite(STDERR, "FAIL: configuration mismatch for " . $key . PHP_EOL); exit(1); }
}
echo "PASS: configuration ' . $scenario . '" . PHP_EOL;');
        $process = proc_open([PHP_BINARY, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) { throw new RuntimeException('Could not start configuration worker.'); }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
        echo $stdout;
        if ($exit !== 0) { throw new RuntimeException('Configuration regression failed: ' . $scenario . "\n" . $stderr); }
    }

    $initialize = file_get_contents(dirname(__DIR__) . '/private/initialize.php');
    $boundary = strpos($initialize, "require_once(DATABASE_PATH . '/Database.php');");
    if ($boundary === false) { throw new RuntimeException('Bootstrap test boundary changed.'); }
    file_put_contents($bootstrap, substr($initialize, 0, $boundary));
    $legacy = file_get_contents(dirname(__DIR__) . '/public/notifications/datatable.php');
    $boundary = strpos($legacy, "require_once DATABASE_PATH . '/Database.php';");
    if ($boundary === false) { throw new RuntimeException('Legacy bootstrap test boundary changed.'); }
    file_put_contents($legacyBootstrap, substr($legacy, 0, $boundary));
    file_put_contents($config, $source);
    foreach (['initialize' => $bootstrap, 'legacy-datatable' => $legacyBootstrap] as $entrypoint => $bootstrapFile) {
        foreach ([
            ['env-priority', 'WWW_ROOT="/custom/base/"', '/process', '/legacy/public/login.php', '/custom/base'],
            ['env-request-snapshot', 'WWW_ROOT=/snapshot', '/process', '/legacy/public/login.php', '/snapshot'],
            ['preloaded-config', 'WWW_ROOT=/preloaded', null, '/legacy/public/login.php', '/preloaded'],
            ['domain-root', 'WWW_ROOT=/', null, '/legacy/public/login.php', ''],
            ['absolute-url', 'WWW_ROOT=https://example.test/portal/', null, '/legacy/public/login.php', 'https://example.test/portal'],
            ['empty-env', 'WWW_ROOT=', '/process', '/legacy/public/login.php', '/legacy'],
            ['process-only', null, '/process/', '/legacy/public/login.php', '/process'],
            ['legacy-subfolder', null, null, '/nested/app/public/login.php', '/nested/app'],
            ['legacy-root', null, null, '/public/login.php', ''],
            ['legacy-default', null, null, '/login.php', '/URANS'],
        ] as [$scenario, $env, $processValue, $scriptName, $expected]) {
            if ($env !== null) { file_put_contents($envFile, $env . "\n"); }
            elseif (is_file($envFile)) { unlink($envFile); }
            $copied = $source;
            if ($scenario === 'env-request-snapshot') {
                $copied = str_replace('// Application environment', "putenv('WWW_ROOT=/racing-process');\n// Application environment", $source);
            }
            file_put_contents($config, $copied);
            file_put_contents($child, '<?php
unset($_ENV["WWW_ROOT"], $_SERVER["WWW_ROOT"]); putenv("WWW_ROOT");
if (' . var_export($processValue, true) . ' !== null) { putenv("WWW_ROOT=" . ' . var_export($processValue, true) . '); }
$_SERVER["SCRIPT_NAME"] = ' . var_export($scriptName, true) . ';
if (' . var_export($scenario === 'preloaded-config', true) . ') {
    function preload_configuration(): void { require ' . var_export($config, true) . '; }
    preload_configuration();
}
require ' . var_export($bootstrapFile, true) . ';
require ' . var_export(dirname(__DIR__) . '/private/helpers/functions.php', true) . ';
if (WWW_ROOT !== ' . var_export($expected, true) . '
    || url_for("/assets/css/global.css") !== ' . var_export($expected . '/assets/css/global.css', true) . '
    || url_for("") !== WWW_ROOT) {
    fwrite(STDERR, "FAIL: WWW_ROOT ' . $entrypoint . '/' . $scenario . '" . PHP_EOL); exit(1);
}
echo "PASS: WWW_ROOT ' . $entrypoint . '/' . $scenario . '" . PHP_EOL;');
            $process = proc_open([PHP_BINARY, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($process)) { throw new RuntimeException('Could not start bootstrap worker.'); }
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            $exit = proc_close($process);
            echo $stdout;
            if ($exit !== 0 || $stderr !== '') { throw new RuntimeException('Bootstrap regression failed: ' . $scenario . "\n" . $stderr); }
        }
    }
} finally {
    foreach ([$child, $config, $envFile, $bootstrap, $legacyBootstrap, $webRootHelper] as $file) { if (is_file($file)) { unlink($file); } }
    rmdir($directory . '/public/notifications');
    rmdir($directory . '/public');
    rmdir($directory . '/private/config');
    rmdir($directory . '/private/helpers');
    rmdir($directory . '/private');
    rmdir($directory);
}
