-- Migration 017 (Phase 22): Guardian email verification, expiring reset tokens, Web Push subscriptions, and notification delivery logs.

ALTER TABLE `users`
    ADD COLUMN `email_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `verified`,
    ADD COLUMN `email_verified_at` DATETIME NULL DEFAULT NULL AFTER `email_verified`;

CREATE TABLE IF NOT EXISTS `verification_tokens` (
    `id` VARCHAR(64) NOT NULL PRIMARY KEY,
    `user_id` VARCHAR(64) NOT NULL,
    `purpose` ENUM('email_verification', 'password_reset') NOT NULL,
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_verif_token_hash` (`token_hash`),
    INDEX `idx_verif_user_purpose` (`user_id`, `purpose`),
    CONSTRAINT `fk_verif_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `push_subscriptions` (
    `id` VARCHAR(64) NOT NULL PRIMARY KEY,
    `user_id` VARCHAR(64) NOT NULL,
    `endpoint` VARCHAR(500) NOT NULL,
    `p256dh_key` VARCHAR(255) NOT NULL,
    `auth_secret` VARCHAR(255) NOT NULL,
    `status` ENUM('active', 'expired', 'revoked') NOT NULL DEFAULT 'active',
    `last_used_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_push_user_endpoint` (`user_id`, `endpoint`(191)),
    INDEX `idx_push_user_status` (`user_id`, `status`),
    CONSTRAINT `fk_push_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_delivery_logs` (
    `id` VARCHAR(64) NOT NULL PRIMARY KEY,
    `idempotency_key` VARCHAR(128) NULL DEFAULT NULL,
    `user_id` VARCHAR(64) NULL DEFAULT NULL,
    `channel` ENUM('in_app', 'sms', 'email', 'push') NOT NULL,
    `provider` VARCHAR(64) NOT NULL,
    `notification_type` VARCHAR(64) NOT NULL,
    `destination_masked` VARCHAR(150) NULL DEFAULT NULL,
    `is_simulated` TINYINT(1) NOT NULL DEFAULT 1,
    `status` ENUM('sent', 'accepted', 'simulated', 'failed', 'suppressed') NOT NULL,
    `attempt_count` TINYINT UNSIGNED NOT NULL DEFAULT 1,
    `provider_message_id` VARCHAR(128) NULL DEFAULT NULL,
    `error_code` VARCHAR(64) NULL DEFAULT NULL,
    `error_message` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_notif_deliv_idem` (`idempotency_key`),
    INDEX `idx_notif_deliv_user` (`user_id`, `channel`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
