# SafeSphere API Inventory & Contract Test Results

- **Base URL Tested**: `http://127.0.0.1:80/api` (XAMPP Apache/2.4.58 + PHP 8.2.12)
- **Total PHP API Endpoints**: `81`
- **Frontend-Referenced Endpoints (`client/src/services/api.ts`)**: `76` (`0` missing backend endpoints)
- **Backend-Only / Unwired Endpoints (`5`)**: `email_verification.php`, `guardian_consent.php`, `monitoring.php` (ops-only by design), `password_reset.php`, `push_subscriptions.php`
- **Contract Sweep Result**: `74/74` protected endpoints returned HTTP `401` when unauthenticated (`0` failures after fixing `get_child_profile.php`); `81/81` endpoints returned HTTP `405` on unsupported HTTP methods.

## Endpoint Inventory & Verification Status

| Endpoint | Methods | Auth | Role | Frontend Wired | Contract / Suite Result |
|---|---|---|---|---|---|
| `health.php` | GET | Public | Any | No | **PASS** (200, 63.2ms) |
| `monitoring.php` | GET | `X-Monitoring-Token` | Ops | No | **PASS** (503 unconfigured / 401 bad token / 200 valid) |
| `login.php` | POST | Public | Any | Yes | **PASS** (Phase 1, Browser) |
| `logout.php` | POST | Session | Any | Yes | **PASS** (Phase 1, 11, Browser) |
| `me.php` | GET | Session | Any | Yes | **PASS** (Phase 1, 24, Browser) |
| `register_guardian.php` | POST | Public | Any | Yes | **PASS** (Phase 1, Browser) |
| `register_child.php` | POST | Session | Guardian | Yes | **PASS** (Phase 1, 24, Browser) |
| `validate_code.php` | POST | Public (Rate-limited) | Any | Yes | **PASS** (Phase 1, 11) |
| `password_reset.php` | POST | Public (Token) | Guardian | No | **PASS** (Phase 22) |
| `email_verification.php` | POST | Session | Guardian | No | **PASS** (Phase 22) |
| `push_subscriptions.php` | GET, POST | Session | Any | No | **PASS** (Phase 22) |
| `guardian_consent.php` | GET, POST | Session | Guardian | No | **PASS** (Phase 24) |
| `get_posts.php`, `create_post.php`, `like_post.php`, `add_comment.php`, `delete_post.php` | GET / POST / DELETE | Session | Child (circle) | Yes | **PASS** (Phase 3, Browser) |
| `get_stories.php`, `create_story.php`, `like_story.php`, `delete_story.php` | GET / POST / DELETE | Session | Child (circle) | Yes | **PASS** (Phase 3, Browser retest) |
| `get_child_profile.php`, `update_profile.php`, `get_children.php`, `get_classmates.php` | GET / POST | Session | Role-scoped | Yes | **PASS** (Phase 1, 3, Browser; `get_child_profile.php` fixed for pre-auth 400) |
| `send_friend_request.php`, `get_friend_requests.php`, `accept_friend_request.php`, `decline_friend_request.php`, `cancel_friend_request.php`, `approve_friend_request_parent.php`, `reject_friend_request_parent.php`, `get_friends.php`, `remove_friend.php`, `update_child_friend_policy.php` | GET / POST / DELETE | Session | Child / Guardian | Yes | **PASS** (Phase 4 `34/34`, Browser) |
| `get_chats.php`, `get_messages.php`, `send_message.php`, `mark_messages_read.php` | GET / POST | Session | Child (friends) | Yes | **PASS** (Phase 5 `27/27`) |
| `upload_file.php`, `create_file.php`, `get_files.php`, `download_file.php`, `delete_file.php` | GET / POST / DELETE | Session | Child / Owner | Yes | **PASS** (Phase 9 `25/25`) |
| `get_notifications.php`, `get_unread_notifications_count.php`, `mark_notifications_read.php`, `delete_notification.php` | GET / POST / DELETE | Session | Owner | Yes | **PASS** (Phase 9 `25/25`, Browser) |
| `submit_report.php`, `get_reports.php`, `get_report_status.php`, `update_report_status.php`, `block_user.php`, `unblock_user.php`, `get_blocked_users.php`, `restrict_contact.php`, `unrestrict_contact.php`, `get_restricted_contacts.php`, `create_safety_event.php`, `get_safety_events.php`, `update_safety_event.php` | GET / POST / PATCH | Session | Role-scoped | Yes | **PASS** (Phase 6 `44/44`) |
| `trigger_sos.php`, `get_sos_status.php`, `get_sos_history.php`, `acknowledge_sos.php`, `resolve_sos.php`, `retry_sos_dispatch.php`, `add_emergency_contact.php`, `update_emergency_contact.php`, `delete_emergency_contact.php`, `get_emergency_contacts.php` | GET / POST / PATCH / DELETE | Session | Child / Guardian | Yes | **PASS** (Phase 7 `24/24`, Browser) |
| `get_guardian_overview.php`, `get_guardian_activity.php`, `get_guardian_settings.php`, `save_guardian_settings.php`, `get_screen_time.php`, `save_screen_time_settings.php`, `screen_time_session.php` | GET / POST | Session | Guardian / Child | Yes | **PASS** (Phase 8 `25/25`, Browser; `screen_time_session.php` deadlock retry added) |
| `get_safety_analysis_status.php`, `summarize_safety_event.php`, `safety_assistant.php` | GET / POST | Session | Role-scoped | Yes | **PASS** (Phases 10, 19, 20, Browser) |
