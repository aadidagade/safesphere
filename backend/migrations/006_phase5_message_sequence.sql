-- Migration 006 (Phase 5): Deterministic monotonic insertion sequence on messages for tie-free pagination.
-- Non-destructive & preserves existing message records.

ALTER TABLE `messages`
    ADD COLUMN `seq` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT AFTER `id`,
    ADD UNIQUE KEY `uq_messages_seq` (`seq`),
    ADD INDEX `idx_messages_chat_active_seq` (`chat_id`, `deleted_at`, `seq`);
