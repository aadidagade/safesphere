# SafeSphere Security Review & Remaining Risks (`SECURITY_GAPS.md`)

## 1. Security Hardening Completed (Phases 1–11)

- **Authentication & Sessions**: Migrated from insecure client-supplied identities to server-validated bcrypt passwords (`password_hash`/`password_verify`) and 256-bit CSPRNG tokens stored as SHA-256 hashes in `user_sessions` with expiry, logout revocation, and active/non-deleted user verification.
- **Rate Limiting & Brute-Force Defense**: Added `rate_limits` table (`012_phase11_security_hardening.sql`) and `rate_limit.php` throttling failed logins (`5` / 300s per account, `25` / 300s per IP → HTTP `429`), family code validation (`20` / 300s per IP), registration (`20` / 300s per IP), SOS triggers (`20` / 60s), and abuse reports (`20` / 60s).
- **Authorization & IDOR Prevention**: Centralized `authorize.php` guards enforce caller role (`requireRole`), guardian-child linking (`assertGuardianOwnsChild`), resource ownership (`assertResourceOwner`), canonical friendship (`assertUsersFriends`), contact restrictions, and bidirectional blocks across all APIs.
- **CORS & CSRF**: Removed wildcard CORS; enforced allowlist origins (`CORS_ALLOWED_ORIGINS`), HTTP-only `SameSite=Lax` cookies, and `Origin`/`Referer` validation on cookie-authenticated mutations (`CSRF_ORIGIN_FORBIDDEN`).
- **SQL Injection & Error Exposure**: `PDO::ATTR_EMULATE_PREPARES => false` with prepared statements across endpoints; raw PHP/SQL exceptions logged internally via `safeLogException` and masked from HTTP responses.
- **File Upload & Path Security**: Strict max size limit, extension allowlist, `finfo` server-side MIME sniffing, image/OOXML validation, randomized keys inside non-webroot `private_storage/`, `nosniff` + `CSP: sandbox` headers on `download_file.php`, and no direct filesystem path disclosure.

---

## 2. Known Remaining Risks & Operational Prerequisites Before Production

1. **HTTPS & Secure Cookies Not Active in HTTP Dev Mode**:
   - Local development runs over plain HTTP (`SESSION_COOKIE_SECURE=false`). Production **must** terminate TLS (`HTTPS`), set `SESSION_COOKIE_SECURE=true`, restrict `CORS_ALLOWED_ORIGINS` strictly to production HTTPS domains, and ideally set `ALLOW_BEARER_AUTH=false` for pure browser deployments.
2. **Optional Bearer Token In-Memory Dual Mode**:
   - While Bearer tokens are never written to `localStorage`, retaining `ALLOW_BEARER_AUTH=true` in `.env` allows non-cookie Bearer auth. Production web-only deployments should set `ALLOW_BEARER_AUTH=false` so cookies + Origin checks act as the sole browser auth mechanism.
3. **Antivirus Binary Scanning Unconfigured**:
   - Uploaded files currently record `scan_status = 'not_scanned'`. Before untrusted production file uploads scale, wire an isolated malware scanner (e.g., ClamAV `clamd`) via `MalwareScannerInterface` and quarantine infected payloads asynchronously.
4. **PHP Built-in Server vs Production Web Server**:
   - `php -S 127.0.0.1:8000 -t backend` is single-threaded for development only. Production must deploy PHP-FPM behind Nginx/Apache configured to serve `dist/public` for the SPA, route `/api/*` to PHP-FPM, and block direct HTTP access to `backend/config`, `backend/helpers`, `backend/migrations`, `backend/tests`, and `private_storage/`.
5. **Client-Side IP Rate-Limit Key Uses `REMOTE_ADDR`**:
   - Behind a trusted reverse proxy/CDN in production, configure the web server safely (`mod_remoteip` / `real_ip`) so `REMOTE_ADDR` reflects client IP accurately rather than trusting spoofable `X-Forwarded-For` headers directly in PHP.
6. **Residual Legacy UI Code Hygiene**:
   - `CreatePostModal.tsx` contains unused/optional `postAsClassmate` / `PRESET_ATTACHMENTS` state variables (harmless because the backend strictly ignores client-supplied `authorId` and derives authorship from the validated session; removing or simplifying unused presets in UI cleanup would improve clarity further).
   - Polling intervals (`get_chats.php` every 3s, screen-time heartbeat every 30s) work for moderate dev concurrency; large-scale production should consider SSE/WebSockets and connection pooling.
7. **Server-Side Plaintext Inspection Compatibility vs E2EE**:
   - Direct messages are protected in transit (under production HTTPS) and ACL-restricted in MySQL, **not** end-to-end encrypted (`docs/SAFETY_ANALYSIS_DATA_FLOW.md`). Do not market SafeSphere as offering E2EE while messages are stored/inspected server-side.
