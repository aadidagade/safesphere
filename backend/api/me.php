<?php
// backend/api/me.php - Return authoritative authenticated user from server session
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);

    sendSuccess('Authenticated session retrieved.', [
        'user' => formatAuthenticatedUser($authUser),
        'session' => [
            'id' => $authUser['session_id'],
            'expiresAt' => $authUser['expires_at'],
        ],
    ]);
} catch (Throwable $e) {
    safeLogException('me', $e);
    sendError('Failed to verify session.', 500, 'INTERNAL_ERROR');
}
