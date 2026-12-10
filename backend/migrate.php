<?php
// backend/migrate.php - Safe, idempotent, versioned SQL migration runner (CLI only)

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

// Parse optional --db=<database_name> before loading .env so process env takes precedence
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--db=') === 0) {
        $targetDb = trim(substr($arg, 5));
        if ($targetDb !== '') {
            if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $targetDb)) {
                fwrite(STDERR, "Invalid target database name: {$targetDb}\n");
                exit(1);
            }
            putenv("DB_NAME={$targetDb}");
            $_ENV['DB_NAME'] = $targetDb;
            $_SERVER['DB_NAME'] = $targetDb;
        }
    }
}

require_once __DIR__ . '/config/env.php';
require_once __DIR__ . '/config/db.php';

/**
 * Splits a SQL migration file into individual top-level statements while
 * respecting single/double/backtick quotes and SQL comments.
 */
function splitSqlStatements(string $sql): array {
    $statements = [];
    $buffer = '';
    $len = strlen($sql);
    $inSingle = false;
    $inDouble = false;
    $inBacktick = false;
    $inLineComment = false;
    $inBlockComment = false;

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLineComment) {
            if ($ch === "\n") {
                $inLineComment = false;
                $buffer .= $ch;
            }
            continue;
        }

        if ($inBlockComment) {
            if ($ch === '*' && $next === '/') {
                $inBlockComment = false;
                $i++;
            }
            continue;
        }

        if (!$inSingle && !$inDouble && !$inBacktick) {
            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
                $inLineComment = true;
                $i++;
                continue;
            }
            if ($ch === '#') {
                $inLineComment = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                // Preserve MySQL conditional comments /*! ... */ if present; strip normal comments
                if ($i + 2 < $len && $sql[$i + 2] === '!') {
                    $buffer .= '/*';
                    $i++;
                    continue;
                }
                $inBlockComment = true;
                $i++;
                continue;
            }
        }

        if ($ch === '\\' && ($inSingle || $inDouble)) {
            $buffer .= $ch . $next;
            $i++;
            continue;
        }

        if ($ch === "'" && !$inDouble && !$inBacktick) {
            if ($inSingle && $next === "'") {
                $buffer .= "''";
                $i++;
                continue;
            }
            $inSingle = !$inSingle;
            $buffer .= $ch;
            continue;
        }

        if ($ch === '"' && !$inSingle && !$inBacktick) {
            $inDouble = !$inDouble;
            $buffer .= $ch;
            continue;
        }

        if ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
            $buffer .= $ch;
            continue;
        }

        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $trimmed = trim($buffer);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $ch;
    }

    $trimmed = trim($buffer);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

loadSafeSphereEnv();
$dbName = envValue('DB_NAME');
$pdo = getDbConnection();

// Ensure migration history table exists
$pdo->exec("
    CREATE TABLE IF NOT EXISTS `schema_migrations` (
        `version` VARCHAR(120) PRIMARY KEY,
        `checksum` CHAR(64) NOT NULL,
        `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$appliedStmt = $pdo->query("SELECT `version`, `checksum` FROM `schema_migrations`");
$applied = [];
foreach ($appliedStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $applied[(string)$row['version']] = (string)$row['checksum'];
}

$migrationFiles = glob(__DIR__ . '/migrations/*.sql');
if (!$migrationFiles) {
    echo "No migration files found.\n";
    exit(0);
}

sort($migrationFiles, SORT_STRING);

foreach ($migrationFiles as $file) {
    $name = basename($file);
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "Failed to read migration: {$name}\n");
        exit(1);
    }

    // Remove UTF-8 BOM if present
    $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;
    $checksum = hash('sha256', str_replace("\r\n", "\n", $sql));

    if (isset($applied[$name])) {
        if ($applied[$name] !== $checksum) {
            fwrite(STDERR, "Checksum mismatch for already-applied migration {$name}. Refusing to alter history.\n");
            exit(1);
        }
        echo "Skipped already-applied migration: {$name}\n";
        continue;
    }

    $statements = splitSqlStatements($sql);
    try {
        foreach ($statements as $idx => $stmtSql) {
            $pdo->exec($stmtSql);
        }

        $recStmt = $pdo->prepare("INSERT INTO `schema_migrations` (`version`, `checksum`) VALUES (?, ?)");
        $recStmt->execute([$name, $checksum]);
        echo "Applied migration ({$dbName}): {$name} (" . count($statements) . " statements)\n";
    } catch (PDOException $e) {
        $stmtNum = isset($idx) ? ($idx + 1) : 0;
        fwrite(STDERR, "Migration failed ({$name}, statement #{$stmtNum}): " . $e->getMessage() . "\n");
        exit(1);
    }
}

echo "All migrations completed successfully for database '{$dbName}'.\n";
