<?php
// backend/config/cors.php - Trusted-origin CORS & security headers (no wildcard CORS)

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

function getAllowedCorsOrigins(): array {
    $raw = envValue('CORS_ALLOWED_ORIGINS', 'http://localhost:3000,http://127.0.0.1:3000,http://localhost');
    if ($raw === null || trim($raw) === '') {
        return [];
    }

    $origins = [];
    foreach (explode(',', $raw) as $part) {
        $normalized = rtrim(trim($part), '/');
        // Never accept wildcard '*' so credentialed origins stay strictly bounded
        if ($normalized !== '' && $normalized !== '*') {
            $origins[] = $normalized;
        }
    }

    return array_values(array_unique($origins));
}

function isTrustedOrigin(?string $origin): bool {
    if ($origin === null || trim($origin) === '') {
        return false;
    }

    $normalized = rtrim(trim($origin), '/');
    foreach (getAllowedCorsOrigins() as $allowed) {
        if (strcasecmp($normalized, $allowed) === 0) {
            return true;
        }
    }

    return false;
}

function applyCorsAndSecurityHeaders(): void {
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    header('Content-Type: application/json; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');

    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if ($isHttps || envValue('APP_ENV', 'development') === 'production') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    $origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string)$_SERVER['HTTP_ORIGIN']) : '';
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if ($origin !== '') {
        if (isTrustedOrigin($origin)) {
            header('Access-Control-Allow-Origin: ' . rtrim($origin, '/'));
            header('Vary: Origin');
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        } elseif ($method === 'OPTIONS') {
            sendError('Origin is not permitted by CORS policy.', 403, 'CORS_FORBIDDEN');
        }
    }

    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit();
    }
}
