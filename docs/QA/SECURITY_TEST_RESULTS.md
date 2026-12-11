# SafeSphere Security Test Results

| Check | Suite / Method | Result | Evidence |
|---|---|---|---|
| **Unauthenticated Access (74 protected endpoints)** | `scratch/qa_api_contract_sweep.php` | **PASS** | `74/74` returned `401` (after fixing `get_child_profile.php`). |
| **SQL Injection** | `phase11_security_and_qa_test.php` (`P11.1`) | **PASS** | PDO prepared statements (`ATTR_EMULATE_PREPARES=false`); zero SQL leaks. |
| **XSS & Content-Type Sniffing** | `phase11_security_and_qa_test.php` (`P11.2`) + `cors.php` | **PASS** | Strict `application/json`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`. |
| **CORS Allowlist (No Wildcard `*`)** | `phase11_security_and_qa_test.php` (`P11.3`) | **PASS** | Untrusted `Origin` rejected (`403`); trusted origin allowed. |
| **CSRF Origin / Referer Protection** | `phase11_security_and_qa_test.php` (`P11.4`) | **PASS** | Cookie-auth mutating request from untrusted Origin/Referer blocked (`403 CSRF_ORIGIN_FORBIDDEN`). |
| **Cross-Family & Role IDOR** | `phase11` (`P11.9`), `phase4`, `phase6`, `phase7`, `phase8`, `phase24` | **PASS** | `assertGuardianOwnsChild`, `requireRole`, `assertResourceOwner` reject cross-family/role access (`403`). |
| **Session Expiry, Revocation & Suspension** | `phase1` (`49/49`), `phase11` (`P11.5`, `P11.10`), `phase24` | **PASS** | Logout, password reset, account suspension, and child account deletion immediately revoke tokens (`401`). |
| **Brute-Force Rate Limiting** | `phase11` (`P11.6`, `P11.7`) | **PASS** | Login & family-code validation enforce `429 RATE_LIMIT_EXCEEDED` + `Retry-After`. |
| **Secret Non-Leakage** | `phase11` (`P11.8`), `phase23` | **PASS** | Zero `password_hash`, `token_hash`, `DEEPSEEK_API_KEY`, or storage paths in API responses. |
| **File Upload Validation & Private Storage** | `phase9` (`P9.1`–`P9.15b`) | **PASS** | Spoofed MIME/SVG/HTML/oversized/empty uploads rejected; blobs stored outside web root. |
| **Dependency Audit** | `pnpm audit` (Phase 24) | **OPEN ADVISORY** | Critical advisories in dev/build deps (`tar@7.5.1`, `vitest@2.1.9`, `proxy-addr@2.0.7`). Upgrade via `pnpm update` before production. |
