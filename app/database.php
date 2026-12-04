<?php
declare(strict_types=1);

function database_connection(): PDO
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $config = [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'slast',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ];
    $projectParent = dirname(APP_ROOT);
    $configPath = $projectParent . DIRECTORY_SEPARATOR . 'slast_database.php';
    if (is_file($configPath)) {
        $localConfig = require $configPath;
        if (!is_array($localConfig)) {
            throw new RuntimeException('The local Slast database configuration is invalid.');
        }
        $config = array_replace($config, $localConfig);
    }

    $config['host'] = getenv('SLAST_DB_HOST') ?: $config['host'];
    $config['port'] = getenv('SLAST_DB_PORT') ?: $config['port'];
    $config['database'] = getenv('SLAST_DB_NAME') ?: $config['database'];
    $config['username'] = getenv('SLAST_DB_USER') ?: $config['username'];
    $config['password'] = getenv('SLAST_DB_PASSWORD') !== false
        ? (string) getenv('SLAST_DB_PASSWORD')
        : (string) $config['password'];
    $config['charset'] = 'utf8mb4';

    foreach (['host', 'database', 'username'] as $requiredSetting) {
        if (!is_string($config[$requiredSetting]) || trim($config[$requiredSetting]) === '') {
            throw new RuntimeException('The local Slast database configuration is invalid.');
        }
    }
    $port = filter_var($config['port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($port === false) {
        throw new RuntimeException('The local Slast database port is invalid.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $config['host'],
        $port,
        $config['database']
    );

    try {
        $connection = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (PDOException $exception) {
        throw new RuntimeException(
            'Could not connect to the Slast database. Make sure MySQL is running and the database and credentials are configured.',
            0,
            $exception
        );
    }

    return $connection;
}
