# SafeSphere Database Design Summary

Full relational schema DDL lives in [`backend/database.sql`](../backend/database.sql), relationship diagrams in [`docs/ER_DIAGRAM.md`](ER_DIAGRAM.md), and upgrade scripts `001`–`012` in `backend/migrations/`.

## Core Table Groups (32 Base Tables + 2 Privacy Views)

### Identity, Sessions & Security
- `users`: Child and guardian accounts (`role`, bcrypt `password_hash`, `guardian_id`, `family_code`, `require_guardian_friend_approval`, `account_status`, `deleted_at`).
- `user_sessions`: Server-validated cryptographic session tokens stored strictly as SHA-256 `token_hash` with `expires_at` and `revoked_at`.
- `family_codes`: Unique family invitation codes (`SAFE-XXXX`) mapping children to guardians.
- `rate_limits`: Fixed/sliding-window throttling buckets (`bucket_key`, `hit_count`, `expires_at`) protecting login attempts, family code validation, registration, reporting, and SOS requests.
- `audit_logs`: Structured security/action audit trail (`actor_user_id`, `action`, `resource_type`, `status`, `ip_address`).
- `access_permissions`: Declarative RBAC/privacy constraints (explicitly denying unrestricted `guardian` reads on `private_messages`).
- `schema_migrations`: Checksum-verified migration registry.

### Social Feed, Files & Direct Messaging
- `posts`, `comments`, `post_likes`, `stories`: Social content with optional `attachment_file_id` references and soft-deletion fields.
- `file_metadata`, `file_access_permissions`: Uploaded file catalog (`storage_key`, `storage_driver`, `mime_type`, `size_bytes`, `sha256_checksum`, `visibility`, `source_context`, `scan_status`, `scan_provider`) and explicit user/role download grants.
- `messages`: Direct messages keyed by deterministic canonical `chat_id` (`chat-<a>-<b>`), monotonic `seq`, `client_message_id` idempotency, delivery/read timestamps, and `attachment_file_id`.

### Connections, Safety Controls & Notifications
- `friend_requests`: Explicit lifecycle statuses (`pending_child`, `declined`, `accepted_pending_guardian`, `accepted`, `rejected_by_parent`, `cancelled`) with active-pair deduplication.
- `friends`: Canonicalized friendship pairs (`least(user1, user2)` / `greatest(user1, user2)`) enforcing single-row uniqueness without reverse duplicates.
- `restricted_contacts`, `user_blocks`: Guardian communication restrictions and symmetric/directional child peer blocks.
- `reports`, `safety_events`: Safety/abuse reports (`submitted`, `under_review`, `action_taken`, `dismissed`) and safety events (`report`, `sos`, `contextual_risk`, `info`, `analysis_alert`) with `dedupe_key` uniqueness and human review tracking (`reviewed_by`, `reviewed_at`, `resolved_at`).
- `notifications`: Persistent notifications across 11 types with `is_read`, `read_at`, `archived_at`, and `deleted_at`.

### Guardian Portal, Screen Time, SOS & Future Safety Analysis
- `guardian_preferences`: Per-guardian notification preferences, `timezone` (IANA), `default_daily_limit_minutes`, `default_curfew_time`, and new-child approval default.
- `guardian_activity_summaries`: Daily aggregate metrics (`posts_count`, `new_connections_count`, `friend_requests_count`, `messages_count`, `files_shared_count`, `safety_alerts_count`, `study_minutes`) — no raw chat transcripts.
- `screen_time_sessions`, `screen_time_daily_summaries`: Observed in-app sessions (`client_session_key`, `status` = `active|ended|timed_out`, `duration_seconds`) and timezone-aligned daily/weekly rollups.
- `emergency_contacts`, `sos_requests`, `sos_dispatch_logs`: Prioritized guardian emergency responders, idempotent SOS requests (`created`, `dispatch_pending`, `dispatched`, `acknowledged`, `resolved`, `failed`, `cancelled`), and per-channel delivery attempt logs (`in_app` live vs `sms`/`email`/`push` mock/simulated).
- `safety_rules`, `safety_analysis_jobs`, `safety_analysis_results`: Future-ready safety rules (all inactive by default), idempotent job queue (`pending|processing|completed|failed|skipped|cancelled`), and normalized analysis outputs without duplicating full chat transcripts.

### Privacy-Preserving Views
- `v_guardian_child_overview`: Child counts (`active_friends_count`, `pending_guardian_requests_count`, `active_safety_events_count`, `active_sos_count`) for linked guardians.
- `v_guardian_safety_briefs`: Scoped safety event briefs joined with analysis metadata for linked guardians only.
