-- Migration 013 (Phase 12): Safe usage & latency monitoring for DeepSeek and future AI providers.
-- Stores metadata/metrics ONLY (no message text, no prompts, no model outputs, no API keys).

CREATE TABLE IF NOT EXISTS `safety_analysis_usage_logs` (
    `id` VARCHAR(64) NOT NULL PRIMARY KEY,
    `correlation_id` VARCHAR(64) NOT NULL,
    `job_id` VARCHAR(64) NULL DEFAULT NULL,
    `provider` VARCHAR(64) NOT NULL,
    `model` VARCHAR(64) NOT NULL,
    `request_timestamp` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `input_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
    `output_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
    `total_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
    `latency_ms` INT UNSIGNED NOT NULL DEFAULT 0,
    `success` TINYINT(1) NOT NULL DEFAULT 0,
    `error_category` VARCHAR(64) NULL DEFAULT NULL,
    `http_status` SMALLINT UNSIGNED NULL DEFAULT NULL,
    `estimated_cost_usd` DECIMAL(12, 6) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_usage_provider_time` (`provider`, `request_timestamp`),
    INDEX `idx_usage_job` (`job_id`),
    INDEX `idx_usage_correlation` (`correlation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
