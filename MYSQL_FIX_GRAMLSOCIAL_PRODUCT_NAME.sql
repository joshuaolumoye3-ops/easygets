-- Run this after MYSQL_GRAMLSOCIAL_MIGRATION.sql has been applied.
-- Safe to run more than once.

ALTER TABLE `products`
    MODIFY COLUMN `name` VARCHAR(1000) NOT NULL;
