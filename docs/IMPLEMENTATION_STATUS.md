# SafeSphere Implementation Status

## 1. Fully Implemented & Verified Modules

- **Authentication & Session Hardening**: Bcrypt password hashing, 256-bit cryptographic session tokens stored strictly as SHA-256 hashes, HTTP-only cookies + optional Bearer token, Origin/Referer CSRF defense, expiration, logout revocation, suspended-account session rejection, and DB-backed brute-force throttling (`login.php`, `validate_code.php`, `register_guardian.php`).
- **Database Schema & Safe Migrations**: 32 InnoDB tables (`001`–`012`), foreign keys, check constraints, canonical friendship indexing, privacy-preserving views, checksum-verified CLI migration runner (`backend/migrate.php`).
- **Two-Stage Friendship & Restriction System**: Child-first `pending_child` → child `accept`/`decline` → guardian gate (`accepted_pending_guardian` → `accepted`/`rejected_by_parent`), symmetric/directional blocks, guardian contact restrictions enforced across requests/chats/files.
- **Direct Messaging**: Friends-only messaging derived strictly from session sender + deterministic `chat_id`, cursor pagination, unread/read receipts, delivery status, `clientMessageId` idempotency, attachment linkage, polling refresh.
- **Safety Controls & Reporting**: Persistent reports (`user`, `post`, `comment`, `story`, `message_reference`) preserving reporter privacy in guardian review views, report review workflow synced with safety events, blocking & unblocking, contact restrictions.
- **Emergency SOS & Emergency Contacts**: Prioritized guardian emergency contacts, idempotent `trigger_sos.php`, safety-event linkage, ack/resolve/cancel lifecycle, live `in_app` notifications + cleanly labelled mock external dispatch logs (`is_simulated = 1`, `status = 'simulated'`), retry support, `locationShared=false` default.
- **Guardian Dashboard & Screen Time**: Scoped child overview, aggregate activity summaries (zero chat transcripts), timezone-aware observed in-app `screen_time_session.php` tracking (`start`/`heartbeat`/`end`, abandoned `timed_out` recovery), configurable limits/curfews, persistent guardian preferences.
- **Secure File Sharing & Persistent Notifications**: Private out-of-webroot binary storage (`private_storage/`), size/extension/`finfo`/image/OOXML validation, randomized storage keys, authorized `download_file.php` & `delete_file.php`, full UI notification inbox (`unreadCount`, single/all mark read, archive, delete).
- **Future AI Safety Architecture (`disabled` default)**: 9 modular services under `backend/helpers/safety/`, persistent queue & retries, bounded PII-minimized context builder, strict response validator, deduplicated human-review `safety_events`, and clear `Analysis Disabled` / `Mock` UI indicators.

---

## 2. Partially Implemented / Development-Mocked Components

1. **External Notification Delivery (`SMS`, `Email`, `Push`)**:
   - Channel adapter interface (`NotificationChannelAdapter`) and dispatch logging (`sos_dispatch_logs`) are live, while SMS/Email/Push use `MockSmsNotificationAdapter`, `MockEmailNotificationAdapter`, and `MockPushNotificationAdapter` (`status = 'simulated'`, no third-party telecom/SMTP/FCM providers wired yet).
2. **Malware Scanning Adapter**:
   - `MalwareScannerInterface` integration point is live in `storage_service.php` and enforced on `quarantined` status, defaulting to `UnconfiguredMalwareScanner` (`scan_status = 'not_scanned'`, `scanConfigured = false`). No ClamAV or external AV daemon is hooked up yet.
3. **External AI Safety Inference**:
   - Architecture, queue worker (`DatabaseAnalysisWorker`), `SafetyProviderInterface`, `MockSafetyProvider`, and `FutureExternalAIProviderAdapter` are implemented and tested; external LLM/moderation API calls remain **intentionally disabled** (`SAFETY_ANALYSIS_ENABLED=false`).
4. **Post Composer Quick Presets**:
   - `CreatePostModal.tsx` still keeps convenience metadata sample pills (`PRESET_ATTACHMENTS`) and `CreateStoryModal.tsx` / `MessagesView.tsx` retain educational sample items (`hasBinary = false`) alongside real multipart device uploads (`upload_file.php`, `hasBinary = true`).

---

## 3. Not Implemented (Out of Current Scope / Future Enhancements)

- **Real SMS/Email/Push external provider credentials** (Twilio / SES / FCM integration).
- **ClamAV / cloud antivirus daemon integration** for live binary scanning.
- **True End-to-End Encryption (E2EE)** for direct messages (see `docs/SAFETY_ANALYSIS_DATA_FLOW.md` and `docs/SECURITY_GAPS.md`).
- **Automated background cron/queue daemon** (currently `DatabaseAnalysisWorker::processPendingJobs()` is invoked manually/CLI/test-driven when mock mode is used).
- **Multi-guardian shared custody / administrator portal** beyond single linked guardian (`users.guardian_id`).
- **Live child registration flow using child self-signup**: `ChildSignup` routes child creation securely through authenticated `Guardian` `RegisterChildModal` + `register_child.php` (`validate_code.php` verifies codes without letting unauthenticated users self-link blindly).
