<?php
// backend/api/update_profile.php - Allow authenticated user to update mutable profile fields safely
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $input = readJsonInput();

    $school = validateOptionalString($input, ['school'], 'School or club', 150, $authUser['school'] ?: 'SafeSphere Circle');
    $grade = validateOptionalString($input, ['grade'], 'Grade / age label', 50, $authUser['grade'] ?: 'Age 13');
    $status = validateOptionalString($input, ['status'], 'Status message', 80, $authUser['status'] ?: 'Active now');

    if ($school === '') {
        $school = 'SafeSphere Circle';
    }
    if ($status === '') {
        $status = 'Active now';
    }

    $stmt = $pdo->prepare("
        UPDATE `users`
        SET `school` = ?, `grade` = ?, `status` = ?
        WHERE `id` = ?
    ");
    $stmt->execute([$school, $grade, $status, $authUser['id']]);

    $uStmt = $pdo->prepare("SELECT * FROM `users` WHERE `id` = ? LIMIT 1");
    $uStmt->execute([$authUser['id']]);
    $updated = $uStmt->fetch(PDO::FETCH_ASSOC);

    sendSuccess('Profile updated successfully.', [
        'user' => formatAuthenticatedUser($updated),
    ]);
} catch (Throwable $e) {
    safeLogException('update_profile', $e);
    sendError('Failed to update profile.', 500, 'INTERNAL_ERROR');
}
