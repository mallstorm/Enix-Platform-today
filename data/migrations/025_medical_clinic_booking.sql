-- EnixCMS 2.1.0: privacy-minimized clinic scheduling and appointment booking.
CREATE TABLE IF NOT EXISTS `{prefix}clinic_services` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(191) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `short_description` TEXT NULL,
  `description` LONGTEXT NULL,
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 30,
  `price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `currency` VARCHAR(8) NOT NULL DEFAULT 'EUR',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_service_slug` (`slug`),
  KEY `idx_clinic_service_public` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}clinic_doctors` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(191) NOT NULL,
  `display_name` VARCHAR(255) NOT NULL,
  `specialization` VARCHAR(255) NOT NULL,
  `bio` LONGTEXT NULL,
  `photo_url` VARCHAR(500) NOT NULL DEFAULT '',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_doctor_slug` (`slug`),
  KEY `idx_clinic_doctor_public` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}clinic_doctor_services` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `doctor_id` INT UNSIGNED NOT NULL,
  `service_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_doctor_service` (`doctor_id`,`service_id`),
  KEY `idx_clinic_doctor_service_lookup` (`service_id`,`doctor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}clinic_slots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `doctor_id` INT UNSIGNED NOT NULL,
  `service_id` INT UNSIGNED NOT NULL,
  `start_at` DATETIME NOT NULL,
  `end_at` DATETIME NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'available',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_slot_doctor_time` (`doctor_id`,`start_at`,`end_at`),
  KEY `idx_clinic_slot_public` (`status`,`start_at`),
  KEY `idx_clinic_slot_service_doctor` (`service_id`,`doctor_id`,`start_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}clinic_patients` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `display_name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(64) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_patient_email` (`email`),
  KEY `idx_clinic_patient_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}clinic_appointments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slot_id` INT UNSIGNED NOT NULL,
  `doctor_id` INT UNSIGNED NOT NULL,
  `service_id` INT UNSIGNED NOT NULL,
  `patient_id` INT UNSIGNED NOT NULL,
  `manage_token_hash` CHAR(64) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'booked',
  `privacy_consent` TINYINT(1) NOT NULL DEFAULT 0,
  `booked_at` DATETIME NOT NULL,
  `cancelled_at` DATETIME NULL,
  `completed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_appointment_manage_token` (`manage_token_hash`),
  KEY `idx_clinic_appointment_slot_status` (`slot_id`,`status`),
  KEY `idx_clinic_appointment_patient` (`patient_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
