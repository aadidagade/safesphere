-- Migration 016 (Phase 20): Child-facing AI Safety Assistant sessions & privacy-bounded message storage.
-- Guardians do NOT receive unrestricted read access to child assistant conversations.

CREATE TABLE IF NOT EXISTS `safety_assistant_sessions` (
    `id` VARCHAR(64) NOT NULL PRIMARY KEY,
    `child_id` VARCHAR(64) NOT NULL,
    `status` ENUM('active', 'reset', 'deleted') NOT NULL DEFAULT 'active',
    `high_risk_flagged` TINYINT(1) NOT NULL DEFAULT 0,
    `retention_until` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    INDEX `idx_assistant_sessions_child` (`child_id`, `status`),
    CONSTRAINT `fk_assistant_session_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `safety_assistant_messages` (
    `id` VARCHAR(64) NOT NULL PRIMARY KEY,
    `session_id` VARCHAR(64) NOT NULL,
    `child_id` VARCHAR(64) NOT NULL,
    `role` ENUM('child', 'assistant') NOT NULL,
    `content` TEXT NOT NULL,
    `risk_flag` VARCHAR(64) NULL DEFAULT NULL,
    `retention_until` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_assistant_msgs_session` (`session_id`, `created_at`),
    CONSTRAINT `fk_assistant_msg_session`
        FOREIGN KEY (`session_id`) REFERENCES `safety_assistant_sessions`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_assistant_msg_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `access_permissions`
    (`id`, `role`, `resource`, `action`, `scope`, `is_allowed`, `privacy_constraint`)
VALUES
    ('perm_guardian_assistant_deny', 'guardian', 'safety_assistant_messages', 'read', 'linked_children', 0, 'Guardians do not have unrestricted access to child Safety Assistant conversations.');
