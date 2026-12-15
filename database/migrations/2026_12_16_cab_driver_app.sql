-- Office Cab: paid per day for the whole cab, filled in by the driver on their phone.
-- Adds tables and one column. Nothing is removed: cab_days, cab_user_terms and old bills stay as they are.

-- What a cab earns a day and when it runs, from a date onwards. A change never rewrites earlier days.
CREATE TABLE IF NOT EXISTS `cab_plans` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_id`         INT UNSIGNED  NOT NULL,
  `from_date`      DATE          NOT NULL,
  `rate`           DECIMAL(10,2) NOT NULL COMMENT 'Paid for a full day, whole cab',
  `pick_time`      TIME          NOT NULL,
  `drop_time`      TIME          NOT NULL,
  `drop_next_day`  TINYINT(1)    NOT NULL DEFAULT 1 COMMENT '1 = the drop is the morning after the pick-up',
  `off_days`       VARCHAR(20)   NOT NULL DEFAULT '' COMMENT 'Usual days off: 0 = Sunday … 6 = Saturday, comma separated',
  `created_by`     INT           NULL,
  `created_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_plans` (`cab_id`, `from_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One day that differs from the plan: a day off, a holiday, an extra working day, or other times.
CREATE TABLE IF NOT EXISTS `cab_calendar` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_id`         INT UNSIGNED  NOT NULL,
  `day`            DATE          NOT NULL,
  `kind`           ENUM('run','off','holiday') NOT NULL,
  `name`           VARCHAR(80)   NOT NULL DEFAULT '',
  `pick_time`      TIME          NULL,
  `drop_time`      TIME          NULL,
  `drop_next_day`  TINYINT(1)    NULL,
  `created_by`     INT           NULL,
  `created_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_calendar` (`cab_id`, `day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What happened on a cab day: the driver's two answers, and the office's decision when there is one.
CREATE TABLE IF NOT EXISTS `cab_runs` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_id`         INT UNSIGNED  NOT NULL,
  `day`            DATE          NOT NULL COMMENT 'The day of the pick-up, also when the drop is the next morning',
  `pick`           ENUM('yes','no') NULL,
  `pick_at`        DATETIME      NULL COMMENT 'When the driver tapped',
  `pick_why`       VARCHAR(10)   NOT NULL DEFAULT '',
  `pick_flag`      VARCHAR(10)   NOT NULL DEFAULT '' COMMENT 'late | early',
  `dropoff`        ENUM('yes','no') NULL,
  `dropoff_at`     DATETIME      NULL,
  `dropoff_why`    VARCHAR(10)   NOT NULL DEFAULT '',
  `dropoff_flag`   VARCHAR(10)   NOT NULL DEFAULT '',
  `driver_id`      INT UNSIGNED  NULL,
  `pay`            ENUM('full','half','none') NULL COMMENT 'Set by an admin. NULL = the driver''s answers decide',
  `note`           VARCHAR(200)  NOT NULL DEFAULT '',
  `decided_by`     INT           NULL,
  `decided_at`     DATETIME      NULL,
  `created_at`     DATETIME      NOT NULL,
  `updated_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_runs` (`cab_id`, `day`),
  KEY `ix_cab_runs_day` (`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Drivers sign in with a private link: no password. Only the hash is used to look it up.
CREATE TABLE IF NOT EXISTS `cab_drivers` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_id`         INT UNSIGNED  NOT NULL,
  `name`           VARCHAR(80)   NOT NULL,
  `phone`          VARCHAR(40)   NOT NULL DEFAULT '',
  `lang`           VARCHAR(2)    NOT NULL DEFAULT 'pa' COMMENT 'pa | hi | en',
  `link_hash`      CHAR(64)      NOT NULL,
  `link_enc`       VARCHAR(255)  NOT NULL COMMENT 'Encrypted, so an admin can send the same link again',
  `app_from`       DATE          NOT NULL COMMENT 'The driver is asked for days from here on',
  `active`         TINYINT(1)    NOT NULL DEFAULT 1,
  `push`           TEXT          NULL COMMENT 'Reminder address given by the phone',
  `first_seen_at`  DATETIME      NULL,
  `last_seen_at`   DATETIME      NULL,
  `created_by`     INT           NULL,
  `created_at`     DATETIME      NOT NULL,
  `updated_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_drivers_link` (`link_hash`),
  KEY `ix_cab_drivers_cab` (`cab_id`, `active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each reminder or alert goes out once.
CREATE TABLE IF NOT EXISTS `cab_alerts` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_id`         INT UNSIGNED  NOT NULL,
  `day`            DATE          NOT NULL,
  `kind`           VARCHAR(20)   NOT NULL,
  `created_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_alerts` (`cab_id`, `day`, `kind`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cab users no longer have rates, only the cab they use.
ALTER TABLE `cab_users` ADD COLUMN `cab_id` INT UNSIGNED NULL AFTER `phone`;

UPDATE `cab_users` u
  JOIN `cab_user_terms` t ON t.`cab_user_id` = u.`id`
  LEFT JOIN `cab_user_terms` later ON later.`cab_user_id` = u.`id` AND later.`from_date` > t.`from_date`
  SET u.`cab_id` = t.`cab_id`
  WHERE later.`id` IS NULL AND u.`cab_id` IS NULL;
