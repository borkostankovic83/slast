<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'database.php';

$connection = database_connection();
$connection->exec(
    'CREATE TABLE IF NOT EXISTS `ingredients` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(120) NOT NULL,
        `package_quantity` DECIMAL(12,4) NOT NULL,
        `package_unit` VARCHAR(12) NOT NULL,
        `package_price` DECIMAL(10,2) NOT NULL,
        `grams_per_ml` DECIMAL(12,6) DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `ingredients_name_unique` (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$connection->exec(
    'CREATE TABLE IF NOT EXISTS `recipes` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(120) NOT NULL,
        `cake_id` VARCHAR(32) DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `recipes_cake_id_index` (`cake_id`),
        CONSTRAINT `recipes_cake_id_fk` FOREIGN KEY (`cake_id`) REFERENCES `cakes` (`id`)
            ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$connection->exec(
    'CREATE TABLE IF NOT EXISTS `recipe_ingredients` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `recipe_id` INT UNSIGNED NOT NULL,
        `ingredient_id` INT UNSIGNED NOT NULL,
        `quantity` DECIMAL(12,4) NOT NULL,
        `unit` VARCHAR(12) NOT NULL,
        `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`),
        KEY `recipe_ingredients_recipe_id_index` (`recipe_id`),
        KEY `recipe_ingredients_ingredient_id_index` (`ingredient_id`),
        CONSTRAINT `recipe_ingredients_recipe_id_fk` FOREIGN KEY (`recipe_id`) REFERENCES `recipes` (`id`)
            ON DELETE CASCADE,
        CONSTRAINT `recipe_ingredients_ingredient_id_fk` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`)
            ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

fwrite(STDOUT, "Recipe and ingredient costing tables are ready.\n");
