-- Run once on the Easygets database, BEFORE deploying the code.
-- Creates one new table. It changes nothing that already exists.
CREATE TABLE IF NOT EXISTS `login_throttles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `throttle_key` VARCHAR(100) NOT NULL,
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `level` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `login_throttles_key_unique` (`throttle_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
