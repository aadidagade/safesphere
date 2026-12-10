# SafeSphere

SafeSphere is a privacy-conscious social communication platform for children and teenagers featuring guardian-assisted safety controls, two-stage friendship approvals, direct messaging, protected file sharing, emergency SOS alerts, in-app screen-time telemetry, and a disabled-by-default modular AI safety analysis architecture.

---

## Technology Stack

- **Frontend**: React 19, TypeScript, Vite, Tailwind CSS, Framer Motion (`client/`)
- **Backend**: PHP 8.2+ REST API (`backend/api/`) with PDO prepared statements (`ATTR_EMULATE_PREPARES => false`)
- **Database**: MySQL 8.0+ / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`)

---

## Prerequisites

- PHP `8.2+` with `pdo_mysql`, `fileinfo`, `zip`, `mbstring`, and `curl` extensions enabled (e.g. XAMPP `C:\xampp\php\php.exe`)
- MySQL `8.0+` or MariaDB server running locally
- Node.js `18+` & `pnpm`

---

## Environment Configuration

1. Copy `.env.example` to `.env` in the repository root and update database credentials:
   ```powershell
   Copy-Item .env.example .env
   ```
2. Core environment keys (`.env.example`):
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `SESSION_TTL_SECONDS`, `SESSION_COOKIE_NAME`, `SESSION_COOKIE_SECURE`, `SESSION_COOKIE_SAMESITE`, `ALLOW_BEARER_AUTH`
   - `CORS_ALLOWED_ORIGINS` (explicit origin allowlist — never `*`)
   - `SAFESPHERE_STORAGE_DIR` (optional override for private binary storage outside web root; defaults to `<repo>/private_storage`)
   - `SAFESPHERE_MAX_UPLOAD_BYTES` (default `10485760` = 10 MB)
   - AI safety architecture defaults (kept inactive in this phase):
     ```env
     SAFETY_ANALYSIS_ENABLED=false
     SAFETY_ANALYSIS_MODE=disabled
     SAFETY_ANALYSIS_PROVIDER=none
     ```
   - `VITE_API_BASE_URL=/api` and `VITE_API_PROXY_TARGET=http://127.0.0.1:8000`

---

## Database Setup & Migrations

### Fresh Installation
```powershell
php backend/setup_db.php
```

### Existing Database / Incremental Upgrades
Run versioned migrations cleanly via the idempotent CLI runner:
```powershell
php backend/migrate.php
```
Migrations live sequentially in `backend/migrations/001_*.sql` through `012_*.sql`. For test isolation, pass `--db=<db_name>`.

---

## Running Locally (Development Setup)

1. **Install frontend dependencies** (once):
   ```powershell
   pnpm install
   ```
2. **Start PHP REST API server** (terminal 1, serving `backend/` root at port `8000`):
   ```powershell
   php -S 127.0.0.1:8000 -t backend
   ```
3. **Start Vite React dev server** (terminal 2, proxying `/api/*` to `http://127.0.0.1:8000`):
   ```powershell
   pnpm dev
   ```
4. Open `http://localhost:3000/`.

### Build & Typecheck
```powershell
pnpm check
pnpm build
```

### Development Test Accounts (Seeded Baseline)

| Role | Username | Password | Family Code | Linked Guardian |
| :--- | :--- | :--- | :--- | :--- |
| Guardian | `parent1` | `Parent1@123` | `SAFE-1001` | — |
| Guardian | `parent2` | `Parent2@123` | `SAFE-1002` | — |
| Child | `aadi` | `Aadi@123` | `SAFE-1001` | `parent1` (`usr_parent1`) |
| Child | `deepraj` | `Deepraj@123` | `SAFE-1001` | `parent1` (`usr_parent1`) |
| Child | `shardul` | `Shardul@123` | `SAFE-1002` | `parent2` (`usr_parent2`) |
| Child | `shreeyash` | `Shreeyash@123` | `SAFE-1002` | `parent2` (`usr_parent2`) |

---

## Automated Verification Suites

Start the PHP API server on `127.0.0.1:8000`, then run `backend/tests/phase*.php`:
- `phase1_auth_test.php`: Authentication, cookies, bearer tokens, expiry, revocation, RBAC, ownership
- `phase2_schema_migration_test.php`: Migrations, constraints, deduplication, privacy views, fresh SQL import
- `phase3_api_test.php`: Core API endpoints, registration, profiles, reports, notifications
- `phase4_friendship_test.php`: Child accept/decline & guardian approval lifecycle
- `phase5_messaging_test.php`: Direct messaging, canonical chat IDs, unread/read receipts, blocks/restrictions
- `phase6_safety_controls_test.php`: Reporting workflow, persistent blocking, guardian restrictions, safety events
- `phase7_sos_test.php`: Emergency contacts, SOS idempotency, simulated/in-app delivery logs, retries, ack/resolve
- `phase8_guardian_dashboard_test.php`: Guardian overview, high-level activity aggregation, screen-time heartbeats, timezones, settings
- `phase9_files_notifications_test.php`: Secure file upload/download/delete, private storage, access permissions, notification lifecycle
- `phase10_ai_safety_test.php`: Disabled/mock AI modes, queue retries/idempotency, context minimization, human-review escalation
- `phase11_security_and_qa_test.php`: SQLi, XSS, CORS, CSRF Origin/Referer, suspended sessions, brute-force `429` throttling, IDOR, secret leak checks

---

## Documentation Index

- [`docs/CURRENT_ARCHITECTURE.md`](docs/CURRENT_ARCHITECTURE.md)
- [`docs/DATABASE_DESIGN.md`](docs/DATABASE_DESIGN.md)
- [`docs/API_REFERENCE.md`](docs/API_REFERENCE.md)
- [`docs/IMPLEMENTATION_STATUS.md`](docs/IMPLEMENTATION_STATUS.md)
- [`docs/SECURITY_GAPS.md`](docs/SECURITY_GAPS.md)
- [`docs/DATABASE_MIGRATIONS.md`](docs/DATABASE_MIGRATIONS.md)
- [`docs/ER_DIAGRAM.md`](docs/ER_DIAGRAM.md)
- [`docs/AI_SAFETY_ARCHITECTURE.md`](docs/AI_SAFETY_ARCHITECTURE.md)
- [`docs/AI_PROVIDER_INTEGRATION.md`](docs/AI_PROVIDER_INTEGRATION.md)
- [`docs/SAFETY_ANALYSIS_DATA_FLOW.md`](docs/SAFETY_ANALYSIS_DATA_FLOW.md)
