<?php

class PortAuditDatabase
{
    private static ?PDO $connection = null;

    public static function connect(): PDO
    {
        if (!defined('APP_ENV') || APP_ENV !== 'development') {
            throw new RuntimeException('Port audit access is available only in development.');
        }

        if (self::$connection !== null) {
            return self::$connection;
        }

        $environmentValue = static function (string $key) {
            return $_ENV[$key] ?? getenv($key);
        };
        $keys = [
            'PORT_AUDIT_DB_HOST',
            'PORT_AUDIT_DB_PORT',
            'PORT_AUDIT_DB_NAME',
            'PORT_AUDIT_DB_USER',
            'PORT_AUDIT_DB_PASS',
        ];
        $values = [];
        $missing = [];
        foreach ($keys as $key) {
            $value = $environmentValue($key);
            if (!is_string($value) || $value === '' || ($key !== 'PORT_AUDIT_DB_PASS' && trim($value) === '')) {
                $missing[] = $key;
            } else {
                $values[$key] = $key === 'PORT_AUDIT_DB_PASS' ? $value : trim($value);
            }
        }
        if ($missing !== []) {
            throw new RuntimeException('Port audit database configuration missing: ' . implode(', ', $missing));
        }

        if (!in_array($values['PORT_AUDIT_DB_HOST'], ['localhost', '127.0.0.1'], true)) {
            throw new RuntimeException('Port audit access requires a local development database.');
        }
        $port = $values['PORT_AUDIT_DB_PORT'];
        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('Port audit database port must be between 1 and 65535.');
        }
        if (!preg_match('/\A[a-zA-Z0-9_$-]+\z/', $values['PORT_AUDIT_DB_NAME'])) {
            throw new RuntimeException('Port audit database name contains invalid characters.');
        }

        try {
            $connection = new PDO(
                'mysql:host=' . $values['PORT_AUDIT_DB_HOST'] . ';port=' . $port
                    . ';dbname=' . $values['PORT_AUDIT_DB_NAME'] . ';charset=utf8mb4',
                $values['PORT_AUDIT_DB_USER'],
                $values['PORT_AUDIT_DB_PASS'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            $connection->exec("SET time_zone = '+07:00'");
            self::$connection = $connection;
            return self::$connection;
        } catch (PDOException $exception) {
            throw new RuntimeException('Port audit database connection failed (SQLSTATE ' . $exception->getCode() . ').');
        }
    }
}
