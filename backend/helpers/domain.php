<?php
// backend/helpers/domain.php - Shared helpers for notifications, file metadata, and audit logging

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

function createUserNotification(
    PDO $pdo,
    string $userId,
    ?string $actorUserId,
    string $type,
    string $title,
    ?string $body = null,
    ?string $refType = null,
    ?string $refId = null
): string {
    $id = 'notif_' . bin2hex(random_bytes(8));
    $allowedTypes = [
        'friend_request',
        'friend_accepted',
        'guardian_approval_required',
        'message',
        'safety_alert',
        'report_update',
        'sos',
        'guardian_alert',
        'screen_time',
        'file_share',
        'system',
    ];
    $safeType = in_array($type, $allowedTypes, true) ? $type : 'system';

    $stmt = $pdo->prepare("
        INSERT INTO `notifications`
        (`id`, `user_id`, `actor_user_id`, `type`, `title`, `body`, `reference_type`, `reference_id`, `is_read`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
    ");
    $stmt->execute([
        $id,
        $userId,
        $actorUserId,
        $safeType,
        substr($title, 0, 200),
        $body !== null ? substr($body, 0, 500) : null,
        $refType !== null ? substr($refType, 0, 40) : null,
        $refId !== null ? substr($refId, 0, 64) : null,
    ]);

    return $id;
}

function recordAuditLog(
    PDO $pdo,
    ?array $authUser,
    string $action,
    string $resourceType,
    ?string $resourceId = null,
    ?string $targetUserId = null,
    string $status = 'success',
    array $metadata = []
): void {
    try {
        $id = 'aud_' . bin2hex(random_bytes(8));
        $actorId = $authUser['id'] ?? null;
        $actorRole = $authUser['role'] ?? 'system';
        if (!in_array($actorRole, ['child', 'guardian', 'emergency', 'admin', 'system'], true)) {
            $actorRole = 'system';
        }
        $safeStatus = in_array($status, ['success', 'denied', 'error'], true) ? $status : 'success';
        $ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string)$_SERVER['REMOTE_ADDR'], 0, 45) : null;
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null;
        $metaJson = !empty($metadata) ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null;

        $stmt = $pdo->prepare("
            INSERT INTO `audit_logs`
            (`id`, `actor_user_id`, `actor_role`, `action`, `resource_type`, `resource_id`, `target_user_id`, `status`, `ip_address`, `user_agent`, `metadata_json`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $id,
            $actorId,
            $actorRole,
            substr($action, 0, 100),
            substr($resourceType, 0, 60),
            $resourceId !== null ? substr($resourceId, 0, 64) : null,
            $targetUserId !== null ? substr($targetUserId, 0, 64) : null,
            $safeStatus,
            $ip,
            $ua,
            $metaJson,
        ]);
    } catch (Throwable $e) {
        error_log('[SafeSphere][audit_log] ' . $e->getMessage());
    }
}

function recordFileMetadata(
    PDO $pdo,
    string $ownerId,
    string $name,
    string $sizeLabel,
    string $fileType,
    string $course,
    string $sourceContext,
    ?string $sourceReferenceId,
    string $visibility = 'shared_friends',
    ?string $granteeUserId = null,
    array $storageMeta = []
): string {
    $fileId = 'file_' . bin2hex(random_bytes(8));
    $safeType = in_array($fileType, ['pdf', 'ppt', 'image', 'doc', 'other'], true) ? $fileType : 'doc';
    $safeContext = in_array($sourceContext, ['post', 'chat', 'vault', 'profile'], true) ? $sourceContext : 'vault';
    $safeVisibility = in_array($visibility, ['private', 'shared_friends', 'circle'], true) ? $visibility : 'shared_friends';

    $storageKey = $storageMeta['storageKey'] ?? null;
    $storageDriver = (string)($storageMeta['storageDriver'] ?? 'local_private');
    $mimeType = $storageMeta['mimeType'] ?? null;
    $storedExtension = $storageMeta['storedExtension'] ?? null;
    $sizeBytes = max(0, (int)($storageMeta['sizeBytes'] ?? 0));
    $sha256 = $storageMeta['sha256Checksum'] ?? null;
    $scanStatus = (string)($storageMeta['scanStatus'] ?? 'not_scanned');
    if (!in_array($scanStatus, ['not_scanned', 'clean', 'quarantined', 'error'], true)) {
        $scanStatus = 'not_scanned';
    }
    $scanProvider = $storageMeta['scanProvider'] ?? null;
    $scannedAt = $storageMeta['scannedAt'] ?? null;

    $stmt = $pdo->prepare("
        INSERT INTO `file_metadata`
        (`id`, `owner_id`, `original_name`, `storage_key`, `storage_driver`, `mime_type`, `stored_extension`, `file_type`, `size_bytes`, `size_label`, `course`, `sha256_checksum`, `source_context`, `source_reference_id`, `visibility`, `status`, `scan_status`, `scan_provider`, `scanned_at`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)
    ");
    $stmt->execute([
        $fileId,
        $ownerId,
        substr($name, 0, 255),
        $storageKey !== null ? substr((string)$storageKey, 0, 255) : null,
        substr($storageDriver, 0, 32),
        $mimeType !== null ? substr((string)$mimeType, 0, 120) : null,
        $storedExtension !== null ? substr((string)$storedExtension, 0, 16) : null,
        $safeType,
        $sizeBytes,
        substr($sizeLabel, 0, 50),
        substr($course, 0, 100),
        $sha256 !== null ? substr((string)$sha256, 0, 64) : null,
        $safeContext,
        $sourceReferenceId,
        $safeVisibility,
        $scanStatus,
        $scanProvider !== null ? substr((string)$scanProvider, 0, 64) : null,
        $scannedAt,
    ]);

    $permStmt = $pdo->prepare("
        INSERT IGNORE INTO `file_access_permissions`
        (`id`, `file_id`, `grantee_user_id`, `grantee_role`, `permission`, `granted_by`)
        VALUES (?, ?, ?, NULL, 'manage', ?)
    ");
    $permStmt->execute(['fap_' . bin2hex(random_bytes(8)), $fileId, $ownerId, $ownerId]);

    if ($granteeUserId !== null && $granteeUserId !== '' && $granteeUserId !== $ownerId) {
        $peerStmt = $pdo->prepare("
            INSERT IGNORE INTO `file_access_permissions`
            (`id`, `file_id`, `grantee_user_id`, `grantee_role`, `permission`, `granted_by`)
            VALUES (?, ?, ?, NULL, 'view', ?)
        ");
        $peerStmt->execute(['fap_' . bin2hex(random_bytes(8)), $fileId, $granteeUserId, $ownerId]);
    } elseif ($safeVisibility === 'circle') {
        $circleStmt = $pdo->prepare("
            INSERT INTO `file_access_permissions`
            (`id`, `file_id`, `grantee_user_id`, `grantee_role`, `permission`, `granted_by`)
            VALUES (?, ?, NULL, 'child', 'view', ?)
        ");
        $circleStmt->execute(['fap_' . bin2hex(random_bytes(8)), $fileId, $ownerId]);
    }

    return $fileId;
}

function attachUploadedFileToContext(
    PDO $pdo,
    string $fileId,
    string $ownerId,
    string $sourceContext,
    string $sourceReferenceId,
    string $visibility = 'shared_friends',
    ?string $granteeUserId = null
): array {
    $sel = $pdo->prepare("SELECT * FROM `file_metadata` WHERE `id` = ? LIMIT 1 FOR UPDATE");
    $sel->execute([$fileId]);
    $fileRow = $sel->fetch(PDO::FETCH_ASSOC);

    if (!$fileRow || ($fileRow['status'] ?? '') !== 'active' || !empty($fileRow['deleted_at'])) {
        sendError('Attached file not found or unavailable.', 404, 'FILE_NOT_FOUND');
    }
    if (($fileRow['scan_status'] ?? 'not_scanned') === 'quarantined') {
        sendError('Attached file was quarantined by security checks.', 422, 'FILE_QUARANTINED');
    }
    assertResourceOwner((string)$fileRow['owner_id'], $ownerId, 'Forbidden: You can only attach files that you own.');

    $safeContext = in_array($sourceContext, ['post', 'chat', 'vault', 'profile'], true) ? $sourceContext : 'vault';
    $safeVis = in_array($visibility, ['private', 'shared_friends', 'circle'], true) ? $visibility : 'shared_friends';

    $pdo->prepare("
        UPDATE `file_metadata`
        SET `source_context` = ?, `source_reference_id` = ?, `visibility` = ?
        WHERE `id` = ?
    ")->execute([$safeContext, $sourceReferenceId, $safeVis, $fileId]);

    if ($granteeUserId !== null && $granteeUserId !== '' && $granteeUserId !== $ownerId) {
        $pdo->prepare("
            INSERT IGNORE INTO `file_access_permissions`
            (`id`, `file_id`, `grantee_user_id`, `grantee_role`, `permission`, `granted_by`)
            VALUES (?, ?, ?, NULL, 'view', ?)
        ")->execute(['fap_' . bin2hex(random_bytes(8)), $fileId, $granteeUserId, $ownerId]);
    } elseif ($safeVis === 'circle') {
        $chk = $pdo->prepare("
            SELECT 1 FROM `file_access_permissions`
            WHERE `file_id` = ? AND `grantee_user_id` IS NULL AND `grantee_role` = 'child' AND `revoked_at` IS NULL
            LIMIT 1
        ");
        $chk->execute([$fileId]);
        if (!$chk->fetchColumn()) {
            $pdo->prepare("
                INSERT INTO `file_access_permissions`
                (`id`, `file_id`, `grantee_user_id`, `grantee_role`, `permission`, `granted_by`)
                VALUES (?, ?, NULL, 'child', 'view', ?)
            ")->execute(['fap_' . bin2hex(random_bytes(8)), $fileId, $ownerId]);
        }
    }

    return $fileRow;
}

function doesChildRequireGuardianApproval(array $childUserRow): bool {
    return !empty($childUserRow['guardian_id']) && (int)($childUserRow['require_guardian_friend_approval'] ?? 1) === 1;
}

function formatFriendRowPayload(array $userRow): array {
    return [
        'id' => $userRow['id'],
        'name' => $userRow['name'],
        'username' => $userRow['username'] ?: $userRow['id'],
        'initials' => $userRow['initials'] ?: 'FR',
        'avatarColor' => $userRow['avatar_color'] ?: 'bg-indigo-600',
        'school' => $userRow['school'] ?: 'SafeSphere Circle',
        'grade' => $userRow['grade'] ?: 'Age 13',
        'verified' => (bool)($userRow['verified'] ?? true),
        'status' => $userRow['status'] ?: 'Active now',
    ];
}

function activateCanonicalFriendship(
    PDO $pdo,
    array $senderUser,
    array $receiverUser,
    string $initiatedByUserId,
    ?string $requestId = null
): void {
    $senderId = (string)$senderUser['id'];
    $recId = (string)$receiverUser['id'];

    if (strcmp($senderId, $recId) < 0) {
        $lowId = $senderId;
        $highId = $recId;
        $highUser = $receiverUser;
    } else {
        $lowId = $recId;
        $highId = $senderId;
        $highUser = $senderUser;
    }

    $canonicalCheck = $pdo->prepare("
        SELECT `id`, `status`
        FROM `friends`
        WHERE `user_low_id` = ? AND `user_high_id` = ?
        LIMIT 1
        FOR UPDATE
    ");
    $canonicalCheck->execute([$lowId, $highId]);
    $existing = $canonicalCheck->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        $fStmt = $pdo->prepare("
            INSERT INTO `friends`
            (`id`, `user1_id`, `user2_id`, `user2_name`, `user2_username`, `user2_initials`, `user2_color`, `user2_school`, `status`, `initiated_by`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?)
        ");
        $fStmt->execute([
            'fr_' . bin2hex(random_bytes(8)),
            $lowId,
            $highId,
            $highUser['name'] ?: 'Friend',
            $highUser['username'] ?: $highId,
            $highUser['initials'] ?: 'FR',
            $highUser['avatar_color'] ?: 'bg-indigo-600',
            $highUser['school'] ?: 'SafeSphere Circle',
            $initiatedByUserId,
        ]);
    } elseif (($existing['status'] ?? '') !== 'active') {
        $reactivate = $pdo->prepare("UPDATE `friends` SET `status` = 'active', `initiated_by` = ? WHERE `id` = ?");
        $reactivate->execute([$initiatedByUserId, $existing['id']]);
    }

    createUserNotification(
        $pdo,
        $recId,
        $senderId,
        'friend_accepted',
        "You connected with {$senderUser['name']}!",
        null,
        'friend_request',
        $requestId
    );
    createUserNotification(
        $pdo,
        $senderId,
        $recId,
        'friend_accepted',
        "{$receiverUser['name']} is now your friend on SafeSphere!",
        null,
        'friend_request',
        $requestId
    );
}

function computeCanonicalChatId(string $identA, string $identB): string {
    $pair = [strtolower(trim($identA)), strtolower(trim($identB))];
    sort($pair, SORT_STRING);
    return 'chat-' . $pair[0] . '-' . $pair[1];
}

function formatMessageDto(array $row, string $viewerUserId): array {
    $att = null;
    if (!empty($row['attachment_name'])) {
        $fileId = $row['attachment_file_id'] ?? null;
        $hasBinary = !empty($row['file_storage_key']) && ($row['file_status'] ?? 'active') === 'active';
        $att = [
            'fileId' => $fileId,
            'name' => $row['attachment_name'],
            'size' => $row['attachment_size'] ?? '1.0 MB',
            'type' => $row['attachment_type'] ?? 'doc',
            'course' => $row['attachment_course'] ?? 'Shared File',
            'mimeType' => $row['file_mime_type'] ?? null,
            'hasBinary' => $hasBinary,
            'scanStatus' => $row['file_scan_status'] ?? 'not_scanned',
        ];
    }

    $isYou = ((string)$row['sender_id'] === $viewerUserId);
    $status = (string)($row['delivery_status'] ?? 'sent');
    if ((bool)($row['is_read'] ?? false)) {
        $status = 'read';
    } elseif (!in_array($status, ['sent', 'delivered', 'read'], true)) {
        $status = 'sent';
    }

    return [
        'id' => (string)$row['id'],
        'clientMessageId' => $row['client_message_id'] ?? null,
        'chatId' => (string)$row['chat_id'],
        'author' => (string)$row['sender_name'],
        'text' => (string)$row['text'],
        'time' => (string)($row['time'] ?? date('h:i A', strtotime((string)($row['created_at'] ?? 'now')))),
        'createdAt' => $row['created_at'] ?? null,
        'isYou' => $isYou,
        'status' => $status,
        'attachment' => $att,
    ];
}

function resolveAuthorizedConversation(PDO $pdo, array $authUser, string $chatId, string $partnerId): array {
    $userId = (string)$authUser['id'];
    $myUsername = (string)($authUser['username'] ?: $userId);
    $partner = null;

    if ($partnerId !== '') {
        validateIdentifierId($partnerId, 'partnerId');
        if ($partnerId === $userId) {
            sendError('You cannot open a direct conversation with yourself.', 400, 'SELF_MESSAGE');
        }
        $pStmt = $pdo->prepare("
            SELECT `id`, `role`, `name`, `username`, `initials`, `avatar_color`, `school`, `grade`, `verified`, `status`, `account_status`, `deleted_at`
            FROM `users`
            WHERE `id` = ? AND `role` = 'child'
            LIMIT 1
        ");
        $pStmt->execute([$partnerId]);
        $partner = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$partner || !empty($partner['deleted_at']) || ($partner['account_status'] ?? 'active') !== 'active') {
            sendError('Recipient student account not found.', 404, 'RECEIVER_NOT_FOUND');
        }
        $expectedChatId = computeCanonicalChatId($myUsername, (string)$partner['username']);
        if ($chatId !== '' && strcasecmp($chatId, $expectedChatId) !== 0) {
            sendError('Forbidden: Invalid conversation membership.', 403, 'FORBIDDEN_CHAT_ACCESS');
        }
    } elseif ($chatId !== '') {
        // Resolve exclusively against conversations where caller is a participant or canonical active friend
        $mStmt = $pdo->prepare("
            SELECT CASE WHEN `sender_id` = ? THEN `receiver_id` ELSE `sender_id` END AS `partner_id`
            FROM `messages`
            WHERE LOWER(`chat_id`) = LOWER(?)
              AND `deleted_at` IS NULL
              AND (`sender_id` = ? OR `receiver_id` = ?)
            LIMIT 1
        ");
        $mStmt->execute([$userId, $chatId, $userId, $userId]);
        $foundPartnerId = (string)($mStmt->fetchColumn() ?: '');

        if ($foundPartnerId !== '') {
            $pStmt = $pdo->prepare("
                SELECT `id`, `role`, `name`, `username`, `initials`, `avatar_color`, `school`, `grade`, `verified`, `status`, `account_status`, `deleted_at`
                FROM `users`
                WHERE `id` = ? AND `role` = 'child'
                LIMIT 1
            ");
            $pStmt->execute([$foundPartnerId]);
            $partner = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } else {
            // Check canonical active friends even before the first message exists
            $fStmt = $pdo->prepare("
                SELECT u.`id`, u.`role`, u.`name`, u.`username`, u.`initials`, u.`avatar_color`, u.`school`, u.`grade`, u.`verified`, u.`status`, u.`account_status`, u.`deleted_at`
                FROM `friends` f
                INNER JOIN `users` u
                    ON u.`id` = CASE WHEN f.`user1_id` = ? THEN f.`user2_id` ELSE f.`user1_id` END
                WHERE f.`status` = 'active'
                  AND (f.`user1_id` = ? OR f.`user2_id` = ?)
                  AND u.`role` = 'child'
            ");
            $fStmt->execute([$userId, $userId, $userId]);
            foreach ($fStmt->fetchAll(PDO::FETCH_ASSOC) as $cand) {
                if (strcasecmp(computeCanonicalChatId($myUsername, (string)$cand['username']), $chatId) === 0) {
                    $partner = $cand;
                    break;
                }
            }
        }

        if (!$partner) {
            sendError('Forbidden: You are not a member of this conversation.', 403, 'FORBIDDEN_CHAT_ACCESS');
        }
        $expectedChatId = computeCanonicalChatId($myUsername, (string)$partner['username']);
    } else {
        sendError('Either chatId or partnerId is required.', 400, 'VALIDATION_ERROR');
    }

    assertUsersFriends($pdo, $userId, (string)$partner['id']);
    assertMessagingNotRestricted($pdo, $userId, (string)$partner['id']);

    return [
        'chatId' => $expectedChatId,
        'partner' => $partner,
    ];
}

function formatSafetyEventDto(array $e): array {
    $sigs = [];
    if (!empty($e['signals'])) {
        $decoded = json_decode((string)$e['signals'], true);
        $sigs = is_array($decoded) ? $decoded : [(string)$e['signals']];
    }
    $evRefs = [];
    if (!empty($e['evidence_references']) || !empty($e['evidenceReferences'])) {
        $rawRefs = $e['evidenceReferences'] ?? $e['evidence_references'];
        $decodedRefs = is_string($rawRefs) ? json_decode($rawRefs, true) : $rawRefs;
        $evRefs = is_array($decodedRefs) ? $decodedRefs : [];
    }

    return [
        'id' => (string)$e['id'],
        'childId' => $e['childId'] ?? $e['child_id'] ?? null,
        'childName' => $e['childName'] ?? $e['child_name'] ?? null,
        'type' => (string)$e['type'],
        'title' => (string)$e['title'],
        'category' => (string)$e['category'],
        'detail' => (string)$e['detail'],
        'timestamp' => !empty($e['time'])
            ? (string)$e['time']
            : (!empty($e['createdAt']) ? date('h:i A', strtotime((string)$e['createdAt'])) : 'Recently'),
        'createdAt' => $e['createdAt'] ?? $e['created_at'] ?? null,
        'updatedAt' => $e['updatedAt'] ?? $e['updated_at'] ?? null,
        'reviewedBy' => $e['reviewedBy'] ?? $e['reviewed_by'] ?? null,
        'assignedReviewer' => $e['assignedReviewer'] ?? $e['assigned_reviewer'] ?? null,
        'reviewedAt' => $e['reviewedAt'] ?? $e['reviewed_at'] ?? null,
        'resolvedAt' => $e['resolvedAt'] ?? $e['resolved_at'] ?? null,
        'severity' => (string)$e['severity'],
        'riskScore' => isset($e['riskScore']) ? (int)$e['riskScore'] : (int)($e['risk_score'] ?? 0),
        'riskBand' => (string)($e['riskBand'] ?? $e['risk_band'] ?? 'informational'),
        'confidenceScore' => isset($e['confidenceScore']) ? (float)$e['confidenceScore'] : (float)($e['confidence_score'] ?? 0.0),
        'status' => (string)$e['status'],
        'reviewWorkflowStatus' => (string)($e['reviewWorkflowStatus'] ?? $e['review_workflow_status'] ?? 'new'),
        'reviewNotes' => $e['reviewNotes'] ?? $e['review_notes'] ?? null,
        'resolution' => $e['resolution'] ?? null,
        'incidentCount' => isset($e['incidentCount']) ? (int)$e['incidentCount'] : (int)($e['incident_count'] ?? 1),
        'signals' => $sigs,
        'evidenceReferences' => $evRefs,
        'modelVersion' => $e['modelVersion'] ?? $e['model_version'] ?? null,
        'analysisVersion' => $e['analysisVersion'] ?? $e['analysis_version'] ?? null,
        'scoringVersion' => $e['scoringVersion'] ?? $e['scoring_version'] ?? '1.0',
        'recommendedAction' => ($e['recommendedAction'] ?? $e['recommended_action'] ?? '') ?: 'No action needed.',
        'relatedContactId' => $e['relatedContactId'] ?? $e['related_contact_id'] ?? null,
        'relatedContactName' => $e['relatedContactName'] ?? $e['related_contact_name'] ?? null,
        'sourceType' => $e['sourceType'] ?? $e['source_type'] ?? null,
        'sourceId' => $e['sourceId'] ?? $e['source_id'] ?? null,
        'reportStatus' => $e['reportStatus'] ?? $e['report_status'] ?? null,
        'reviewDecision' => $e['reviewDecision'] ?? $e['review_decision'] ?? null,
        'resolutionNotes' => $e['resolutionNotes'] ?? $e['resolution_notes'] ?? null,
    ];
}

function formatReportDto(array $r, string $viewerRole, array $viewerOwnedChildIds = []): array {
    $evidence = null;
    if (!empty($r['evidence_json'])) {
        $decoded = json_decode((string)$r['evidence_json'], true);
        if (is_array($decoded)) {
            $evidence = $decoded;
        }
    }

    $reporterId = (string)($r['reporter_id'] ?? '');
    $isLinkedChildReporter = ($viewerRole === 'guardian' && $reporterId !== '' && in_array($reporterId, $viewerOwnedChildIds, true));

    $dto = [
        'id' => (string)$r['id'],
        'targetType' => (string)($r['target_type'] ?? 'user'),
        'targetId' => $r['target_id'] ?? null,
        'reportedUserId' => $r['reported_user_id'] ?? null,
        'reportedUserName' => $r['reported_user_name'] ?? null,
        'category' => (string)$r['category'],
        'description' => $r['notes'] ?? null,
        'notes' => $r['notes'] ?? null,
        'evidence' => $evidence,
        'severity' => (string)$r['severity'],
        'status' => (string)$r['status'],
        'reviewDecision' => (string)($r['review_decision'] ?? 'none'),
        'resolutionNotes' => $r['resolution_notes'] ?? null,
        'safetyEventId' => $r['safety_event_id'] ?? null,
        'reviewedAt' => $r['reviewed_at'] ?? null,
        'createdAt' => $r['created_at'] ?? null,
    ];

    if ($viewerRole === 'guardian') {
        // Never expose third-party/external reporter identity unnecessarily
        $dto['reporterScope'] = $isLinkedChildReporter ? 'linked_child' : 'protected_member';
        $dto['reporterLabel'] = $isLinkedChildReporter ? 'Your linked child' : 'Protected SafeSphere member';
    }

    return $dto;
}

function validateEmergencyContactPhone(string $rawPhone): string {
    $clean = trim($rawPhone);
    $digits = preg_replace('/\D+/', '', $clean) ?: '';
    if (!preg_match('/^[0-9+\-\s().]{5,40}$/', $clean) || strlen($digits) < 7) {
        sendError('Please enter a valid emergency contact phone number (at least 7 digits).', 400, 'VALIDATION_ERROR');
    }
    return $clean;
}

function formatEmergencyContactDto(array $r): array {
    $priority = (int)($r['priorityOrder'] ?? $r['priority_order'] ?? 1);
    $verified = (bool)($r['verified'] ?? false);
    $verificationStatus = (string)($r['verificationStatus'] ?? $r['verification_status'] ?? ($verified ? 'verified' : 'unverified'));
    $preferredChannel = (string)($r['preferredChannel'] ?? $r['preferred_channel'] ?? 'in_app');
    if (!in_array($preferredChannel, ['in_app', 'sms', 'email', 'push'], true)) {
        $preferredChannel = 'in_app';
    }

    return [
        'id' => (string)$r['id'],
        'guardianId' => (string)($r['guardianId'] ?? $r['guardian_id'] ?? ''),
        'childId' => $r['childId'] ?? $r['child_id'] ?? null,
        'name' => (string)$r['name'],
        'relation' => (string)$r['relation'],
        'phone' => (string)$r['phone'],
        'email' => $r['email'] ?? null,
        'priorityOrder' => $priority,
        'notifyOnSos' => (bool)($r['notifyOnSos'] ?? $r['notify_on_sos'] ?? true),
        'preferredChannel' => $preferredChannel,
        'verified' => $verified,
        'verificationStatus' => $verificationStatus,
        'verifiedAt' => $r['verifiedAt'] ?? $r['verified_at'] ?? null,
        'isPrimary' => $priority === 1,
        'createdAt' => $r['createdAt'] ?? $r['created_at'] ?? null,
    ];
}

function formatSosDispatchLogDto(array $row): array {
    return [
        'id' => (string)$row['id'],
        'sosRequestId' => (string)$row['sos_request_id'],
        'recipientType' => (string)$row['recipient_type'],
        'recipientId' => $row['recipient_id'] ?? null,
        'recipientName' => (string)$row['recipient_name'],
        'recipientDestination' => $row['recipient_destination'] ?? null,
        'channel' => (string)$row['channel'],
        'provider' => (string)$row['provider'],
        'isSimulated' => (bool)$row['is_simulated'],
        'status' => (string)$row['status'],
        'attemptNumber' => (int)$row['attempt_number'],
        'providerMessageId' => $row['provider_message_id'] ?? null,
        'errorCode' => $row['error_code'] ?? null,
        'errorMessage' => $row['error_message'] ?? null,
        'dispatchedAt' => $row['dispatched_at'] ?? null,
        'createdAt' => $row['created_at'] ?? null,
    ];
}

function fetchSosDispatchLogs(PDO $pdo, array $sosIds): array {
    if (empty($sosIds)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($sosIds), '?'));
    $stmt = $pdo->prepare("
        SELECT *
        FROM `sos_dispatch_logs`
        WHERE `sos_request_id` IN ($placeholders)
        ORDER BY `created_at` ASC
    ");
    $stmt->execute($sosIds);
    $grouped = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $sid = (string)$row['sos_request_id'];
        $grouped[$sid][] = formatSosDispatchLogDto($row);
    }
    return $grouped;
}

function isSosStatusActive(string $status): bool {
    return in_array($status, ['created', 'dispatch_pending', 'dispatched', 'active', 'acknowledged'], true);
}

function formatSosRequestDto(array $row, array $dispatchLogs = []): array {
    $status = (string)($row['status'] ?? 'created');
    $sentAt = !empty($row['sentAt'])
        ? (string)$row['sentAt']
        : (!empty($row['triggeredAt']) ? date('h:i A', strtotime((string)$row['triggeredAt'])) : date('h:i A'));

    $simulatedCount = 0;
    $sentCount = 0;
    $failedCount = 0;
    foreach ($dispatchLogs as $l) {
        if (($l['status'] ?? '') === 'sent') {
            $sentCount++;
        } elseif (($l['status'] ?? '') === 'simulated') {
            $simulatedCount++;
        } elseif (($l['status'] ?? '') === 'failed') {
            $failedCount++;
        }
    }

    return [
        'id' => (string)$row['id'],
        'clientRequestId' => $row['clientRequestId'] ?? $row['client_request_id'] ?? null,
        'childId' => (string)($row['childId'] ?? $row['child_id'] ?? ''),
        'childName' => (string)($row['childName'] ?? $row['child_name'] ?? 'Child'),
        'guardianId' => $row['guardianId'] ?? $row['guardian_id'] ?? null,
        'status' => $status,
        'active' => isSosStatusActive($status),
        'locationShared' => (bool)($row['locationShared'] ?? $row['location_shared'] ?? false),
        'locationSummary' => $row['locationSummary'] ?? $row['location_summary'] ?? null,
        'note' => $row['note'] ?? null,
        'safetyEventId' => $row['safetyEventId'] ?? $row['safety_event_id'] ?? null,
        'dispatchAttempts' => (int)($row['dispatchAttempts'] ?? $row['dispatch_attempts'] ?? 0),
        'lastDispatchAt' => $row['lastDispatchAt'] ?? $row['last_dispatch_at'] ?? null,
        'sentAt' => $sentAt,
        'triggeredAt' => $row['triggeredAt'] ?? $row['triggered_at'] ?? null,
        'acknowledgedAt' => $row['acknowledgedAt'] ?? $row['acknowledged_at'] ?? null,
        'acknowledgedBy' => $row['acknowledgedBy'] ?? $row['acknowledged_by'] ?? null,
        'acknowledgedByName' => $row['acknowledgedByName'] ?? null,
        'resolvedAt' => $row['resolvedAt'] ?? $row['resolved_at'] ?? null,
        'resolvedBy' => $row['resolvedBy'] ?? $row['resolved_by'] ?? null,
        'resolvedByName' => $row['resolvedByName'] ?? null,
        'dispatchLogs' => $dispatchLogs,
        'deliverySummary' => [
            'sentCount' => $sentCount,
            'simulatedCount' => $simulatedCount,
            'failedCount' => $failedCount,
            'totalAttempts' => count($dispatchLogs),
        ],
    ];
}


