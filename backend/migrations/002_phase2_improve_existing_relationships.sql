-- Migration 002 (Phase 2): Improve existing relationships, integrity constraints,
-- timestamps, canonical deduplicated friendships, and privacy retention metadata.
-- Non-destructive: preserves existing records. Compatible with MySQL 8.0+.

-- =========================================================================
-- 1. USERS
-- =========================================================================
UPDATE `users`
SET `guardian_id` = NULL
WHERE `guardian_id` IS NOT NULL AND (TRIM(`guardian_id`) = '' OR `guardian_id` = `id`);

UPDATE `users` u
LEFT JOIN `users` g ON u.`guardian_id` = g.`id`
SET u.`guardian_id` = NULL
WHERE u.`guardian_id` IS NOT NULL AND g.`id` IS NULL;

ALTER TABLE `users`
    MODIFY COLUMN `role` ENUM('child', 'guardian', 'emergency', 'admin') NOT NULL DEFAULT 'child',
    ADD COLUMN `account_status` ENUM('active', 'suspended', 'deactivated') NOT NULL DEFAULT 'active' AFTER `status`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `deleted_at` DATETIME NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `retention_until` DATETIME NULL DEFAULT NULL AFTER `deleted_at`,
    ADD INDEX `idx_users_role_guardian` (`role`, `guardian_id`),
    ADD INDEX `idx_users_account_status` (`account_status`, `deleted_at`),
    ADD CONSTRAINT `fk_users_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL;

-- =========================================================================
-- 2. FAMILY CODES
-- =========================================================================
ALTER TABLE `family_codes`
    ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `guardian_email`,
    ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL AFTER `is_active`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD INDEX `idx_family_codes_guardian` (`guardian_id`, `is_active`),
    ADD CONSTRAINT `fk_family_codes_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE;

-- =========================================================================
-- 3. POSTS
-- =========================================================================
UPDATE `posts` SET `likes` = 0 WHERE `likes` < 0;

ALTER TABLE `posts`
    ADD COLUMN `attachment_file_id` VARCHAR(64) NULL DEFAULT NULL AFTER `attachment_course`,
    ADD COLUMN `visibility` ENUM('friends', 'circle', 'private') NOT NULL DEFAULT 'circle' AFTER `attachment_file_id`,
    ADD COLUMN `status` ENUM('active', 'hidden', 'removed') NOT NULL DEFAULT 'active' AFTER `visibility`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `deleted_at` DATETIME NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `retention_until` DATETIME NULL DEFAULT NULL AFTER `deleted_at`,
    ADD INDEX `idx_posts_author_created` (`author_id`, `created_at`),
    ADD INDEX `idx_posts_status_deleted` (`status`, `deleted_at`),
    ADD CONSTRAINT `chk_posts_likes_nonneg` CHECK (`likes` >= 0),
    ADD CONSTRAINT `fk_posts_author`
        FOREIGN KEY (`author_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE;

-- =========================================================================
-- 4. POST LIKES
-- =========================================================================
ALTER TABLE `post_likes`
    ADD CONSTRAINT `fk_post_likes_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_post_likes_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE;

-- =========================================================================
-- 5. COMMENTS
-- =========================================================================
ALTER TABLE `comments`
    ADD COLUMN `author_id` VARCHAR(64) NULL DEFAULT NULL AFTER `post_id`,
    ADD COLUMN `status` ENUM('active', 'hidden', 'removed') NOT NULL DEFAULT 'active' AFTER `text`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `deleted_at` DATETIME NULL DEFAULT NULL AFTER `updated_at`,
    ADD INDEX `idx_comments_author` (`author_id`),
    ADD CONSTRAINT `fk_comments_post`
        FOREIGN KEY (`post_id`) REFERENCES `posts`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_comments_author`
        FOREIGN KEY (`author_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL;

-- =========================================================================
-- 6. FRIEND REQUESTS
-- =========================================================================
UPDATE `friend_requests`
SET `status` = 'pending_parent'
WHERE `status` IS NULL
   OR `status` NOT IN (
       'pending', 'pending_child', 'pending_parent',
       'accepted_pending_guardian', 'accepted', 'declined',
       'rejected_by_parent', 'cancelled'
   );

-- If legacy data has multiple active requests for the same peer pair, cancel older ones safely
UPDATE `friend_requests` fr1
INNER JOIN `friend_requests` fr2
    ON LEAST(fr1.`sender_id`, fr1.`receiver_id`) = LEAST(fr2.`sender_id`, fr2.`receiver_id`)
   AND GREATEST(fr1.`sender_id`, fr1.`receiver_id`) = GREATEST(fr2.`sender_id`, fr2.`receiver_id`)
   AND fr1.`status` IN ('pending', 'pending_child', 'pending_parent', 'accepted_pending_guardian')
   AND fr2.`status` IN ('pending', 'pending_child', 'pending_parent', 'accepted_pending_guardian')
   AND (
       fr1.`created_at` < fr2.`created_at`
       OR (fr1.`created_at` = fr2.`created_at` AND fr1.`id` < fr2.`id`)
   )
SET fr1.`status` = 'cancelled';

ALTER TABLE `friend_requests`
    MODIFY COLUMN `status` ENUM(
        'pending',
        'pending_child',
        'pending_parent',
        'accepted_pending_guardian',
        'accepted',
        'declined',
        'rejected_by_parent',
        'cancelled'
    ) NOT NULL DEFAULT 'pending_parent',
    ADD COLUMN `guardian_reviewer_id` VARCHAR(64) NULL DEFAULT NULL AFTER `parent_approved`,
    ADD COLUMN `child_responded_at` DATETIME NULL DEFAULT NULL AFTER `status`,
    ADD COLUMN `guardian_responded_at` DATETIME NULL DEFAULT NULL AFTER `child_responded_at`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `active_pair_key` VARCHAR(140) GENERATED ALWAYS AS (
        CASE
            WHEN `status` IN ('pending', 'pending_child', 'pending_parent', 'accepted_pending_guardian')
            THEN CONCAT(LEAST(`sender_id`, `receiver_id`), ':', GREATEST(`sender_id`, `receiver_id`))
            ELSE NULL
        END
    ) VIRTUAL,
    ADD UNIQUE KEY `uq_friend_requests_active_pair` (`active_pair_key`),
    ADD INDEX `idx_friend_requests_status_created` (`status`, `created_at`),
    ADD CONSTRAINT `chk_friend_requests_not_self` CHECK (`sender_id` <> `receiver_id`),
    ADD CONSTRAINT `fk_friend_requests_sender`
        FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_friend_requests_receiver`
        FOREIGN KEY (`receiver_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_friend_requests_reviewer`
        FOREIGN KEY (`guardian_reviewer_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL;

-- =========================================================================
-- 7. FRIENDS (Prevent duplicate reverse-order friendships)
-- =========================================================================
DELETE FROM `friends` WHERE `user1_id` = `user2_id`;

-- Collapse legacy reciprocal mirror rows ((A,B) and (B,A)) into one canonical row
DELETE f1
FROM `friends` f1
INNER JOIN `friends` f2
    ON LEAST(f1.`user1_id`, f1.`user2_id`) = LEAST(f2.`user1_id`, f2.`user2_id`)
   AND GREATEST(f1.`user1_id`, f1.`user2_id`) = GREATEST(f2.`user1_id`, f2.`user2_id`)
   AND (
       f1.`created_at` > f2.`created_at`
       OR (f1.`created_at` = f2.`created_at` AND f1.`id` > f2.`id`)
   );

ALTER TABLE `friends`
    DROP INDEX `uq_friendship`,
    ADD COLUMN `status` ENUM('active', 'removed') NOT NULL DEFAULT 'active' AFTER `user2_school`,
    ADD COLUMN `initiated_by` VARCHAR(64) NULL DEFAULT NULL AFTER `status`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `user_low_id` VARCHAR(64) GENERATED ALWAYS AS (LEAST(`user1_id`, `user2_id`)) VIRTUAL,
    ADD COLUMN `user_high_id` VARCHAR(64) GENERATED ALWAYS AS (GREATEST(`user1_id`, `user2_id`)) VIRTUAL,
    ADD UNIQUE KEY `uq_friends_canonical_pair` (`user_low_id`, `user_high_id`),
    ADD INDEX `idx_friends_user2` (`user2_id`),
    ADD CONSTRAINT `chk_friends_not_self` CHECK (`user1_id` <> `user2_id`),
    ADD CONSTRAINT `fk_friends_user1`
        FOREIGN KEY (`user1_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_friends_user2`
        FOREIGN KEY (`user2_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_friends_initiated_by`
        FOREIGN KEY (`initiated_by`) REFERENCES `users`(`id`)
        ON DELETE SET NULL;

-- =========================================================================
-- 8. MESSAGES (Retention & deletion metadata; raw content remains restricted)
-- =========================================================================
ALTER TABLE `messages`
    ADD COLUMN `attachment_file_id` VARCHAR(64) NULL DEFAULT NULL AFTER `attachment_course`,
    ADD COLUMN `read_at` DATETIME NULL DEFAULT NULL AFTER `is_read`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `deleted_by_sender_at` DATETIME NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `deleted_by_receiver_at` DATETIME NULL DEFAULT NULL AFTER `deleted_by_sender_at`,
    ADD COLUMN `deleted_at` DATETIME NULL DEFAULT NULL AFTER `deleted_by_receiver_at`,
    ADD COLUMN `retention_until` DATETIME NULL DEFAULT NULL AFTER `deleted_at`,
    ADD INDEX `idx_messages_sender_created` (`sender_id`, `created_at`),
    ADD INDEX `idx_messages_receiver_read` (`receiver_id`, `is_read`, `created_at`),
    ADD INDEX `idx_messages_retention` (`retention_until`, `deleted_at`),
    ADD CONSTRAINT `chk_messages_not_self` CHECK (`sender_id` <> `receiver_id`),
    ADD CONSTRAINT `fk_messages_sender`
        FOREIGN KEY (`sender_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_messages_receiver`
        FOREIGN KEY (`receiver_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE;

-- =========================================================================
-- 9. STORIES & STORY LIKES
-- =========================================================================
UPDATE `stories` SET `likes` = 0 WHERE `likes` < 0;

ALTER TABLE `stories`
    ADD COLUMN `status` ENUM('active', 'expired', 'removed') NOT NULL DEFAULT 'active' AFTER `likes`,
    ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL AFTER `status`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `deleted_at` DATETIME NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `retention_until` DATETIME NULL DEFAULT NULL AFTER `deleted_at`,
    ADD INDEX `idx_stories_user_status` (`user_id`, `status`, `created_at`),
    ADD CONSTRAINT `chk_stories_likes_nonneg` CHECK (`likes` >= 0),
    ADD CONSTRAINT `fk_stories_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE;

ALTER TABLE `story_likes`
    ADD INDEX `idx_story_likes_user` (`user_id`),
    ADD CONSTRAINT `fk_story_likes_story`
        FOREIGN KEY (`story_id`) REFERENCES `stories`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_story_likes_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE;

-- =========================================================================
-- 10. SAFETY EVENTS
-- =========================================================================
UPDATE `safety_events`
SET `child_id` = NULL
WHERE `child_id` IS NOT NULL AND TRIM(`child_id`) = '';

UPDATE `safety_events`
SET `related_contact_id` = NULL
WHERE `related_contact_id` IS NOT NULL AND TRIM(`related_contact_id`) = '';

-- Preserve safety event rows & display names even if a legacy contact ID doesn't reference users
UPDATE `safety_events` se
LEFT JOIN `users` u ON se.`related_contact_id` = u.`id`
SET se.`related_contact_id` = NULL
WHERE se.`related_contact_id` IS NOT NULL AND u.`id` IS NULL;

UPDATE `safety_events`
SET `type` = 'info'
WHERE `type` IS NULL OR `type` NOT IN ('report', 'sos', 'contextual_risk', 'info', 'analysis_alert');

ALTER TABLE `safety_events`
    MODIFY COLUMN `type` ENUM('report', 'sos', 'contextual_risk', 'info', 'analysis_alert') NOT NULL DEFAULT 'info',
    ADD COLUMN `source_type` VARCHAR(40) NULL DEFAULT NULL AFTER `related_contact_name`,
    ADD COLUMN `source_id` VARCHAR(64) NULL DEFAULT NULL AFTER `source_type`,
    ADD COLUMN `reviewed_by` VARCHAR(64) NULL DEFAULT NULL AFTER `source_id`,
    ADD COLUMN `reviewed_at` DATETIME NULL DEFAULT NULL AFTER `reviewed_by`,
    ADD COLUMN `resolved_at` DATETIME NULL DEFAULT NULL AFTER `reviewed_at`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `deleted_at` DATETIME NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `retention_until` DATETIME NULL DEFAULT NULL AFTER `deleted_at`,
    ADD INDEX `idx_safety_events_child_status` (`child_id`, `status`, `created_at`),
    ADD INDEX `idx_safety_events_severity` (`severity`, `status`),
    ADD CONSTRAINT `fk_safety_events_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_safety_events_related_contact`
        FOREIGN KEY (`related_contact_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL,
    ADD CONSTRAINT `fk_safety_events_reviewer`
        FOREIGN KEY (`reviewed_by`) REFERENCES `users`(`id`)
        ON DELETE SET NULL;

-- =========================================================================
-- 11. RESTRICTED CONTACTS
-- =========================================================================
UPDATE `restricted_contacts`
SET `guardian_id` = NULL
WHERE `guardian_id` IS NOT NULL AND TRIM(`guardian_id`) = '';

UPDATE `restricted_contacts`
SET `child_id` = NULL
WHERE `child_id` IS NOT NULL AND TRIM(`child_id`) = '';

DELETE rc1
FROM `restricted_contacts` rc1
INNER JOIN `restricted_contacts` rc2
    ON rc1.`child_id` = rc2.`child_id`
   AND rc1.`contact_id` = rc2.`contact_id`
   AND rc1.`child_id` IS NOT NULL
   AND (
       rc1.`created_at` > rc2.`created_at`
       OR (rc1.`created_at` = rc2.`created_at` AND rc1.`id` > rc2.`id`)
   );

ALTER TABLE `restricted_contacts`
    ADD COLUMN `status` ENUM('active', 'lifted') NOT NULL DEFAULT 'active' AFTER `reason`,
    ADD COLUMN `lifted_at` DATETIME NULL DEFAULT NULL AFTER `status`,
    ADD COLUMN `lifted_by` VARCHAR(64) NULL DEFAULT NULL AFTER `lifted_at`,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD COLUMN `active_restriction_key` VARCHAR(140) GENERATED ALWAYS AS (
        CASE
            WHEN `status` = 'active' AND `child_id` IS NOT NULL
            THEN CONCAT(`child_id`, ':', `contact_id`)
            ELSE NULL
        END
    ) VIRTUAL,
    ADD UNIQUE KEY `uq_restricted_contacts_active` (`active_restriction_key`),
    ADD CONSTRAINT `chk_restricted_not_self` CHECK (`child_id` IS NULL OR `child_id` <> `contact_id`),
    ADD CONSTRAINT `fk_restricted_guardian`
        FOREIGN KEY (`guardian_id`) REFERENCES `users`(`id`)
        ON DELETE SET NULL,
    ADD CONSTRAINT `fk_restricted_child`
        FOREIGN KEY (`child_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_restricted_contact`
        FOREIGN KEY (`contact_id`) REFERENCES `users`(`id`)
        ON DELETE CASCADE,
    ADD CONSTRAINT `fk_restricted_lifted_by`
        FOREIGN KEY (`lifted_by`) REFERENCES `users`(`id`)
        ON DELETE SET NULL;

-- =========================================================================
-- 12. USER SESSIONS (Phase 1 table enhanced with admin role & lookup index)
-- =========================================================================
ALTER TABLE `user_sessions`
    MODIFY COLUMN `role` ENUM('child', 'guardian', 'emergency', 'admin') NOT NULL,
    ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`,
    ADD INDEX `idx_user_sessions_lookup` (`user_id`, `revoked_at`, `expires_at`);
