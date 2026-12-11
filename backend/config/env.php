<?php
// backend/config/env.php - Environment variable loader (no hardcoded secrets)

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

function &getSafeSphereEnvCache(): array {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
    }
    return $cache;
}

function loadSafeSphereEnv(): void {
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;
    $cache = &getSafeSphereEnvCache();

    $candidates = [
        dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env',
        dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env',
    ];

    foreach ($candidates as $envPath) {
        if (!is_file($envPath) || !is_readable($envPath)) {
            continue;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            continue;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));

            if ($key === '') {
                continue;
            }

            // Strip surrounding quotes if paired
            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"') && strlen($val) >= 2) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'") && strlen($val) >= 2)
            ) {
                $val = substr($val, 1, -1);
            }

            // Thread-safe storage: avoid putenv() in multi-threaded web SAPIs (e.g. Apache mpm_winnt ZTS)
            if (!array_key_exists($key, $cache)) {
                $cache[$key] = $val;
            }
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $val;
            }
            if (!array_key_exists($key, $_SERVER)) {
                $_SERVER[$key] = $val;
            }
        }
        break;
    }
}

function envValue(string $key, ?string $default = null): ?string {
    loadSafeSphereEnv();
    $cache = &getSafeSphereEnvCache();

    // Real process env (CLI / Docker / systemd) takes precedence if explicitly set
    if (PHP_SAPI === 'cli') {
        $cliVal = getenv($key);
        if ($cliVal !== false) {
            return (string)$cliVal;
        }
    }

    if (array_key_exists($key, $_ENV)) {
        return (string)$_ENV[$key];
    }

    if (array_key_exists($key, $_SERVER)) {
        return (string)$_SERVER[$key];
    }

    if (array_key_exists($key, $cache)) {
        return (string)$cache[$key];
    }

    $val = getenv($key);
    if ($val !== false) {
        return (string)$val;
    }

    return $default;
}

function envBool(string $key, bool $default = false): bool {
    $val = envValue($key);
    if ($val === null || $val === '') {
        return $default;
    }
    return in_array(strtolower(trim($val)), ['1', 'true', 'yes', 'on'], true);
}

function envInt(string $key, int $default = 0): int {
    $val = envValue($key);
    if ($val === null || !is_numeric($val)) {
        return $default;
    }
    return (int)$val;
}
