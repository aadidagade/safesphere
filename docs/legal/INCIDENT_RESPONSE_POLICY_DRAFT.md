# SafeSphere Security & Child-Safety Incident Response Policy (DRAFT — PENDING LEGAL REVIEW)

> **STATUS: DRAFT FOR QUALIFIED LEGAL REVIEW.**

## 1. Incident Classification
- **P1 (Critical)**: Unauthorized access to child accounts/files, credential/API-key exposure, active exploitation, or confirmed child-safety emergency.
- **P2 (High)**: Broken access control / IDOR, failed SOS dispatch pipeline, persistent service outage.
- **P3 (Medium/Low)**: Non-exploited dependency advisory, transient worker retry failure.

## 2. Response Workflow
1. **Contain**: Rotate affected credentials (`DEEPSEEK_API_KEY`, `SMS_API_KEY`, DB passwords), revoke compromised `user_sessions`, and disable affected feature flags (`SAFETY_ANALYSIS_ENABLED=false`, `NOTIFICATIONS_REAL_DELIVERY=false`).
2. **Assess**: Inspect `audit_logs`, `notification_delivery_logs`, and `GET /api/monitoring.php` without exposing private message content.
3. **Remediate & Recover**: Patch code/dependencies, run regression tests, and restore from verified backups if integrity is affected.
4. **Notify**: Follow applicable legal breach-notification timelines (e.g., CERT-In / DPDPA notification rules once reviewed by legal counsel).
