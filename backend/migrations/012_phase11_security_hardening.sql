-- Migration 012 (Phase 11): Security hardening - server-side sliding-window rate limiting storage.
-- Non-destructive & preserves all existing application data.

CREATE TABLE IF NOT EXISTS `rate_limits` (
    `bucket_key` VARCHAR(160) PRIMARY KEY,
    `hit_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `window_started_at` DATETIME NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_rate_limits_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
