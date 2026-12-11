# SafeSphere Privacy, Security & Child-Safety Readiness Audit

> [!IMPORTANT]
> **Disclaimer**: This document records the internal technical privacy, security, and child-safety readiness review conducted in Phase 24. **Passing software tests does not establish legal compliance or replace an independent security audit.** All legal drafts under `docs/legal/` require review by qualified legal counsel, and production hosting requires independent penetration testing before onboarding real children.

---

## 1. Executive Summary of Findings, Remediations & Remaining Risks

| ID | Area | Severity | Finding | Remediation Implemented | Remaining Risk / Action Required |
|---|---|---|---|---|---|
| **P24-01** | Child Privacy / Consent | **High** | `register_child.php` lacked explicit guardian consent persistence and numeric child age validation. | Added `guardian_consent_records` (`018_phase24_consent_and_erasure.sql`), numeric `ageYears` (`6–17`) check in `register_child.php`, and [guardian_consent.php](file:///c:/Users/Aadi%20Dagade/Downloads/safesphere/backend/api/guardian_consent.php) (`grant`, `withdraw`, `delete_child_account`). | Existing seeded/legacy child rows created before Migration 018 do not have historical consent rows; legal counsel must validate verifiable parental consent (e.g. India DPDPA Section 9) mechanism. |
| **P24-02** | Child Erasure / Storage | **Medium** | `delete_child_account` anonymizes `users` PII, withdraws consents, and revokes `user_sessions`, but leaves previously uploaded private blobs in `private_storage` until purged. | Child `user_sessions` are immediately revoked (`401`) and `users` PII is anonymized (`deleted_at`, `account_status='deactivated'`). | Add a scheduled hard-purge job in `maintenance.php` after legal counsel confirms backup/evidence retention windows. |
| **P24-03** | Frontend Dependencies | **High (Dev/Build)** | `pnpm audit` reported critical advisories in `tar@7.5.1` (`@tailwindcss/oxide`), `vitest@2.1.9`, and `proxy-addr@2.0.7` (`express@4.21.2`). | Documented exact affected packages; note that production serves static `dist/public/` via Nginx + PHP-FPM (`express` and `vitest` are not part of the PHP/Nginx runtime). | Run `pnpm update` / upgrade `vitest` (`>=3.2.6`), `@tailwindcss/vite`, and `express`/`proxy-addr` (`>=2.0.8`) before production release. |
| **P24-04** | DeepSeek AI Data Handling | **Medium (Policy)** | Server-side `DeepSeekSafetyProvider` sends bounded, pseudonymized excerpts when enabled. | `SAFETY_ANALYSIS_ENABLED=false` by default; `ContextBuilderService` caps windows (`<=10`), caps excerpts (`200` chars), redacts emails/phones/addresses/cards/passwords, and hashes participant IDs (`p_user_<sha256>`). | Requires formal DeepSeek DPA / zero-data-retention terms review and Phase 21 human evaluation sign-off before enabling in production. |
| **P24-05** | Notification Delivery | **Medium** | External SMS/Email/Push adapters require production credentials and DLT template registration in India. | `NOTIFICATIONS_REAL_DELIVERY=false` by default; real delivery is gated on `APP_ENV=production && NOTIFICATIONS_REAL_DELIVERY=true`. | Complete TRAI DLT registration, SPF/DKIM/DMARC, and VAPID key provisioning prior to enabling real emergency dispatches. |
| **P24-06** | File Upload Malware Scan | **Low / Medium** | `storage_service.php` validates size, extension, `finfo` MIME, and stores files outside web root, but uses `NullMalwareScanner` (`not_scanned`). | Filesystem isolation, `X-Content-Type-Options: nosniff`, and authorization checks enforced on `download_file.php`. | Integrate ClamAV or an external scanner adapter before accepting untrusted production uploads at scale. |

---

## 2. Child Privacy & Consent Review
- **Registration & Age Eligibility**: Only authenticated guardians (`register_child.php`) can create child accounts; `ageYears` is bounded to `6–17`.
- **Consent & Withdrawal**: `guardian_consent_records` tracks `account_creation`, `ai_safety_analysis`, and `emergency_location` with timestamps and version IDs. Linked guardians can withdraw consent or trigger `delete_child_account` via `guardian_consent.php`.
- **No Ads / No Third-Party Tracking**: SafeSphere serves zero third-party ad SDKs or behavioral trackers.

## 3. DeepSeek Data Handling Review
- **Server-Side Only**: `DEEPSEEK_API_KEY` is read exclusively in PHP `DeepSeekSafetyProvider.php`; zero `VITE_*` variables expose provider credentials.
- **Data Minimization & Pseudonymization**: `ContextBuilderService.php` (`MAX_WINDOW_LIMIT = 10`, `MAX_EXCERPT_CHARS = 200`) pseudonymizes participant IDs via SHA-256 and redacts emails, phone numbers, financial numbers, street addresses, GPS coordinates, and inline passwords/OTPs before constructing analysis context. Attachments/images are never transmitted to DeepSeek.
- **Disabled by Default**: `SAFETY_ANALYSIS_ENABLED=false`, `SAFETY_ANALYSIS_MODE=disabled`, `SAFETY_ASSISTANT_ENABLED=false`.

## 4. Access Control & Security Verification Summary
All 73 protected endpoints enforce `requireAuth($pdo)` plus role (`requireRole`), ownership (`assertResourceOwner`), guardian-child (`assertGuardianOwnsChild`), friendship (`assertUsersFriends`), and block/restriction checks (`assertNotBlocked`, `assertMessagingNotRestricted`). The 7 endpoints without `requireAuth` (`health.php`, `login.php`, `logout.php`, `monitoring.php`, `password_reset.php`, `register_guardian.php`, `validate_code.php`) are intentionally public or token-gated (`X-Monitoring-Token`).

- **Phase 24 Privacy, Consent & Erasure Tests (`phase24_privacy_consent_test.php`)**: **19 passed, 0 failed**.
- **Phase 11 Security & QA Tests (`phase11_security_and_qa_test.php`)**: **10 passed, 0 failed** (SQLi, XSS headers, strict CORS allowlist, CSRF origin/referer blocking, suspended-account revocation, brute-force rate limiting, secret non-leakage, cross-family IDOR, logout token revocation).
- **Phase 23 Deployment & Ops Tests (`phase23_deployment_ops_test.php`)**: **31 passed, 0 failed**.

## 5. Legal Readiness Checklist & Draft Policies (Pending Qualified Legal Review)
- [ ] **India DPDPA, 2023 (Section 9 — Children's Data)**: Review verifiable parental consent flow, age-gating assurance, prohibition on behavioral monitoring/tracking of children, and guardian erasure workflows.
- [ ] **Applicable Hosting & User Jurisdiction Laws**: Review COPPA (if US users), GDPR-K / UK AADC (if EU/UK users), and local mandatory child-safety reporting obligations.
- [ ] **Provider DPAs**: Execute Data Processing Agreements with hosting, SMS (India DLT), email, and DeepSeek API providers before enabling production processing.
- [ ] **Draft Documents Created (Pending Legal Counsel Sign-Off)**:
  - [PRIVACY_POLICY_DRAFT.md](file:///c:/Users/Aadi%20Dagade/Downloads/safesphere/docs/legal/PRIVACY_POLICY_DRAFT.md)
  - [TERMS_OF_SERVICE_DRAFT.md](file:///c:/Users/Aadi%20Dagade/Downloads/safesphere/docs/legal/TERMS_OF_SERVICE_DRAFT.md)
  - [GUARDIAN_CONSENT_DRAFT.md](file:///c:/Users/Aadi%20Dagade/Downloads/safesphere/docs/legal/GUARDIAN_CONSENT_DRAFT.md)
  - [CHILD_PRIVACY_NOTICE_DRAFT.md](file:///c:/Users/Aadi%20Dagade/Downloads/safesphere/docs/legal/CHILD_PRIVACY_NOTICE_DRAFT.md)
  - [DATA_RETENTION_AND_DELETION_DRAFT.md](file:///c:/Users/Aadi%20Dagade/Downloads/safesphere/docs/legal/DATA_RETENTION_AND_DELETION_DRAFT.md)
  - [INCIDENT_RESPONSE_POLICY_DRAFT.md](file:///c:/Users/Aadi%20Dagade/Downloads/safesphere/docs/legal/INCIDENT_RESPONSE_POLICY_DRAFT.md)
