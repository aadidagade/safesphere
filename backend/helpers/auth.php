<?php
// backend/helpers/auth.php - Cryptographic session tokens, HTTP-only cookie + bearer authentication

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

require_once dirname(__DIR__) . '/config/env.php';
require_once dirname(__DIR__) . '/config/cors.php';
require_once __DIR__ . '/response.php';

function getSessionCookieName(): string {
    return envValue('SESSION_COOKIE_NAME', 'safesphere_session') ?: 'safesphere_session';
}

function getSessionTtlSeconds(): int {
    return max(60, envInt('SESSION_TTL_SECONDS', 604800));
}

function isBearerAuthAllowed(): bool {
    return envBool('ALLOW_BEARER_AUTH', true);
}

function isCookieSecure(): bool {
    if (envBool('SESSION_COOKIE_SECURE', false) || envValue('APP_ENV', 'development') === 'production') {
        return true;
    }
    $https = $_SERVER['HTTPS'] ?? '';
    return ($https !== '' && strtolower((string)$https) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
}

function getCookieSameSite(): string {
    $raw = envValue('SESSION_COOKIE_SAMESITE', 'Lax') ?: 'Lax';
    $normalized = ucfirst(strtolower(trim($raw)));
    return in_array($normalized, ['Lax', 'Strict', 'None'], true) ? $normalized : 'Lax';
}

function setSessionCookie(string $rawToken, int $expiresTimestamp): void {
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    setcookie(getSessionCookieName(), $rawToken, [
        'expires' => $expiresTimestamp,
        'path' => '/',
        'secure' => isCookieSecure(),
        'httponly' => true,
        'samesite' => getCookieSameSite(),
    ]);
}

function clearSessionCookie(): void {
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    setcookie(getSessionCookieName(), '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => isCookieSecure(),
        'httponly' => true,
        'samesite' => getCookieSameSite(),
    ]);
}

function getAuthorizationHeaderValue(): string {
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return trim((string)$_SERVER['HTTP_AUTHORIZATION']);
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return trim((string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $key => $value) {
            if (strcasecmp((string)$key, 'Authorization') === 0) {
                return trim((string)$value);
            }
        }
    }
    return '';
}

function extractSessionCredential(): array {
    $authHeader = getAuthorizationHeaderValue();
    if ($authHeader !== '') {
        if (!isBearerAuthAllowed()) {
            return ['source' => 'bearer_disabled', 'token' => null];
        }
        if (preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $matches)) {
            return ['source' => 'bearer', 'token' => trim($matches[1])];
        }
        return ['source' => 'invalid_header', 'token' => null];
    }

    $cookieName = getSessionCookieName();
    if (!empty($_COOKIE[$cookieName]) && is_string($_COOKIE[$cookieName])) {
        $cookieVal = trim($_COOKIE[$cookieName]);
        if ($cookieVal !== '') {
            return ['source' => 'cookie', 'token' => $cookieVal];
        }
    }

    return ['source' => 'none', 'token' => null];
}

function verifyCookieOriginDefense(string $source): void {
    if ($source !== 'cookie') {
        return;
    }

    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string)$_SERVER['HTTP_ORIGIN']) : '';
    if ($origin !== '') {
        if (!isTrustedOrigin($origin)) {
            sendError('Request origin is not trusted for cookie-authenticated mutations.', 403, 'CSRF_ORIGIN_FORBIDDEN');
        }
        return;
    }

    $referer = isset($_SERVER['HTTP_REFERER']) ? trim((string)$_SERVER['HTTP_REFERER']) : '';
    if ($referer !== '') {
        $parts = parse_url($referer);
        $refOrigin = '';
        if (is_array($parts) && !empty($parts['scheme']) && !empty($parts['host'])) {
            $refOrigin = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . (int)$parts['port'] : '');
        }
        if ($refOrigin !== '' && !isTrustedOrigin($refOrigin)) {
            sendError('Request referer origin is not trusted for cookie-authenticated mutations.', 403, 'CSRF_ORIGIN_FORBIDDEN');
        }
    }
}

function formatAuthenticatedUser(array $userRow): array {
    $role = $userRow['role'] ?? 'child';
    $defaultColor = $role === 'guardian' ? 'bg-emerald-600' : 'bg-indigo-600';
    $initials = $userRow['initials'] ?: strtoupper(substr((string)($userRow['name'] ?? 'SS'), 0, 2));

    return [
        'id' => $userRow['id'],
        'role' => $role,
        'name' => $userRow['name'],
        'username' => $userRow['username'] ?: $userRow['id'],
        'email' => $userRow['email'],
        'phone' => $userRow['phone'] ?? null,
        'school' => $userRow['school'] ?: 'SafeSphere Circle',
        'grade' => $userRow['grade'] ?: 'Age 13',
        'familyCode' => $userRow['family_code'] ?? '',
        'guardianId' => $userRow['guardian_id'] ?? null,
        'avatarColor' => $userRow['avatar_color'] ?: $defaultColor,
        'initials' => $initials,
        'verified' => (bool)($userRow['verified'] ?? true),
        'requireGuardianFriendApproval' => (bool)($userRow['require_guardian_friend_approval'] ?? 1),
        'status' => $userRow['status'] ?: 'Active now',
        'createdAt' => $userRow['created_at'] ?? null,
    ];
}

function createUserSession(PDO $pdo, array $userRow): array {
    $rawToken = bin2hex(random_bytes(32)); // 256-bit cryptographically secure token
    $tokenHash = hash('sha256', $rawToken);
    $sessionId = 'sess_' . bin2hex(random_bytes(12));
    $ttl = getSessionTtlSeconds();
    $expiresTimestamp = time() + $ttl;

    $ipAddress = isset($_SERVER['REMOTE_ADDR']) ? substr((string)$_SERVER['REMOTE_ADDR'], 0, 45) : null;
    $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

    $stmt = $pdo->prepare("
        INSERT INTO `user_sessions` (`id`, `user_id`, `token_hash`, `role`, `expires_at`, `ip_address`, `user_agent`)
        VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), ?, ?)
    ");
    $stmt->execute([
        $sessionId,
        $userRow['id'],
        $tokenHash,
        $userRow['role'],
        $ttl,
        $ipAddress,
        $userAgent,
    ]);

    setSessionCookie($rawToken, $expiresTimestamp);

    return [
        'sessionId' => $sessionId,
        'expiresAt' => gmdate('c', $expiresTimestamp),
        'token' => isBearerAuthAllowed() ? $rawToken : null,
        'authMode' => isBearerAuthAllowed() ? 'cookie_and_bearer' : 'cookie_only',
    ];
}

function validateSessionToken(PDO $pdo, string $rawToken): array {
    if (!preg_match('/^[a-f0-9]{64}$/i', $rawToken)) {
        return [
            'ok' => false,
            'code' => 'INVALID_TOKEN',
            'message' => 'Invalid authentication token.',
        ];
    }

    $tokenHash = hash('sha256', $rawToken);

    $stmt = $pdo->prepare("
        SELECT
            s.id AS session_id,
            s.user_id,
            s.role AS session_role,
            s.expires_at,
            s.revoked_at,
            (s.expires_at <= NOW()) AS is_expired,
            u.id,
            u.role,
            u.name,
            u.email,
            u.username,
            u.phone,
            u.school,
            u.grade,
            u.family_code,
            u.guardian_id,
            u.avatar_color,
            u.initials,
            u.verified,
            u.require_guardian_friend_approval,
            u.status,
            u.account_status,
            u.deleted_at,
            u.created_at
        FROM `user_sessions` s
        INNER JOIN `users` u ON u.id = s.user_id
        WHERE s.token_hash = ?
        LIMIT 1
    ");
    $stmt->execute([$tokenHash]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return [
            'ok' => false,
            'code' => 'INVALID_TOKEN',
            'message' => 'Invalid authentication token.',
        ];
    }

    if ($row['revoked_at'] !== null) {
        return [
            'ok' => false,
            'code' => 'TOKEN_REVOKED',
            'message' => 'Session has been revoked. Please sign in again.',
        ];
    }

    if ((int)$row['is_expired'] === 1) {
        return [
            'ok' => false,
            'code' => 'TOKEN_EXPIRED',
            'message' => 'Session has expired. Please sign in again.',
        ];
    }

    if ($row['role'] !== $row['session_role']) {
        return [
            'ok' => false,
            'code' => 'SESSION_ROLE_MISMATCH',
            'message' => 'Session is no longer valid.',
        ];
    }

    if (!empty($row['deleted_at']) || (($row['account_status'] ?? 'active') !== 'active')) {
        return [
            'ok' => false,
            'code' => 'ACCOUNT_INACTIVE',
            'message' => 'Account is inactive or suspended.',
        ];
    }

    $touch = $pdo->prepare("UPDATE `user_sessions` SET `last_used_at` = NOW() WHERE `id` = ?");
    $touch->execute([$row['session_id']]);

    return [
        'ok' => true,
        'user' => $row,
    ];
}

function authenticateRequest(PDO $pdo): ?array {
    $cred = extractSessionCredential();
    if ($cred['token'] === null) {
        return null;
    }

    verifyCookieOriginDefense($cred['source']);
    $res = validateSessionToken($pdo, $cred['token']);
    return $res['ok'] ? $res['user'] : null;
}

function requireAuth(PDO $pdo): array {
    $cred = extractSessionCredential();

    if ($cred['source'] === 'none') {
        sendError('Authentication required.', 401, 'AUTH_REQUIRED');
    }

    if ($cred['source'] === 'bearer_disabled') {
        sendError('Bearer authentication is disabled.', 401, 'BEARER_DISABLED');
    }

    if ($cred['source'] === 'invalid_header' || $cred['token'] === null) {
        sendError('Invalid authorization header.', 401, 'INVALID_TOKEN');
    }

    verifyCookieOriginDefense($cred['source']);

    $res = validateSessionToken($pdo, $cred['token']);
    if (!$res['ok']) {
        if ($cred['source'] === 'cookie') {
            clearSessionCookie();
        }
        sendError($res['message'], 401, $res['code']);
    }

    return $res['user'];
}

function revokeCurrentSession(PDO $pdo): bool {
    $cred = extractSessionCredential();
    $revoked = false;

    if ($cred['token'] !== null && preg_match('/^[a-f0-9]{64}$/i', $cred['token'])) {
        $tokenHash = hash('sha256', $cred['token']);
        $stmt = $pdo->prepare("UPDATE `user_sessions` SET `revoked_at` = NOW() WHERE `token_hash` = ? AND `revoked_at` IS NULL");
        $stmt->execute([$tokenHash]);
        $revoked = $stmt->rowCount() > 0;
    }

    clearSessionCookie();
    return $revoked;
}
