<?php
// backend/helpers/validation.php - Strict HTTP method & input validation helpers

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

require_once __DIR__ . '/response.php';

function requireMethod(string $expectedMethod): void {
    $actual = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($actual !== strtoupper($expectedMethod)) {
        sendError('Method not allowed.', 405, 'METHOD_NOT_ALLOWED');
    }
}

function requireMethods(array $allowedMethods): string {
    $actual = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $normalized = array_map('strtoupper', $allowedMethods);
    if (!in_array($actual, $normalized, true)) {
        sendError('Method not allowed.', 405, 'METHOD_NOT_ALLOWED');
    }
    return $actual;
}

function safeStrLen(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function readJsonInput(bool $allowEmpty = false): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        if ($allowEmpty) {
            return [];
        }
        sendError('Request body must be valid JSON.', 400, 'INVALID_JSON');
    }

    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        sendError('Request body contains malformed JSON.', 400, 'INVALID_JSON');
    }

    return $decoded;
}

function validateRequiredString(
    array $input,
    array $keys,
    string $label,
    int $minLen = 1,
    int $maxLen = 255
): string {
    $raw = null;
    foreach ($keys as $key) {
        if (array_key_exists($key, $input)) {
            $raw = $input[$key];
            break;
        }
    }

    if ($raw === null || !is_string($raw)) {
        sendError("{$label} is required and must be a string.", 400, 'VALIDATION_ERROR');
    }

    $value = trim($raw);
    $len = safeStrLen($value);

    if ($len < $minLen) {
        if ($minLen === 1) {
            sendError("{$label} is required.", 400, 'VALIDATION_ERROR');
        }
        sendError("{$label} must be at least {$minLen} characters.", 400, 'VALIDATION_ERROR');
    }

    if ($len > $maxLen) {
        sendError("{$label} must not exceed {$maxLen} characters.", 400, 'VALIDATION_ERROR');
    }

    return $value;
}

function validateOptionalString(
    array $input,
    array $keys,
    string $label,
    int $maxLen = 255,
    string $default = ''
): string {
    foreach ($keys as $key) {
        if (array_key_exists($key, $input) && $input[$key] !== null) {
            if (!is_string($input[$key])) {
                sendError("{$label} must be a string.", 400, 'VALIDATION_ERROR');
            }
            $value = trim($input[$key]);
            if (safeStrLen($value) > $maxLen) {
                sendError("{$label} must not exceed {$maxLen} characters.", 400, 'VALIDATION_ERROR');
            }
            return $value === '' ? $default : $value;
        }
    }

    return $default;
}

function validateEmailAddress(string $email, string $label = 'Email address'): string {
    $clean = strtolower(trim($email));
    if ($clean === '' || safeStrLen($clean) > 150 || filter_var($clean, FILTER_VALIDATE_EMAIL) === false) {
        sendError("Please provide a valid {$label}.", 400, 'VALIDATION_ERROR');
    }
    return $clean;
}

function validateUsernameFormat(string $username): string {
    $clean = strtolower(trim($username));
    if (!preg_match('/^[a-z0-9_]{3,50}$/', $clean)) {
        sendError(
            'Username must be 3-50 characters using only lowercase letters, numbers, and underscores.',
            400,
            'VALIDATION_ERROR'
        );
    }
    return $clean;
}

function validateIdentifierId(string $id, string $label = 'ID'): string {
    $clean = trim($id);
    if ($clean === '' || safeStrLen($clean) > 64 || !preg_match('/^[a-zA-Z0-9_\-]+$/', $clean)) {
        sendError("Invalid {$label} format.", 400, 'VALIDATION_ERROR');
    }
    return $clean;
}

function validateEnumValue(string $value, array $allowed, string $label = 'Value'): string {
    if (!in_array($value, $allowed, true)) {
        sendError("Invalid {$label}.", 400, 'VALIDATION_ERROR');
    }
    return $value;
}

function sanitizeInitials(string $name, string $fallback = 'SS'): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach ($parts as $p) {
        if ($p !== '') {
            $initials .= strtoupper(substr($p, 0, 1));
        }
    }
    $initials = substr($initials, 0, 2);
    return $initials !== '' ? $initials : $fallback;
}
