# SafeSphere Production Deployment Guide

## 1. Deployment Architecture

SafeSphere separates static frontend assets, PHP API execution, MySQL storage, private file blobs, and background workers:

```
HTTPS (443) ──► Nginx (TLS + Security Headers)
                  ├── /                ──► React SPA (dist/public/)
                  ├── /api/*.php       ──► PHP-FPM 8.2+ (backend/api/*.php)
                  └── /private_storage ──► DENIED (403); served only via download_file.php
                                                │
                   ┌────────────────────────────┼────────────────────────────┐
                   ▼                            ▼                            ▼
          MySQL 8.x Database          Private File Storage       Background Workers (systemd)
     (least-privilege app user)   (/var/lib/safesphere/private)  - analysis_worker.php
                                                                 - notification_worker.php
                                                                 - maintenance.php (timer)
```

## 2. Prerequisites
- Ubuntu 22.04+ / Debian 12+ (or equivalent Linux host with Nginx, PHP 8.2+ FPM & CLI, MySQL 8.0+, Node.js 20+ & pnpm).
- Registered domain with DNS `A`/`AAAA` records and TLS certificates (e.g. Let's Encrypt Certbot).
- Least-privilege MySQL user (`SELECT, INSERT, UPDATE, DELETE` on `safesphere_prod.*` for web/workers; `ALTER, CREATE, INDEX` only for migrations).

## 3. Build & Install Steps

1. **Build Frontend Static Bundle**:
   ```bash
   cp .env.production.example .env.production
   # Set VITE_API_BASE_URL=https://safesphere.example.com/api
   pnpm install --frozen-lockfile
   pnpm check
   pnpm build
   ```
   Output static bundle is emitted to `dist/public/`.

2. **Prepare Private File Storage (Outside Web Root)**:
   ```bash
   sudo mkdir -p /var/lib/safesphere/private_storage
   sudo chown -R www-data:www-data /var/lib/safesphere/private_storage
   sudo chmod 750 /var/lib/safesphere/private_storage
   ```

3. **Apply Database Schema & Migrations**:
   ```bash
   # On a fresh database, import base schema first:
   mysql -u root -p safesphere_prod < backend/database.sql
   # Apply all versioned migrations idempotently:
   php backend/migrate.php
   ```

4. **Configure Nginx & PHP Production Settings**:
   - Copy `deploy/nginx/safesphere.conf` to `/etc/nginx/sites-available/safesphere.conf`, update `server_name` and TLS paths, enable site, and `nginx -t && systemctl reload nginx`.
   - Copy `deploy/php/php-production.ini` to `/etc/php/8.2/fpm/conf.d/99-safesphere.ini` and `/etc/php/8.2/cli/conf.d/99-safesphere.ini`, then restart `php8.2-fpm`.

5. **Install & Start Background Workers**:
   ```bash
   sudo cp deploy/systemd/safesphere-*.service /etc/systemd/system/
   sudo cp deploy/systemd/safesphere-maintenance.timer /etc/systemd/system/
   sudo systemctl daemon-reload
   sudo systemctl enable --now safesphere-analysis-worker safesphere-notification-worker safesphere-maintenance.timer
   ```

## 4. Verification Checklist
- `GET https://safesphere.example.com/api/health.php` returns HTTP 200 `{ "success": true, "data": { "status": "healthy", "database": "connected" } }`.
- `GET https://safesphere.example.com/api/monitoring.php` with `X-Monitoring-Token` returns HTTP 200 metrics.
- Direct HTTP request to `/private_storage/` or `/backend/config/db.php` returns HTTP 403.
- Verify HTTPS redirect, `Strict-Transport-Security`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, and `__Host-safesphere_session` `HttpOnly; Secure` cookie flags.
- Confirm `SAFETY_ANALYSIS_ENABLED=false` until formal Phase 21 evaluation sign-off is complete.
