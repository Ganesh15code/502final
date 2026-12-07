<?php
declare(strict_types=1);

function database_env(string $name, ?string $default = null): string
{
    $value = getenv($name);

    if ($value === false || $value === '') {
        if ($default !== null) {
            return $default;
        }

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
    $port = filter_var(database_env('DB_PORT'), FILTER_VALIDATE_INT);
    $sslMode = strtolower(database_env('DB_SSLMODE', 'require'));
    $emulatePrepares = filter_var(
        database_env('DB_EMULATE_PREPARES', 'false'),
        FILTER_VALIDATE_BOOLEAN,
        FILTER_NULL_ON_FAILURE
    );

    if (preg_match('/\A[A-Za-z0-9.-]+\z/', $host) !== 1) {
        throw new RuntimeException('DB_HOST must be a hostname or IPv4 address.');
    }

    if (preg_match('/\A[A-Za-z0-9_-]+\z/', $database) !== 1) {
        throw new RuntimeException('DB_NAME contains unsupported characters.');
    }

    if ($port === false || $port < 1 || $port > 65535) {
        throw new RuntimeException('DB_PORT must be an integer from 1 to 65535.');
    }

    if (!in_array($sslMode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
        throw new RuntimeException('DB_SSLMODE is not a supported PostgreSQL SSL mode.');
    }

    if ($emulatePrepares === null) {
        throw new RuntimeException('DB_EMULATE_PREPARES must be true or false.');
    }

    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
        $host,
        $port,
        $database,
        $sslMode
    );

    $connection = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => $emulatePrepares,
    ]);

    return $connection;
}
