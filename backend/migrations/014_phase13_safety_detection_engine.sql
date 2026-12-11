-- Migration 014 (Phase 13): Central AI Safety Detection Engine audit fields & extended safety taxonomy.
-- Non-destructive; keeps AI safety analysis disabled by default.

ALTER TABLE `safety_analysis_results`
    ADD COLUMN `risk_score` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `confidence_score`,
    ADD COLUMN `signals_json` JSON NULL DEFAULT NULL AFTER `signal_references`,
    ADD COLUMN `recommended_review` TINYINT(1) NOT NULL DEFAULT 0 AFTER `recommended_action`;

INSERT IGNORE INTO `safety_rules`
    (`id`, `rule_key`, `name`, `description`, `category`, `rule_type`, `default_severity`, `provider_name`, `is_enabled`, `is_mock_mode`, `config_json`, `confidence_threshold`, `retention_days`)
VALUES
    ('rule_cat_sex_exploit', 'safety.future.sexual_exploitation_indicators', 'Future Category: Sexual Exploitation Indicators', 'Prepared inactive taxonomy category for sexual exploitation risk signals.', 'sexual_exploitation_indicators', 'ai_classifier', 'critical', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90),
    ('rule_cat_extortion', 'safety.future.extortion', 'Future Category: Extortion', 'Prepared inactive taxonomy category for extortion risk signals.', 'extortion', 'ai_classifier', 'high', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90),
    ('rule_cat_impersonation', 'safety.future.impersonation', 'Future Category: Impersonation', 'Prepared inactive taxonomy category for impersonation risk signals.', 'impersonation', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7000, 90),
    ('rule_cat_other', 'safety.future.other_safety_concern', 'Future Category: Other Safety Concern', 'Prepared inactive taxonomy category for other contextual child safety concerns.', 'other_safety_concern', 'ai_classifier', 'medium', 'disabled', 0, 1, '{"futureCategory":true,"requiresHumanReview":true}', 0.7500, 90);
