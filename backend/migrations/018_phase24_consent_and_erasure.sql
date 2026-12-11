-- Phase 24: Guardian Consent Records & Child Age Eligibility

ALTER TABLE `users`
  ADD COLUMN `age_years` TINYINT UNSIGNED NULL AFTER `grade`;

CREATE TABLE IF NOT EXISTS `guardian_consent_records` (
  `id` VARCHAR(64) NOT NULL,
  `guardian_id` VARCHAR(64) NOT NULL,
  `child_id` VARCHAR(64) NOT NULL,
  `consent_type` VARCHAR(48) NOT NULL DEFAULT 'account_creation',
  `consent_version` VARCHAR(32) NOT NULL DEFAULT 'v1.0-draft',
  `status` ENUM('granted','withdrawn') NOT NULL DEFAULT 'granted',
  `granted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `withdrawn_at` DATETIME NULL DEFAULT NULL,
  `withdrawal_reason` VARCHAR(255) NULL DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_gcr_guardian_child` (`guardian_id`, `child_id`),
  KEY `idx_gcr_child_status` (`child_id`, `status`),
  CONSTRAINT `fk_gcr_guardian` FOREIGN KEY (`guardian_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_gcr_child` FOREIGN KEY (`child_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
