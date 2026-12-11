# SafeSphere AI Safety Architecture (Phase 10)

## Overview

SafeSphere includes a modular, decoupled, **disabled-by-default** architecture designed to accept external or local safety-analysis providers in a future release without re-architecting core messaging or safety workflows.

**Current Status in This Build:**
- **AI Inference**: **DISABLED (`SAFETY_ANALYSIS_ENABLED=false`, `SAFETY_ANALYSIS_MODE=disabled`, `SAFETY_ANALYSIS_PROVIDER=none`)**.
- **External API Calls**: **Zero**. No OpenAI, Gemini, Anthropic, Hugging Face, or external AI service calls are executed or required.
- **API Keys**: **None required** and **never exposed** to the React frontend.
- **Honesty Guarantee**: When AI analysis is disabled, SafeSphere explicitly shows **Analysis Disabled** (`skipped` queue state) and never claims AI analysis occurred. Mock outputs in development/testing are always marked `[SIMULATED MOCK RESULT — NOT REAL AI]`.

---

## Logical Services (`backend/helpers/safety/`)

1. **`MessageAnalysisService`**
   - Post-persistence orchestration boundary invoked after a message commits inside `backend/api/send_message.php`.
   - Wraps dispatch in defensive exception handling so normal direct messaging **always** continues working even if the queue or analysis subsystem fails.
   - In `disabled` mode, records a `skipped` job (`ANALYSIS_DISABLED`) without running mock or external providers.

2. **`ContextBuilderService`**
   - Retrieves an authorized, strictly bounded conversation window (`<= 10` recent messages up to target `seq`, default `6`) strictly scoped to conversation participants.
   - Applies data minimization: trims long excerpts (`<= 200` chars), redacts raw emails/long phone numbers in context snippets, attaches message metadata, computes repeated interaction pattern counters, and summarizes prior related `safety_events` without copying raw chat logs into guardian records.

3. **`SafetyRuleEngine`**
   - Resolves runtime environment mode (`disabled` | `mock` | `provider`), minimum escalation severity (`medium`), confidence threshold (`safety_rules`), and prepared extensible risk categories:
     - `grooming_indicators`
     - `cyberbullying`
     - `threats`
     - `coercion`
     - `secrecy_requests`
     - `unsafe_channel_migration`
     - `sensitive_pii_sharing`
     - `harassment`
     - `self_harm_concerns`
   - These taxonomy entries prepare database configuration and schema contracts only; they do **not** claim active ML detection today.

4. **`AnalysisQueueService` & `DatabaseAnalysisWorker` (`AnalysisWorkerInterface`)**
   - Persistent queue backed by `safety_analysis_jobs` supporting states:
     `pending` → `processing` → `completed`, plus `failed`, `skipped`, and `cancelled`.
   - Tracks `idempotency_key` (unique deduplication per message + purpose), `attempt_count`, `max_attempts`, `error_category`, `error_message`, `provider_id`, `queued_at`/`created_at`, `started_at`, `next_retry_at`, and `processed_at`.

5. **`SafetyProviderInterface`, `MockSafetyProvider`, & `FutureExternalAIProviderAdapter`**
   - Clean provider contract separating orchestration from model-specific transport.
   - `MockSafetyProvider`: Deterministic simulated provider strictly for development and automated tests (`isMock() === true`).
   - `FutureExternalAIProviderAdapter`: Server-side extension stub throwing `PROVIDER_NOT_CONFIGURED` cleanly without making external HTTP calls or requiring API keys today.

6. **`AnalysisResultNormalizer`**
   - Strictly validates every field returned by a provider (`riskDetected`, `riskCategory`, `severity`, `confidenceScore` in `[0.0, 1.0]`, `evidenceReferences`, `explanation`, `recommendedAction`, `providerName`, `modelVersion`, `processingMetadata`) before persisting to `safety_analysis_results` or escalating.

7. **`SafetyEventService`**
   - Escalates normalized findings to `safety_events` (`type = 'analysis_alert'`, `status = 'open'`) **only** when severity & confidence thresholds pass `SafetyRuleEngine`.
   - Enforces atomic deduplication (`dedupe_key` unique index) and notifies the linked guardian (`guardian_alert`) for **authorized human review**.
   - **No Automated Punishment**: Model results never automatically block, restrict, or suspend a child.

8. **`GroomingRiskAnalyzer` (Phase 15 — Specialized Grooming & Exploitation Indicators)**
   - Extensible indicator analyzer covering `SECRECY_MANIPULATION`, `ISOLATION_ATTEMPT`, `BOUNDARY_TESTING`, `INAPPROPRIATE_PII_REQUEST`, `PRIVATE_CHANNEL_PRESSURE`, `MANIPULATIVE_GIFT_REWARD`, `THREATS_OR_BLACKMAIL`, `COERCION`, `REPEATED_INAPPROPRIATE_CONTACT`, and `UNSAFE_MEETING_ATTEMPT`.
   - **Important Disclaimer:** The module identifies **possible safety indicators**, **not confirmed offenders or diagnoses**. A single isolated indicator never establishes grooming.
   - **False-Positive Controls:** Distinguishes ordinary friendships, surprise-party secrets, homework discussions, and legitimate help requests from manipulative secrecy or coercion.
   - **Tiered Response Safeguards:** `MEDIUM` creates a reviewable safety event; `HIGH` prioritizes guardian notification; `CRITICAL` follows `SAFETY_ANALYSIS_CRITICAL_ESCALATION_POLICY` (`guardian_urgent_review`) with mandatory human safeguards and **never** automatically contacts law enforcement or third parties.
