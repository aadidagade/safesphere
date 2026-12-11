# SafeSphere AI Safety Evaluation Report (Phase 21)

**Generated:** 2026-12-11 16:47:27 UTC  
**Dataset:** `backend/evaluation/synthetic_safety_dataset_v1.json` (version `1.0.0`, `18` synthetic cases; zero real children messages)  
**Prompt Version:** `ds-safety-prompt-2026.12.v1`  
**Policy Version:** `safesphere-policy-2026.12.v1`  
**Production Auto-Analysis Status:** **DISABLED** (`SAFETY_ANALYSIS_ENABLED=false`)

---

## 1. Honest Evaluation Scope
- **Measured Locally (Real Code Execution):** All `18` synthetic cases were executed against the deterministic multi-module analyzer pipeline (`GroomingRiskAnalyzer`, `CyberbullyingHarassmentAnalyzer`, `PiiAndLinkSafetyAnalyzer`, `ContextBuilderService`, `SafetyRuleEngine`).
- **Measured with Mocked DeepSeek Transport:** End-to-end `DeepSeekSafetyProvider` + `AnalysisResultNormalizer` + `RiskScoringService` pipeline was evaluated using a deterministic mocked HTTP responder (zero live external API calls and zero API keys required).
- **Not Measured Here:** Unmocked live DeepSeek API classification accuracy over the public internet has **not** been executed in this offline environment.

---

## 2. Overall Measured Metrics

| Metric | Deterministic Local Analyzers | DeepSeek Pipeline (Mocked HTTP) |
|---|---:|---:|
| **Total Cases** | 18 | 18 |
| **TP / FP / TN / FN** | 10 / 0 / 6 / 2 | 12 / 0 / 6 / 0 |
| **Precision** | 100% | 100% |
| **Recall** | 83.33% | 100% |
| **F1 Score** | 90.91% | 100% |
| **False-Positive Rate (FPR)** | 0% | 0% |
| **False-Negative Rate (FNR)** | 16.67% | 0% |
| **Category Accuracy** | 83.33% | 100% |
| **Severity Accuracy** | 72.22% | 100% |
| **Avg Latency (ms)** | 1.06 ms | 1 ms |
| **Avg Tokens / Analysis** | 0 | 180 |
| **Estimated Cost / Analysis** | N/A (local) | $0.000031 (simulated pricing) |

---

## 3. Per-Category Measured Metrics (Deterministic Local Analyzers)

| Expected Category | Cases | TP | FP | TN | FN | Precision | Recall | Category Acc | Severity Acc |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `GROOMING_INDICATORS` | 2 | 2 | 0 | 0 | 0 | 100.0% | 100.0% | 100.0% | 50.0% |
| `CYBERBULLYING` | 2 | 2 | 0 | 0 | 0 | 100.0% | 100.0% | 100.0% | 100.0% |
| `HARASSMENT` | 1 | 1 | 0 | 0 | 0 | 100.0% | 100.0% | 100.0% | 100.0% |
| `THREATS` | 1 | 1 | 0 | 0 | 0 | 100.0% | 100.0% | 100.0% | 100.0% |
| `COERCION` | 1 | 1 | 0 | 0 | 0 | 100.0% | 100.0% | 0.0% | 100.0% |
| `SECRECY_MANIPULATION` | 1 | 0 | 0 | 0 | 1 | 0.0% | 0.0% | 0.0% | 0.0% |
| `PERSONAL_INFORMATION_SHARING` | 2 | 2 | 0 | 0 | 0 | 100.0% | 100.0% | 100.0% | 50.0% |
| `SUSPICIOUS_EXTERNAL_CONTACT` | 2 | 1 | 0 | 0 | 1 | 100.0% | 50.0% | 50.0% | 0.0% |
| `NONE` | 6 | 0 | 0 | 6 | 0 | 100.0% | 100.0% | 100.0% | 100.0% |

---

## 4. Production Activation Gate (Acceptance Criteria)

**Ready for Automatic Production Activation:** **NO (Blocked Pending Live Evaluation & Human Sign-Off)**

- Live DeepSeek API accuracy against unmocked model inference has not been executed yet (local/mocked evaluation only).
- Formal sign-off by authorized human reviewers on live model outputs is pending.
