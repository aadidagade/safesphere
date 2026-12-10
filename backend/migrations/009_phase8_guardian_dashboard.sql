-- Migration 009 (Phase 8): Guardian preferences persistence, screen-time heartbeat sessions, and enriched activity metrics.
-- Non-destructive & preserves all existing guardian, child, and screen-time records.

ALTER TABLE `screen_time_sessions`
    ADD COLUMN `client_session_key` VARCHAR(64) NULL DEFAULT NULL AFTER `id`,
    ADD COLUMN `last_heartbeat_at` DATETIME NULL DEFAULT NULL AFTER `started_at`,
    ADD COLUMN `status` ENUM('active', 'ended', 'timed_out') NOT NULL DEFAULT 'active' AFTER `ended_at`,
    ADD COLUMN `timezone` VARCHAR(64) NOT NULL DEFAULT 'UTC' AFTER `source`,
    ADD UNIQUE KEY `uq_screen_sessions_child_client` (`child_id`, `client_session_key`);

ALTER TABLE `guardian_activity_summaries`
    ADD COLUMN `new_connections_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `approved_connections_count`,
    ADD COLUMN `friend_requests_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `pending_approvals_count`,
    ADD COLUMN `messages_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `posts_count`;

CREATE TABLE IF NOT EXISTS `guardian_preferences` (
    `guardian_id` VARCHAR(64) PRIMARY KEY,
    `sms_alerts_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `push_alerts_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `email_digest_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `sos_instant_alert` TINYINT(1) NOT NULL DEFAULT 1,
    `weekly_activity_digest` TINYINT(1) NOT NULL DEFAULT 1,
    `default_daily_limit_minutes` INT UNSIGNED NOT NULL DEFAULT 240,
    `default_curfew_time` TIME NOT NULL DEFAULT '21:00:00',
    `timezone` VARCHAR(64) NOT NULL DEFAULT 'UTC',
    `require_approval_for_new_children` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `chk_guardian_prefs_limit` CHECK (`default_daily_limit_minutes` >= 60 AND `default_daily_limit_minutes` <= 720),
    CONSTRAINT `fk_guardian_prefs_user`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
