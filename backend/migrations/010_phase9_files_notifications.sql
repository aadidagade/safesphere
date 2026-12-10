-- Migration 010 (Phase 9): Secure file storage metadata, scan status fields, and expanded persistent notifications.
-- Non-destructive & preserves all existing file_metadata and notifications records.

ALTER TABLE `file_metadata`
    ADD COLUMN `storage_driver` VARCHAR(32) NOT NULL DEFAULT 'local_private' AFTER `storage_key`,
    ADD COLUMN `stored_extension` VARCHAR(16) NULL DEFAULT NULL AFTER `mime_type`,
    ADD COLUMN `scan_status` ENUM('not_scanned', 'clean', 'quarantined', 'error') NOT NULL DEFAULT 'not_scanned' AFTER `status`,
    ADD COLUMN `scan_provider` VARCHAR(64) NULL DEFAULT NULL AFTER `scan_status`,
    ADD COLUMN `scanned_at` DATETIME NULL DEFAULT NULL AFTER `scan_provider`,
    ADD INDEX `idx_file_storage_key` (`storage_key`);

ALTER TABLE `notifications`
    MODIFY COLUMN `type` ENUM(
        'friend_request',
        'friend_accepted',
        'guardian_approval_required',
        'message',
        'safety_alert',
        'report_update',
        'sos',
        'guardian_alert',
        'screen_time',
        'file_share',
        'system'
    ) NOT NULL DEFAULT 'system',
    ADD COLUMN `archived_at` DATETIME NULL DEFAULT NULL AFTER `expires_at`,
    ADD INDEX `idx_notifications_user_active` (`user_id`, `deleted_at`, `archived_at`, `is_read`, `created_at`);
