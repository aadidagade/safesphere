-- SafeSphere MySQL Database Schema (Phase 2 Consolidated Reference)
-- Compatible with MySQL 8.0+ / phpMyAdmin
-- NOTE: For existing databases, run `php backend/migrate.php` instead of re-importing
-- to preserve all existing records non-destructively.

CREATE DATABASE IF NOT EXISTS `safesphere` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `safesphere`;

-- 1. users
CREATE TABLE IF NOT EXISTS `users` (
    `id` VARCHAR(64) PRIMARY KEY,
    `role` ENUM('child', 'guardian', 'emergency', 'admin') NOT NULL DEFAULT 'child',
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NULL UNIQUE,
    `username` VARCHAR(80) NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(40) NULL,
    `school` VARCHAR(150) NULL DEFAULT 'SafeSphere Circle',
    `grade` VARCHAR(50) NULL DEFAULT 'Age 13',
    `family_code` VARCHAR(20) NULL,
    `guardian_id` VARCHAR(64) NULL,
    `avatar_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `initials` VARCHAR(10) DEFAULT 'CH',
    `verified` TINYINT(1) DEFAULT 1,
    `require_guardian_friend_approval` TINYINT(1) NOT NULL DEFAULT 1,
    `status` VARCHAR(80) DEFAULT 'Active now',
    `account_status` ENUM('active', 'suspended', 'deactivated') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    INDEX `idx_role` (`role`),
    INDEX `idx_family_code` (`family_code`),
    INDEX `idx_guardian_id` (`guardian_id`),
    INDEX `idx_users_role_guardian` (`role`, `guardian_id`),
    INDEX `idx_users_account_status` (`account_status`, `deleted_at`),
    CONSTRAINT `fk_users_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. family_codes
CREATE TABLE IF NOT EXISTS `family_codes` (
    `code` VARCHAR(20) PRIMARY KEY,
    `guardian_id` VARCHAR(64) NOT NULL,
    `guardian_name` VARCHAR(120) NOT NULL,
    `guardian_email` VARCHAR(150) NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_family_codes_guardian` (`guardian_id`, `is_active`),
    CONSTRAINT `fk_family_codes_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. file_metadata
CREATE TABLE IF NOT EXISTS `file_metadata` (
    `id` VARCHAR(64) PRIMARY KEY,
    `owner_id` VARCHAR(64) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `storage_key` VARCHAR(255) NULL DEFAULT NULL,
    `storage_driver` VARCHAR(32) NOT NULL DEFAULT 'local_private',
    `mime_type` VARCHAR(120) NULL DEFAULT NULL,
    `stored_extension` VARCHAR(16) NULL DEFAULT NULL,
    `file_type` ENUM('pdf', 'ppt', 'image', 'doc', 'other') NOT NULL DEFAULT 'doc',
    `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `size_label` VARCHAR(50) NULL DEFAULT NULL,
    `course` VARCHAR(100) NULL DEFAULT 'General Study',
    `sha256_checksum` CHAR(64) NULL DEFAULT NULL,
    `source_context` ENUM('post', 'chat', 'vault', 'profile') NOT NULL DEFAULT 'vault',
    `source_reference_id` VARCHAR(64) NULL DEFAULT NULL,
    `visibility` ENUM('private', 'shared_friends', 'circle') NOT NULL DEFAULT 'private',
    `status` ENUM('active', 'quarantined', 'deleted') NOT NULL DEFAULT 'active',
    `scan_status` ENUM('not_scanned', 'clean', 'quarantined', 'error') NOT NULL DEFAULT 'not_scanned',
    `scan_provider` VARCHAR(64) NULL DEFAULT NULL,
    `scanned_at` DATETIME NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_file_owner_status` (`owner_id`, `status`, `created_at`),
    INDEX `idx_file_context_ref` (`source_context`, `source_reference_id`),
    INDEX `idx_file_storage_key` (`storage_key`),
    CONSTRAINT `fk_file_metadata_owner`
        FOREIGN KEY (`owner_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. file_access_permissions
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

-- 5. posts
CREATE TABLE IF NOT EXISTS `posts` (
    `id` VARCHAR(64) PRIMARY KEY,
    `author_id` VARCHAR(64) NOT NULL,
    `author_name` VARCHAR(120) NOT NULL,
    `author_username` VARCHAR(80) NOT NULL,
    `author_initials` VARCHAR(10) DEFAULT 'ST',
    `author_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `verified` TINYINT(1) DEFAULT 1,
    `content` TEXT NOT NULL,
    `attachment_name` VARCHAR(255) NULL,
    `attachment_size` VARCHAR(50) NULL,
    `attachment_type` VARCHAR(20) NULL,
    `attachment_course` VARCHAR(100) NULL,
    `attachment_file_id` VARCHAR(64) NULL DEFAULT NULL,
    `visibility` ENUM('friends', 'circle', 'private') NOT NULL DEFAULT 'circle',
    `status` ENUM('active', 'hidden', 'removed') NOT NULL DEFAULT 'active',
    `likes` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    INDEX `idx_author_id` (`author_id`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_posts_author_created` (`author_id`, `created_at`),
    INDEX `idx_posts_status_deleted` (`status`, `deleted_at`),
    INDEX `idx_posts_attachment_file` (`attachment_file_id`),
    CONSTRAINT `chk_posts_likes_nonneg` CHECK (`likes` >= 0),
    CONSTRAINT `fk_posts_author`
        FOREIGN KEY (`author_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_posts_attachment_file`
        FOREIGN KEY (`attachment_file_id`) REFERENCES `file_metadata`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. post_likes
CREATE TABLE IF NOT EXISTS `post_likes` (
    `post_id` VARCHAR(64) NOT NULL,
    `user_id` VARCHAR(64) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`post_id`, `user_id`),
    INDEX `idx_post_id` (`post_id`),
    INDEX `idx_user_id` (`user_id`),
    CONSTRAINT `fk_post_likes_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_post_likes_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. comments
CREATE TABLE IF NOT EXISTS `comments` (
    `id` VARCHAR(64) PRIMARY KEY,
    `post_id` VARCHAR(64) NOT NULL,
    `author_id` VARCHAR(64) NULL DEFAULT NULL,
    `author` VARCHAR(120) NOT NULL,
    `author_initials` VARCHAR(10) DEFAULT 'ST',
    `text` TEXT NOT NULL,
    `status` ENUM('active', 'hidden', 'removed') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    INDEX `idx_post_id` (`post_id`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_comments_author` (`author_id`),
    CONSTRAINT `fk_comments_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_comments_author`
        FOREIGN KEY (`author_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. friend_requests
CREATE TABLE IF NOT EXISTS `friend_requests` (
    `id` VARCHAR(64) PRIMARY KEY,
    `sender_id` VARCHAR(64) NOT NULL,
    `sender_name` VARCHAR(120) NOT NULL,
    `sender_username` VARCHAR(80) NOT NULL,
    `sender_initials` VARCHAR(10) DEFAULT 'CH',
    `sender_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `sender_school` VARCHAR(150) DEFAULT 'SafeSphere Circle',
    `receiver_id` VARCHAR(64) NOT NULL,
    `receiver_username` VARCHAR(80) NOT NULL,
    `note` VARCHAR(255) DEFAULT 'Hi! Let''s connect on SafeSphere!',
    `parent_approved` TINYINT(1) DEFAULT 0,
    `guardian_reviewer_id` VARCHAR(64) NULL DEFAULT NULL,
    `status` ENUM(
        'pending',
        'pending_child',
        'pending_parent',
        'accepted_pending_guardian',
        'accepted',
        'declined',
        'rejected_by_parent',
        'cancelled'
    ) NOT NULL DEFAULT 'pending_parent',
    `child_responded_at` DATETIME NULL DEFAULT NULL,
    `guardian_responded_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `active_pair_key` VARCHAR(140) GENERATED ALWAYS AS (
        CASE
            WHEN `status` IN ('pending', 'pending_child', 'pending_parent', 'accepted_pending_guardian')
            THEN CONCAT(LEAST(`sender_id`, `receiver_id`), ':', GREATEST(`sender_id`, `receiver_id`))
            ELSE NULL
        END
    ) VIRTUAL,
    UNIQUE KEY `uq_friend_requests_active_pair` (`active_pair_key`),
    INDEX `idx_receiver` (`receiver_id`, `status`),
    INDEX `idx_sender` (`sender_id`),
    INDEX `idx_friend_requests_status_created` (`status`, `created_at`),
    CONSTRAINT `chk_friend_requests_not_self` CHECK (`sender_id` <> `receiver_id`),
    CONSTRAINT `fk_friend_requests_sender`
        FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_friend_requests_receiver`
        FOREIGN KEY (`receiver_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_friend_requests_reviewer`
        FOREIGN KEY (`guardian_reviewer_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. friends (canonical pair ordering guarantees no reverse duplicates)
CREATE TABLE IF NOT EXISTS `friends` (
    `id` VARCHAR(64) PRIMARY KEY,
    `user1_id` VARCHAR(64) NOT NULL,
    `user2_id` VARCHAR(64) NOT NULL,
    `user2_name` VARCHAR(120) NOT NULL,
    `user2_username` VARCHAR(80) NOT NULL,
    `user2_initials` VARCHAR(10) DEFAULT 'CH',
    `user2_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `user2_school` VARCHAR(150) DEFAULT 'SafeSphere Circle',
    `status` ENUM('active', 'removed') NOT NULL DEFAULT 'active',
    `initiated_by` VARCHAR(64) NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `user_low_id` VARCHAR(64) GENERATED ALWAYS AS (LEAST(`user1_id`, `user2_id`)) VIRTUAL,
    `user_high_id` VARCHAR(64) GENERATED ALWAYS AS (GREATEST(`user1_id`, `user2_id`)) VIRTUAL,
    UNIQUE KEY `uq_friends_canonical_pair` (`user_low_id`, `user_high_id`),
    INDEX `idx_user1` (`user1_id`),
    INDEX `idx_friends_user2` (`user2_id`),
    CONSTRAINT `chk_friends_not_self` CHECK (`user1_id` <> `user2_id`),
    CONSTRAINT `fk_friends_user1`
        FOREIGN KEY (`user1_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_friends_user2`
        FOREIGN KEY (`user2_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_friends_initiated_by`
        FOREIGN KEY (`initiated_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. messages
CREATE TABLE IF NOT EXISTS `messages` (
    `id` VARCHAR(64) PRIMARY KEY,
    `seq` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `client_message_id` VARCHAR(64) NULL DEFAULT NULL,
    `chat_id` VARCHAR(64) NOT NULL,
    `sender_id` VARCHAR(64) NOT NULL,
    `sender_name` VARCHAR(120) NOT NULL,
    `receiver_id` VARCHAR(64) NOT NULL,
    `receiver_name` VARCHAR(120) NOT NULL,
    `text` TEXT NOT NULL,
    `attachment_name` VARCHAR(255) NULL,
    `attachment_size` VARCHAR(50) NULL,
    `attachment_type` VARCHAR(20) NULL,
    `attachment_course` VARCHAR(100) NULL,
    `attachment_file_id` VARCHAR(64) NULL DEFAULT NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `delivery_status` ENUM('sent', 'delivered', 'read') NOT NULL DEFAULT 'sent',
    `delivered_at` DATETIME NULL DEFAULT NULL,
    `read_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_by_sender_at` DATETIME NULL DEFAULT NULL,
    `deleted_by_receiver_at` DATETIME NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    UNIQUE KEY `uq_messages_seq` (`seq`),
    UNIQUE KEY `uq_messages_sender_client_msg` (`sender_id`, `client_message_id`),
    INDEX `idx_chat` (`chat_id`, `created_at`),
    INDEX `idx_messages_chat_active_created` (`chat_id`, `deleted_at`, `created_at`),
    INDEX `idx_messages_chat_active_seq` (`chat_id`, `deleted_at`, `seq`),
    INDEX `idx_messages_receiver_unread` (`receiver_id`, `chat_id`, `is_read`, `deleted_at`),
    INDEX `idx_sender` (`sender_id`),
    INDEX `idx_receiver` (`receiver_id`),
    INDEX `idx_messages_sender_created` (`sender_id`, `created_at`),
    INDEX `idx_messages_receiver_read` (`receiver_id`, `is_read`, `created_at`),
    INDEX `idx_messages_retention` (`retention_until`, `deleted_at`),
    INDEX `idx_messages_attachment_file` (`attachment_file_id`),
    CONSTRAINT `chk_messages_not_self` CHECK (`sender_id` <> `receiver_id`),
    CONSTRAINT `fk_messages_sender`
        FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_messages_receiver`
        FOREIGN KEY (`receiver_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_messages_attachment_file`
        FOREIGN KEY (`attachment_file_id`) REFERENCES `file_metadata`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. stories
CREATE TABLE IF NOT EXISTS `stories` (
    `id` VARCHAR(64) PRIMARY KEY,
    `user_id` VARCHAR(64) NOT NULL,
    `user_name` VARCHAR(120) NOT NULL,
    `user_username` VARCHAR(80) NOT NULL,
    `user_initials` VARCHAR(10) DEFAULT 'CH',
    `avatar_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `school` VARCHAR(150) DEFAULT 'SafeSphere Circle',
    `grade` VARCHAR(50) DEFAULT 'Age 13',
    `type` ENUM('text', 'photo') NOT NULL DEFAULT 'text',
    `content` TEXT NOT NULL,
    `caption` VARCHAR(255) NULL,
    `background_gradient` VARCHAR(120) DEFAULT 'from-indigo-600 to-purple-600',
    `tag` VARCHAR(50) DEFAULT 'General',
    `likes` INT DEFAULT 0,
    `status` ENUM('active', 'expired', 'removed') NOT NULL DEFAULT 'active',
    `expires_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_created_at` (`created_at`),
    INDEX `idx_stories_user_status` (`user_id`, `status`, `created_at`),
    CONSTRAINT `chk_stories_likes_nonneg` CHECK (`likes` >= 0),
    CONSTRAINT `fk_stories_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. story_likes
CREATE TABLE IF NOT EXISTS `story_likes` (
    `story_id` VARCHAR(64) NOT NULL,
    `user_id` VARCHAR(64) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`story_id`, `user_id`),
    INDEX `idx_story_likes_user` (`user_id`),
    CONSTRAINT `fk_story_likes_story`
        FOREIGN KEY (`story_id`) REFERENCES `stories`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_story_likes_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. safety_events
CREATE TABLE IF NOT EXISTS `safety_events` (
    `id` VARCHAR(64) PRIMARY KEY,
    `child_id` VARCHAR(64) NULL,
    `type` ENUM('report', 'sos', 'contextual_risk', 'info', 'analysis_alert') NOT NULL DEFAULT 'info',
    `title` VARCHAR(255) NOT NULL,
    `category` VARCHAR(100) NOT NULL,
    `detail` TEXT NOT NULL,
    `severity` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'low',
    `status` ENUM('open', 'reviewed', 'resolved') NOT NULL DEFAULT 'open',
    `signals` TEXT NULL,
    `recommended_action` TEXT NULL,
    `related_contact_id` VARCHAR(64) NULL,
    `related_contact_name` VARCHAR(120) NULL,
    `source_type` VARCHAR(40) NULL DEFAULT NULL,
    `source_id` VARCHAR(64) NULL DEFAULT NULL,
    `dedupe_key` VARCHAR(128) NULL DEFAULT NULL,
    `reviewed_by` VARCHAR(64) NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `resolved_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    UNIQUE KEY `uq_safety_events_dedupe` (`dedupe_key`),
    INDEX `idx_child` (`child_id`),
    INDEX `idx_status` (`status`),
    INDEX `idx_safety_events_child_status` (`child_id`, `status`, `created_at`),
    INDEX `idx_safety_events_severity` (`severity`, `status`),
    CONSTRAINT `fk_safety_events_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_safety_events_related_contact`
        FOREIGN KEY (`related_contact_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_safety_events_reviewer`
        FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. restricted_contacts
CREATE TABLE IF NOT EXISTS `restricted_contacts` (
    `id` VARCHAR(64) PRIMARY KEY,
    `guardian_id` VARCHAR(64) NULL,
    `child_id` VARCHAR(64) NULL,
    `contact_id` VARCHAR(64) NOT NULL,
    `contact_name` VARCHAR(120) NOT NULL,
    `reason` VARCHAR(255) NULL,
    `status` ENUM('active', 'lifted') NOT NULL DEFAULT 'active',
    `lifted_at` DATETIME NULL DEFAULT NULL,
    `lifted_by` VARCHAR(64) NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `active_restriction_key` VARCHAR(140) GENERATED ALWAYS AS (
        CASE
            WHEN `status` = 'active' AND `child_id` IS NOT NULL
            THEN CONCAT(`child_id`, ':', `contact_id`)
            ELSE NULL
        END
    ) VIRTUAL,
    UNIQUE KEY `uq_restricted_contacts_active` (`active_restriction_key`),
    INDEX `idx_child_contact` (`child_id`, `contact_id`),
    CONSTRAINT `chk_restricted_not_self` CHECK (`child_id` IS NULL OR `child_id` <> `contact_id`),
    CONSTRAINT `fk_restricted_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_restricted_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_restricted_contact`
        FOREIGN KEY (`contact_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_restricted_lifted_by`
        FOREIGN KEY (`lifted_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. user_sessions
CREATE TABLE IF NOT EXISTS `user_sessions` (
    `id` VARCHAR(64) PRIMARY KEY,
    `user_id` VARCHAR(64) NOT NULL,
    `token_hash` CHAR(64) NOT NULL UNIQUE,
    `role` ENUM('child', 'guardian', 'emergency', 'admin') NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    `last_used_at` DATETIME NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_token_hash` (`token_hash`),
    INDEX `idx_expires_at` (`expires_at`),
    INDEX `idx_user_sessions_lookup` (`user_id`, `revoked_at`, `expires_at`),
    CONSTRAINT `fk_user_sessions_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. reports
CREATE TABLE IF NOT EXISTS `reports` (
    `id` VARCHAR(64) PRIMARY KEY,
    `reporter_id` VARCHAR(64) NOT NULL,
    `reported_user_id` VARCHAR(64) NULL DEFAULT NULL,
    `target_type` ENUM('user', 'post', 'comment', 'story', 'message_reference') NOT NULL DEFAULT 'user',
    `target_id` VARCHAR(64) NULL DEFAULT NULL,
    `category` VARCHAR(100) NOT NULL,
    `notes` TEXT NULL,
    `evidence_json` TEXT NULL DEFAULT NULL,
    `severity` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    `status` ENUM('submitted', 'under_review', 'action_taken', 'dismissed') NOT NULL DEFAULT 'submitted',
    `review_decision` ENUM('none', 'acknowledged', 'warning_issued', 'contact_restricted', 'user_blocked', 'content_removed', 'dismissed') NOT NULL DEFAULT 'none',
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

-- 17. user_blocks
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

-- 18. emergency_contacts
CREATE TABLE IF NOT EXISTS `emergency_contacts` (
    `id` VARCHAR(64) PRIMARY KEY,
    `guardian_id` VARCHAR(64) NOT NULL,
    `child_id` VARCHAR(64) NULL DEFAULT NULL,
    `name` VARCHAR(120) NOT NULL,
    `relation` VARCHAR(80) NOT NULL,
    `phone` VARCHAR(40) NOT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `priority_order` INT NOT NULL DEFAULT 1,
    `notify_on_sos` TINYINT(1) NOT NULL DEFAULT 1,
    `preferred_channel` ENUM('in_app', 'sms', 'email', 'push') NOT NULL DEFAULT 'in_app',
    `verified` TINYINT(1) NOT NULL DEFAULT 0,
    `verification_status` ENUM('unverified', 'verified', 'invalid') NOT NULL DEFAULT 'unverified',
    `verified_at` DATETIME NULL DEFAULT NULL,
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

-- 19. sos_requests
CREATE TABLE IF NOT EXISTS `sos_requests` (
    `id` VARCHAR(64) PRIMARY KEY,
    `client_request_id` VARCHAR(64) NULL DEFAULT NULL,
    `child_id` VARCHAR(64) NOT NULL,
    `guardian_id` VARCHAR(64) NULL DEFAULT NULL,
    `status` ENUM('created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged', 'resolved', 'cancelled', 'failed', 'false_alarm') NOT NULL DEFAULT 'created',
    `location_shared` TINYINT(1) NOT NULL DEFAULT 0,
    `location_summary` VARCHAR(255) NULL DEFAULT NULL,
    `note` VARCHAR(500) NULL DEFAULT NULL,
    `safety_event_id` VARCHAR(64) NULL DEFAULT NULL,
    `dispatch_attempts` INT NOT NULL DEFAULT 0,
    `last_dispatch_at` DATETIME NULL DEFAULT NULL,
    `triggered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `acknowledged_at` DATETIME NULL DEFAULT NULL,
    `acknowledged_by` VARCHAR(64) NULL DEFAULT NULL,
    `resolved_at` DATETIME NULL DEFAULT NULL,
    `resolved_by` VARCHAR(64) NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_sos_child_client_req` (`child_id`, `client_request_id`),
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

-- 19b. sos_dispatch_logs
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

-- 20. notifications
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` VARCHAR(64) PRIMARY KEY,
    `user_id` VARCHAR(64) NOT NULL,
    `actor_user_id` VARCHAR(64) NULL DEFAULT NULL,
    `type` ENUM('friend_request', 'friend_accepted', 'guardian_approval_required', 'message', 'safety_alert', 'report_update', 'sos', 'guardian_alert', 'screen_time', 'file_share', 'system') NOT NULL DEFAULT 'system',
    `title` VARCHAR(200) NOT NULL,
    `body` VARCHAR(500) NULL DEFAULT NULL,
    `reference_type` VARCHAR(40) NULL DEFAULT NULL,
    `reference_id` VARCHAR(64) NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME NULL DEFAULT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `archived_at` DATETIME NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_notifications_user_read` (`user_id`, `is_read`, `created_at`),
    INDEX `idx_notifications_user_active` (`user_id`, `deleted_at`, `archived_at`, `is_read`, `created_at`),
    INDEX `idx_notifications_ref` (`reference_type`, `reference_id`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_notifications_actor`
        FOREIGN KEY (`actor_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 21. screen_time_sessions
CREATE TABLE IF NOT EXISTS `screen_time_sessions` (
    `id` VARCHAR(64) PRIMARY KEY,
    `client_session_key` VARCHAR(64) NULL DEFAULT NULL,
    `child_id` VARCHAR(64) NOT NULL,
    `activity_category` ENUM('study', 'social_feed', 'messaging', 'files', 'other') NOT NULL DEFAULT 'other',
    `started_at` DATETIME NOT NULL,
    `last_heartbeat_at` DATETIME NULL DEFAULT NULL,
    `ended_at` DATETIME NULL DEFAULT NULL,
    `status` ENUM('active', 'ended', 'timed_out') NOT NULL DEFAULT 'active',
    `duration_seconds` INT UNSIGNED NOT NULL DEFAULT 0,
    `source` ENUM('web', 'mobile', 'system') NOT NULL DEFAULT 'web',
    `timezone` VARCHAR(64) NOT NULL DEFAULT 'UTC',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_screen_sessions_child_client` (`child_id`, `client_session_key`),
    INDEX `idx_screen_sessions_child_time` (`child_id`, `started_at`),
    INDEX `idx_screen_sessions_cat` (`child_id`, `activity_category`, `started_at`),
    CONSTRAINT `chk_screen_session_bounds` CHECK (`ended_at` IS NULL OR `ended_at` >= `started_at`),
    CONSTRAINT `fk_screen_sessions_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 22. screen_time_daily_summaries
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

-- 23. guardian_activity_summaries
CREATE TABLE IF NOT EXISTS `guardian_activity_summaries` (
    `id` VARCHAR(64) PRIMARY KEY,
    `guardian_id` VARCHAR(64) NOT NULL,
    `child_id` VARCHAR(64) NOT NULL,
    `summary_date` DATE NOT NULL,
    `period_type` ENUM('daily', 'weekly') NOT NULL DEFAULT 'daily',
    `approved_connections_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `new_connections_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `pending_approvals_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `friend_requests_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `posts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `messages_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `files_shared_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `safety_alerts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `high_severity_alerts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `study_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `messaging_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
    `summary_note` VARCHAR(500) NULL DEFAULT NULL,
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

-- 23b. guardian_preferences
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

-- 24. safety_rules
CREATE TABLE IF NOT EXISTS `safety_rules` (
    `id` VARCHAR(64) PRIMARY KEY,
    `rule_key` VARCHAR(80) NOT NULL UNIQUE,
    `name` VARCHAR(120) NOT NULL,
    `description` VARCHAR(500) NULL DEFAULT NULL,
    `category` VARCHAR(100) NOT NULL,
    `rule_type` ENUM('keyword', 'pattern', 'ai_classifier', 'rate_limit', 'policy') NOT NULL DEFAULT 'policy',
    `default_severity` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    `provider_name` VARCHAR(80) NOT NULL DEFAULT 'disabled',
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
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

-- 25. safety_analysis_jobs
CREATE TABLE IF NOT EXISTS `safety_analysis_jobs` (
    `id` VARCHAR(64) PRIMARY KEY,
    `idempotency_key` VARCHAR(128) NULL DEFAULT NULL,
    `child_id` VARCHAR(64) NOT NULL,
    `content_type` ENUM('message', 'post', 'comment', 'story', 'friend_request_note', 'report') NOT NULL,
    `content_id` VARCHAR(64) NOT NULL,
    `content_hash` CHAR(64) NULL DEFAULT NULL,
    `job_status` ENUM('pending', 'queued', 'disabled', 'processing', 'completed', 'failed', 'skipped', 'cancelled') NOT NULL DEFAULT 'skipped',
    `provider_id` VARCHAR(64) NOT NULL DEFAULT 'none',
    `analysis_mode` ENUM('disabled', 'mock', 'provider') NOT NULL DEFAULT 'disabled',
    `analysis_purpose` VARCHAR(64) NOT NULL DEFAULT 'message_safety',
    `analysis_version` VARCHAR(32) NOT NULL DEFAULT 'v1-stub',
    `is_mock` TINYINT(1) NOT NULL DEFAULT 1,
    `attempt_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 3,
    `error_code` VARCHAR(80) NULL DEFAULT NULL,
    `error_category` VARCHAR(64) NULL DEFAULT NULL,
    `error_message` VARCHAR(255) NULL DEFAULT NULL,
    `queued_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `started_at` DATETIME NULL DEFAULT NULL,
    `next_retry_at` DATETIME NULL DEFAULT NULL,
    `processed_at` DATETIME NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `retention_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_analysis_jobs_idempotency` (`idempotency_key`),
    INDEX `idx_analysis_jobs_status` (`job_status`, `queued_at`),
    INDEX `idx_analysis_jobs_retry` (`job_status`, `next_retry_at`),
    INDEX `idx_analysis_jobs_content` (`content_type`, `content_id`),
    INDEX `idx_analysis_jobs_child` (`child_id`, `queued_at`),
    CONSTRAINT `fk_analysis_jobs_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 26. safety_analysis_results
CREATE TABLE IF NOT EXISTS `safety_analysis_results` (
    `id` VARCHAR(64) PRIMARY KEY,
    `job_id` VARCHAR(64) NOT NULL,
    `child_id` VARCHAR(64) NOT NULL,
    `content_type` ENUM('message', 'post', 'comment', 'story', 'friend_request_note', 'report') NOT NULL,
    `content_id` VARCHAR(64) NOT NULL,
    `provider_id` VARCHAR(64) NOT NULL,
    `analysis_version` VARCHAR(32) NOT NULL,
    `model_version` VARCHAR(64) NULL DEFAULT NULL,
    `is_mock` TINYINT(1) NOT NULL DEFAULT 1,
    `risk_detected` TINYINT(1) NOT NULL DEFAULT 0,
    `risk_category` VARCHAR(100) NOT NULL,
    `severity` ENUM('none', 'low', 'medium', 'high', 'critical') NOT NULL DEFAULT 'none',
    `confidence_score` DECIMAL(5,4) NOT NULL DEFAULT 0.0000,
    `explanation` VARCHAR(1000) NULL DEFAULT NULL,
    `signal_references` JSON NULL DEFAULT NULL,
    `recommended_action` VARCHAR(500) NULL DEFAULT NULL,
    `processing_meta_json` JSON NULL DEFAULT NULL,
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

-- 27. access_permissions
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

-- 28. audit_logs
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
    `metadata_json` JSON NULL DEFAULT NULL,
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

-- 29. schema_migrations
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `version` VARCHAR(120) PRIMARY KEY,
    `checksum` CHAR(64) NOT NULL,
    `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 32. rate_limits
CREATE TABLE IF NOT EXISTS `rate_limits` (
    `bucket_key` VARCHAR(160) PRIMARY KEY,
    `hit_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `window_started_at` DATETIME NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_rate_limits_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Privacy-Preserving Guardian Views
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

INSERT IGNORE INTO `safety_rules`
    (`id`, `rule_key`, `name`, `description`, `category`, `rule_type`, `default_severity`, `provider_name`, `is_enabled`, `is_mock_mode`, `config_json`, `confidence_threshold`, `retention_days`)
VALUES
    ('rule_ai_global', 'safety.ai.provider_enabled', 'External/AI Safety Classifier Master Flag', 'Disabled by default in Phase 1/2. When enabled in later phases, routes queued safety-analysis jobs through the configured provider interface.', 'System Policy', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"mode":"disabled","allowExternalApi":false,"mockFallback":true}', 0.7500, 90),
    ('rule_pii_disclosure', 'safety.boundary.pii_inquiry', 'Personal Information Boundary Indicator', 'Prepares pattern rule configuration for detecting home address, phone number, or unsupervised offline meetup solicitation without exposing raw chat logs.', 'Personal Information Inquiries', 'pattern', 'high', 'disabled', 0, 1, '{"signals":["address_inquiry","phone_exchange","secrecy_prompt"]}', 0.8000, 90),
    ('rule_bullying_harassment', 'safety.conduct.harassment_indicator', 'Harassment & Bullying Indicator', 'Prepares structured severity classification for hostile peer behavior reports and future classifier results.', 'Bullying & Harassment', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"categories":["Cyberbullying","Harassment","Threats"]}', 0.7000, 180),
    ('rule_cat_grooming', 'safety.future.grooming_indicators', 'Future Category: Grooming Indicators', 'Prepared inactive taxonomy category for future grooming indicator detection.', 'grooming_indicators', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.8000, 90),
    ('rule_cat_cyberbullying', 'safety.future.cyberbullying', 'Future Category: Cyberbullying', 'Prepared inactive taxonomy category for future cyberbullying detection.', 'cyberbullying', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90),
    ('rule_cat_threats', 'safety.future.threats', 'Future Category: Threats', 'Prepared inactive taxonomy category for future threat detection.', 'threats', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_coercion', 'safety.future.coercion', 'Future Category: Coercion', 'Prepared inactive taxonomy category for future coercion detection.', 'coercion', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_secrecy', 'safety.future.secrecy_requests', 'Future Category: Requests for Secrecy', 'Prepared inactive taxonomy category for secrecy solicitation indicators.', 'secrecy_requests', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_offplatform', 'safety.future.unsafe_channel_migration', 'Future Category: Unsafe Channel Migration', 'Prepared inactive taxonomy category for off-platform migration attempts.', 'unsafe_channel_migration', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90),
    ('rule_cat_pii', 'safety.future.sensitive_pii_sharing', 'Future Category: Sensitive Personal Information Sharing', 'Prepared inactive taxonomy category for sensitive personal info sharing.', 'sensitive_pii_sharing', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_harassment', 'safety.future.harassment', 'Future Category: Harassment', 'Prepared inactive taxonomy category for harassment indicator evaluation.', 'harassment', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90),
    ('rule_cat_self_harm', 'safety.future.self_harm_concerns', 'Future Category: Self-Harm Concerns', 'Prepared inactive taxonomy category for self-harm support alert escalation.', 'self_harm_concerns', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90);

INSERT IGNORE INTO `access_permissions`
    (`id`, `role`, `resource`, `action`, `scope`, `is_allowed`, `privacy_constraint`)
VALUES
    ('perm_child_chat_read', 'child', 'private_messages', 'read', 'self_and_friends', 1, 'Child may only read own direct conversations with active unrestricted friends'),
    ('perm_child_chat_create', 'child', 'private_messages', 'create', 'self_and_friends', 1, 'Child may only message active unrestricted friends'),
    ('perm_child_posts_create', 'child', 'posts', 'create', 'self', 1, 'Author derived strictly from authenticated child session'),
    ('perm_child_friend_decide', 'child', 'friend_requests', 'approve', 'self', 1, 'Child must independently accept or decline incoming friend requests'),
    ('perm_child_report_create', 'child', 'reports', 'create', 'self', 1, 'Child can report abusive users/content without exposing full private chat logs'),
    ('perm_child_block_create', 'child', 'user_blocks', 'create', 'self', 1, 'Child can block peers immediately'),
    ('perm_child_sos_create', 'child', 'sos_requests', 'create', 'self', 1, 'Child can trigger emergency SOS alerts'),
    ('perm_guardian_chat_read_deny', 'guardian', 'private_messages', 'read', 'linked_children', 0, 'PRIVACY RULE: Guardians do not have unrestricted access to raw private child conversations'),
    ('perm_guardian_summary_read', 'guardian', 'guardian_activity_summaries', 'read', 'linked_children', 1, 'Restricted strictly to children where users.guardian_id = guardian.id'),
    ('perm_guardian_safety_read', 'guardian', 'safety_events', 'read', 'linked_children', 1, 'High-level safety briefs & minimum signal references for linked children only'),
    ('perm_guardian_friend_approve', 'guardian', 'friend_requests', 'approve', 'linked_children', 1, 'Guardian approval gate complements but never replaces child decision'),
    ('perm_guardian_restrict_create', 'guardian', 'restricted_contacts', 'create', 'linked_children', 1, 'Linked guardian may restrict peer contact for linked child'),
    ('perm_guardian_emergency_manage', 'guardian', 'emergency_contacts', 'update', 'linked_children', 1, 'Linked guardian configures emergency contacts'),
    ('perm_guardian_screentime_read', 'guardian', 'screen_time_daily_summaries', 'read', 'linked_children', 1, 'Linked guardian inspects screen-time summaries'),
    ('perm_admin_chat_read_deny', 'admin', 'private_messages', 'read', 'system', 0, 'Admins cannot perform unrestricted browsing of child private conversations'),
    ('perm_admin_rules_manage', 'admin', 'safety_rules', 'update', 'system', 1, 'Configure safety rules and AI feature flags'),
    ('perm_admin_jobs_read', 'admin', 'safety_analysis_jobs', 'read', 'system', 1, 'Monitor analysis job queue status without raw message duplication'),
    ('perm_admin_reports_review', 'admin', 'reports', 'update', 'system', 1, 'Review escalated safety reports'),
    ('perm_admin_audit_read', 'admin', 'audit_logs', 'read', 'system', 1, 'Inspect system security audit trail');
