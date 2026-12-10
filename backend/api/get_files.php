<?php
// backend/api/get_files.php - Fetch authorized file metadata accessible to authenticated child
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $userId = $authUser['id'];

    $stmt = $pdo->prepare("
        SELECT
            fm.`id`,
            fm.`owner_id` AS `ownerId`,
            fm.`original_name` AS `name`,
            COALESCE(fm.`size_label`, '1.0 MB') AS `size`,
            fm.`size_bytes` AS `sizeBytes`,
            fm.`mime_type` AS `mimeType`,
            fm.`storage_key` AS `storageKey`,
            fm.`scan_status` AS `scanStatus`,
            fm.`scan_provider` AS `scanProvider`,
            fm.`file_type` AS `type`,
            COALESCE(fm.`course`, 'General Study') AS `course`,
            fm.`visibility`,
            fm.`source_context` AS `sourceContext`,
            COALESCE(u.`name`, 'Student') AS `uploader`,
            fm.`created_at` AS `createdAt`
        FROM `file_metadata` fm
        LEFT JOIN `users` u ON u.`id` = fm.`owner_id`
        WHERE fm.`status` = 'active'
          AND fm.`deleted_at` IS NULL
          AND NOT EXISTS (
              SELECT 1
              FROM `user_blocks` b
              WHERE b.`status` = 'active'
                AND ((b.`blocker_id` = ? AND b.`blocked_user_id` = fm.`owner_id`)
                 OR (b.`blocker_id` = fm.`owner_id` AND b.`blocked_user_id` = ?))
          )
          AND (
              fm.`owner_id` = ?
              OR fm.`visibility` = 'circle'
              OR EXISTS (
                  SELECT 1
                  FROM `file_access_permissions` fap
                  WHERE fap.`file_id` = fm.`id`
                    AND fap.`revoked_at` IS NULL
                    AND (fap.`expires_at` IS NULL OR fap.`expires_at` > NOW())
                    AND (fap.`grantee_user_id` = ? OR fap.`grantee_role` = 'child')
              )
          )
        ORDER BY fm.`created_at` DESC
        LIMIT 100
    ");
    $stmt->execute([$userId, $userId, $userId, $userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $files = [];
    foreach ($rows as $r) {
        $ts = strtotime((string)$r['createdAt']);
        $diff = time() - $ts;
        if ($diff < 60) {
            $timeAgo = 'Just now';
        } elseif ($diff < 3600) {
            $timeAgo = floor($diff / 60) . 'm ago';
        } elseif ($diff < 86400) {
            $timeAgo = floor($diff / 3600) . 'h ago';
        } else {
            $timeAgo = date('M j', $ts);
        }

        $hasBinary = !empty($r['storageKey']);
        $files[] = [
            'id' => $r['id'],
            'ownerId' => $r['ownerId'],
            'isOwner' => $r['ownerId'] === $userId,
            'name' => $r['name'],
            'size' => $r['size'],
            'sizeBytes' => (int)($r['sizeBytes'] ?? 0),
            'mimeType' => $r['mimeType'] ?? null,
            'type' => $r['type'],
            'uploader' => $r['ownerId'] === $userId ? 'You' : $r['uploader'],
            'time' => $timeAgo,
            'course' => $r['course'],
            'visibility' => $r['visibility'],
            'sourceContext' => $r['sourceContext'],
            'hasBinary' => $hasBinary,
            'scanStatus' => $r['scanStatus'] ?? 'not_scanned',
            'scanConfigured' => !empty($r['scanProvider']),
            'downloadUrl' => $hasBinary ? "/api/download_file.php?id={$r['id']}" : null,
        ];
    }

    sendSuccess('Files retrieved.', [
        'files' => $files,
    ]);
} catch (Throwable $e) {
    safeLogException('get_files', $e);
    sendError('Failed to fetch shared files.', 500, 'INTERNAL_ERROR');
}
