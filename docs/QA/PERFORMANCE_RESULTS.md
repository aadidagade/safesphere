# SafeSphere Performance & Reliability Results

Measured against XAMPP Apache/2.4.58 (`mpm_winnt`) + PHP 8.2.12 + MySQL 8.0 (`http://127.0.0.1:80/api`):

## 1. API Latency Benchmark (`scratch/qa_api_contract_sweep.php`)
| Endpoint | HTTP Status | Latency (ms) |
|---|---|---|
| `health.php` | 200 | 63.23 ms |
| `get_posts.php` | 200 | 90.01 ms |
| `get_stories.php` | 200 | 106.87 ms |
| `get_friends.php` | 200 | 81.22 ms |
| `get_chats.php` | 200 | 60.49 ms |
| `get_files.php` | 200 | 107.96 ms |
| `get_notifications.php` | 200 | 62.67 ms |
| `get_guardian_overview.php` | 200 | 103.65 ms |
| `get_guardian_activity.php` | 200 | 95.37 ms |
| `get_screen_time.php` | 200 | 92.41 ms |
| `get_safety_events.php` | 200 | 90.64 ms |

## 2. Concurrency & Reliability Tests
- **20-Request Simultaneous Burst (`curl_multi` across 10 Guardian endpoints x 2 waves)**: `20/20` returned HTTP `200`, `0` HTTP `503`s (`scratch/qa_concurrent_burst.php`).
- **Deadlock Handling (`screen_time_session.php`)**: Fixed `SQLSTATE[40001]` / MySQL `1213` deadlock observed during concurrent mount heartbeats by adding a 3-attempt transaction retry with 25–50ms backoff; verified with `phase8_guardian_dashboard_test.php` (`25/25`).
- **Frontend Bundle**: `dist/public/assets/index-VmkM_rPh.js` is `978.91 kB` (`226.31 kB` gzip) — Vite warns chunks exceed `500 kB` (code-splitting recommended as future optimization).
