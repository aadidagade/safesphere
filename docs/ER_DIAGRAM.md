# SafeSphere Database Schema & Entity-Relationship Architecture

**Engine & Character Set:** MySQL 8.0+ (`InnoDB`, `utf8mb4`, `utf8mb4_unicode_ci`)
**Schema Sources:** `backend/database.sql` (consolidated fresh schema) and `backend/migrations/001_*.sql` – `003_*.sql` (versioned upgrades).

---

## 1. Entity-Relationship Diagram

### Identity, Families & Access Governance

```mermaid
erDiagram
    users ||--o{ users : "guardian_id (self-link)"
    users ||--o{ family_codes : "owns invite code"
    users ||--o{ user_sessions : "authenticates"
    users ||--o{ notifications : "receives"
    users ||--o{ notifications : "triggers (actor)"
    users ||--o{ audit_logs : "performs / targets"

    users {
        varchar id PK
        enum role "child|guardian|emergency|admin"
        varchar email UK
        varchar username UK
        varchar password_hash
        varchar family_code
        varchar guardian_id FK
        enum account_status "active|suspended|deactivated"
        timestamp created_at
        timestamp updated_at
        datetime deleted_at
        datetime retention_until
    }

    user_sessions {
        varchar id PK
        varchar user_id FK
        char token_hash UK "SHA-256 of bearer/cookie token"
        enum role "child|guardian|emergency|admin"
        datetime expires_at
        datetime revoked_at
        datetime last_used_at
        timestamp created_at
        timestamp updated_at
    }

    family_codes {
        varchar code PK
        varchar guardian_id FK
        tinyint is_active
        datetime expires_at
        timestamp created_at
        timestamp updated_at
    }

    access_permissions {
        varchar id PK
        enum role "child|guardian|admin"
        varchar resource
        enum action "create|read|update|delete|approve|export"
        enum scope "self|self_and_friends|linked_children|system"
        tinyint is_allowed
        varchar privacy_constraint
    }
```

### Social Network, Friends, Files & Direct Messaging

```mermaid
erDiagram
    users ||--o{ friend_requests : "sends / receives / reviews"
    users ||--o{ friends : "user1_id / user2_id (canonical)"
    users ||--o{ messages : "sends / receives (child private)"
    users ||--o{ posts : "authors"
    users ||--o{ comments : "authors (nullable legacy)"
    users ||--o{ post_likes : "likes"
    users ||--o{ stories : "publishes"
    users ||--o{ story_likes : "likes"
    users ||--o{ file_metadata : "owns"
    file_metadata ||--o{ file_access_permissions : "grants access"
    file_metadata ||--o{ posts : "attachment_file_id"
    file_metadata ||--o{ messages : "attachment_file_id"
    posts ||--o{ post_likes : "has likes"
    posts ||--o{ comments : "has comments"
    stories ||--o{ story_likes : "has likes"

    friends {
        varchar id PK
        varchar user1_id FK
        varchar user2_id FK
        enum status "active|removed"
        varchar initiated_by FK
        varchar user_low_id "VIRTUAL LEAST(u1,u2) UK"
        varchar user_high_id "VIRTUAL GREATEST(u1,u2) UK"
        timestamp created_at
        timestamp updated_at
    }

    friend_requests {
        varchar id PK
        varchar sender_id FK
        varchar receiver_id FK
        varchar guardian_reviewer_id FK
        tinyint parent_approved
        enum status "pending|pending_child|pending_parent|accepted_pending_guardian|accepted|declined|rejected_by_parent|cancelled"
        varchar active_pair_key "VIRTUAL UK while active"
        datetime child_responded_at
        datetime guardian_responded_at
        timestamp created_at
        timestamp updated_at
    }

    messages {
        varchar id PK
        varchar chat_id
        varchar sender_id FK
        varchar receiver_id FK
        varchar attachment_file_id FK
        tinyint is_read
        datetime read_at
        datetime deleted_by_sender_at
        datetime deleted_by_receiver_at
        datetime deleted_at
        datetime retention_until
    }

    file_metadata {
        varchar id PK
        varchar owner_id FK
        varchar original_name
        enum file_type "pdf|ppt|image|doc|other"
        bigint size_bytes
        enum source_context "post|chat|vault|profile"
        enum visibility "private|shared_friends|circle"
        enum status "active|quarantined|deleted"
        datetime deleted_at
        datetime retention_until
    }

    file_access_permissions {
        varchar id PK
        varchar file_id FK
        varchar grantee_user_id FK
        enum grantee_role "child|guardian|admin"
        enum permission "view|download|manage"
        varchar granted_by FK
        datetime expires_at
        datetime revoked_at
    }
```

### Guardian Safety, Screen-Time & AI-Ready Safety-Analysis Pipeline

```mermaid
erDiagram
    users ||--o{ safety_events : "subject child / contact / reviewer"
    users ||--o{ restricted_contacts : "guardian / child / contact"
    users ||--o{ user_blocks : "blocker / blocked"
    users ||--o{ reports : "reporter / reported / reviewer"
    users ||--o{ emergency_contacts : "guardian / child"
    users ||--o{ sos_requests : "child / guardian / ack / resolver"
    users ||--o{ screen_time_sessions : "child activity"
    users ||--o{ screen_time_daily_summaries : "child daily summary"
    users ||--o{ guardian_activity_summaries : "guardian / child"
    users ||--o{ safety_analysis_jobs : "subject child"
    safety_analysis_jobs ||--o{ safety_analysis_results : "produces"
    safety_events ||--o{ reports : "linked event"
    safety_events ||--o{ sos_requests : "linked event"
    safety_events ||--o{ safety_analysis_results : "escalates into"

    safety_events {
        varchar id PK
        varchar child_id FK
        enum type "report|sos|contextual_risk|info|analysis_alert"
        enum severity "low|medium|high"
        enum status "open|reviewed|resolved"
        varchar source_type
        varchar source_id
        varchar related_contact_id FK
        varchar reviewed_by FK
        datetime reviewed_at
        datetime resolved_at
        datetime deleted_at
        datetime retention_until
    }

    safety_rules {
        varchar id PK
        varchar rule_key UK
        enum rule_type "keyword|pattern|ai_classifier|rate_limit|policy"
        varchar provider_name "default disabled"
        tinyint is_enabled "default 0 (disabled)"
        tinyint is_mock_mode "default 1"
        decimal confidence_threshold "0.0000..1.0000"
        int retention_days
    }

    safety_analysis_jobs {
        varchar id PK
        varchar child_id FK
        enum content_type "message|post|comment|story|friend_request_note|report"
        varchar content_id "Reference ID only (no raw text)"
        char content_hash "SHA-256 fingerprint"
        enum job_status "disabled|queued|processing|completed|failed|skipped"
        varchar provider_id
        varchar analysis_version
        tinyint is_mock
        datetime queued_at
        datetime processed_at
    }

    safety_analysis_results {
        varchar id PK
        varchar job_id FK
        varchar child_id FK
        enum content_type "message|post|comment|story|friend_request_note|report"
        varchar content_id "Reference ID only (no raw text)"
        varchar provider_id
        varchar analysis_version
        tinyint is_mock
        varchar risk_category
        enum severity "none|low|medium|high|critical"
        decimal confidence_score "0.0000..1.0000"
        json signal_references
        varchar recommended_action
        enum review_status "unreviewed|acknowledged|escalated|dismissed"
        varchar safety_event_id FK
        datetime processed_at
    }
```

---

## 2. Complete Table Reference

### Existing Hardened Tables (Updated in Migration 002)

1. **`users`**
   - Stores `child`, `guardian`, `emergency`, and `admin` accounts.
   - **Key Relationships:** Self-referencing `guardian_id -> users(id)` (`ON DELETE SET NULL`) links children to their guardian.
   - **Added in Phase 2:** `account_status` (`active | suspended | deactivated`), `updated_at`, `deleted_at`, `retention_until`, `idx_users_role_guardian`, `idx_users_account_status`.
2. **`family_codes`**
   - Maps guardian invite codes (`code` PK) to `users(id)` (`ON DELETE CASCADE`), with `is_active`, `expires_at`, and `updated_at`.
3. **`posts`**, **`post_likes`**, **`comments`**
   - Posts link `author_id -> users(id)` (`ON DELETE CASCADE`), optional `attachment_file_id -> file_metadata(id)` (`ON DELETE SET NULL`), `visibility`, `status`, `deleted_at`, `retention_until`, and `CHECK (likes >= 0)`.
   - `post_likes` cascades from both `posts(id)` and `users(id)`.
   - `comments` cascades from `posts(id)` and links nullable `author_id -> users(id)` (`ON DELETE SET NULL`) plus soft-deletion `status`/`deleted_at`.
4. **`friend_requests`**
   - Links `sender_id`, `receiver_id` (`ON DELETE CASCADE`), and nullable `guardian_reviewer_id` (`ON DELETE SET NULL`).
   - Enforces normalized enum `status` supporting both two-step approval paths, `CHECK (sender_id <> receiver_id)`, `child_responded_at`, `guardian_responded_at`, and generated `active_pair_key` (`UNIQUE`) preventing simultaneous duplicate active requests between any pair `(A, B)` / `(B, A)` while preserving historical declined/cancelled requests.
5. **`friends`** *(Reverse-Order Duplicate Prevention)*
   - Replaces mirror-row storage with a single canonical row per friendship.
   - Virtual generated columns `user_low_id = LEAST(user1_id, user2_id)` and `user_high_id = GREATEST(user1_id, user2_id)` combined with `UNIQUE KEY uq_friends_canonical_pair (user_low_id, user_high_id)` guarantee at the database layer that `(B, A)` can **never** be inserted if `(A, B)` already exists.
   - Enforces `CHECK (user1_id <> user2_id)`, `fk_friends_user1`, `fk_friends_user2`, `fk_friends_initiated_by`, `status`, and `updated_at`.
6. **`messages`**
   - Stores direct chat messages between friends (`sender_id`, `receiver_id -> users(id)` `ON DELETE CASCADE`, `CHECK (sender_id <> receiver_id)`, optional `attachment_file_id`).
   - Adds per-participant deletion timestamps (`deleted_by_sender_at`, `deleted_by_receiver_at`, `deleted_at`) and `retention_until`.
   - **Privacy Rule:** Restricted exclusively to child conversation participants at API/permission layers; never surfaced in bulk guardian tables or views.
7. **`stories`**, **`story_likes`**
   - Stories enforce `fk_stories_user`, `CHECK (likes >= 0)`, `status` (`active | expired | removed`), `expires_at`, `deleted_at`, `retention_until`, and `story_likes` FKs (`ON DELETE CASCADE`).
8. **`safety_events`**
   - Links `child_id -> users(id)` (`ON DELETE CASCADE`), `related_contact_id -> users(id)` (`ON DELETE SET NULL`), and `reviewed_by -> users(id)` (`ON DELETE SET NULL`).
   - Adds `source_type`, `source_id`, `reviewed_at`, `resolved_at`, `updated_at`, `deleted_at`, and `retention_until`.
9. **`restricted_contacts`**
   - Guardian-imposed communication pauses (`guardian_id`, `child_id`, `contact_id`, `lifted_by`).
   - Enforces `CHECK (child_id IS NULL OR child_id <> contact_id)` and generated `active_restriction_key` (`UNIQUE`) so only one active restriction exists per `(child_id, contact_id)` while preserving lift history (`status`, `lifted_at`, `lifted_by`).
10. **`user_sessions`** *(Added in Phase 1 Migration 001, updated in 002)*
    - Stores SHA-256 hashes (`token_hash`) of opaque session tokens with expiry, revocation (`revoked_at`), `last_used_at`, and composite lookup index.

---

### New Domain, Safety-AI, Privacy & Governance Tables (Added in Migration 003)

11. **`reports`**
    - Structured child/guardian safety reports (`reporter_id`, nullable `reported_user_id`, `target_type`, `target_id` reference, `category`, `notes`, `severity`, `status`, `safety_event_id`, `reviewed_by`, `reviewed_at`, `resolution_notes`, `deleted_at`, `retention_until`).
12. **`user_blocks`**
    - Immediate peer blocking (`blocker_id`, `blocked_user_id`, `initiated_by_role`, `status`, `unblocked_at`, `CHECK (blocker_id <> blocked_user_id)`, generated `active_block_key` unique while active).
13. **`emergency_contacts`**
    - Trusted crisis contacts configured by a guardian (`guardian_id`, optional child scope `child_id`, `relation`, `phone`, `priority_order >= 1`, `notify_on_sos`, `verified`, `status`, `deleted_at`).
14. **`sos_requests`**
    - Emergency distress dispatches (`child_id`, `guardian_id`, `status`, `location_shared`, `location_summary`, `safety_event_id`, `triggered_at`, `acknowledged_by/at`, `resolved_by/at`, `deleted_at`, `retention_until`).
15. **`notifications`**
    - Persisted user notifications (`user_id`, nullable `actor_user_id`, `type`, `title`, `body`, `reference_type`, `reference_id`, `is_read`, `read_at`, `expires_at`, `deleted_at`).
16. **`file_metadata`**
    - Central metadata registry for homework/study/chat/post uploads (`owner_id`, `original_name`, `storage_key`, `mime_type`, `file_type`, `size_bytes`, `sha256_checksum`, `source_context`, `source_reference_id`, `visibility`, `status`, `deleted_at`, `retention_until`).
17. **`file_access_permissions`**
    - Per-file user or role-based ACLs (`file_id`, `grantee_user_id`, `grantee_role`, `permission`, `granted_by`, `expires_at`, `revoked_at`, `CHECK (grantee_user_id IS NOT NULL OR grantee_role IS NOT NULL)`).
18. **`screen_time_sessions`**
    - Granular child activity intervals (`child_id`, `activity_category`, `started_at`, `ended_at`, `duration_seconds`, `source`, `CHECK (ended_at IS NULL OR ended_at >= started_at)`).
19. **`screen_time_daily_summaries`**
    - Daily rolled-up balance & guardian policy thresholds (`child_id`, `summary_date` unique pair, `total_minutes`, `study_minutes`, `messaging_minutes`, `social_minutes`, `daily_limit_minutes >= 15`, `curfew_time`, `limit_exceeded`).
20. **`guardian_activity_summaries`**
    - Privacy-preserving daily/weekly guardian digests (`guardian_id`, `child_id`, `period_type`, `summary_date` unique key, aggregated counts/minutes, high-level `summary_note`, `retention_until` — excludes private chat content).
21. **`safety_rules`**
    - Configurable detection policies and **disabled-by-default AI feature flags** (`rule_key`, `rule_type`, `provider_name`, `is_enabled` default `0`, `is_mock_mode` default `1`, `config_json`, `confidence_threshold` `0..1`, `retention_days >= 1`).
22. **`safety_analysis_jobs`**
    - Asynchronous safety-analysis job queue prepared for future AI integration (`child_id`, `content_type`, `content_id` reference, SHA-256 `content_hash`, `job_status`, `provider_id`, `analysis_version`, `is_mock`, `attempt_count`, `queued_at`, `processed_at`, `deleted_at`, `retention_until`).
    - **Privacy Guarantee:** Stores `content_type` + `content_id` reference and hash only; **never duplicates complete private message bodies**.
23. **`safety_analysis_results`**
    - Normalized classifier findings (`job_id`, `child_id`, `content_type`, `content_id`, `provider_id`, `analysis_version`, `is_mock`, `risk_category`, `severity`, `confidence_score` `0..1`, `signal_references` JSON, `recommended_action`, `review_status`, optional `safety_event_id`, `reviewed_by`, `reviewed_at`, `processed_at`, `deleted_at`, `retention_until`).
24. **`access_permissions`**
    - Explicit role permission matrix separating `child`, `guardian`, and `admin` scopes (`role`, `resource`, `action`, `scope`, `is_allowed`, `privacy_constraint`), explicitly recording `is_allowed = 0` for unrestricted `guardian` and `admin` reads of `private_messages`.
25. **`audit_logs`**
    - Security and safety audit log (`actor_user_id`, `actor_role`, `action`, `resource_type`, `resource_id`, `target_user_id`, `status`, `ip_address`, `user_agent`, `metadata_json`, `retention_until`, `created_at`).
26. **`schema_migrations`**
    - Tracks applied SQL migration filenames and SHA-256 checksums for idempotent execution.

### Privacy-Preserving Views
- **`v_guardian_child_overview`**: Aggregates linked-child profile state, active friend count, pending approvals, open safety events, and active SOS counts scoped strictly by `users.guardian_id = guardian_id` (excludes `messages.text`).
- **`v_guardian_safety_briefs`**: Joins linked-child `safety_events` with normalized `safety_analysis_results` metadata (provider, version, mock flag, confidence score, risk category, review status) without exposing raw direct conversations.
