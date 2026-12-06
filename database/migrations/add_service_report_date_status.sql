-- Add a dedicated date for the current service report status.
-- Safe to run more than once.

SET @ddl := IF((SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'service_reports'
      AND COLUMN_NAME = 'date_of_status') = 0,
  'ALTER TABLE `service_reports` ADD COLUMN `date_of_status` DATE DEFAULT NULL AFTER `date_pulled_out`',
  'DO 0');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;