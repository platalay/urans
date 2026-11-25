<?php
declare(strict_types=1);

define('APP_ENV', 'development');
require_once dirname(__DIR__) . '/private/database/PortAuditDatabase.php';

function expectPortAuditConfigError(array $values, array $expected): void
{
    $keys = ['PORT_AUDIT_DB_HOST', 'PORT_AUDIT_DB_PORT', 'PORT_AUDIT_DB_NAME', 'PORT_AUDIT_DB_USER', 'PORT_AUDIT_DB_PASS'];
    foreach ($keys as $key) {
        $_ENV[$key] = $values[$key] ?? '';
    }
    try {
        PortAuditDatabase::connect();
        throw new RuntimeException('Expected configuration error.');
    } catch (RuntimeException $exception) {
        foreach ($expected as $text) {
            if (strpos($exception->getMessage(), $text) === false) {
                throw new RuntimeException('Unexpected configuration error: ' . $exception->getMessage());
            }
        }
        if (strpos($exception->getMessage(), 'test-secret-marker') !== false) {
            throw new RuntimeException('Configuration error exposed a password.');
        }
    }
}

expectPortAuditConfigError(['PORT_AUDIT_DB_NAME' => 'port_audit'], [
    'PORT_AUDIT_DB_HOST', 'PORT_AUDIT_DB_PORT', 'PORT_AUDIT_DB_USER', 'PORT_AUDIT_DB_PASS',
]);
$values = [
    'PORT_AUDIT_DB_HOST' => 'localhost',
    'PORT_AUDIT_DB_PORT' => '0',
    'PORT_AUDIT_DB_NAME' => 'port_audit',
    'PORT_AUDIT_DB_USER' => 'test-user',
    'PORT_AUDIT_DB_PASS' => 'test-secret-marker',
];
expectPortAuditConfigError($values, ['port must be between 1 and 65535']);
$values['PORT_AUDIT_DB_PORT'] = '65536';
expectPortAuditConfigError($values, ['port must be between 1 and 65535']);
$values['PORT_AUDIT_DB_PORT'] = '3306;dbname=other';
expectPortAuditConfigError($values, ['port must be between 1 and 65535']);
$values['PORT_AUDIT_DB_PORT'] = '3306';
$values['PORT_AUDIT_DB_NAME'] = 'port_audit;host=other';
expectPortAuditConfigError($values, ['database name contains invalid characters']);
$values['PORT_AUDIT_DB_NAME'] = 'port_audit';
$values['PORT_AUDIT_DB_HOST'] = 'remote.example';
expectPortAuditConfigError($values, ['requires a local development database']);
echo "PASS: missing, invalid and unsafe connection settings are rejected without exposing the password\n";
