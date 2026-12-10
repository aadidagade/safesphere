-- Migration 005 (Phase 5): Direct messaging delivery receipts, duplicate-submission prevention, and pagination indexes.
-- Non-destructive & preserves existing message records.

ALTER TABLE `messages`
    ADD COLUMN `client_message_id` VARCHAR(64) NULL DEFAULT NULL AFTER `id`,
    ADD COLUMN `delivery_status` ENUM('sent', 'delivered', 'read') NOT NULL DEFAULT 'sent' AFTER `is_read`,
    ADD COLUMN `delivered_at` DATETIME NULL DEFAULT NULL AFTER `delivery_status`,
    ADD UNIQUE KEY `uq_messages_sender_client_msg` (`sender_id`, `client_message_id`),
    ADD INDEX `idx_messages_chat_active_created` (`chat_id`, `deleted_at`, `created_at`),
    ADD INDEX `idx_messages_receiver_unread` (`receiver_id`, `chat_id`, `is_read`, `deleted_at`);

UPDATE `messages`
SET `delivery_status` = 'read',
    `delivered_at` = COALESCE(`read_at`, `created_at`)
WHERE `is_read` = 1;
