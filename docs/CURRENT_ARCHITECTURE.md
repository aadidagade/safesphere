# SafeSphere Current System Architecture

## 1. High-Level Topology

```
┌─────────────────────────────────────────────────────────────┐
│  React 19 + TypeScript + Tailwind SPA (`client/`)           │
│  Centralized `apiRequest()` (`client/src/services/api.ts`)  │
│  `SocialStateContext` (auth, feed, chat, guardian portal)   │
└───────────────┬─────────────────────────────────────────────┘
                │ HTTP/JSON & multipart (`credentials: include`, optional Bearer)
                │ Vite proxy `/api` ──► PHP REST API (`backend/`)
                ▼
┌─────────────────────────────────────────────────────────────┐
│  PHP 8.2+ REST API (`backend/api/*.php`)                    │
│  Unified `bootstrap.php`:                                   │
│   - Environment loader (`env.php`), UTC clock sync          │
│   - Trusted-origin CORS & security headers (`cors.php`)     │
│   - Rate limiting (`rate_limit.php`)                        │
│   - Cryptographic session & CSRF (`auth.php`)               │
│   - RBAC / Ownership / Guardian-Child (`authorize.php`)     │
│   - Domain Services (`domain.php`, `storage_service.php`,   │
│     `notification_service.php`, `screen_time_service.php`,  │
│     `activity_service.php`, `helpers/safety/*`)             │
└───────┬───────────────────────────────────────┬─────────────┘
        │ PDO (`ATTR_EMULATE_PREPARES=false`)   │ Private I/O (`FileStorageDriver`)
        ▼                                       ▼
┌───────────────────────────────┐     ┌──────────────────────────────────┐
│ MySQL 8.0+ / MariaDB (32 tbl) │     │ `<repo>/private_storage/`        │
│ + Privacy-preserving views    │     │ (outside `backend/` web root)    │
└───────────────────────────────┘     └──────────────────────────────────┘
```

---

## 2. Core Architectural Rules Enforced

1. **Identity & Role Enforcement**:
   - Every protected API ignores client-supplied `userId`/`senderId`/`role` for identity and derives `authUser` exclusively from the validated SHA-256 `token_hash` session row in `user_sessions` (plus active/non-deleted check on `users`).
2. **Two-Stage Friendship Rule**:
   - Requests begin `pending_child` (`send_friend_request.php`). The receiver child accepts or declines independently (`accept_friend_request.php` / `decline_friend_request.php`). Only after child acceptance—when `require_guardian_friend_approval = 1`—does it enter `accepted_pending_guardian` for guardian approval (`approve_friend_request_parent.php` / `reject_friend_request_parent.php`). Guardians cannot approve declined or unaccepted requests (`409`).
3. **Guardian Privacy Boundary**:
   - `access_permissions` explicitly forbids arbitrary guardian reads on `private_messages`.
   - `GuardianActivity`, `GuardianOverview`, and `GuardianSafetyEvents` expose aggregate interaction metrics, safety briefs, and minimal references without leaking private message transcripts.
   - `download_file.php` blocks guardians from `chat`-context attachments (`403 FORBIDDEN_FILE_ACCESS`).
4. **Private Storage & Honest Scanning**:
   - `upload_file.php` validates size (`<= 10 MB`), extension allowlist, `finfo(FILEINFO_MIME_TYPE)`, raster image integrity (`getimagesize()`), and OOXML ZIP entries (`ZipArchive`). Binary payloads are written under randomized keys (`YYYY/MM/<hex>.<ext>`) outside the public web root (`private_storage/`).
   - No antivirus engine is configured; `scan_status` explicitly records `not_scanned` rather than claiming clean scans.
5. **AI Safety Architecture (`disabled` by default)**:
   - Orchestration (`MessageAnalysisService`, `AnalysisQueueService`, `DatabaseAnalysisWorker`, `ContextBuilderService`, `AnalysisResultNormalizer`, `SafetyEventService`) is cleanly decoupled from `SafetyProviderInterface`.
   - Default configuration (`SAFETY_ANALYSIS_ENABLED=false`, `SAFETY_ANALYSIS_MODE=disabled`, `SAFETY_ANALYSIS_PROVIDER=none`) records `skipped` queue jobs and makes zero external API requests.
6. **External Channel Disclosures**:
   - `InAppNotificationAdapter` writes live notifications to MySQL `notifications`. External SMS/Email/Push adapters (`MockSmsNotificationAdapter`, `MockEmailNotificationAdapter`, `MockPushNotificationAdapter`) simulate delivery cleanly (`is_simulated = 1`, `status = 'simulated'`).
   - Screen-time tracking (`screen_time_session.php`) measures observed in-app SafeSphere sessions only and explicitly discloses that it cannot monitor external device OS apps.
