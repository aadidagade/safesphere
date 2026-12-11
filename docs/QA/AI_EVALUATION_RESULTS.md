# SafeSphere AI Integration & Detection Evaluation Results

| Component / Suite | Mode Tested | Result | Details |
|---|---|---|---|
| **Disabled Mode & Message Decoupling** | `SAFETY_ANALYSIS_MODE=disabled` | **PASS** (`phase10`: `7/7`) | Messaging (`send_message.php`) succeeds without calling external AI; records `skipped` job. |
| **DeepSeek Provider Contract & Error Handling** | Mocked HTTP (`DeepSeekSafetyProvider`) | **PASS** (`phase12`: `12/12`) | Validates JSON output, `401`/`429`/`500`/timeout retries, malformed JSON, missing key, usage logging. |
| **Live DeepSeek Smoke Test** | Live `api.deepseek.com` | **BLOCKED (HTTP `402`)** | Authenticated (`deepseek-flash`), returned `HTTP 402` (Insufficient Balance on account). |
| **Detection Pipeline & Categories** | Synthetic Dataset | **PASS** (`phase13`–`phase18`: `33/33`) | Grooming, cyberbullying, harassment, threats, coercion, secrecy manipulation, PII, self-harm triage, risk scoring (`0–100`), deduplication. |
| **Suspicious Links** | Deterministic + `DisabledUrlReputationProvider` | **PARTIAL** (`phase17`: `6/6`) | URL extraction, IDN/punycode & lookalike checks work; external reputation provider is disabled placeholder. |
| **Guardian AI Summaries** | Mocked / Synthetic | **PASS** (`phase19`: `4/4`) | Grounded summaries without exposing full private chat transcripts. |
| **Child Safety Assistant** | Mocked / Fallback (`SAFETY_ASSISTANT_ENABLED`) | **PASS** (`phase20`: `4/4`, Browser) | High-risk triage, output guardrails (blocks PII/secrecy/diagnosis), SOS shortcuts. |
| **Formal Evaluation Harness** | Synthetic Dataset | **PASS** (`phase21`: `5/5`) | Automated precision/recall/F1/latency harness passes against synthetic dataset. |
