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
    `id` TINYINT UNSIGNED NOT NULL,
    `email` VARCHAR(254) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `migration` VARCHAR(120) NOT NULL,
    `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
