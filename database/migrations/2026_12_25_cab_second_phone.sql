-- Cab staff: a second number to call, for example at home. They still sign in with the first one.
-- Adds one empty column. Nothing else changes.

ALTER TABLE `cab_users` ADD COLUMN `phone2` VARCHAR(40) NOT NULL DEFAULT '' COMMENT 'Only for calling' AFTER `phone`;
