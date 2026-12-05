<?php
declare(strict_types=1);

function database_env(string $name): string
{
    $value = getenv($name);

    if ($value === false || $value === '') {
        throw new RuntimeException("Required environment variable {$name} is not set.");
    }

    return $value;
}

function db(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = database_env('DB_HOST');
    $database = database_env('DB_NAME');
    $username = database_env('DB_USER');
    $password = database_env('DB_PASS');
    $portValue = database_env('DB_PORT');
    $port = filter_var($portValue, FILTER_VALIDATE_INT);
    $sslEnabled = filter_var(
        database_env('DB_SSL'),
        FILTER_VALIDATE_BOOLEAN,
        FILTER_NULL_ON_FAILURE
    );

    if (preg_match('/\A[A-Za-z0-9.-]+\z/', $host) !== 1) {
        throw new RuntimeException('DB_HOST must be a hostname or IPv4 address.');
    }

    if (preg_match('/\A[A-Za-z0-9_]+\z/', $database) !== 1) {
        throw new RuntimeException('DB_NAME contains unsupported characters.');
    }

    if ($port === false || $port < 1 || $port > 65535) {
        throw new RuntimeException('DB_PORT must be an integer from 1 to 65535.');
    }

    if ($sslEnabled === null) {
        throw new RuntimeException('DB_SSL must be true or false.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $host,
        $port,
        $database
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    if ($sslEnabled) {
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        $sslCaPath = getenv('DB_SSL_CA');

        if ($sslCaPath !== false && $sslCaPath !== '') {
            $resolvedCaPath = realpath($sslCaPath);

            if ($resolvedCaPath === false || !is_readable($resolvedCaPath)) {
                throw new RuntimeException('DB_SSL_CA must point to a readable CA certificate.');
            }

            $options[PDO::MYSQL_ATTR_SSL_CA] = $resolvedCaPath;
        }
    }

    $connection = new PDO($dsn, $username, $password, $options);

    return $connection;
}
