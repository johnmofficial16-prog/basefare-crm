-- =============================================================================
-- Office Cab (15 Dec 2026): who uses the office cab, which days it came, bills
-- =============================================================================
-- cabs            a cab and its owner/driver (the bill for the cab owner is made per cab)
-- cab_users       the people who ride. Usually CRM staff, but a name alone is fine
-- cab_user_terms  which cab and what daily rates apply to a person FROM a date, so a
--                 new rate never changes the days before it
-- cab_days        one row per person per day: both ways / pick-up / drop / did not come
-- cab_invoices    saved bills. Everything printed is kept in `data` as it was that day,
--                 so later changes to names or rates never alter an old bill
-- Admins only. Days covered by a bill are locked until that bill is cancelled.
-- =============================================================================

CREATE TABLE IF NOT EXISTS `cabs` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `owner_name`   VARCHAR(120)  NOT NULL COMMENT 'Who the cab bill is from: cab company or driver',
  `vehicle_no`   VARCHAR(40)   NOT NULL DEFAULT '',
  `driver_name`  VARCHAR(120)  NOT NULL DEFAULT '',
  `phone`        VARCHAR(40)   NOT NULL DEFAULT '',
  `address`      VARCHAR(255)  NOT NULL DEFAULT '',
  `pay_details`  VARCHAR(255)  NOT NULL DEFAULT '' COMMENT 'UPI or bank details, printed on the bill',
  `active`       TINYINT(1)    NOT NULL DEFAULT 1,
  `created_by`   INT           NULL,
  `created_at`   DATETIME      NOT NULL,
  `updated_at`   DATETIME      NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cab_users` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `user_id`      INT           NULL COMMENT 'users.id when the person has a CRM login',
  `name`         VARCHAR(120)  NOT NULL,
  `area`         VARCHAR(120)  NOT NULL DEFAULT '' COMMENT 'Pick-up point',
  `phone`        VARCHAR(40)   NOT NULL DEFAULT '',
  `starts_on`    DATE          NOT NULL,
  `ends_on`      DATE          NULL COMMENT 'Last day they use the cab. NULL = still using it',
  `created_by`   INT           NULL,
  `created_at`   DATETIME      NOT NULL,
  `updated_at`   DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_cab_users_dates` (`starts_on`, `ends_on`),
  KEY `ix_cab_users_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cab_user_terms` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_user_id`  INT UNSIGNED  NOT NULL,
  `from_date`    DATE          NOT NULL,
  `cab_id`       INT UNSIGNED  NOT NULL,
  `rate`         DECIMAL(10,2) NOT NULL COMMENT 'Paid to the cab owner for a full day',
  `staff_rate`   DECIMAL(10,2) NOT NULL COMMENT 'What the person pays for a full day',
  `created_by`   INT           NULL,
  `created_at`   DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_terms` (`cab_user_id`, `from_date`),
  KEY `ix_cab_terms_cab` (`cab_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cab_days` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `cab_user_id`  INT UNSIGNED  NOT NULL,
  `day`          DATE          NOT NULL,
  `status`       ENUM('both','pickup','drop','none') NOT NULL,
  `note`         VARCHAR(200)  NOT NULL DEFAULT '',
  `updated_by`   INT           NULL,
  `updated_at`   DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_days` (`cab_user_id`, `day`),
  KEY `ix_cab_days_day` (`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cab_invoices` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `invoice_no`    VARCHAR(30)   NOT NULL,
  `kind`          ENUM('owner','staff') NOT NULL COMMENT 'owner = what the office pays the cab; staff = what a person owes',
  `cab_id`        INT UNSIGNED  NULL,
  `cab_user_id`   INT UNSIGNED  NULL,
  `party_name`    VARCHAR(120)  NOT NULL,
  `period_start`  DATE          NOT NULL,
  `period_end`    DATE          NOT NULL,
  `days`          DECIMAL(7,1)  NOT NULL,
  `total`         DECIMAL(12,2) NOT NULL,
  `data`          MEDIUMTEXT    NOT NULL COMMENT 'JSON: everything printed on the bill',
  `status`        ENUM('unpaid','paid','cancelled') NOT NULL DEFAULT 'unpaid',
  `paid_on`       DATE          NULL,
  `paid_how`      VARCHAR(40)   NOT NULL DEFAULT '',
  `paid_ref`      VARCHAR(120)  NOT NULL DEFAULT '',
  `cancel_reason` VARCHAR(255)  NOT NULL DEFAULT '',
  `created_by`    INT           NULL,
  `created_at`    DATETIME      NOT NULL,
  `updated_at`    DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cab_invoice_no` (`invoice_no`),
  KEY `ix_cab_inv_period` (`kind`, `status`, `period_start`, `period_end`),
  KEY `ix_cab_inv_cab` (`cab_id`),
  KEY `ix_cab_inv_user` (`cab_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
