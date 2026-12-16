-- Cab vendor portal: the vendor and the staff get their own sign-in at /ride.
-- Adds tables and five columns. Nothing is removed, and no cab day, rate or bill changes.

CREATE TABLE IF NOT EXISTS `cab_vendors` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `name`           VARCHAR(120)  NOT NULL,
  `contact_name`   VARCHAR(120)  NOT NULL DEFAULT '',
  `phone`          VARCHAR(40)   NOT NULL DEFAULT '' COMMENT 'Also the number they sign in with; only the office changes it',
  `address`        VARCHAR(255)  NOT NULL DEFAULT '',
  `tax_no`         VARCHAR(40)   NOT NULL DEFAULT '' COMMENT 'PAN or GST number',
  `bank_enc`       TEXT          NULL COMMENT 'Encrypted. The account to pay: approved by the office',
  `bank_new_enc`   TEXT          NULL COMMENT 'Encrypted. Sent by the vendor, waiting for the office',
  `bank_new_at`    DATETIME      NULL,
  `opened_at`      DATETIME      NULL COMMENT 'When they first used the app. Stays, also when their sign-in is ended',
  `active`         TINYINT(1)    NOT NULL DEFAULT 1,
  `created_by`     INT           NULL,
  `created_at`     DATETIME      NOT NULL,
  `updated_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `cabs` ADD COLUMN `vendor_id` INT UNSIGNED NULL AFTER `id`;

-- Which vendor had a cab from when to when. Each sees the days and bills of their own time only,
-- and a vendor who has left can still be paid for theirs.
CREATE TABLE IF NOT EXISTS `cab_vendor_spans` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_id`         INT UNSIGNED  NOT NULL,
  `vendor_id`      INT UNSIGNED  NOT NULL,
  `from_date`      DATE          NOT NULL,
  `to_date`        DATE          NULL COMMENT 'NULL = still theirs',
  PRIMARY KEY (`id`),
  KEY `ix_cab_vendor_spans_cab` (`cab_id`, `from_date`),
  KEY `ix_cab_vendor_spans_vendor` (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `cab_users` ADD COLUMN `vendor_state` VARCHAR(10) NOT NULL DEFAULT 'ok' COMMENT 'ok | ask: waiting for the vendor | charge: waiting for the office | no: no seat' AFTER `cab_id`;

ALTER TABLE `cab_users` ADD COLUMN `vendor_note` VARCHAR(200) NOT NULL DEFAULT '' AFTER `vendor_state`;

ALTER TABLE `cab_drivers` ADD COLUMN `licence_no` VARCHAR(40) NOT NULL DEFAULT '' AFTER `phone`;

ALTER TABLE `cab_drivers` ADD COLUMN `left_with` INT UNSIGNED NULL COMMENT 'The vendor they belonged to when the cab left that vendor: the next one does not see them' AFTER `licence_no`;

-- A new charge per day asked by the vendor. It becomes a rate only when the office says yes.
CREATE TABLE IF NOT EXISTS `cab_charge_asks` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_id`         INT UNSIGNED  NOT NULL,
  `cab_user_id`    INT UNSIGNED  NOT NULL COMMENT 'The new person it was asked for',
  `rate_now`       DECIMAL(10,2) NOT NULL,
  `rate_new`       DECIMAL(10,2) NOT NULL,
  `state`          VARCHAR(10)   NOT NULL DEFAULT 'pending' COMMENT 'pending | yes | no | dropped',
  `created_at`     DATETIME      NOT NULL,
  `decided_by`     INT           NULL,
  `decided_at`     DATETIME      NULL,
  PRIMARY KEY (`id`),
  KEY `ix_cab_charge_asks` (`state`, `cab_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sign-ins for the vendor and the staff. Not CRM logins: they open nothing in the CRM.
CREATE TABLE IF NOT EXISTS `cab_logins` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `kind`           VARCHAR(10)   NOT NULL COMMENT 'vendor | staff',
  `ref_id`         INT UNSIGNED  NOT NULL COMMENT 'cab_vendors.id or cab_users.id',
  `phone_key`      CHAR(10)      NOT NULL COMMENT 'Last ten digits',
  `lang`           VARCHAR(2)    NOT NULL DEFAULT 'en' COMMENT 'en | hi | pa',
  `pin_hash`       VARCHAR(255)  NULL COMMENT 'NULL until they choose a PIN',
  `link_hash`      CHAR(64)      NULL COMMENT 'The one-time link that lets them choose a PIN',
  `link_enc`       VARCHAR(255)  NULL COMMENT 'Encrypted, so the office can send the same link again',
  `link_until`     DATETIME      NULL,
  `fails`          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`   DATETIME      NULL,
  `last_seen_at`   DATETIME      NULL,
  `created_by`     INT           NULL,
  `created_at`     DATETIME      NOT NULL,
  `updated_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_logins_ref` (`kind`, `ref_id`),
  UNIQUE KEY `uq_cab_logins_phone` (`phone_key`),
  UNIQUE KEY `uq_cab_logins_link` (`link_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per signed-in phone. Only a hash of the cookie is stored.
CREATE TABLE IF NOT EXISTS `cab_sessions` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `login_id`       INT UNSIGNED  NOT NULL,
  `token_hash`     CHAR(64)      NOT NULL,
  `push`           TEXT          NULL COMMENT 'Alert address given by this phone',
  `created_at`     DATETIME      NOT NULL,
  `seen_at`        DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_sessions_token` (`token_hash`),
  KEY `ix_cab_sessions_login` (`login_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wrong sign-in tries, to slow down guessing. Cleared after a day.
CREATE TABLE IF NOT EXISTS `cab_tries` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `ip`             VARCHAR(45)   NOT NULL,
  `at`             DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_cab_tries` (`ip`, `at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "I'm not coming": one row per person, cab day and way. Removed again when they are coming after all.
CREATE TABLE IF NOT EXISTS `cab_cancels` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_user_id`    INT UNSIGNED  NOT NULL,
  `day`            DATE          NOT NULL COMMENT 'The cab day: a next-morning drop belongs to the day before',
  `leg`            VARCHAR(4)    NOT NULL COMMENT 'pick | drop',
  `created_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_cancels` (`cab_user_id`, `day`, `leg`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What the app shows and the phone alerts say. The words are made when read, in the person's language.
CREATE TABLE IF NOT EXISTS `cab_notices` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `login_id`       INT UNSIGNED  NOT NULL,
  `kind`           VARCHAR(20)   NOT NULL,
  `data`           TEXT          NOT NULL,
  `created_at`     DATETIME      NOT NULL,
  `seen_at`        DATETIME      NULL,
  PRIMARY KEY (`id`),
  KEY `ix_cab_notices` (`login_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Agreement, driver photos and licences, invoices, rosters. The files are encrypted, outside the website folder.
CREATE TABLE IF NOT EXISTS `cab_files` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `vendor_id`      INT UNSIGNED  NOT NULL,
  `kind`           VARCHAR(12)   NOT NULL COMMENT 'agreement | photo | licence | invoice | roster',
  `driver_id`      INT UNSIGNED  NULL,
  `name`           VARCHAR(160)  NOT NULL,
  `path`           VARCHAR(80)   NOT NULL,
  `mime`           VARCHAR(100)  NOT NULL,
  `size`           INT UNSIGNED  NOT NULL,
  `by_vendor`      TINYINT(1)    NOT NULL DEFAULT 0,
  `created_by`     INT           NULL,
  `created_at`     DATETIME      NOT NULL,
  `removed_at`     DATETIME      NULL,
  PRIMARY KEY (`id`),
  KEY `ix_cab_files` (`vendor_id`, `kind`, `driver_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The vendor's own invoice for a month. What gets paid is still the CRM's bill.
CREATE TABLE IF NOT EXISTS `cab_vendor_invoices` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `vendor_id`      INT UNSIGNED  NOT NULL,
  `month`          CHAR(7)       NOT NULL,
  `amount`         DECIMAL(10,2) NOT NULL,
  `file_id`        INT UNSIGNED  NOT NULL,
  `created_at`     DATETIME      NOT NULL,
  `updated_at`     DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_vendor_invoices` (`vendor_id`, `month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
