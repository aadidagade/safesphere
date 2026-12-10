-- Migration 004 (Phase 4): Explicit account policy flag for guardian approval of friend requests.
-- Non-destructive & safe for existing child accounts (defaults to 1 = guardian approval required when linked).

ALTER TABLE `users`
    ADD COLUMN `require_guardian_friend_approval` TINYINT(1) NOT NULL DEFAULT 1 AFTER `verified`;
