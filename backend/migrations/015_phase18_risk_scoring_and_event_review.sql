-- Migration 015 (Phase 18): Intelligent risk scoring, incident merging, and human review workflow fields on safety_events.
-- Non-destructive; preserves existing status ('open', 'reviewed', 'resolved') for backward compatibility.

ALTER TABLE `safety_events`
    ADD COLUMN `risk_score` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `severity`,
    ADD COLUMN `risk_band` VARCHAR(24) NOT NULL DEFAULT 'informational' AFTER `risk_score`,
    ADD COLUMN `confidence_score` DECIMAL(5,4) NOT NULL DEFAULT 0.0000 AFTER `risk_band`,
    ADD COLUMN `evidence_references` JSON NULL DEFAULT NULL AFTER `signals`,
    ADD COLUMN `model_version` VARCHAR(64) NULL DEFAULT NULL AFTER `source_id`,
    ADD COLUMN `analysis_version` VARCHAR(32) NULL DEFAULT NULL AFTER `model_version`,
    ADD COLUMN `scoring_version` VARCHAR(32) NOT NULL DEFAULT '1.0' AFTER `analysis_version`,
    ADD COLUMN `review_workflow_status` ENUM('new', 'under_review', 'escalated', 'resolved', 'dismissed', 'false_positive') NOT NULL DEFAULT 'new' AFTER `status`,
    ADD COLUMN `assigned_reviewer` VARCHAR(64) NULL DEFAULT NULL AFTER `reviewed_by`,
    ADD COLUMN `review_notes` VARCHAR(1000) NULL DEFAULT NULL AFTER `assigned_reviewer`,
    ADD COLUMN `resolution` VARCHAR(255) NULL DEFAULT NULL AFTER `review_notes`,
    ADD COLUMN `incident_count` SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER `resolution`,
    ADD INDEX `idx_safety_events_workflow` (`child_id`, `review_workflow_status`, `risk_score`);
