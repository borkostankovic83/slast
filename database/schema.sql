CREATE DATABASE IF NOT EXISTS `slast`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `slast`;

CREATE TABLE IF NOT EXISTS `cakes` (
    `id` VARCHAR(32) NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `category` VARCHAR(40) NOT NULL,
    `description` VARCHAR(280) NOT NULL,
    `image` VARCHAR(2048) NOT NULL DEFAULT '',
    `featured` TINYINT(1) NOT NULL DEFAULT 0,
    `available` TINYINT(1) NOT NULL DEFAULT 1,
    `price_6` DECIMAL(8,2) DEFAULT NULL,
    `price_8` DECIMAL(8,2) DEFAULT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `site_settings` (
    `setting_key` VARCHAR(60) NOT NULL,
    `setting_value` TEXT NOT NULL,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admins` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(254) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `admins_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ingredients` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `package_quantity` DECIMAL(12,4) NOT NULL,
    `package_unit` VARCHAR(12) NOT NULL,
    `package_price` DECIMAL(10,2) NOT NULL,
    `grams_per_ml` DECIMAL(12,6) DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `ingredients_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `recipes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `cake_id` VARCHAR(32) DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `recipes_cake_id_index` (`cake_id`),
    CONSTRAINT `recipes_cake_id_fk` FOREIGN KEY (`cake_id`) REFERENCES `cakes` (`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `recipe_ingredients` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `migration` VARCHAR(120) NOT NULL,
    `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
