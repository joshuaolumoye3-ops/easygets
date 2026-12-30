-- Run against the EasyGets database if products.category is missing.
ALTER TABLE `products`
    ADD COLUMN `category` VARCHAR(255) NULL AFTER `name`;
