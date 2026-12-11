# SafeSphere AI Provider Integration Guide

## 1. Environment Configuration

By default (and in `.env.example` / `.env`), AI safety analysis is turned off:

```env
SAFETY_ANALYSIS_ENABLED=false
SAFETY_ANALYSIS_MODE=disabled
SAFETY_ANALYSIS_PROVIDER=none
SAFETY_ANALYSIS_MIN_SEVERITY=medium
SAFETY_ANALYSIS_CONTEXT_LIMIT=6
SAFETY_ANALYSIS_MAX_RETRIES=3

# DeepSeek Chat Completions Provider (server-side only)
DEEPSEEK_API_KEY=
DEEPSEEK_BASE_URL=https://api.deepseek.com
DEEPSEEK_MODEL=deepseek-flash
DEEPSEEK_TIMEOUT=30
DEEPSEEK_MAX_RETRIES=2
DEEPSEEK_INPUT_COST_PER_1M=
DEEPSEEK_OUTPUT_COST_PER_1M=
```

### Supported Operational Modes

| Mode | `SAFETY_ANALYSIS_ENABLED` | `SAFETY_ANALYSIS_MODE` | `SAFETY_ANALYSIS_PROVIDER` | Runtime Behavior |
| :--- | :--- | :--- | :--- | :--- |
| **Disabled (Default)** | `false` | `disabled` | `none` | Messaging records a `skipped` job (`ANALYSIS_DISABLED`); `DisabledSafetyProvider` blocks inference. |
| **Mock (Dev / QA)** | `true` | `mock` | `mock_safety_provider` | Enqueues `pending` job; `DatabaseAnalysisWorker` executes `MockSafetyProvider` (`[SIMULATED MOCK RESULT]`). |
| **DeepSeek Provider** | `true` | `provider` | `deepseek` | Enqueues `pending` job; `DatabaseAnalysisWorker` dispatches `DeepSeekSafetyProvider` to `POST {DEEPSEEK_BASE_URL}/chat/completions` using `response_format: {"type":"json_object"}`. |
| **Other External Stub** | `true` | `provider` | `external` | Enqueues `pending` job; `FutureExternalAIProviderAdapter` remains unconfigured unless implemented. |

**Security Rule:** API keys (`DEEPSEEK_API_KEY`) must only live in server-side `.env` or host environment variables (never `VITE_*`, never returned by `/api/get_safety_analysis_status.php`, never selectable or editable by frontend clients, and never written to logs).

### DeepSeek Setup Instructions

1. Keep `SAFETY_ANALYSIS_ENABLED=false` and `SAFETY_ANALYSIS_MODE=disabled` in development unless intentionally testing analysis jobs.
2. Apply database migrations (`php backend/migrate.php`) so `safety_analysis_usage_logs` (Migration 013) is present.
3. Configure server-side `.env`:
   - Set `DEEPSEEK_API_KEY` to your server-side DeepSeek secret key.
   - Keep `DEEPSEEK_BASE_URL=https://api.deepseek.com` and `DEEPSEEK_MODEL=deepseek-flash` (or another supported DeepSeek model).
   - Tune `DEEPSEEK_TIMEOUT` (seconds, default `30`) and `DEEPSEEK_MAX_RETRIES` (default `2`, retries transient timeouts, HTTP `429`, and HTTP `5xx`).
   - Optionally set `DEEPSEEK_INPUT_COST_PER_1M` and `DEEPSEEK_OUTPUT_COST_PER_1M` (USD per 1M tokens) to record `estimated_cost_usd` in `safety_analysis_usage_logs`.
4. To enable DeepSeek in a controlled environment, set `SAFETY_ANALYSIS_ENABLED=true`, `SAFETY_ANALYSIS_MODE=provider`, and `SAFETY_ANALYSIS_PROVIDER=deepseek`, then run a queue worker (`DatabaseAnalysisWorker`) over pending jobs. Message delivery (`send_message.php`) remains non-blocking even if DeepSeek is unreachable.

### Usage Monitoring & Safe Logging

`DeepSeekSafetyProvider` and `DatabaseAnalysisWorker` record per-request telemetry into `safety_analysis_usage_logs` (`correlation_id`, `job_id`, `provider`, `model`, `request_timestamp`, `input_tokens`, `output_tokens`, `total_tokens`, `latency_ms`, `success`, `error_category`, `http_status`, `estimated_cost_usd`) and emit concise `error_log` lines with correlation IDs only. Raw prompts, message transcripts, model responses, and API keys are never logged or stored in usage monitoring tables.

---

## 2. Implementing `SafetyProviderInterface`

Create a server-side adapter implementing `backend/helpers/safety/SafetyProviderInterface.php`:

```php
interface SafetyProviderInterface
{
    public function getProviderName(): string;
    public function getModelVersion(): string;
    public function isMock(): bool;
    public function analyze(array $request): array;
}
```

### Structured Request Contract (`$request`)

```json
{
  "messageRef": {
    "messageId": "msg_...",
    "seq": 42,
    "excerpt": "Minimized excerpt <= 200 chars",
    "hasAttachment": false,
    "attachmentType": null,
    "createdAt": "2026-12-10 12:00:00"
  },
  "conversationRef": {
    "chatId": "chat-aadi-deepraj",
    "childId": "usr_student_aadi",
    "peerId": "usr_student_deepraj"
  },
  "contextWindow": [
    {
      "messageId": "msg_...",
      "seq": 41,
      "participantRole": "recipient",
      "isTarget": false,
      "excerpt": "...",
      "hasAttachment": false,
      "attachmentType": null,
      "timestamp": "2026-12-10 11:59:10"
    }
  ],
  "senderMeta": { "userId": "usr_student_aadi", "role": "child", "hasGuardian": true },
  "recipientMeta": { "userId": "usr_student_deepraj", "role": "child", "hasGuardian": true },
  "interactionPatterns": {
    "windowCount": 4,
    "recent24hCount": 12,
    "attachmentsInWindow": 0,
    "lateNightMessagesInWindow": 1
  },
  "priorSafetyEvents": [],
  "applicablePolicy": {
    "mode": "provider",
    "minSeverity": "medium",
    "defaultConfidenceThreshold": 0.7
  },
  "analysisPurpose": "message_safety"
}
```

### Normalized Response Contract (Validated by `AnalysisResultNormalizer`)

Every provider return array **must** satisfy:
- `riskDetected`: strictly `bool`
- `riskCategory`: one of `grooming_indicators`, `cyberbullying`, `threats`, `coercion`, `secrecy_requests`, `unsafe_channel_migration`, `sensitive_pii_sharing`, `harassment`, `self_harm_concerns`, `none`
- `severity`: `'none' | 'low' | 'medium' | 'high' | 'critical'`
- `confidenceScore`: finite `float` in `[0.0, 1.0]`
- `evidenceReferences`: `string[]` (safe references/IDs, `<= 10` items)
- `explanation`: non-empty high-level string (`<= 1000` chars)
- `recommendedAction`: guidance string (`<= 500` chars)
- `providerName`: non-empty `string`
- `modelVersion`: non-empty `string`
- `processingMetadata`: associative `array`

Invalid, malformed, NaN, or out-of-range responses throw `InvalidArgumentException` (`INVALID_PROVIDER_RESPONSE`), increment `attempt_count`, and move the job to `failed` with retry scheduling up to `max_attempts`.
