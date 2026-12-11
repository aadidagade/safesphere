# SafeSphere Monitoring & Observability Guide

## 1. Privacy & Security Rules
Monitoring endpoints and structured logs must **never** include:
- Private message contents or chat transcripts.
- Passwords, session tokens, or verification codes.
- `DEEPSEEK_API_KEY`, `SMS_API_KEY`, `EMAIL_API_KEY`, or `WEB_PUSH_VAPID_PRIVATE_KEY`.
- Raw SQL error traces or database credentials.

## 2. Health & Operational Endpoints

### Public Health Check (`GET /api/health.php`)
- Intended for load balancers and uptime probes.
- Verifies MySQL `SELECT 1` connectivity and returns `{ status: "healthy", database: "connected", php_version, timestamp }`, or HTTP `503` on failure.

### Token-Gated Operational Metrics (`GET /api/monitoring.php`)
- Requires HTTP header `X-Monitoring-Token: <MONITORING_TOKEN>`.
- Returns:
  - `database`: `{ connected, latencyMs }`
  - `storage`: `{ driver, writable, freeBytes }`
  - `analysisQueue`: `{ pending, processing, completed, failed, skipped, cancelled, stuckProcessing }`
  - `notifications24h`: `{ sent, accepted, failed, simulated, suppressed }`
  - `aiProvider`: `{ enabled, mode, provider, realDeliveryEnabled, usage24h: { totalCalls, failedCalls, avgLatencyMs, totalTokens } }`

## 3. API Latency & Error Logging
- `initApiLatencyMonitor()` (`backend/helpers/monitoring.php`) logs structured JSON events to PHP `error_log` whenever a request exceeds `API_SLOW_THRESHOLD_MS` (default `1000ms`), or for all requests when `API_LATENCY_LOG=true`.
- Unhandled exceptions are logged via `safeLogException($context, $e)` without exposing stack traces to HTTP clients.

## 4. Worker & Queue Monitoring
- `backend/workers/analysis_worker.php` automatically recovers `processing` jobs older than `ANALYSIS_STUCK_SECONDS` (default `300s`) back to `pending` (or `failed` with `STUCK_TIMEOUT` if max retries are exhausted).
- Alert thresholds recommended for production:
  - `health.php` != HTTP 200 -> Page immediately.
  - `analysisQueue.stuckProcessing > 0` or `analysisQueue.failed` rising -> Inspect worker journald logs.
  - `notifications24h.failed > 0` for `sos` -> Check SMS/Email provider status & `notification_worker.php`.
  - `aiProvider.usage24h.failedCalls` spiking when `SAFETY_ANALYSIS_ENABLED=true` -> Check DeepSeek availability.
