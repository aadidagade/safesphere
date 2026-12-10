# SafeSphere Database Migrations Guide

SafeSphere uses versioned, non-destructive SQL migration scripts executed through [`backend/migrate.php`](../backend/migrate.php) against MySQL 8.0+ (`InnoDB`, `utf8mb4_unicode_ci`).

---

## 1. Migration Runner Overview

The CLI runner [`backend/migrate.php`](../backend/migrate.php):

1. Reads configuration via [`backend/config/env.php`](../backend/config/env.php) and connects with PDO (`PDO::ATTR_EMULATE_PREPARES => false`).
2. Accepts an optional `--db=<database_name>` argument so migrations can be validated against an isolated test database before migrating live data.
3. Ensures the `schema_migrations` tracking table exists (`version`, `checksum`, `applied_at`).
4. Scans `backend/migrations/*.sql` in lexicographical order, computes a normalized SHA-256 checksum for each file, skips already-applied migrations cleanly (aborting on checksum mismatch so migration history cannot silently drift), splits top-level SQL statements safely, and executes each statement against the target database.

### Commands

Run against the configured `.env` database:
```powershell
& "C:\xampp\php\php.exe" backend/migrate.php
```

Run against an isolated test database:
```powershell
& "C:\xampp\php\php.exe" backend/migrate.php --db=safesphere_phase2_test
```

Run automated Phase 2 migration + constraint + data-preservation verification:
```powershell
& "C:\xampp\php\php.exe" backend/tests/phase2_schema_migration_test.php
```

For brand-new empty installations only, [`backend/database.sql`](../backend/database.sql) mirrors the full post-Phase-2 consolidated schema (tables, views, and default disabled-by-default rules/permissions). Never re-import `database.sql` over an existing database with live user records; use `backend/migrate.php` instead.

---

## 2. Versioned Migration Inventory

### `001_phase1_auth_sessions.sql` (Phase 1)
- Creates `user_sessions` with SHA-256 `token_hash` uniqueness, `expires_at`, `revoked_at`, `last_used_at`, client context columns, and cascading FK to `users(id)`.

### `002_phase2_improve_existing_relationships.sql` (Phase 2 — Relational Hardening)
Safely upgrades all 13 pre-existing tables **without dropping tables or destroying valid user records**:

- **Data Sanitization Before Constraints:**
  - Converts empty-string `''` optional IDs (`users.guardian_id`, `safety_events.child_id`, `safety_events.related_contact_id`, `restricted_contacts.guardian_id/child_id`) to `NULL` and clears invalid legacy external IDs in `safety_events.related_contact_id` while preserving the event record and `related_contact_name`.
  - Normalizes negative `likes` counts on `posts`/`stories` to `0`.
  - Cancels older duplicate active pending rows in `friend_requests` (`status = 'cancelled'`) while preserving history.
  - Collapses legacy reciprocal duplicate mirror rows (`(A, B)` and `(B, A)`) in `friends` down to one canonical row per unordered friendship before creating unique indexes.
  - Deduplicates duplicate active `restricted_contacts` pairs.
- **Canonical Reverse-Order Friendship Prevention:**
  - Drops the legacy directed index `uq_friendship (user1_id, user2_id)`.
  - Adds generated virtual columns `user_low_id = LEAST(user1_id, user2_id)` and `user_high_id = GREATEST(user1_id, user2_id)` with `UNIQUE KEY uq_friends_canonical_pair (user_low_id, user_high_id)` and `CHECK (user1_id <> user2_id)`.
  - Attempting to insert `(B, A)` when `(A, B)` already exists fails at the database constraint layer (`SQLSTATE 23000`).
  - Matching API updates in [`accept_friend_request.php`](../backend/api/accept_friend_request.php), [`get_friends.php`](../backend/api/get_friends.php), [`get_child_profile.php`](../backend/api/get_child_profile.php), [`get_stories.php`](../backend/api/get_stories.php), and [`authorize.php`](../backend/helpers/authorize.php) store one sorted row per friendship and read friendships symmetrically.
- **Active Uniqueness & Referential Integrity:**
  - Adds foreign keys across `family_codes`, `posts`, `post_likes`, `comments`, `friend_requests`, `friends`, `messages`, `stories`, `story_likes`, `safety_events`, `restricted_contacts`, and self-referencing `users.guardian_id`.
  - Adds virtual `active_pair_key` unique index on `friend_requests` (prevents simultaneous active requests between two peers while permitting re-requests after decline/rejection) and `active_restriction_key` unique index on `restricted_contacts`.
  - Adds `CHECK` constraints (`likes >= 0`, `user1_id <> user2_id`, `sender_id <> receiver_id`, `child_id <> contact_id`).
  - Adds `updated_at`, soft-deletion `deleted_at`, and `retention_until` timestamps across tables, plus `'admin'` role support in `users.role` and `user_sessions.role`.

### `003_phase2_missing_tables_and_safety_ai.sql` (Phase 2 — Domain Tables, AI-Ready Schema & Privacy)
Adds missing tables, privacy views, disabled-by-default safety rules, and role permissions:

| Category | Objects Created | Privacy / Integrity Highlights |
| --- | --- | --- |
| Moderation & Blocking | `reports`, `user_blocks` | `reports` uses `target_type` + `target_id` references instead of duplicating chat transcripts; `user_blocks` enforces self-block `CHECK` & unique active block key. |
| Emergency Safety | `emergency_contacts`, `sos_requests` | Scoped per guardian/child with dispatch lifecycle timestamps (`triggered_at`, `acknowledged_at`, `resolved_at`), responder FKs, and retention timestamps. |
| Notifications & Files | `notifications`, `file_metadata`, `file_access_permissions` | Links `posts.attachment_file_id` & `messages.attachment_file_id`; separates per-user and role-based ACLs; supports expiry/revocation. |
| Screen Time & Digests | `screen_time_sessions`, `screen_time_daily_summaries`, `guardian_activity_summaries` | Tracks session bounds (`ended_at >= started_at`), daily limits (`>= 15m`), and high-level guardian digests with zero raw private message content. |
| AI-Ready Safety Pipeline | `safety_rules`, `safety_analysis_jobs`, `safety_analysis_results` | Default `safety_rules` start with `is_enabled = 0` and `provider_name = 'disabled'`; jobs/results reference `(content_type, content_id)` and `content_hash` only (never duplicating raw chat bodies) and validate `confidence_score` `0.0000..1.0000`. |
| Governance & Privacy | `access_permissions`, `audit_logs`, `v_guardian_child_overview`, `v_guardian_safety_briefs` | Explicit permission matrix separating `child`, `guardian`, and `admin` roles; explicitly denies unrestricted `private_messages` reads (`is_allowed = 0`) for guardians and admins; views surface summaries and analysis status without private chat text. |

---

## 3. MySQL 8.0 Constraint Notes

- MySQL 8.0 permits `CHECK` constraints alongside `FOREIGN KEY ... ON DELETE CASCADE` (without `ON UPDATE CASCADE`) and secondary `UNIQUE` indexes on `VIRTUAL` generated columns.
- MySQL 8.0 does **not** permit `CHECK` constraints referencing columns used in `ON DELETE SET NULL` or `STORED` generated columns used with `ON DELETE CASCADE` (`SQLSTATE HY000 / 3823 / 1215`), so canonical pair keys use `VIRTUAL` generated columns and `SET NULL` FKs rely on application/migration validation.
- Legacy installations running MySQL/MariaDB versions older than MySQL 8.0.16 must be upgraded to MySQL 8.0+ before applying `002` and `003` because enforced `CHECK` constraints and generated virtual columns on InnoDB tables are required.
