<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'database.php';

$columns = [
    'available' => 'TINYINT(1) NOT NULL DEFAULT 1 AFTER `featured`',
    'price_6' => 'DECIMAL(8,2) DEFAULT NULL AFTER `available`',
    'price_8' => 'DECIMAL(8,2) DEFAULT NULL AFTER `price_6`',
];
$connection = database_connection();
$check = $connection->prepare(
    'SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
);

foreach ($columns as $name => $definition) {
    $check->execute(['table_name' => 'cakes', 'column_name' => $name]);
    if ((int) $check->fetchColumn() === 0) {
        $connection->exec('ALTER TABLE `cakes` ADD COLUMN `' . $name . '` ' . $definition);
    }
}

fwrite(STDOUT, "Cake availability and size pricing fields are ready.\n");
