<?php
// backend/api/get_friend_requests.php - Fetch incoming, outgoing, awaiting-guardian, and declined requests
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child', 'guardian']);

    $requestedChildId = isset($_GET['child_id']) ? trim((string)$_GET['child_id']) : '';
    if ($requestedChildId === '' && isset($_GET['user_id'])) {
        $requestedChildId = trim((string)$_GET['user_id']);
    }
    $requestedUsername = isset($_GET['username']) ? trim((string)$_GET['username']) : '';
    $requestedGuardianId = isset($_GET['guardian_id']) ? trim((string)$_GET['guardian_id']) : '';

    $targetIds = [];

    if ($authUser['role'] === 'child') {
        if ($requestedChildId !== '' && $requestedChildId !== $authUser['id']) {
            sendError('Forbidden: Children cannot access another child\'s friend requests.', 403, 'FORBIDDEN_CHILD_ACCESS');
        }
        if ($requestedUsername !== '' && strcasecmp($requestedUsername, (string)$authUser['username']) !== 0) {
            sendError('Forbidden: Children cannot access another child\'s friend requests.', 403, 'FORBIDDEN_CHILD_ACCESS');
        }
        if ($requestedGuardianId !== '') {
            sendError('Forbidden: Child accounts cannot query guardian approval queues.', 403, 'FORBIDDEN_ROLE');
        }
        $targetIds = [$authUser['id']];
    } else {
        if ($requestedChildId !== '') {
            validateIdentifierId($requestedChildId, 'child_id');
            assertGuardianOwnsChild($pdo, $authUser['id'], $requestedChildId);
            $targetIds = [$requestedChildId];
        } else {
            $targetIds = getGuardianLinkedChildIds($pdo, $authUser['id']);
        }
    }

    if (empty($targetIds)) {
        sendSuccess('Friend requests retrieved.', [
            'incoming' => [],
            'childPending' => [],
            'parentPending' => [],
            'awaitingGuardian' => [],
            'sent' => [],
            'declined' => [],
        ]);
    }

    $placeholders = implode(',', array_fill(0, count($targetIds), '?'));

    // 1. Incoming & Awaiting Guardian requests where target child is receiver
    $inStmt = $pdo->prepare("
        SELECT
            fr.`id`,
            fr.`sender_id` AS `senderId`,
            COALESCE(s.`name`, fr.`sender_name`) AS `senderName`,
            COALESCE(s.`username`, fr.`sender_username`) AS `senderUsername`,
            COALESCE(s.`initials`, fr.`sender_initials`) AS `senderInitials`,
            COALESCE(s.`avatar_color`, fr.`sender_color`) AS `senderColor`,
            COALESCE(s.`school`, fr.`sender_school`) AS `senderSchool`,
            COALESCE(s.`grade`, 'Age 13') AS `senderGrade`,
            COALESCE(s.`verified`, 1) AS `senderVerified`,
            fr.`receiver_id` AS `receiverId`,
            COALESCE(r.`name`, fr.`receiver_username`) AS `receiverName`,
            COALESCE(r.`username`, fr.`receiver_username`) AS `receiverUsername`,
            r.`guardian_id` AS `receiverGuardianId`,
            COALESCE(r.`require_guardian_friend_approval`, 1) AS `receiverRequiresGuardian`,
            fr.`note`,
            fr.`parent_approved` AS `parentApproved`,
            fr.`status`,
            fr.`child_responded_at` AS `childRespondedAt`,
            fr.`guardian_responded_at` AS `guardianRespondedAt`,
            fr.`created_at` AS `createdAt`
        FROM `friend_requests` fr
        LEFT JOIN `users` s ON s.`id` = fr.`sender_id`
        LEFT JOIN `users` r ON r.`id` = fr.`receiver_id`
        WHERE fr.`receiver_id` IN ($placeholders)
          AND fr.`status` IN ('pending_child', 'pending', 'accepted_pending_guardian', 'pending_parent')
        ORDER BY fr.`created_at` DESC
    ");
    $inStmt->execute($targetIds);
    $allIncoming = $inStmt->fetchAll(PDO::FETCH_ASSOC);

    $childPending = [];
    $awaitingGuardian = [];
    $parentPending = [];

    foreach ($allIncoming as $req) {
        $recNeedsGuardian = !empty($req['receiverGuardianId']) && ((int)$req['receiverRequiresGuardian'] === 1);
        $formatted = [
            'id' => $req['id'],
            'senderId' => $req['senderId'],
            'name' => $req['senderName'],
            'username' => $req['senderUsername'],
            'initials' => $req['senderInitials'] ?: 'ST',
            'avatarColor' => $req['senderColor'] ?: 'bg-indigo-600',
            'school' => $req['senderSchool'] ?: 'SafeSphere Circle',
            'grade' => $req['senderGrade'] ?: 'Age 13',
            'receiverId' => $req['receiverId'],
            'receiverName' => $req['receiverName'],
            'receiverUsername' => $req['receiverUsername'],
            'childId' => $req['receiverId'],
            'childName' => $req['receiverName'],
            'note' => $req['note'],
            'parentApproved' => (int)$req['parentApproved'] === 1,
            'requiresGuardianApproval' => $recNeedsGuardian,
            'status' => $req['status'],
            'verified' => (bool)$req['senderVerified'],
            'mutual' => 0,
            'direction' => 'incoming',
            'childRespondedAt' => $req['childRespondedAt'],
            'guardianRespondedAt' => $req['guardianRespondedAt'],
            'createdAt' => $req['createdAt'],
        ];

        if ($req['status'] === 'accepted_pending_guardian' || $req['status'] === 'pending_parent') {
            $awaitingGuardian[] = $formatted;
            if ($authUser['role'] === 'guardian') {
                $parentPending[] = $formatted;
            }
        } else {
            // pending_child or pending -> child makes initial Accept/Decline choice first
            $childPending[] = $formatted;
        }
    }

    // 2. Outgoing open requests sent by target children
    $sentStmt = $pdo->prepare("
        SELECT
            fr.`id`,
            fr.`sender_id` AS `senderId`,
            fr.`receiver_id` AS `receiverId`,
            COALESCE(r.`name`, fr.`receiver_username`) AS `receiverName`,
            COALESCE(r.`username`, fr.`receiver_username`) AS `receiverUsername`,
            COALESCE(r.`initials`, 'ST') AS `receiverInitials`,
            COALESCE(r.`avatar_color`, 'bg-indigo-600') AS `receiverColor`,
            COALESCE(r.`school`, 'SafeSphere Circle') AS `receiverSchool`,
            COALESCE(r.`grade`, 'Age 13') AS `receiverGrade`,
            COALESCE(r.`verified`, 1) AS `receiverVerified`,
            r.`guardian_id` AS `receiverGuardianId`,
            COALESCE(r.`require_guardian_friend_approval`, 1) AS `receiverRequiresGuardian`,
            fr.`note`,
            fr.`status`,
            fr.`parent_approved` AS `parentApproved`,
            fr.`child_responded_at` AS `childRespondedAt`,
            fr.`created_at` AS `createdAt`
        FROM `friend_requests` fr
        LEFT JOIN `users` r ON r.`id` = fr.`receiver_id`
        WHERE fr.`sender_id` IN ($placeholders)
          AND fr.`status` IN ('pending_child', 'pending', 'accepted_pending_guardian', 'pending_parent')
        ORDER BY fr.`created_at` DESC
    ");
    $sentStmt->execute($targetIds);
    $sentRows = $sentStmt->fetchAll(PDO::FETCH_ASSOC);

    $sent = [];
    foreach ($sentRows as $sRow) {
        $recNeedsGuardian = !empty($sRow['receiverGuardianId']) && ((int)$sRow['receiverRequiresGuardian'] === 1);
        $sent[] = [
            'id' => $sRow['id'],
            'senderId' => $sRow['senderId'],
            'receiverId' => $sRow['receiverId'],
            'name' => $sRow['receiverName'],
            'username' => $sRow['receiverUsername'],
            'receiverName' => $sRow['receiverName'],
            'receiverUsername' => $sRow['receiverUsername'],
            'initials' => $sRow['receiverInitials'] ?: 'ST',
            'avatarColor' => $sRow['receiverColor'] ?: 'bg-indigo-600',
            'school' => $sRow['receiverSchool'] ?: 'SafeSphere Circle',
            'grade' => $sRow['receiverGrade'] ?: 'Age 13',
            'note' => $sRow['note'],
            'status' => $sRow['status'],
            'parentApproved' => (int)$sRow['parentApproved'] === 1,
            'requiresGuardianApproval' => $recNeedsGuardian,
            'verified' => (bool)$sRow['receiverVerified'],
            'mutual' => 0,
            'direction' => 'outgoing',
            'childRespondedAt' => $sRow['childRespondedAt'],
            'createdAt' => $sRow['createdAt'],
        ];
    }

    // 3. Declined / guardian-rejected requests (excluding pairs currently active friends or with an active open request)
    $decStmt = $pdo->prepare("
        SELECT
            fr.`id`,
            fr.`sender_id` AS `senderId`,
            COALESCE(s.`name`, fr.`sender_name`) AS `senderName`,
            COALESCE(s.`username`, fr.`sender_username`) AS `senderUsername`,
            COALESCE(s.`initials`, fr.`sender_initials`) AS `senderInitials`,
            COALESCE(s.`avatar_color`, fr.`sender_color`) AS `senderColor`,
            COALESCE(s.`school`, fr.`sender_school`) AS `senderSchool`,
            fr.`receiver_id` AS `receiverId`,
            COALESCE(r.`name`, fr.`receiver_username`) AS `receiverName`,
            COALESCE(r.`username`, fr.`receiver_username`) AS `receiverUsername`,
            COALESCE(r.`initials`, 'ST') AS `receiverInitials`,
            COALESCE(r.`avatar_color`, 'bg-indigo-600') AS `receiverColor`,
            COALESCE(r.`school`, 'SafeSphere Circle') AS `receiverSchool`,
            fr.`note`,
            fr.`status`,
            fr.`child_responded_at` AS `childRespondedAt`,
            fr.`guardian_responded_at` AS `guardianRespondedAt`,
            fr.`updated_at` AS `updatedAt`
        FROM `friend_requests` fr
        LEFT JOIN `users` s ON s.`id` = fr.`sender_id`
        LEFT JOIN `users` r ON r.`id` = fr.`receiver_id`
        WHERE (
            fr.`receiver_id` IN ($placeholders)
            OR (? = 'child' AND fr.`sender_id` IN ($placeholders))
        )
          AND fr.`status` IN ('declined', 'rejected_by_parent')
          AND NOT EXISTS (
              SELECT 1 FROM `friends` f
              WHERE f.`status` = 'active'
                AND f.`user_low_id` = LEAST(fr.`sender_id`, fr.`receiver_id`)
                AND f.`user_high_id` = GREATEST(fr.`sender_id`, fr.`receiver_id`)
          )
          AND NOT EXISTS (
              SELECT 1 FROM `friend_requests` active_fr
              WHERE active_fr.`active_pair_key` = CONCAT(LEAST(fr.`sender_id`, fr.`receiver_id`), ':', GREATEST(fr.`sender_id`, fr.`receiver_id`))
          )
        ORDER BY fr.`updated_at` DESC
        LIMIT 30
    ");
    $decStmt->execute(array_merge($targetIds, [$authUser['role']], $targetIds));
    $decRows = $decStmt->fetchAll(PDO::FETCH_ASSOC);

    $declined = [];
    foreach ($decRows as $dRow) {
        $isIncomingToTarget = in_array($dRow['receiverId'], $targetIds, true);
        $declined[] = [
            'id' => $dRow['id'],
            'senderId' => $dRow['senderId'],
            'receiverId' => $dRow['receiverId'],
            'name' => $isIncomingToTarget ? $dRow['senderName'] : $dRow['receiverName'],
            'username' => $isIncomingToTarget ? $dRow['senderUsername'] : $dRow['receiverUsername'],
            'initials' => ($isIncomingToTarget ? $dRow['senderInitials'] : $dRow['receiverInitials']) ?: 'ST',
            'avatarColor' => ($isIncomingToTarget ? $dRow['senderColor'] : $dRow['receiverColor']) ?: 'bg-indigo-600',
            'school' => ($isIncomingToTarget ? $dRow['senderSchool'] : $dRow['receiverSchool']) ?: 'SafeSphere Circle',
            'childId' => $dRow['receiverId'],
            'childName' => $dRow['receiverName'],
            'note' => $dRow['note'],
            'status' => $dRow['status'],
            'parentApproved' => false,
            'verified' => true,
            'mutual' => 0,
            'direction' => $isIncomingToTarget ? 'incoming' : 'outgoing',
            'childRespondedAt' => $dRow['childRespondedAt'],
            'guardianRespondedAt' => $dRow['guardianRespondedAt'],
            'createdAt' => $dRow['updatedAt'],
        ];
    }

    sendSuccess('Friend requests retrieved.', [
        'incoming' => $childPending,
        'childPending' => $childPending,
        'parentPending' => $authUser['role'] === 'guardian' ? $parentPending : [],
        'awaitingGuardian' => $awaitingGuardian,
        'sent' => $sent,
        'declined' => $declined,
    ]);
} catch (Throwable $e) {
    safeLogException('get_friend_requests', $e);
    sendError('Failed to fetch friend requests.', 500, 'INTERNAL_ERROR');
}
