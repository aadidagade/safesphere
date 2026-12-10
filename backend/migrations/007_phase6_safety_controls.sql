-- Migration 007 (Phase 6): Reporting evidence metadata, review decisions, and safety audit tracking.
-- Non-destructive & preserves existing report and safety event records.

ALTER TABLE `reports`
    ADD COLUMN `evidence_json` TEXT NULL DEFAULT NULL AFTER `notes`,
    ADD COLUMN `review_decision` ENUM('none', 'acknowledged', 'warning_issued', 'contact_restricted', 'user_blocked', 'content_removed', 'dismissed') NOT NULL DEFAULT 'none' AFTER `status`;
