# SafeSphere Guardian Verifiable Consent Notice (DRAFT — PENDING LEGAL REVIEW)

> **STATUS: DRAFT FOR QUALIFIED LEGAL REVIEW** (including India DPDPA Section 9 verifiable parental consent requirements).

## 1. Consent Scope
By creating or linking a child account in SafeSphere, the parent/guardian confirms they are the legal parent or guardian of the child and grants consent for:
1. **`account_creation`**: Processing the child's profile, friendships, posts, messages, and private files within SafeSphere's supervised environment.
2. **`ai_safety_analysis`** *(optional, disabled by default)*: Server-side, pseudonymized safety-risk analysis of bounded conversation excerpts when enabled.
3. **`emergency_location`** *(optional, disabled by default)*: Explicit location sharing only during an active SOS event if enabled in future releases.

## 2. Consent Recording & Withdrawal
- Each consent decision is recorded with `guardian_id`, `child_id`, `consent_type`, `consent_version`, `status`, and UTC timestamp in `guardian_consent_records`.
- Guardians may withdraw consent or delete/anonymize the child's account at any time via the Guardian Consent & Account Erasure workflow (`guardian_consent.php`).
