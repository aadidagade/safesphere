<?php
// backend/api/logout.php - Revoke active session token & clear HTTP-only cookie
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $revoked = revokeCurrentSession($pdo);

    sendSuccess('Signed out successfully.', [
        'revoked' => $revoked,
    ]);
} catch (Throwable $e) {
    clearSessionCookie();
    safeLogException('logout', $e);
    sendError('Failed to sign out cleanly.', 500, 'INTERNAL_ERROR');
}
