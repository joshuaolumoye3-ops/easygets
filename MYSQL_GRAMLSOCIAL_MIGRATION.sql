-- Gramlsocial logs integration schema changes.
-- Select the EasyGets database before running this file.
-- This script is intended to be run once against the production database.

ALTER TABLE `providers`
    ADD COLUMN `markup_percentage` DECIMAL(7, 2) NOT NULL DEFAULT 0;

ALTER TABLE `products`
    ADD COLUMN `markup_percentage` DECIMAL(7, 2) NULL,
    ADD COLUMN `min_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN `max_quantity` INT UNSIGNED NOT NULL DEFAULT 1;

ALTER TABLE `transactions`
    ADD COLUMN `idempotency_key` VARCHAR(255) NULL,
    ADD UNIQUE KEY `transactions_idempotency_key_unique` (`idempotency_key`);
