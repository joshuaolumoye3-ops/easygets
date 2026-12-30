-- Rename the existing service and provider labels without changing their internal identifiers.
UPDATE `services`
SET `name` = 'Marketplace'
WHERE `slug` = 'logs';

UPDATE `providers`
SET `name` = 'Marketplace'
WHERE `code` = 'logs';
