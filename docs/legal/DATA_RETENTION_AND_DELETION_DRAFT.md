# SafeSphere Data Retention & Deletion Policy (DRAFT — PENDING LEGAL REVIEW)

> **STATUS: DRAFT FOR QUALIFIED LEGAL REVIEW.**

## 1. Retention Schedule (Technical Defaults)
- **Active Account & Social Data**: Retained while the account is active and guardian consent remains granted.
- **Authentication Sessions (`user_sessions`)**: Expire after `SESSION_TTL_SECONDS` (default 7 days); pruned 7 days after expiry/revocation by `backend/workers/maintenance.php`.
- **Verification & Password Reset Tokens (`verification_tokens`)**: Expire in 15–30 minutes; pruned 24 hours after expiry/use.
- **Rate-Limit Buckets (`rate_limit_buckets`)**: Pruned 24 hours after window reset.
- **Safety Analysis Context**: Bounded window (`SAFETY_ANALYSIS_CONTEXT_LIMIT=6`), excerpt-capped (`200` chars), PII-redacted, and pseudonymized; full private transcripts are not copied into `safety_events`.
- **Backups**: Retained for `RETENTION_DAYS=14` before automatic rotation.

## 2. Deletion & Erasure Procedure (`guardian_consent.php` -> `delete_child_account`)
1. Withdraws all active `guardian_consent_records` for the child.
2. Immediately revokes all active `user_sessions` for the child.
3. Marks `users.deleted_at = UTC_TIMESTAMP()`, `account_status = 'deleted'`, clears `phone` and `password_hash`, and anonymizes `name`, `email`, and `username`.
4. Records an immutable `CHILD_ACCOUNT_DELETED` audit log entry.
5. *(Pending legal/ops review)*: Scheduled hard-purge of orphaned media/files from `private_storage` after backup retention window.
