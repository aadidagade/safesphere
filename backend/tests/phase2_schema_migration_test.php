<?php
// backend/tests/phase2_schema_migration_test.php
// Verifies Phase 2 SQL migrations against an isolated test database populated with
// legacy schema + representative existing records, ensuring data preservation,
// reverse-friendship deduplication & prevention, FKs, CHECKs, indexes, AI-ready
// safety schema, and privacy boundaries.

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/env.php';

loadSafeSphereEnv();

$host = envValue('DB_HOST', '127.0.0.1');
$port = envInt('DB_PORT', 3306);
$user = envValue('DB_USER', 'root');
$pass = (string)envValue('DB_PASS', '');
$testDb = 'safesphere_phase2_test';

$dsnRoot = "mysql:host={$host};port={$port};charset=utf8mb4";
$rootPdo = new PDO($dsnRoot, $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

$passed = 0;
$failed = 0;

function assertCase(string $name, bool $condition, string $detail = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

function assertSqlFails(string $name, PDO $pdo, callable $fn): void {
    try {
        $fn($pdo);
        assertCase($name, false, 'Expected SQL constraint failure, but statement succeeded.');
    } catch (PDOException $e) {
        assertCase($name, true);
    }
}

echo "=============================================\n";
echo "SafeSphere Phase 2 Schema & Migration Tests\n";
echo "Test Database: {$testDb}\n";
echo "=============================================\n\n";

try {
    $rootPdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
    $rootPdo->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    $testPdo = new PDO("mysql:host={$host};port={$port};dbname={$testDb};charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // ------------------------------------------------------------------
    // 1. Seed Legacy Pre-Phase-2 Schema + Representative Existing Records
    // ------------------------------------------------------------------
    $legacyTables = <<<'SQL'
CREATE TABLE `users` (
    `id` VARCHAR(64) PRIMARY KEY,
    `role` ENUM('child', 'guardian', 'emergency') NOT NULL DEFAULT 'child',
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(150) NULL UNIQUE,
    `username` VARCHAR(80) NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(40) NULL,
    `school` VARCHAR(150) NULL DEFAULT 'SafeSphere Circle',
    `grade` VARCHAR(50) NULL DEFAULT 'Age 13',
    `family_code` VARCHAR(20) NULL,
    `guardian_id` VARCHAR(64) NULL,
    `avatar_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `initials` VARCHAR(10) DEFAULT 'CH',
    `verified` TINYINT(1) DEFAULT 1,
    `status` VARCHAR(80) DEFAULT 'Active now',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_role` (`role`),
    INDEX `idx_family_code` (`family_code`),
    INDEX `idx_guardian_id` (`guardian_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `family_codes` (
    `code` VARCHAR(20) PRIMARY KEY,
    `guardian_id` VARCHAR(64) NOT NULL,
    `guardian_name` VARCHAR(120) NOT NULL,
    `guardian_email` VARCHAR(150) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `posts` (
    `id` VARCHAR(64) PRIMARY KEY,
    `author_id` VARCHAR(64) NOT NULL,
    `author_name` VARCHAR(120) NOT NULL,
    `author_username` VARCHAR(80) NOT NULL,
    `author_initials` VARCHAR(10) DEFAULT 'ST',
    `author_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `verified` TINYINT(1) DEFAULT 1,
    `content` TEXT NOT NULL,
    `attachment_name` VARCHAR(255) NULL,
    `attachment_size` VARCHAR(50) NULL,
    `attachment_type` VARCHAR(20) NULL,
    `attachment_course` VARCHAR(100) NULL,
    `likes` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_author_id` (`author_id`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `post_likes` (
    `post_id` VARCHAR(64) NOT NULL,
    `user_id` VARCHAR(64) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`post_id`, `user_id`),
    INDEX `idx_post_id` (`post_id`),
    INDEX `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `comments` (
    `id` VARCHAR(64) PRIMARY KEY,
    `post_id` VARCHAR(64) NOT NULL,
    `author` VARCHAR(120) NOT NULL,
    `author_initials` VARCHAR(10) DEFAULT 'ST',
    `text` TEXT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_post_id` (`post_id`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `friend_requests` (
    `id` VARCHAR(64) PRIMARY KEY,
    `sender_id` VARCHAR(64) NOT NULL,
    `sender_name` VARCHAR(120) NOT NULL,
    `sender_username` VARCHAR(80) NOT NULL,
    `sender_initials` VARCHAR(10) DEFAULT 'CH',
    `sender_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `sender_school` VARCHAR(150) DEFAULT 'SafeSphere Circle',
    `receiver_id` VARCHAR(64) NOT NULL,
    `receiver_username` VARCHAR(80) NOT NULL,
    `note` VARCHAR(255) DEFAULT 'Hi!',
    `parent_approved` TINYINT(1) DEFAULT 0,
    `status` VARCHAR(32) DEFAULT 'pending_parent',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_receiver` (`receiver_id`, `status`),
    INDEX `idx_sender` (`sender_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `friends` (
    `id` VARCHAR(64) PRIMARY KEY,
    `user1_id` VARCHAR(64) NOT NULL,
    `user2_id` VARCHAR(64) NOT NULL,
    `user2_name` VARCHAR(120) NOT NULL,
    `user2_username` VARCHAR(80) NOT NULL,
    `user2_initials` VARCHAR(10) DEFAULT 'CH',
    `user2_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `user2_school` VARCHAR(150) DEFAULT 'SafeSphere Circle',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_friendship` (`user1_id`, `user2_id`),
    INDEX `idx_user1` (`user1_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `messages` (
    `id` VARCHAR(64) PRIMARY KEY,
    `chat_id` VARCHAR(64) NOT NULL,
    `sender_id` VARCHAR(64) NOT NULL,
    `sender_name` VARCHAR(120) NOT NULL,
    `receiver_id` VARCHAR(64) NOT NULL,
    `receiver_name` VARCHAR(120) NOT NULL,
    `text` TEXT NOT NULL,
    `attachment_name` VARCHAR(255) NULL,
    `attachment_size` VARCHAR(50) NULL,
    `attachment_type` VARCHAR(20) NULL,
    `attachment_course` VARCHAR(100) NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_chat` (`chat_id`, `created_at`),
    INDEX `idx_sender` (`sender_id`),
    INDEX `idx_receiver` (`receiver_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `stories` (
    `id` VARCHAR(64) PRIMARY KEY,
    `user_id` VARCHAR(64) NOT NULL,
    `user_name` VARCHAR(120) NOT NULL,
    `user_username` VARCHAR(80) NOT NULL,
    `user_initials` VARCHAR(10) DEFAULT 'CH',
    `avatar_color` VARCHAR(50) DEFAULT 'bg-indigo-600',
    `school` VARCHAR(150) DEFAULT 'SafeSphere Circle',
    `grade` VARCHAR(50) DEFAULT 'Age 13',
    `type` ENUM('text', 'photo') NOT NULL DEFAULT 'text',
    `content` TEXT NOT NULL,
    `caption` VARCHAR(255) NULL,
    `background_gradient` VARCHAR(120) DEFAULT 'from-indigo-600 to-purple-600',
    `tag` VARCHAR(50) DEFAULT 'General',
    `likes` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user_id` (`user_id`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `story_likes` (
    `story_id` VARCHAR(64) NOT NULL,
    `user_id` VARCHAR(64) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`story_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `safety_events` (
    `id` VARCHAR(64) PRIMARY KEY,
    `child_id` VARCHAR(64) NULL,
    `type` VARCHAR(32) NOT NULL DEFAULT 'info',
    `title` VARCHAR(255) NOT NULL,
    `category` VARCHAR(100) NOT NULL,
    `detail` TEXT NOT NULL,
    `severity` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'low',
    `status` ENUM('open', 'reviewed', 'resolved') NOT NULL DEFAULT 'open',
    `signals` TEXT NULL,
    `recommended_action` TEXT NULL,
    `related_contact_id` VARCHAR(64) NULL,
    `related_contact_name` VARCHAR(120) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_child` (`child_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `restricted_contacts` (
    `id` VARCHAR(64) PRIMARY KEY,
    `guardian_id` VARCHAR(64) NULL,
    `child_id` VARCHAR(64) NULL,
    `contact_id` VARCHAR(64) NOT NULL,
    `contact_name` VARCHAR(120) NOT NULL,
    `reason` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_child_contact` (`child_id`, `contact_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

    foreach (array_filter(array_map('trim', explode(';', $legacyTables))) as $ddl) {
        $testPdo->exec($ddl);
    }

    $hash = password_hash('TestPass@2026', PASSWORD_BCRYPT);
    $uStmt = $testPdo->prepare("
        INSERT INTO `users` (`id`, `role`, `name`, `email`, `username`, `password_hash`, `family_code`, `guardian_id`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $uStmt->execute(['t_p1', 'guardian', 'Test Guardian 1', 'tp1@example.com', 't_p1', $hash, 'SAFE-9001', '']);
    $uStmt->execute(['t_p2', 'guardian', 'Test Guardian 2', 'tp2@example.com', 't_p2', $hash, 'SAFE-9002', null]);
    $uStmt->execute(['t_c1', 'child', 'Child One', 'tc1@safesphere.me', 't_c1', $hash, 'SAFE-9001', 't_p1']);
    $uStmt->execute(['t_c2', 'child', 'Child Two', 'tc2@safesphere.me', 't_c2', $hash, 'SAFE-9001', 't_p1']);
    $uStmt->execute(['t_c3', 'child', 'Child Three', 'tc3@safesphere.me', 't_c3', $hash, 'SAFE-9002', 't_p2']);
    $uStmt->execute(['t_c4', 'child', 'Child Four', 'tc4@safesphere.me', 't_c4', $hash, 'SAFE-9002', 't_p2']);

    $testPdo->exec("
        INSERT INTO `family_codes` (`code`, `guardian_id`, `guardian_name`, `guardian_email`) VALUES
        ('SAFE-9001', 't_p1', 'Test Guardian 1', 'tp1@example.com'),
        ('SAFE-9002', 't_p2', 'Test Guardian 2', 'tp2@example.com');
    ");
    $testPdo->exec("
        INSERT INTO `posts` (`id`, `author_id`, `author_name`, `author_username`, `content`, `likes`) VALUES
        ('t_post_1', 't_c1', 'Child One', 't_c1', 'Science notes PDF attached!', 1),
        ('t_post_2', 't_c3', 'Child Three', 't_c3', 'Hello SafeSphere', 0);
    ");
    $testPdo->exec("INSERT INTO `post_likes` (`post_id`, `user_id`) VALUES ('t_post_1', 't_c2')");
    $testPdo->exec("INSERT INTO `comments` (`id`, `post_id`, `author`, `text`) VALUES ('t_comment_1', 't_post_1', 'Child Two', 'Thanks!')");
    $testPdo->exec("
        INSERT INTO `stories` (`id`, `user_id`, `user_name`, `user_username`, `type`, `content`, `likes`) VALUES
        ('t_story_1', 't_c1', 'Child One', 't_c1', 'text', 'Studying physics', 1);
    ");
    $testPdo->exec("INSERT INTO `story_likes` (`story_id`, `user_id`) VALUES ('t_story_1', 't_c2')");

    // Friendships including reciprocal mirror rows + single reverse-ordered row
    $testPdo->exec("
        INSERT INTO `friends` (`id`, `user1_id`, `user2_id`, `user2_name`, `user2_username`, `created_at`) VALUES
        ('t_f_ab', 't_c1', 't_c2', 'Child Two', 't_c2', '2026-10-01 10:00:00'),
        ('t_f_ba', 't_c2', 't_c1', 'Child One', 't_c1', '2026-10-01 10:00:01'),
        ('t_f_dc', 't_c4', 't_c3', 'Child Three', 't_c3', '2026-10-02 12:00:00');
    ");

    // Friend requests including historical declined + duplicate active pair
    $testPdo->exec("
        INSERT INTO `friend_requests` (`id`, `sender_id`, `sender_name`, `sender_username`, `receiver_id`, `receiver_username`, `parent_approved`, `status`, `created_at`) VALUES
        ('t_fr_acc', 't_c1', 'Child One', 't_c1', 't_c2', 't_c2', 1, 'accepted', '2026-10-01 09:00:00'),
        ('t_fr_dup_old', 't_c1', 'Child One', 't_c1', 't_c3', 't_c3', 0, 'pending_parent', '2026-10-03 09:00:00'),
        ('t_fr_dup_new', 't_c3', 'Child Three', 't_c3', 't_c1', 't_c1', 0, 'pending_parent', '2026-10-03 10:00:00'),
        ('t_fr_dec', 't_c2', 'Child Two', 't_c2', 't_c4', 't_c4', 1, 'declined', '2026-10-04 09:00:00');
    ");

    $testPdo->exec("
        INSERT INTO `messages` (`id`, `chat_id`, `sender_id`, `sender_name`, `receiver_id`, `receiver_name`, `text`) VALUES
        ('t_msg_1', 'chat-t_c1-t_c2', 't_c1', 'Child One', 't_c2', 'Child Two', 'Hi Child Two!'),
        ('t_msg_2', 'chat-t_c1-t_c2', 't_c2', 'Child Two', 't_c1', 'Child One', 'Hi Child One!');
    ");

    $testPdo->exec("
        INSERT INTO `safety_events` (`id`, `child_id`, `type`, `title`, `category`, `detail`, `severity`, `status`, `related_contact_id`, `related_contact_name`) VALUES
        ('t_se_1', 't_c1', 'info', 'Friend Approved', 'Connection', 'Approved connection', 'low', 'open', 't_c2', 'Child Two'),
        ('t_se_legacy', 't_c1', 'report', 'Legacy External Report', 'Suspicious behavior', 'Legacy peer report detail', 'medium', 'open', 'peer_external_mock', 'Legacy Peer');
    ");

    $testPdo->exec("
        INSERT INTO `restricted_contacts` (`id`, `guardian_id`, `child_id`, `contact_id`, `contact_name`, `reason`, `created_at`) VALUES
        ('t_rc_1', 't_p1', 't_c1', 't_c4', 'Child Four', 'Older rule', '2026-10-01 08:00:00'),
        ('t_rc_2', 't_p1', 't_c1', 't_c4', 'Child Four', 'Duplicate legacy row', '2026-10-01 09:00:00');
    ");

    assertCase('P2.1 Legacy representative test database seeded cleanly', true);

    // ------------------------------------------------------------------
    // 2. Run All Migrations Against Test DB (twice to test idempotency)
    // ------------------------------------------------------------------
    $migrateScript = dirname(__DIR__) . '/migrate.php';
    $phpBin = PHP_BINARY;
    $cmd = escapeshellarg($phpBin) . ' ' . escapeshellarg($migrateScript) . ' --db=' . escapeshellarg($testDb) . ' 2>&1';

    $out1 = [];
    $code1 = 0;
    exec($cmd, $out1, $code1);
    assertCase('P2.2 First migration pass exits 0 on populated legacy DB', $code1 === 0, implode("\n", $out1));

    $out2 = [];
    $code2 = 0;
    exec($cmd, $out2, $code2);
    $out2Text = implode("\n", $out2);
    assertCase(
        'P2.3 Second migration pass is idempotent (skips already-applied migrations)',
        $code2 === 0 && strpos($out2Text, 'Skipped already-applied migration: 003_phase2_missing_tables_and_safety_ai.sql') !== false,
        $out2Text
    );

    // ------------------------------------------------------------------
    // 3. Verify Existing Records Preserved Intact
    // ------------------------------------------------------------------
    $usersCount = (int)$testPdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $p1GuardianCol = $testPdo->query("SELECT guardian_id FROM users WHERE id = 't_p1'")->fetchColumn();
    $postsCount = (int)$testPdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
    $commentsCount = (int)$testPdo->query('SELECT COUNT(*) FROM comments')->fetchColumn();
    $messagesCount = (int)$testPdo->query('SELECT COUNT(*) FROM messages')->fetchColumn();
    $storiesCount = (int)$testPdo->query('SELECT COUNT(*) FROM stories')->fetchColumn();
    $safetyCount = (int)$testPdo->query('SELECT COUNT(*) FROM safety_events')->fetchColumn();
    $legacySafety = $testPdo->query("SELECT related_contact_id, related_contact_name, detail FROM safety_events WHERE id = 't_se_legacy'")->fetch();
    $frOldStatus = $testPdo->query("SELECT status FROM friend_requests WHERE id = 't_fr_dup_old'")->fetchColumn();
    $frNewStatus = $testPdo->query("SELECT status FROM friend_requests WHERE id = 't_fr_dup_new'")->fetchColumn();
    $friendsCount = (int)$testPdo->query('SELECT COUNT(*) FROM friends')->fetchColumn();
    $rcCount = (int)$testPdo->query('SELECT COUNT(*) FROM restricted_contacts')->fetchColumn();

    assertCase(
        'P2.4 Existing users, posts, comments, stories, messages, and safety_events preserved intact',
        $usersCount === 6
            && $p1GuardianCol === null
            && $postsCount === 2
            && $commentsCount === 1
            && $messagesCount === 2
            && $storiesCount === 1
            && $safetyCount === 2
            && $legacySafety['related_contact_id'] === null
            && $legacySafety['related_contact_name'] === 'Legacy Peer',
        json_encode(compact('usersCount', 'postsCount', 'commentsCount', 'messagesCount', 'storiesCount', 'safetyCount', 'legacySafety'))
    );

    assertCase(
        'P2.5 Legacy reciprocal friendship duplicates collapsed cleanly to 1 canonical row per pair (total 2)',
        $friendsCount === 2,
        "friendsCount={$friendsCount}"
    );

    assertCase(
        'P2.6 Legacy duplicate active friend request cancelled cleanly while newest remains active; restricted_contacts deduplicated',
        $frOldStatus === 'cancelled' && $frNewStatus === 'pending_parent' && $rcCount === 1,
        "frOld={$frOldStatus}, frNew={$frNewStatus}, rcCount={$rcCount}"
    );

    // ------------------------------------------------------------------
    // 4. Verify Relational, Unique & CHECK Constraints Enforce Rules
    // ------------------------------------------------------------------
    assertSqlFails('P2.7 Prevent duplicate friendship in reverse order (t_c2 -> t_c1 blocked)', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO friends (id, user1_id, user2_id, user2_name, user2_username) VALUES ('t_f_rev1', 't_c2', 't_c1', 'Child One', 't_c1')");
    });

    assertSqlFails('P2.8 Prevent duplicate friendship in reverse order (t_c3 -> t_c4 blocked)', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO friends (id, user1_id, user2_id, user2_name, user2_username) VALUES ('t_f_rev2', 't_c3', 't_c4', 'Child Four', 't_c4')");
    });

    assertSqlFails('P2.9 Self-friendship blocked by CHECK constraint', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO friends (id, user1_id, user2_id, user2_name, user2_username) VALUES ('t_f_self', 't_c1', 't_c1', 'Self', 't_c1')");
    });

    assertSqlFails('P2.10 Self-message blocked by CHECK constraint', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO messages (id, chat_id, sender_id, sender_name, receiver_id, receiver_name, text) VALUES ('t_msg_self', 'c1', 't_c1', 'A', 't_c1', 'A', 'self')");
    });

    assertSqlFails('P2.11 Negative post likes blocked by CHECK constraint', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO posts (id, author_id, author_name, author_username, content, likes) VALUES ('t_p_neg', 't_c1', 'A', 't_c1', 'bad', -1)");
    });

    assertSqlFails('P2.12 Duplicate reverse active pending friend_request blocked by uq_friend_requests_active_pair', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO friend_requests (id, sender_id, sender_name, sender_username, receiver_id, receiver_username, status) VALUES ('t_fr_conflict', 't_c1', 'A', 't_c1', 't_c3', 't_c3', 'pending_parent')");
    });

    // After declined request, a fresh request between same peers IS permitted
    $testPdo->exec("INSERT INTO friend_requests (id, sender_id, sender_name, sender_username, receiver_id, receiver_username, status) VALUES ('t_fr_retry', 't_c2', 'Two', 't_c2', 't_c4', 't_c4', 'pending_parent')");
    assertCase('P2.13 New friend request permitted after prior request was declined', true);

    assertSqlFails('P2.14 Self-block blocked by CHECK constraint on user_blocks', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO user_blocks (id, blocker_id, blocked_user_id) VALUES ('ub_self', 't_c1', 't_c1')");
    });

    $testPdo->exec("INSERT INTO user_blocks (id, blocker_id, blocked_user_id, reason) VALUES ('ub_1', 't_c1', 't_c4', 'Spam')");
    assertSqlFails('P2.15 Duplicate active user_block rejected by uq_user_blocks_active', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO user_blocks (id, blocker_id, blocked_user_id, reason) VALUES ('ub_2', 't_c1', 't_c4', 'Duplicate')");
    });

    // ------------------------------------------------------------------
    // 5. Verify All Missing Tables, AI Safety Schema, Privacy & Views
    // ------------------------------------------------------------------
    $expectedTables = [
        'user_sessions',
        'reports',
        'user_blocks',
        'emergency_contacts',
        'sos_requests',
        'notifications',
        'file_metadata',
        'file_access_permissions',
        'screen_time_sessions',
        'screen_time_daily_summaries',
        'guardian_activity_summaries',
        'safety_rules',
        'safety_analysis_jobs',
        'safety_analysis_results',
        'access_permissions',
        'audit_logs',
        'schema_migrations',
    ];
    $actualTables = $testPdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_values(array_diff($expectedTables, $actualTables));
    assertCase('P2.16 All 17 Phase 1/2 base tables created', count($missing) === 0, 'missing=' . implode(',', $missing));

    // Safety rules disabled by default & invalid confidence threshold rejected
    $enabledRules = (int)$testPdo->query('SELECT COUNT(*) FROM safety_rules WHERE is_enabled = 1')->fetchColumn();
    $totalRules = (int)$testPdo->query('SELECT COUNT(*) FROM safety_rules')->fetchColumn();
    assertCase('P2.17 Seeded safety_rules exist and are disabled by default (AI inactive)', $totalRules >= 3 && $enabledRules === 0, "total={$totalRules}, enabled={$enabledRules}");

    assertSqlFails('P2.18 safety_analysis_results rejects out-of-range confidence_score (> 1.0)', $testPdo, static function (PDO $pdo): void {
        $pdo->exec("INSERT INTO safety_analysis_jobs (id, child_id, content_type, content_id, job_status, provider_id, analysis_version) VALUES ('job_bad', 't_c1', 'message', 't_msg_1', 'completed', 'mock', 'v1')");
        $pdo->exec("INSERT INTO safety_analysis_results (id, job_id, child_id, content_type, content_id, provider_id, analysis_version, risk_category, severity, confidence_score) VALUES ('res_bad', 'job_bad', 't_c1', 'message', 't_msg_1', 'mock', 'v1', 'pii', 'high', 1.5000)");
    });

    // Valid reference-only safety job & result
    $testPdo->exec("INSERT INTO safety_analysis_jobs (id, child_id, content_type, content_id, content_hash, job_status, provider_id, analysis_version, is_mock) VALUES ('job_ok', 't_c1', 'message', 't_msg_1', '" . str_repeat('a', 64) . "', 'completed', 'mock', 'v1-mock', 1)");
    $testPdo->exec("INSERT INTO safety_analysis_results (id, job_id, child_id, content_type, content_id, provider_id, analysis_version, is_mock, risk_category, severity, confidence_score, signal_references, recommended_action, review_status, safety_event_id) VALUES ('res_ok', 'job_ok', 't_c1', 'message', 't_msg_1', 'mock', 'v1-mock', 1, 'none', 'none', 0.1200, '[\"mock_clean\"]', 'No action required', 'unreviewed', 't_se_1')");

    $jobCols = $testPdo->query('SHOW COLUMNS FROM safety_analysis_jobs')->fetchAll(PDO::FETCH_COLUMN);
    $resCols = $testPdo->query('SHOW COLUMNS FROM safety_analysis_results')->fetchAll(PDO::FETCH_COLUMN);
    assertCase(
        'P2.19 Safety analysis tables store content_type/content_id references without raw message text columns',
        !in_array('text', $jobCols, true)
            && !in_array('message_text', $jobCols, true)
            && !in_array('raw_content', $resCols, true)
            && in_array('content_id', $jobCols, true)
            && in_array('confidence_score', $resCols, true),
        json_encode(['jobCols' => $jobCols, 'resCols' => $resCols])
    );

    // Privacy permissions & guardian views
    $guardianChatAllowed = $testPdo->query("SELECT is_allowed FROM access_permissions WHERE role = 'guardian' AND resource = 'private_messages' AND action = 'read'")->fetchColumn();
    assertCase('P2.20 access_permissions explicitly denies unrestricted guardian reads on private_messages', (int)$guardianChatAllowed === 0, var_export($guardianChatAllowed, true));

    $overview = $testPdo->query("SELECT * FROM v_guardian_child_overview WHERE guardian_id = 't_p1' AND child_id = 't_c1'")->fetch();
    $brief = $testPdo->query("SELECT * FROM v_guardian_safety_briefs WHERE safety_event_id = 't_se_1'")->fetch();
    assertCase(
        'P2.21 Privacy-preserving guardian views return scoped counts and safety briefs without private chat text',
        $overview !== false
            && (int)$overview['active_friends_count'] === 1
            && $brief !== false
            && $brief['guardian_id'] === 't_p1'
            && $brief['analysis_provider_id'] === 'mock'
            && !array_key_exists('text', $overview)
            && !array_key_exists('text', $brief),
        json_encode(['overview' => $overview, 'brief' => $brief])
    );

    // Cascading FK verification for file permissions, SOS, reports, screen time
    $testPdo->exec("INSERT INTO file_metadata (id, owner_id, original_name, file_type, course, visibility) VALUES ('fm_1', 't_c1', 'notes.pdf', 'pdf', 'Science', 'shared_friends')");
    $testPdo->exec("INSERT INTO file_access_permissions (id, file_id, grantee_user_id, permission, granted_by) VALUES ('fap_1', 'fm_1', 't_c2', 'download', 't_c1')");
    $testPdo->exec("INSERT INTO emergency_contacts (id, guardian_id, child_id, name, relation, phone, priority_order) VALUES ('ec_1', 't_p1', 't_c1', 'Aunt Meera', 'Aunt', '9876543210', 1)");
    $testPdo->exec("INSERT INTO sos_requests (id, child_id, guardian_id, status, location_shared, safety_event_id) VALUES ('sos_1', 't_c1', 't_p1', 'active', 1, 't_se_1')");
    $testPdo->exec("INSERT INTO reports (id, reporter_id, reported_user_id, target_type, target_id, category, severity) VALUES ('rep_1', 't_c1', 't_c4', 'user', 't_c4', 'Cyberbullying', 'medium')");
    $testPdo->exec("INSERT INTO notifications (id, user_id, actor_user_id, type, title) VALUES ('notif_1', 't_c1', 't_p1', 'safety_alert', 'Review notification')");
    $testPdo->exec("INSERT INTO screen_time_sessions (id, child_id, activity_category, started_at, ended_at, duration_seconds) VALUES ('sts_1', 't_c1', 'study', '2026-12-08 16:00:00', '2026-12-08 16:45:00', 2700)");
    $testPdo->exec("INSERT INTO screen_time_daily_summaries (id, child_id, summary_date, total_minutes, study_minutes, messaging_minutes, daily_limit_minutes) VALUES ('stds_1', 't_c1', '2026-12-08', 60, 45, 15, 240)");
    $testPdo->exec("INSERT INTO guardian_activity_summaries (id, guardian_id, child_id, summary_date, period_type, approved_connections_count, study_minutes, summary_note) VALUES ('gas_1', 't_p1', 't_c1', '2026-12-08', 'daily', 1, 45, 'Balanced study session')");
    $testPdo->exec("INSERT INTO audit_logs (id, actor_user_id, actor_role, action, resource_type, resource_id, status) VALUES ('aud_1', 't_p1', 'guardian', 'VIEW_ACTIVITY_SUMMARY', 'guardian_activity_summaries', 'gas_1', 'success')");
    assertCase('P2.22 All new tables accept representative valid relational records with FK enforcement', true);

    // ------------------------------------------------------------------
    // 6. Verify Fresh Install From Consolidated backend/database.sql
    // ------------------------------------------------------------------
    $freshDb = 'safesphere_phase2_fresh';
    try {
        $rootPdo->exec("DROP DATABASE IF EXISTS `{$freshDb}`");
        $schemaSql = file_get_contents(dirname(__DIR__) . '/database.sql');
        $freshSql = str_replace('`safesphere`', "`{$freshDb}`", (string)$schemaSql);
        $rootPdo->exec($freshSql);
        $freshTables = $rootPdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$freshDb}' AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        assertCase('P2.23 Consolidated backend/database.sql imports cleanly from scratch (all 32 tables)', count($freshTables) === 32 && in_array('sos_dispatch_logs', $freshTables, true) && in_array('guardian_preferences', $freshTables, true) && in_array('rate_limits', $freshTables, true), 'count=' . count($freshTables));
    } finally {
        $rootPdo->exec("DROP DATABASE IF EXISTS `{$freshDb}`");
    }

} finally {
    try {
        $rootPdo->exec("DROP DATABASE IF EXISTS `{$testDb}`");
    } catch (Throwable $e) {
        fwrite(STDERR, "Cleanup warning: {$e->getMessage()}\n");
    }
}

echo "\n---------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed\n";
echo "---------------------------------------------\n";

exit($failed > 0 ? 1 : 0);
