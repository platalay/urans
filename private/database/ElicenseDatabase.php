<?php

class ElicenseDatabase
{
    private static ?PDO $connection = null;

    public static function connect(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $keys = [
            'ELICENSE_DB_HOST',
            'ELICENSE_DB_PORT',
            'ELICENSE_DB_NAME',
            'ELICENSE_DB_USER',
            'ELICENSE_DB_PASS',
        ];
        $values = [];
        $missing = [];
        foreach ($keys as $key) {
            $value = $_ENV[$key] ?? getenv($key);
            if (!is_string($value) || $value === '' || ($key !== 'ELICENSE_DB_PASS' && trim($value) === '')) {
                $missing[] = $key;
            } else {
                $values[$key] = $key === 'ELICENSE_DB_PASS' ? $value : trim($value);
            }
        }
        if ($missing !== []) {
            throw new RuntimeException('e-License database configuration missing: ' . implode(', ', $missing));
        }

        if (!preg_match('/\A[a-zA-Z0-9_.:-]+\z/', $values['ELICENSE_DB_HOST'])) {
            throw new RuntimeException('e-License database host contains invalid characters.');
        }
        $port = $values['ELICENSE_DB_PORT'];
        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('e-License database port must be between 1 and 65535.');
        }
        if (!preg_match('/\A[a-zA-Z0-9_$-]+\z/', $values['ELICENSE_DB_NAME'])) {
            throw new RuntimeException('e-License database name contains invalid characters.');
        }

        try {
            $connection = new PDO(
                'pgsql:host=' . $values['ELICENSE_DB_HOST'] . ';port=' . $port
                    . ';dbname=' . $values['ELICENSE_DB_NAME'] . ';connect_timeout=5',
                $values['ELICENSE_DB_USER'],
                $values['ELICENSE_DB_PASS'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            $connection->exec("SET client_encoding TO 'UTF8'");
            $connection->exec('SET default_transaction_read_only TO on');
            self::$connection = $connection;
            return self::$connection;
        } catch (PDOException $exception) {
            $code = (string) $exception->getCode();
            $sqlstate = preg_match('/\A[0-9A-Z]{5}\z/', $code) ? $code : 'unavailable';
            throw new RuntimeException('e-License database connection failed (SQLSTATE ' . $sqlstate . ').');
        }
    }
}
