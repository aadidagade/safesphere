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
```

### Supported Operational Modes

| Mode | `SAFETY_ANALYSIS_ENABLED` | `SAFETY_ANALYSIS_MODE` | `SAFETY_ANALYSIS_PROVIDER` | Runtime Behavior |
| :--- | :--- | :--- | :--- | :--- |
| **Disabled (Default)** | `false` | `disabled` | `none` | Messaging records a `skipped` job (`ANALYSIS_DISABLED`); no provider runs. |
| **Mock (Dev / QA)** | `true` | `mock` | `mock_safety_provider` | Enqueues `pending` job; `DatabaseAnalysisWorker` executes `MockSafetyProvider` (`[SIMULATED MOCK RESULT]`). |
| **External Provider (Future)** | `true` | `provider` | `external` | Enqueues `pending` job; future worker dispatches via `FutureExternalAIProviderAdapter` server-side. |

**Security Rule:** API keys for future providers must only live in server-side environment variables (never `VITE_*`, never returned by `/api/get_safety_analysis_status.php`, never stored in browser storage).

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
