# SafeSphere Environment Configuration

SafeSphere separates configuration across three environment templates:
- `.env.development.example` — Local development (`APP_ENV=development`, simulated notifications, HTTP cookies allowed on `localhost`).
- `.env.staging.example` — Staging verification (`APP_ENV=staging`, HTTPS cookies enforced, `NOTIFICATIONS_REAL_DELIVERY=false`).
- `.env.production.example` — Live production (`APP_ENV=production`, `__Host-safesphere_session`, `SESSION_COOKIE_SECURE=true`, `ALLOW_BEARER_AUTH=false`).

**Never commit `.env` or real credentials to Git.**

## Key Variables

| Variable | Development | Staging | Production | Purpose |
|---|---|---|---|---|
| `APP_ENV` | `development` | `staging` | `production` | Controls production cookie & HSTS enforcement |
| `APP_DEBUG` | `false` | `false` | `false` | Must remain `false` in staging/prod |
| `DB_HOST` / `DB_NAME` / `DB_USER` / `DB_PASS` | Local MySQL | Isolated staging DB | Dedicated prod DB | Least-privilege MySQL credentials |
| `SESSION_COOKIE_NAME` | `safesphere_session` | `safesphere_staging_session` | `__Host-safesphere_session` | Session cookie identifier |
| `SESSION_COOKIE_SECURE` | `false` | `true` | `true` | Automatically forced `true` when `APP_ENV=production` |
| `ALLOW_BEARER_AUTH` | `true` | `false` | `false` | Restrict browser auth to `HttpOnly` cookies in staging/prod |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:3000,...` | `https://staging...` | `https://safesphere...` | Exact origin allowlist (wildcard `*` rejected) |
| `PRIVATE_STORAGE_DIR` | `private_storage` | `/var/lib/safesphere-staging/private_storage` | `/var/lib/safesphere/private_storage` | Private blob storage outside web root |
| `SAFETY_ANALYSIS_ENABLED` | `false` | `false` | `false` | Master switch for message safety analysis |
| `SAFETY_ANALYSIS_MODE` | `disabled` | `disabled` | `disabled` | `disabled` \| `mock` \| `provider` |
| `NOTIFICATIONS_REAL_DELIVERY` | `false` | `false` | `false` (enable when ready) | Requires `APP_ENV=production` AND `true` for live SMS/Email/Push |
| `MONITORING_TOKEN` | Dev token | Random 64-hex | Random 64-hex | `X-Monitoring-Token` header for `GET /api/monitoring.php` |
| `DEEPSEEK_API_KEY` | Empty | Empty | Secret manager | Server-side only; never exposed to Vite (`VITE_*`) |
