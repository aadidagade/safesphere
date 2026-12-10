-- Migration 011 (Phase 10): Modular AI safety-analysis queue states, idempotency, normalized response storage, and safety-event deduplication.
-- Non-destructive & keeps AI inference disabled by default.

ALTER TABLE `safety_analysis_jobs`
    MODIFY COLUMN `job_status` ENUM('pending', 'queued', 'disabled', 'processing', 'completed', 'failed', 'skipped', 'cancelled') NOT NULL DEFAULT 'skipped',
    ADD COLUMN `idempotency_key` VARCHAR(128) NULL DEFAULT NULL AFTER `id`,
    ADD COLUMN `analysis_mode` ENUM('disabled', 'mock', 'provider') NOT NULL DEFAULT 'disabled' AFTER `provider_id`,
    ADD COLUMN `analysis_purpose` VARCHAR(64) NOT NULL DEFAULT 'message_safety' AFTER `analysis_mode`,
    ADD COLUMN `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER `attempt_count`,
    ADD COLUMN `error_category` VARCHAR(64) NULL DEFAULT NULL AFTER `error_code`,
    ADD COLUMN `error_message` VARCHAR(255) NULL DEFAULT NULL AFTER `error_category`,
    ADD COLUMN `started_at` DATETIME NULL DEFAULT NULL AFTER `queued_at`,
    ADD COLUMN `next_retry_at` DATETIME NULL DEFAULT NULL AFTER `started_at`,
    ADD COLUMN `cancelled_at` DATETIME NULL DEFAULT NULL AFTER `processed_at`,
    ADD UNIQUE KEY `uq_analysis_jobs_idempotency` (`idempotency_key`),
    ADD INDEX `idx_analysis_jobs_retry` (`job_status`, `next_retry_at`);

ALTER TABLE `safety_analysis_results`
    ADD COLUMN `risk_detected` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_mock`,
    ADD COLUMN `model_version` VARCHAR(64) NULL DEFAULT NULL AFTER `analysis_version`,
    ADD COLUMN `explanation` VARCHAR(1000) NULL DEFAULT NULL AFTER `confidence_score`,
    ADD COLUMN `processing_meta_json` JSON NULL DEFAULT NULL AFTER `recommended_action`;

ALTER TABLE `safety_events`
    ADD COLUMN `dedupe_key` VARCHAR(128) NULL DEFAULT NULL AFTER `source_id`,
    ADD UNIQUE KEY `uq_safety_events_dedupe` (`dedupe_key`);

INSERT IGNORE INTO `safety_rules`
    (`id`, `rule_key`, `name`, `description`, `category`, `rule_type`, `default_severity`, `provider_name`, `is_enabled`, `is_mock_mode`, `config_json`, `confidence_threshold`, `retention_days`)
VALUES
    ('rule_cat_grooming', 'safety.future.grooming_indicators', 'Future Category: Grooming Indicators', 'Prepared inactive taxonomy category for future grooming indicator detection.', 'grooming_indicators', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.8000, 90),
    ('rule_cat_cyberbullying', 'safety.future.cyberbullying', 'Future Category: Cyberbullying', 'Prepared inactive taxonomy category for future cyberbullying detection.', 'cyberbullying', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90),
    ('rule_cat_threats', 'safety.future.threats', 'Future Category: Threats', 'Prepared inactive taxonomy category for future threat detection.', 'threats', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_coercion', 'safety.future.coercion', 'Future Category: Coercion', 'Prepared inactive taxonomy category for future coercion detection.', 'coercion', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_secrecy', 'safety.future.secrecy_requests', 'Future Category: Requests for Secrecy', 'Prepared inactive taxonomy category for secrecy solicitation indicators.', 'secrecy_requests', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_offplatform', 'safety.future.unsafe_channel_migration', 'Future Category: Unsafe Channel Migration', 'Prepared inactive taxonomy category for off-platform migration attempts.', 'unsafe_channel_migration', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90),
    ('rule_cat_pii', 'safety.future.sensitive_pii_sharing', 'Future Category: Sensitive Personal Information Sharing', 'Prepared inactive taxonomy category for sensitive personal info sharing.', 'sensitive_pii_sharing', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_harassment', 'safety.future.harassment', 'Future Category: Harassment', 'Prepared inactive taxonomy category for harassment indicator evaluation.', 'harassment', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90),
    ('rule_cat_self_harm', 'safety.future.self_harm_concerns', 'Future Category: Self-Harm Concerns', 'Prepared inactive taxonomy category for self-harm support alert escalation.', 'self_harm_concerns', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90);
