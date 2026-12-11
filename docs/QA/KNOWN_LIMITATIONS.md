# SafeSphere Known Limitations & Remaining Blockers

1. **DeepSeek Live Balance (`HTTP 402`)**: Live `/chat/completions` returned `HTTP 402` (Insufficient Balance). Live AI safety analysis and live AI Safety Assistant replies require topping up the DeepSeek account.
2. **External SMS / Email Live Delivery**: Twilio (`Trial`, `+17372508034`) and Resend (`onboarding@resend.dev`) are credential-verified, but live external sends are disabled during QA (`NOTIFICATIONS_REAL_DELIVERY=false`). Twilio Trial only delivers to verified numbers; Resend `onboarding@resend.dev` only delivers to the registered account email without a verified domain.
3. **Web Push Frontend**: Backend `push_subscriptions.php` and `WebPushNotificationAdapter` exist, but browser Service Worker (`sw.js`) and `PushManager` UI are not implemented.
4. **4 Backend Endpoints Without React UI**: `email_verification.php`, `password_reset.php`, `push_subscriptions.php`, and `guardian_consent.php` are tested at the API layer but not yet wired into React UI screens.
5. **URL Reputation & Malware Scanning**: `PiiAndLinkSafetyAnalyzer` uses `DisabledUrlReputationProvider` for external URL reputation; `storage_service.php` uses `NullMalwareScanner` (`not_scanned`).
6. **Frontend Dependencies & Bundle Size**: `pnpm audit` flagged critical advisories in dev/build dependencies (`tar`, `vitest`, `proxy-addr`); Vite production JS chunk is `978.91 kB` (> `500 kB`).
7. **Messaging Delivery Mechanism**: Direct messaging uses HTTP polling rather than WebSockets.
8. **External Cloud Hosting & Legal Sign-Off**: Production Nginx/TLS/systemd configs are prepared and backup/restore was tested in local staging, but external cloud hosting and independent legal/security sign-off are still pending.
