-- Migration 003 (Phase 2): Add missing domain tables, safety-analysis AI-ready schema,
-- role/permission separation, data retention fields, and privacy-preserving guardian views.
-- Safe & idempotent: uses CREATE TABLE IF NOT EXISTS, INSERT IGNORE, and CREATE OR REPLACE VIEW.
-- Compatible with MySQL 8.0+.

-- =========================================================================
-- 1. REPORTS (Safety/abuse reports linked optionally to safety_events)
-- =========================================================================
CREATE TABLE IF NOT EXISTS `reports` (
    `id` VARCHAR(64) PRIMARY KEY,
    `reporter_id` VARCHAR(64) NOT NULL,
    `reported_user_id` VARCHAR(64) NULL DEFAULT NULL,
    `target_type` ENUM('user', 'post', 'comment', 'story', 'message_reference') NOT NULL DEFAULT 'user',
    `target_id` VARCHAR(64) NULL DEFAULT NULL COMMENT 'Reference ID only; never duplicates raw private message body',
    `category` VARCHAR(100) NOT NULL,
    `notes` TEXT NULL,
    `severity` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    `status` ENUM('submitted', 'under_review', 'action_taken', 'dismissed') NOT NULL DEFAULT 'submitted',
    `safety_event_id` VARCHAR(64) NULL DEFAULT NULL,
    `reviewed_by` VARCHAR(64) NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `resolution_notes` VARCHAR(500) NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_reports_reporter` (`reporter_id`, `created_at`),
    INDEX `idx_reports_reported_user` (`reported_user_id`, `status`),
    INDEX `idx_reports_status_severity` (`status`, `severity`, `created_at`),
    CONSTRAINT `fk_reports_reporter`
        FOREIGN KEY (`reporter_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_reports_reported_user`
        FOREIGN KEY (`reported_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_reports_safety_event`
        FOREIGN KEY (`safety_event_id`) REFERENCES `safety_events`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_reports_reviewer`
        FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 2. USER BLOCKS (User-initiated or guardian-assisted peer blocking)
-- =========================================================================
CREATE TABLE IF NOT EXISTS `user_blocks` (
    `id` VARCHAR(64) PRIMARY KEY,
    `blocker_id` VARCHAR(64) NOT NULL,
    `blocked_user_id` VARCHAR(64) NOT NULL,
    `initiated_by_role` ENUM('child', 'guardian', 'admin') NOT NULL DEFAULT 'child',
    `reason` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('active', 'unblocked') NOT NULL DEFAULT 'active',
    `unblocked_at` DATETIME NULL DEFAULT NULL,
    `active_block_key` VARCHAR(130) GENERATED ALWAYS AS (
        CASE
            WHEN `status` = 'active' THEN CONCAT(`blocker_id`, ':', `blocked_user_id`)
            ELSE NULL
        END
    ) VIRTUAL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_user_blocks_active` (`active_block_key`),
    INDEX `idx_user_blocks_blocked` (`blocked_user_id`, `status`),
    CONSTRAINT `chk_user_blocks_not_self` CHECK (`blocker_id` <> `blocked_user_id`),
    CONSTRAINT `fk_user_blocks_blocker`
        FOREIGN KEY (`blocker_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_user_blocks_blocked`
        FOREIGN KEY (`blocked_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 3. EMERGENCY CONTACTS
-- =========================================================================
CREATE TABLE IF NOT EXISTS `emergency_contacts` (
    `id` VARCHAR(64) PRIMARY KEY,
    `guardian_id` VARCHAR(64) NOT NULL,
    `child_id` VARCHAR(64) NULL DEFAULT NULL COMMENT 'NULL means shared across all children linked to this guardian',
    `name` VARCHAR(120) NOT NULL,
    `relation` VARCHAR(80) NOT NULL,
    `phone` VARCHAR(40) NOT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `priority_order` INT NOT NULL DEFAULT 1,
    `notify_on_sos` TINYINT(1) NOT NULL DEFAULT 1,
    `verified` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_emergency_contacts_guardian` (`guardian_id`, `child_id`, `priority_order`),
    INDEX `idx_emergency_contacts_status` (`status`, `deleted_at`),
    CONSTRAINT `chk_emergency_contacts_priority` CHECK (`priority_order` >= 1),
    CONSTRAINT `fk_emergency_contacts_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_emergency_contacts_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 4. SOS REQUESTS
-- =========================================================================
CREATE TABLE IF NOT EXISTS `sos_requests` (
    `id` VARCHAR(64) PRIMARY KEY,
    `child_id` VARCHAR(64) NOT NULL,
    `guardian_id` VARCHAR(64) NULL DEFAULT NULL,
    `status` ENUM('active', 'acknowledged', 'resolved', 'cancelled', 'false_alarm') NOT NULL DEFAULT 'active',
    `location_shared` TINYINT(1) NOT NULL DEFAULT 0,
    `location_summary` VARCHAR(255) NULL DEFAULT NULL,
    `note` VARCHAR(500) NULL DEFAULT NULL,
    `safety_event_id` VARCHAR(64) NULL DEFAULT NULL,
    `triggered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `acknowledged_at` DATETIME NULL DEFAULT NULL,
    `acknowledged_by` VARCHAR(64) NULL DEFAULT NULL,
    `resolved_at` DATETIME NULL DEFAULT NULL,
    `resolved_by` VARCHAR(64) NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sos_child_status` (`child_id`, `status`, `triggered_at`),
    INDEX `idx_sos_guardian_status` (`guardian_id`, `status`, `triggered_at`),
    CONSTRAINT `fk_sos_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_sos_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_sos_safety_event`
        FOREIGN KEY (`safety_event_id`) REFERENCES `safety_events`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_sos_ack_by`
        FOREIGN KEY (`acknowledged_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_sos_resolved_by`
        FOREIGN KEY (`resolved_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 5. NOTIFICATIONS
-- =========================================================================
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` VARCHAR(64) PRIMARY KEY,
    `user_id` VARCHAR(64) NOT NULL,
    `actor_user_id` VARCHAR(64) NULL DEFAULT NULL,
    `type` ENUM('friend_request', 'friend_accepted', 'message', 'safety_alert', 'sos', 'screen_time', 'file_share', 'system') NOT NULL DEFAULT 'system',
    `title` VARCHAR(200) NOT NULL,
    `body` VARCHAR(500) NULL DEFAULT NULL,
    `reference_type` VARCHAR(40) NULL DEFAULT NULL,
    `reference_id` VARCHAR(64) NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME NULL DEFAULT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
    INDEX `idx_notifications_ref` (`reference_type`, `reference_id`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_notifications_actor`
        FOREIGN KEY (`actor_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 6. FILE METADATA & FILE ACCESS PERMISSIONS
-- =========================================================================
CREATE TABLE IF NOT EXISTS `file_metadata` (
    `id` VARCHAR(64) PRIMARY KEY,
    `owner_id` VARCHAR(64) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `storage_key` VARCHAR(255) NULL DEFAULT NULL,
    `mime_type` VARCHAR(120) NULL DEFAULT NULL,
    `file_type` ENUM('pdf', 'ppt', 'image', 'doc', 'other') NOT NULL DEFAULT 'doc',
    `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `size_label` VARCHAR(50) NULL DEFAULT NULL,
    `course` VARCHAR(100) NULL DEFAULT 'General Study',
    `sha256_checksum` CHAR(64) NULL DEFAULT NULL,
    `source_context` ENUM('post', 'chat', 'vault', 'profile') NOT NULL DEFAULT 'vault',
    `source_reference_id` VARCHAR(64) NULL DEFAULT NULL,
    `visibility` ENUM('private', 'shared_friends', 'circle') NOT NULL DEFAULT 'private',
    `status` ENUM('active', 'quarantined', 'deleted') NOT NULL DEFAULT 'active',
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_file_owner_status` (`owner_id`, `status`, `created_at`),
    INDEX `idx_file_context_ref` (`source_context`, `source_reference_id`),
    CONSTRAINT `fk_file_metadata_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `file_access_permissions` (
    `id` VARCHAR(64) PRIMARY KEY,
    `file_id` VARCHAR(64) NOT NULL,
    `grantee_user_id` VARCHAR(64) NULL DEFAULT NULL,
    `grantee_role` ENUM('child', 'guardian', 'admin') NULL DEFAULT NULL,
    `permission` ENUM('view', 'download', 'manage') NOT NULL DEFAULT 'view',
    `granted_by` VARCHAR(64) NOT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_file_user_perm` (`file_id`, `grantee_user_id`, `permission`),
    INDEX `idx_file_perm_grantee` (`grantee_user_id`, `revoked_at`),
    INDEX `idx_file_perm_file` (`file_id`, `revoked_at`),
    CONSTRAINT `chk_file_perm_target` CHECK (`grantee_user_id` IS NOT NULL OR `grantee_role` IS NOT NULL),
    CONSTRAINT `fk_file_perm_file`
        FOREIGN KEY (`file_id`) REFERENCES `file_metadata`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_file_perm_grantee`
        FOREIGN KEY (`grantee_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_file_perm_granted_by`
        FOREIGN KEY (`granted_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Link post and message attachments optionally to file_metadata
ALTER TABLE `posts`
    ADD INDEX `idx_posts_attachment_file` (`attachment_file_id`),
    ADD CONSTRAINT `fk_posts_attachment_file`
        FOREIGN KEY (`attachment_file_id`) REFERENCES `file_metadata`(`id`) ON DELETE SET NULL;

ALTER TABLE `messages`
    ADD INDEX `idx_messages_attachment_file` (`attachment_file_id`),
    ADD CONSTRAINT `fk_messages_attachment_file`
        FOREIGN KEY (`attachment_file_id`) REFERENCES `file_metadata`(`id`) ON DELETE SET NULL;

-- =========================================================================
-- 7. SCREEN-TIME SESSIONS & DAILY SUMMARIES
-- =========================================================================
CREATE TABLE IF NOT EXISTS `screen_time_sessions` (
    `id` VARCHAR(64) PRIMARY KEY,
    `child_id` VARCHAR(64) NOT NULL,
    `activity_category` ENUM('study', 'social_feed', 'messaging', 'files', 'other') NOT NULL DEFAULT 'other',
    `started_at` DATETIME NOT NULL,
    `ended_at` DATETIME NULL DEFAULT NULL,
    `duration_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    `source` ENUM('web', 'mobile', 'system') NOT NULL DEFAULT 'web',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_screen_sessions_child_time` (`child_id`, `started_at`),
    INDEX `idx_screen_sessions_cat` (`child_id`, `activity_category`, `started_at`),
    CONSTRAINT `chk_screen_session_bounds` CHECK (`ended_at` IS NULL OR `ended_at` >= `started_at`),
    CONSTRAINT `fk_screen_sessions_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `screen_time_daily_summaries` (
    `id` VARCHAR(64) PRIMARY KEY,
    `child_id` VARCHAR(64) NOT NULL,
    `summary_date` DATE NOT NULL,
    `total_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `study_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `messaging_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `social_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `daily_limit_minutes` INT UNSIGNED NOT NULL DEFAULT 240,
    `curfew_time` TIME NULL DEFAULT '21:00:00',
    `limit_exceeded` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_screen_time_child_date` (`child_id`, `summary_date`),
    INDEX `idx_screen_summary_date` (`summary_date`),
    CONSTRAINT `chk_screen_daily_limit` CHECK (`daily_limit_minutes` >= 15),
    CONSTRAINT `fk_screen_daily_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 8. GUARDIAN ACTIVITY SUMMARIES (Privacy-preserving: no raw private chat text)
-- =========================================================================
CREATE TABLE IF NOT EXISTS `guardian_activity_summaries` (
    `id` VARCHAR(64) PRIMARY KEY,
    `guardian_id` VARCHAR(64) NOT NULL,
    `child_id` VARCHAR(64) NOT NULL,
    `summary_date` DATE NOT NULL,
    `period_type` ENUM('daily', 'weekly') NOT NULL DEFAULT 'daily',
    `approved_connections_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `pending_approvals_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `posts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `files_shared_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `safety_alerts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `high_severity_alerts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `study_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `messaging_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `summary_note` VARCHAR(500) NULL DEFAULT NULL COMMENT 'High-level non-intrusive narrative without private message contents',
    `generated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_guardian_summary_period` (`guardian_id`, `child_id`, `period_type`, `summary_date`),
    INDEX `idx_guardian_summary_date` (`guardian_id`, `summary_date`),
    INDEX `idx_guardian_summary_child` (`child_id`, `summary_date`),
    CONSTRAINT `fk_guardian_summary_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_guardian_summary_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 9. SAFETY RULES & CONFIGURATION (Disabled-by-default AI integration flags)
-- =========================================================================
CREATE TABLE IF NOT EXISTS `safety_rules` (
    `id` VARCHAR(64) PRIMARY KEY,
    `rule_key` VARCHAR(80) NOT NULL UNIQUE,
    `name` VARCHAR(120) NOT NULL,
    `description` VARCHAR(500) NULL DEFAULT NULL,
    `category` VARCHAR(100) NOT NULL,
    `rule_type` ENUM('keyword', 'pattern', 'ai_classifier', 'rate_limit', 'policy') NOT NULL DEFAULT 'policy',
    `default_severity` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    `provider_name` VARCHAR(80) NOT NULL DEFAULT 'disabled',
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Disabled by default for safety-analysis providers until activated',
    `is_mock_mode` TINYINT(1) NOT NULL DEFAULT 1,
    `config_json` JSON NULL DEFAULT NULL,
    `confidence_threshold` DECIMAL(5,4) NOT NULL DEFAULT 0.7000,
    `retention_days` INT UNSIGNED NOT NULL DEFAULT 90,
    `created_by` VARCHAR(64) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_safety_rules_enabled` (`is_enabled`, `rule_type`),
    CONSTRAINT `chk_safety_rules_conf` CHECK (`confidence_threshold` >= 0.0000 AND `confidence_threshold` <= 1.0000),
    CONSTRAINT `chk_safety_rules_retention` CHECK (`retention_days` >= 1),
    CONSTRAINT `fk_safety_rules_creator`
        FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 10. SAFETY-ANALYSIS JOBS & RESULTS (AI-ready, reference-only privacy design)
-- =========================================================================
CREATE TABLE IF NOT EXISTS `safety_analysis_jobs` (
    `id` VARCHAR(64) PRIMARY KEY,
    `child_id` VARCHAR(64) NOT NULL,
    `content_type` ENUM('message', 'post', 'comment', 'story', 'friend_request_note', 'report') NOT NULL,
    `content_id` VARCHAR(64) NOT NULL COMMENT 'Reference ID to analyzed entity; avoids duplicating raw message bodies',
    `content_hash` CHAR(64) NULL DEFAULT NULL COMMENT 'SHA-256 hash of analyzed input for idempotency without storing plaintext',
    `job_status` ENUM('disabled', 'queued', 'processing', 'completed', 'failed', 'skipped') NOT NULL DEFAULT 'disabled',
    `provider_id` VARCHAR(64) NOT NULL DEFAULT 'disabled',
    `analysis_version` VARCHAR(32) NOT NULL DEFAULT 'v1-stub',
    `is_mock` TINYINT(1) NOT NULL DEFAULT 1,
    `attempt_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `error_code` VARCHAR(80) NULL DEFAULT NULL,
    `queued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `processed_at` DATETIME NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_analysis_jobs_status` (`job_status`, `queued_at`),
    INDEX `idx_analysis_jobs_content` (`content_type`, `content_id`),
    INDEX `idx_analysis_jobs_child` (`child_id`, `queued_at`),
    CONSTRAINT `fk_analysis_jobs_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `safety_analysis_results` (
    `id` VARCHAR(64) PRIMARY KEY,
    `job_id` VARCHAR(64) NOT NULL,
    `child_id` VARCHAR(64) NOT NULL,
    `content_type` ENUM('message', 'post', 'comment', 'story', 'friend_request_note', 'report') NOT NULL,
    `content_id` VARCHAR(64) NOT NULL COMMENT 'Reference ID to source item; raw private chat text is never copied here',
    `provider_id` VARCHAR(64) NOT NULL,
    `analysis_version` VARCHAR(32) NOT NULL,
    `is_mock` TINYINT(1) NOT NULL DEFAULT 1,
    `risk_category` VARCHAR(100) NOT NULL,
    `severity` ENUM('none', 'low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'none',
    `confidence_score` DECIMAL(5,4) NOT NULL DEFAULT 0.0000,
    `signal_references` JSON NULL DEFAULT NULL COMMENT 'Normalized indicator codes / redacted evidence references only',
    `recommended_action` VARCHAR(500) NULL DEFAULT NULL,
    `review_status` ENUM('unreviewed', 'acknowledged', 'escalated', 'dismissed') NOT NULL DEFAULT 'unreviewed',
    `safety_event_id` VARCHAR(64) NULL DEFAULT NULL,
    `reviewed_by` VARCHAR(64) NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `processed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_analysis_results_job` (`job_id`),
    INDEX `idx_analysis_results_child_review` (`child_id`, `review_status`, `severity`),
    INDEX `idx_analysis_results_content` (`content_type`, `content_id`),
    CONSTRAINT `chk_analysis_confidence` CHECK (`confidence_score` >= 0.0000 AND `confidence_score` <= 1.0000),
    CONSTRAINT `fk_analysis_results_job`
        FOREIGN KEY (`job_id`) REFERENCES `safety_analysis_jobs`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_analysis_results_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_analysis_results_safety_event`
        FOREIGN KEY (`safety_event_id`) REFERENCES `safety_events`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_analysis_results_reviewer`
        FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 11. ROLE-BASED ACCESS PERMISSIONS & AUDIT LOGS
-- =========================================================================
CREATE TABLE IF NOT EXISTS `access_permissions` (
    `id` VARCHAR(64) PRIMARY KEY,
    `role` ENUM('child', 'guardian', 'admin') NOT NULL,
    `resource` VARCHAR(80) NOT NULL,
    `action` ENUM('create', 'read', 'update', 'delete', 'approve', 'export') NOT NULL,
    `scope` ENUM('self', 'self_and_friends', 'linked_children', 'system') NOT NULL,
    `is_allowed` TINYINT(1) NOT NULL DEFAULT 1,
    `privacy_constraint` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_role_resource_action` (`role`, `resource`, `action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` VARCHAR(64) PRIMARY KEY,
    `actor_user_id` VARCHAR(64) NULL DEFAULT NULL,
    `actor_role` ENUM('child', 'guardian', 'emergency', 'admin', 'system') NOT NULL DEFAULT 'system',
    `action` VARCHAR(100) NOT NULL,
    `resource_type` VARCHAR(60) NOT NULL,
    `resource_id` VARCHAR(64) NULL DEFAULT NULL,
    `target_user_id` VARCHAR(64) NULL DEFAULT NULL,
    `status` ENUM('success', 'denied', 'error') NOT NULL DEFAULT 'success',
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `user_agent` VARCHAR(255) NULL DEFAULT NULL,
    `metadata_json` JSON NULL DEFAULT NULL COMMENT 'Operational audit context; never stores passwords, tokens, or raw private chat messages',
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_audit_actor` (`actor_user_id`, `created_at`),
    INDEX `idx_audit_action` (`action`, `created_at`),
    INDEX `idx_audit_resource` (`resource_type`, `resource_id`),
    CONSTRAINT `fk_audit_actor`
        FOREIGN KEY (`actor_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_audit_target`
        FOREIGN KEY (`target_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- 12. PRIVACY-PRESERVING GUARDIAN VIEWS (No private chat content exposed)
-- =========================================================================
CREATE OR REPLACE VIEW `v_guardian_child_overview` AS
SELECT
    g.`id` AS `guardian_id`,
    c.`id` AS `child_id`,
    c.`name` AS `child_name`,
    c.`username` AS `child_username`,
    c.`school` AS `child_school`,
    c.`grade` AS `child_grade`,
    c.`account_status` AS `account_status`,
    c.`status` AS `presence_status`,
    (
        SELECT COUNT(*)
        FROM `friends` f
        WHERE f.`status` = 'active'
          AND (f.`user1_id` = c.`id` OR f.`user2_id` = c.`id`)
    ) AS `active_friends_count`,
    (
        SELECT COUNT(*)
        FROM `friend_requests` fr
        WHERE fr.`receiver_id` = c.`id`
          AND fr.`status` IN ('pending_parent', 'accepted_pending_guardian', 'pending')
    ) AS `pending_guardian_requests_count`,
    (
        SELECT COUNT(*)
        FROM `safety_events` se
        WHERE se.`child_id` = c.`id`
          AND se.`deleted_at` IS NULL
          AND se.`status` IN ('open', 'reviewed')
    ) AS `active_safety_events_count`,
    (
        SELECT COUNT(*)
        FROM `sos_requests` sos
        WHERE sos.`child_id` = c.`id`
          AND sos.`deleted_at` IS NULL
          AND sos.`status` = 'active'
    ) AS `active_sos_count`
FROM `users` g
INNER JOIN `users` c
    ON c.`guardian_id` = g.`id`
   AND c.`role` = 'child'
   AND c.`deleted_at` IS NULL
WHERE g.`role` = 'guardian'
  AND g.`deleted_at` IS NULL;

CREATE OR REPLACE VIEW `v_guardian_safety_briefs` AS
SELECT
    se.`id` AS `safety_event_id`,
    c.`guardian_id` AS `guardian_id`,
    se.`child_id` AS `child_id`,
    c.`name` AS `child_name`,
    se.`type` AS `event_type`,
    se.`title` AS `title`,
    se.`category` AS `category`,
    se.`detail` AS `summary_detail`,
    se.`severity` AS `severity`,
    se.`status` AS `status`,
    se.`recommended_action` AS `recommended_action`,
    se.`related_contact_id` AS `related_contact_id`,
    se.`related_contact_name` AS `related_contact_name`,
    sar.`provider_id` AS `analysis_provider_id`,
    sar.`analysis_version` AS `analysis_version`,
    sar.`is_mock` AS `analysis_is_mock`,
    sar.`confidence_score` AS `analysis_confidence`,
    sar.`risk_category` AS `analysis_risk_category`,
    sar.`review_status` AS `analysis_review_status`,
    se.`created_at` AS `created_at`,
    se.`updated_at` AS `updated_at`
FROM `safety_events` se
INNER JOIN `users` c
    ON c.`id` = se.`child_id`
   AND c.`role` = 'child'
LEFT JOIN `safety_analysis_results` sar
    ON sar.`safety_event_id` = se.`id`
   AND sar.`deleted_at` IS NULL
WHERE se.`deleted_at` IS NULL
  AND c.`guardian_id` IS NOT NULL;

-- =========================================================================
-- 13. DEFAULT SEED CONFIGURATION (Disabled-by-default AI + Role Permissions)
-- =========================================================================
INSERT IGNORE INTO `safety_rules`
    (`id`, `rule_key`, `name`, `description`, `category`, `rule_type`, `default_severity`, `provider_name`, `is_enabled`, `is_mock_mode`, `config_json`, `confidence_threshold`, `retention_days`)
VALUES
    ('rule_ai_global', 'safety.ai.provider_enabled', 'External/AI Safety Classifier Master Flag', 'Disabled by default in Phase 1/2. When enabled in later phases, routes queued safety-analysis jobs through the configured provider interface.', 'System Policy', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"mode":"disabled","allowExternalApi":false,"mockFallback":true}', 0.7500, 90),
    ('rule_pii_disclosure', 'safety.boundary.pii_inquiry', 'Personal Information Boundary Indicator', 'Prepares pattern rule configuration for detecting home address, phone number, or unsupervised offline meetup solicitation without exposing raw chat logs.', 'Personal Information Inquiries', 'pattern', 'high', 'disabled', 0, 1, '{"signals":["address_inquiry","phone_exchange","secrecy_prompt"]}', 0.8000, 90),
    ('rule_bullying_harassment', 'safety.conduct.harassment_indicator', 'Harassment & Bullying Indicator', 'Prepares structured severity classification for hostile peer behavior reports and future classifier results.', 'Bullying & Harassment', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"categories":["Cyberbullying","Harassment","Threats"]}', 0.7000, 180);

INSERT IGNORE INTO `access_permissions`
    (`id`, `role`, `resource`, `action`, `scope`, `is_allowed`, `privacy_constraint`)
VALUES
    -- Child permissions
    ('perm_child_chat_read', 'child', 'private_messages', 'read', 'self_and_friends', 1, 'Child may only read own direct conversations with active unrestricted friends'),
    ('perm_child_chat_create', 'child', 'private_messages', 'create', 'self_and_friends', 1, 'Child may only message active unrestricted friends'),
    ('perm_child_posts_create', 'child', 'posts', 'create', 'self', 1, 'Author derived strictly from authenticated child session'),
    ('perm_child_friend_decide', 'child', 'friend_requests', 'approve', 'self', 1, 'Child must independently accept or decline incoming friend requests'),
    ('perm_child_report_create', 'child', 'reports', 'create', 'self', 1, 'Child can report abusive users/content without exposing full private chat logs'),
    ('perm_child_block_create', 'child', 'user_blocks', 'create', 'self', 1, 'Child can block peers immediately'),
    ('perm_child_sos_create', 'child', 'sos_requests', 'create', 'self', 1, 'Child can trigger emergency SOS alerts'),

    -- Guardian permissions (NO unrestricted access to private chat content)
    ('perm_guardian_chat_read_deny', 'guardian', 'private_messages', 'read', 'linked_children', 0, 'PRIVACY RULE: Guardians do not have unrestricted access to raw private child conversations'),
    ('perm_guardian_summary_read', 'guardian', 'guardian_activity_summaries', 'read', 'linked_children', 1, 'Restricted strictly to children where users.guardian_id = guardian.id'),
    ('perm_guardian_safety_read', 'guardian', 'safety_events', 'read', 'linked_children', 1, 'High-level safety briefs & minimum signal references for linked children only'),
    ('perm_guardian_friend_approve', 'guardian', 'friend_requests', 'approve', 'linked_children', 1, 'Guardian approval gate complements but never replaces child decision'),
    ('perm_guardian_restrict_create', 'guardian', 'restricted_contacts', 'create', 'linked_children', 1, 'Linked guardian may restrict peer contact for linked child'),
    ('perm_guardian_emergency_manage', 'guardian', 'emergency_contacts', 'update', 'linked_children', 1, 'Linked guardian configures emergency contacts'),
    ('perm_guardian_screentime_read', 'guardian', 'screen_time_daily_summaries', 'read', 'linked_children', 1, 'Linked guardian inspects screen-time summaries'),

    -- Admin permissions (governance & rule/audit inspection without bulk raw chat browsing)
    ('perm_admin_chat_read_deny', 'admin', 'private_messages', 'read', 'system', 0, 'Admins cannot perform unrestricted browsing of child private conversations'),
    ('perm_admin_rules_manage', 'admin', 'safety_rules', 'update', 'system', 1, 'Configure safety rules and AI feature flags'),
    ('perm_admin_jobs_read', 'admin', 'safety_analysis_jobs', 'read', 'system', 1, 'Monitor analysis job queue status without raw message duplication'),
    ('perm_admin_reports_review', 'admin', 'reports', 'update', 'system', 1, 'Review escalated safety reports'),
    ('perm_admin_audit_read', 'admin', 'audit_logs', 'read', 'system', 1, 'Inspect system security audit trail');
