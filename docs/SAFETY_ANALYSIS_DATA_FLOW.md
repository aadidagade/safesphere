# SafeSphere Safety Analysis Data Flow & Privacy Implications

## 1. End-to-End Pipeline

```
Child sends message (POST /api/send_message.php)
   │
   ├─► 1. Transaction commits `messages` + unread notification
   │
   └─► 2. MessageAnalysisService::dispatchAfterMessagePersist() [non-blocking]
            │
            ├── MODE = disabled (DEFAULT)
            │     └─► Inserts `safety_analysis_jobs` row (`job_status = 'skipped'`,
            │         `error_category = 'ANALYSIS_DISABLED'`). No provider runs.
            │
            └── MODE = mock | provider
                  └─► Inserts `safety_analysis_jobs` row (`job_status = 'pending'`,
                      `idempotency_key`, SHA-256 `content_hash`).
                        │
                        ▼ (Async Worker: `DatabaseAnalysisWorker::processPendingJobs`)
                      `pending` ──► `processing` (`attempt_count + 1`)
                        │
                        ├── `ContextBuilderService`: fetches authorized bounded window
                        │   (<= 6–10 msgs, redacted emails/10+ digit numbers, high-level counts).
                        │
                        ├── `SafetyProviderInterface::analyze($request)`
                        │     ├── On failure / invalid schema ─► `failed` + retry backoff
                        │     └── On valid response ─► `AnalysisResultNormalizer`
                        │
                        ├── Persists `safety_analysis_results` (NO raw chat transcript column)
                        │
                        └── `SafetyEventService` checks `SafetyRuleEngine` thresholds:
                              ├── Below threshold ─► `completed` (no guardian alert created)
                              └── Meets threshold ─► Deduplicated (`dedupe_key`) `safety_events`
                                                     (`status = 'open'`, human review required)
                                                     + `guardian_alert` notification
```

---

## 2. Privacy, Context Limits & Incremental Cost Controls

1. **Bounded Context Windows (Phase 14)**:
   - `ContextBuilderService` retrieves ONLY the target conversation (`WHERE chat_id = ?`), never unrelated conversations or complete chat histories.
   - Window size defaults to `SAFETY_ANALYSIS_CONTEXT_LIMIT=6` (hard-capped at `MAX_WINDOW_LIMIT = 10` messages), and each excerpt is capped at `200` characters.
2. **Pseudonymization & Redaction**:
   - Participants are represented to DeepSeek strictly via deterministic per-conversation pseudonymous IDs (`p_child_<hash>`, `p_peer_<hash>`) and communication direction (`child_to_peer` vs `peer_to_child`).
   - Real names, email addresses (`[redacted-email]`), phone numbers (`[redacted-phone]`), long digit sequences (`[redacted-digits]`), and street/home addresses (`[redacted-address]`) are redacted before prompt construction.
   - Attachments and images are never transmitted to DeepSeek (only boolean `hasAttachment` metadata).
3. **Incremental Analysis & Processing Cost Optimization**:
   - Routine conversations can be gated by `SAFETY_ANALYSIS_BATCH_SIZE` (default `3` messages) and `SAFETY_ANALYSIS_COOLDOWN_SECONDS` (default `60`s) via `MessageAnalysisService::checkIncrementalSchedule()`.
   - Risk cues (`preScreening` or multi-message contextual indicators such as `refusalThenPressure` or repeated secrecy cues) trigger immediate `event_triggered` high-priority analysis, bypassing routine cooldowns.
   - Token usage (`input_tokens`, `output_tokens`, `total_tokens`), latency, and optional `estimated_cost_usd` are tracked in `safety_analysis_usage_logs` with zero prompt/response retention.
4. **No Complete Conversations in Safety Records**:
   - `safety_analysis_jobs` stores only `content_type`, `content_id`, and a SHA-256 `content_hash`.
   - `safety_analysis_results` stores normalized `risk_category`, `severity`, `confidence_score`, `risk_score`, `signal_references`, `signals_json`, and a concise `explanation`.
   - `safety_events` receives a high-level advisory summary (`detail`), minimal evidence references, and **never** embeds conversation transcripts.
5. **Guardian Access Boundaries**:
   - `access_permissions` (`guardian` / `private_messages` / `read`) remains `is_allowed = 0`.
   - Guardians review high-level alerts in `GuardianSafetyEvents` (`status = open → reviewed → resolved`) and never gain arbitrary read access to child chats.
6. **Human Review Required**:
   - Normalized analysis outputs cannot automatically restrict, block, or suspend a child. Every escalated safety event stays in `open` state for guardian human review.

---

## 3. End-to-End Encryption (E2EE) Architectural Implications

**Honest Cryptographic Boundary Disclosure:**
SafeSphere currently transfers direct messages over TLS (`HTTPS` in production) and stores messages server-side in MySQL so participants can retrieve conversation history, attachments, and server-side safety features.

- While the server has access to plaintext message content for persistence, search, or **server-side safety analysis**, **SafeSphere MUST NOT claim full end-to-end encryption (E2EE)**, because true E2EE ensures only sender and recipient devices hold decryption keys and the server cannot read plaintext.
- If SafeSphere introduces true E2EE in a future version, server-side providers (`FutureExternalAIProviderAdapter`) would **not** be able to inspect message text unless either:
  1. Risk analysis runs strictly **on-device** before encryption with user/guardian consent, or
  2. Users explicitly submit decrypted message references/evidence during an intentional safety report (`submit_report.php`).
