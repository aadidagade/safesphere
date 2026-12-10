# SafeSphere REST API Reference

Base URL (Vite dev proxy): `/api` → `http://127.0.0.1:8000/api`
Response envelope: `{ "success": boolean, "message": string, "code"?: string, "data": object }`
Auth: HTTP-only `safesphere_session` cookie (with Origin/Referer CSRF defense on mutations) and/or `Authorization: Bearer <token>` when `ALLOW_BEARER_AUTH=true`.

## Authentication, Account & Family Setup

| Endpoint | Method | Role | Notes |
| :--- | :--- | :--- | :--- |
| `health.php` | GET | Public | DB health probe |
| `login.php` | POST | Public | Rate-limited (`5` fails / 300s per account, `25` per IP → `429`) |
| `logout.php` | POST | Authenticated | Revokes token row & clears cookie |
| `me.php` | GET | Authenticated | Returns session user & linked children summary |
| `register_guardian.php` | POST | Public | Rate-limited (`20`/300s/IP); creates guardian + unique `SAFE-XXXX` code |
| `register_child.php` | POST | Guardian | Creates child linked to guardian session & family code |
| `validate_code.php` | GET/POST | Public | Rate-limited (`20`/300s/IP); verifies `family_codes` |
| `update_profile.php` | POST | Child | Updates own `school`, `grade`, `status` |

## Social Feed, Stories & Files

| Endpoint | Method | Role | Notes |
| :--- | :--- | :--- | :--- |
| `get_posts.php` | GET | Child | Lists active circle posts excluding blocked authors |
| `create_post.php` | POST | Child | Creates post; optional `attachment.fileId` linked via owner verification |
| `like_post.php` | POST | Child | Toggles like cleanly |
| `add_comment.php` | POST | Child | Adds comment to accessible post |
| `delete_post.php` | POST | Child | Owner-only post soft delete |
| `get_stories.php` | GET | Child | Lists non-expired stories excluding blocked authors |
| `create_story.php` | POST | Child | Creates story derived strictly from session author |
| `like_story.php` | POST | Child | Likes story item |
| `delete_story.php` | POST | Child | Owner-only story soft delete |
| `get_files.php` | GET | Child | Lists authorized files (`hasBinary`, `scanStatus`, `isOwner`) |
| `create_file.php` | POST | Child | Creates metadata reference (`hasBinary=false`) |
| `upload_file.php` | POST | Child | Multipart upload (`<=10 MB`, `finfo`/image/OOXML checks, `private_storage/`) |
| `download_file.php` | GET | Child/Guardian | Streams private blob (`?id=...`) with ACL, block, chat-privacy & `nosniff` checks |
| `delete_file.php` | POST/DELETE | Child/Guardian | Owner-only delete + physical blob unlink |

## Connections, Friendships & Restrictions

| Endpoint | Method | Role | Notes |
| :--- | :--- | :--- | :--- |
| `get_classmates.php` | GET | Child | Excludes self and active blocks |
| `get_friends.php` | GET | Child/Guardian | Lists active friends + symmetric mutual count |
| `get_child_profile.php` | GET | Child/Guardian | Enforces self, non-blocked active friend, or linked guardian |
| `get_friend_requests.php` | GET | Child/Guardian | Incoming/outgoing/pending guardian approvals scoped by role |
| `send_friend_request.php` | POST | Child | Creates `pending_child` request; rejects self/blocked/restricted/dup |
| `accept_friend_request.php` | POST | Child | Enforces receiver decision (`accepted` or `accepted_pending_guardian`) |
| `decline_friend_request.php` | POST | Child | Sets `declined`; blocks guardian override |
| `cancel_friend_request.php` | POST | Child | Sender cancels outgoing request |
| `remove_friend.php` | POST | Child | Removes canonical friendship pair |
| `approve_friend_request_parent.php` | POST | Guardian | Linked guardian activates child-accepted request (`409` if unaccepted/declined) |
| `reject_friend_request_parent.php` | POST | Guardian | Linked guardian rejects child-accepted request |
| `update_child_friend_policy.php` | POST | Guardian | Toggles linked child `require_guardian_friend_approval` |
| `get_restricted_contacts.php` | GET | Child/Guardian | Lists active contact restrictions |
| `restrict_contact.php` | POST | Guardian | Restricts peer for linked child + logs safety event |
| `unrestrict_contact.php` | POST | Guardian | Lifts contact restriction for linked child |

## Direct Messaging

| Endpoint | Method | Role | Notes |
| :--- | :--- | :--- | :--- |
| `get_chats.php` | GET | Child | Lists friend conversations, previews, unread counts |
| `get_messages.php` | GET | Child | Cursor-paginated messages (`before_id`, `limit`) for chat participants |
| `send_message.php` | POST | Child | Enforces active friendship, no block, no restriction, idempotency, optional `fileId`, non-blocking AI job dispatch (`skipped` by default) |
| `mark_messages_read.php` | POST | Child | Marks messages read & returns unread count |

## Blocking, Reporting, Safety Events, SOS & Notifications

| Endpoint | Method | Role | Notes |
| :--- | :--- | :--- | :--- |
| `block_user.php` / `unblock_user.php` | POST | Child/Guardian | Manages persistent peer blocks & severs active friendship |
| `get_blocked_users.php` | GET | Child/Guardian | Lists active blocked accounts |
| `submit_report.php` | POST | Child/Guardian | Rate-limited (`20`/60s); reports user/post/comment/story/`message_reference` |
| `get_reports.php` | GET | Guardian | Lists reports scoped to linked children (omits raw reporter ID) |
| `get_report_status.php` | GET | Child/Guardian | Reporter or authorized guardian checks review status |
| `update_report_status.php` | POST | Guardian | Reviews/finalizes report (`under_review`/`action_taken`/`dismissed`) |
| `get_safety_events.php` | GET | Guardian | Scoped safety events without private message transcripts |
| `create_safety_event.php` | POST | Child/Guardian | Logs high-level safety advisory |
| `update_safety_event.php` | POST | Guardian | Marks safety event `reviewed` / `resolved` |
| `get_safety_analysis_status.php` | GET | Guardian | Reports non-secret AI architecture status (`disabled` by default), risk categories & queue counts |
| `get_notifications.php` | GET | Child/Guardian | Filter `active`/`unread`/`archived`/`all` + `unreadCount` |
| `get_unread_notifications_count.php` | GET | Child/Guardian | Dedicated unread count |
| `mark_notifications_read.php` | POST | Child/Guardian | Single-ID (ownership verified) or bulk mark read |
| `delete_notification.php` | POST/DELETE | Child/Guardian | Owner-only `archive`, `unarchive`, or `delete` |
| `get_emergency_contacts.php`, `add_emergency_contact.php`, `update_emergency_contact.php`, `delete_emergency_contact.php` | GET/POST | Guardian | Prioritized SOS emergency contacts per linked child |
| `trigger_sos.php` | POST | Child/Guardian | Rate-limited (`20`/60s), idempotent, creates SOS + safety event + delivery logs (`locationShared=false` default) |
| `get_sos_status.php`, `acknowledge_sos.php`, `retry_sos_dispatch.php`, `resolve_sos.php`, `get_sos_history.php` | GET/POST | Child/Guardian | Persistent SOS lifecycle, ack, retries, and resolution |

## Guardian Dashboard & Screen Time

| Endpoint | Method | Role | Notes |
| :--- | :--- | :--- | :--- |
| `get_children.php` | GET | Guardian | Lists only children with `guardian_id = session user` |
| `get_guardian_overview.php` | GET | Guardian | Linked children summary, alerts, reports, screen time, SOS status |
| `get_guardian_activity.php` | GET | Guardian | High-level daily/7-day aggregate counts (no chat transcripts) |
| `screen_time_session.php` | POST | Child | Observed in-app session `start`, monotonic/clamped `heartbeat`, `end` |
| `get_screen_time.php` | GET | Guardian | Timezone-aware daily/weekly totals, stale timeout recovery (`timed_out`), honest scope note |
| `save_screen_time_settings.php` | POST | Guardian | Persists child daily limit (`1`–`12h`) & curfew (`HH:MM`) |
| `get_guardian_settings.php` / `save_guardian_settings.php` | GET/POST | Guardian | Notification toggles, IANA timezone, default boundaries |
