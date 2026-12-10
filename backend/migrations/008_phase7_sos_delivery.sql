-- Migration 008 (Phase 7): Persistent SOS lifecycle states, dispatch tracking logs, idempotency, and emergency contact preferences.
-- Non-destructive & preserves all existing emergency contacts and SOS records.

ALTER TABLE `emergency_contacts`
    ADD COLUMN `preferred_channel` ENUM('in_app', 'sms', 'email', 'push') NOT NULL DEFAULT 'in_app' AFTER `notify_on_sos`,
    ADD COLUMN `verification_status` ENUM('unverified', 'verified', 'invalid') NOT NULL DEFAULT 'unverified' AFTER `verified`,
    ADD COLUMN `verified_at` DATETIME NULL DEFAULT NULL AFTER `verification_status`;

UPDATE `emergency_contacts`
SET `verification_status` = CASE WHEN `verified` = 1 THEN 'verified' ELSE 'unverified' END,
    `verified_at` = CASE WHEN `verified` = 1 THEN COALESCE(`verified_at`, `created_at`) ELSE NULL END;

ALTER TABLE `sos_requests`
    MODIFY COLUMN `status` ENUM('created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged', 'resolved', 'cancelled', 'failed', 'false_alarm') NOT NULL DEFAULT 'created',
    ADD COLUMN `client_request_id` VARCHAR(64) NULL DEFAULT NULL AFTER `id`,
    ADD COLUMN `dispatch_attempts` INT NOT NULL DEFAULT 0 AFTER `safety_event_id`,
    ADD COLUMN `last_dispatch_at` DATETIME NULL DEFAULT NULL AFTER `dispatch_attempts`,
    ADD UNIQUE KEY `uq_sos_child_client_req` (`child_id`, `client_request_id`);

CREATE TABLE IF NOT EXISTS `sos_dispatch_logs` (
    `id` VARCHAR(64) PRIMARY KEY,
    `sos_request_id` VARCHAR(64) NOT NULL,
    `recipient_type` ENUM('guardian', 'emergency_contact') NOT NULL,
    `recipient_id` VARCHAR(64) NULL DEFAULT NULL,
    `recipient_name` VARCHAR(120) NOT NULL,
    `recipient_destination` VARCHAR(150) NULL DEFAULT NULL,
    `channel` ENUM('in_app', 'sms', 'email', 'push') NOT NULL,
    `provider` VARCHAR(64) NOT NULL DEFAULT 'mock_simulator',
    `is_simulated` TINYINT(1) NOT NULL DEFAULT 1,
    `status` ENUM('queued', 'sent', 'simulated', 'failed') NOT NULL DEFAULT 'queued',
    `attempt_number` INT NOT NULL DEFAULT 1,
    `provider_message_id` VARCHAR(100) NULL DEFAULT NULL,
    `error_code` VARCHAR(64) NULL DEFAULT NULL,
    `error_message` VARCHAR(255) NULL DEFAULT NULL,
    `dispatched_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sos_dispatch_sos_status` (`sos_request_id`, `status`),
    INDEX `idx_sos_dispatch_recipient` (`recipient_id`, `channel`),
    CONSTRAINT `fk_sos_dispatch_sos`
        FOREIGN KEY (`sos_request_id`) REFERENCES `sos_requests`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
