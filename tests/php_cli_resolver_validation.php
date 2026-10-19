<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function resolver_result(array &$results, string $name, bool $pass, array $details = []): void
{
    $results[$name] = array_merge(['pass' => $pass], $details);
}

function resolver_exception(ReflectionMethod $resolver, DecisionTreeTrainingService $service, ?string $configuredPath, string $phpBindir, string $osFamily): ?string
{
    try {
        $resolver->invoke($service, $configuredPath, $phpBindir, $osFamily);
    } catch (ReflectionException $exception) {
        return null;
    } catch (Throwable $exception) {
        return $exception->getMessage();
    }

    return null;
}

$service = new DecisionTreeTrainingService(Database::connect());
$resolver = new ReflectionMethod(DecisionTreeTrainingService::class, 'resolvePhpCliBinary');
$resolver->setAccessible(true);
$serviceSource = file_get_contents(ROOT_PATH . '/private/classes/DecisionTreeTrainingService.php');
$phpCli = 'C:\xampp\php\php.exe';
$phpBindir = dirname($phpCli);
$results = [];

$webSapiResolved = $resolver->invoke($service, null, $phpBindir, 'Windows');
resolver_result(
    $results,
    'A_web_sapi_httpd_binary_is_not_used',
    $webSapiResolved === $phpCli && strpos(substr($serviceSource, strpos($serviceSource, 'private function resolvePhpCliBinary')), 'PHP_BINARY') === false,
    ['resolved' => $webSapiResolved]
);

$overrideResolved = $resolver->invoke($service, $phpCli, 'C:\not-a-php-directory', 'Windows');
resolver_result(
    $results,
    'B_valid_override_wins_over_fallback',
    $overrideResolved === $phpCli,
    ['resolved' => $overrideResolved]
);

resolver_result(
    $results,
    'C_invalid_override_fails_fast',
    resolver_exception($resolver, $service, 'C:\xampp\apache\bin\httpd.exe', $phpBindir, 'Windows') === 'PHP_CLI_BINARY_INVALID'
);

resolver_result(
    $results,
    'D_resolver_never_returns_httpd',
    basename(strtolower($webSapiResolved)) !== 'httpd.exe'
        && basename(strtolower($overrideResolved)) !== 'httpd.exe'
);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
exit($overallPass ? 0 : 1);
