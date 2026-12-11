<?php
// backend/helpers/safety/ContextBuilderService.php - Bounded, authorized, data-minimized context retrieval

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Builds an authorized, strictly bounded conversation window for future server-side analysis.
 *
 * Privacy guarantees:
 * - Never exposes full conversation transcripts to guardians or safety_events.
 * - Caps retrieved window size and excerpt lengths strictly (data minimization).
 * - Redacts obvious direct contact artifacts (emails, 10+ digit phone strings) in context snippets.
 */
class ContextBuilderService
{
    private const MAX_WINDOW_LIMIT = 10;
    private const MAX_EXCERPT_CHARS = 200;

    private function minimizeExcerpt(string $rawText): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $rawText) ?: '');
        $clean = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[redacted-email]', $clean) ?: $clean;
        $clean = preg_replace('/\b(?:\d{4}[\s-]?){3}\d{4}\b/', '[redacted-financial]', $clean) ?: $clean;
        $clean = preg_replace('/\b\d{10,15}\b/', '[redacted-digits]', $clean) ?: $clean;
        $clean = preg_replace('/\b(?:\+?\d{1,3}[\s.-]+)?(?:\(?\d{3}\)?[\s.-]+)\d{3}[\s.-]+\d{4}\b/', '[redacted-phone]', $clean) ?: $clean;
        $clean = preg_replace('/\b\d{1,5}\s+[A-Za-z0-9.\s]{2,35}\s+(?:street|st|road|rd|avenue|ave|lane|ln|drive|dr|boulevard|blvd|apt|apartment)\b/i', '[redacted-address]', $clean) ?: $clean;
        $clean = preg_replace('/-?\d{1,2}\.\d{4,},\s*-?\d{1,3}\.\d{4,}/', '[redacted-location]', $clean) ?: $clean;
        $clean = preg_replace('/\b(my\s+password\s+is\s+|password\s*[:=]\s*|otp\s+(?:is\s+)?|verification\s+code\s+(?:is\s+)?|pin\s+(?:is\s+)?)\S+/i', '$1[redacted-secret]', $clean) ?: $clean;
        if (function_exists('mb_strlen') && mb_strlen($clean, 'UTF-8') > self::MAX_EXCERPT_CHARS) {
            return mb_substr($clean, 0, self::MAX_EXCERPT_CHARS, 'UTF-8') . '…';
        }
        if (strlen($clean) > self::MAX_EXCERPT_CHARS) {
            return substr($clean, 0, self::MAX_EXCERPT_CHARS) . '...';
        }
        return $clean;
    }

    public function pseudonymizeParticipant(string $chatId, string $userId, string $prefix = 'p_user'): string
    {
        $digest = substr(hash('sha256', "safesphere-ctx|{$chatId}|{$userId}"), 0, 10);
        return "{$prefix}_{$digest}";
    }

    /**
     * Compute multi-message contextual conversation indicators across the bounded window.
     * Non-diagnostic context signals only; unusual language or age differences never establish wrongdoing.
     *
     * @param array<int, array<string, mixed>> $contextWindow
     * @return array<string, mixed>
     */
    public function computeContextualIndicators(array $contextWindow): array
    {
        $peerStreak = 0;
        $maxPeerStreak = 0;
        $sawRefusal = false;
        $pressureAfterRefusal = false;
        $secrecyCount = 0;
        $isolationCount = 0;
        $boundaryCount = 0;
        $threatCoercionCount = 0;
        $cueTimeline = [];

        $refusalPatterns = ['stop texting', 'leave me alone', 'dont want to', "don't want to", 'please stop', 'not comfortable', 'uncomfortable', 'no thanks stop'];
        $secrecyPatterns = ['keep this secret', 'dont tell', "don't tell", "shouldn't tell your parents", 'shouldnt tell your parents', 'keep everything between us', 'delete this chat', 'our secret', 'hide this'];
        $isolationPatterns = ['only i understand', 'nobody else cares', 'snapchat', 'telegram', 'whatsapp', 'discord', 'move to another app', 'other messaging app', 'somewhere more private', 'dont tell your parents', "don't tell your parents"];
        $boundaryPatterns = ['[redacted-email]', '[redacted-phone]', '[redacted-digits]', '[redacted-address]', 'home address', 'send photo', 'send pic'];
        $threatPatterns = ['or else', 'expose you', 'hurt you', 'share your', 'share the secrets', 'you have to', 'if you tell', 'if you refuse'];

        foreach ($contextWindow as $item) {
            $dir = (string)($item['direction'] ?? 'peer_to_child');
            $txt = strtolower((string)($item['excerpt'] ?? ''));

            if ($dir === 'peer_to_child') {
                $peerStreak++;
                $maxPeerStreak = max($maxPeerStreak, $peerStreak);
                if ($sawRefusal) {
                    $pressureAfterRefusal = true;
                }
            } else {
                $peerStreak = 0;
                foreach ($refusalPatterns as $rp) {
                    if ($txt !== '' && str_contains($txt, $rp)) {
                        $sawRefusal = true;
                        break;
                    }
                }
            }

            $msgCues = 0;
            foreach ($secrecyPatterns as $sp) {
                if ($txt !== '' && str_contains($txt, $sp)) {
                    $secrecyCount++;
                    $msgCues++;
                    break;
                }
            }
            foreach ($isolationPatterns as $ip) {
                if ($txt !== '' && str_contains($txt, $ip)) {
                    $isolationCount++;
                    $msgCues++;
                    break;
                }
            }
            foreach ($boundaryPatterns as $bp) {
                if ($txt !== '' && str_contains($txt, $bp)) {
                    $boundaryCount++;
                    $msgCues++;
                    break;
                }
            }
            foreach ($threatPatterns as $tp) {
                if ($txt !== '' && str_contains($txt, $tp)) {
                    $threatCoercionCount++;
                    $msgCues++;
                    break;
                }
            }
            $cueTimeline[] = $msgCues;
        }

        $totalMsgs = count($cueTimeline);
        $totalCueMsgs = count(array_filter($cueTimeline, static fn (int $c): bool => $c > 0));
        $escalationProgression = 'none';
        if ($totalCueMsgs === 1 && !$pressureAfterRefusal && $maxPeerStreak < 3) {
            $escalationProgression = 'isolated_cue';
        } elseif ($totalMsgs >= 3 && $totalCueMsgs >= 2) {
            $mid = (int)floor($totalMsgs / 2);
            $earlySum = array_sum(array_slice($cueTimeline, 0, $mid));
            $lateSum = array_sum(array_slice($cueTimeline, $mid));
            if ($earlySum === 0 && $lateSum >= 2) {
                $escalationProgression = 'sudden_shift';
            } elseif ($lateSum > $earlySum) {
                $escalationProgression = 'gradual_escalation';
            } else {
                $escalationProgression = 'repeated_pattern';
            }
        } elseif ($pressureAfterRefusal || $maxPeerStreak >= 3) {
            $escalationProgression = 'repeated_pattern';
        }

        $patternHint = 'benign_normal';
        if ($escalationProgression === 'gradual_escalation' || $escalationProgression === 'sudden_shift') {
            $patternHint = 'escalating_conversation';
        } elseif ($totalCueMsgs >= 2 || $pressureAfterRefusal || $maxPeerStreak >= 3) {
            $patternHint = 'repeated_pattern';
        } elseif ($totalCueMsgs === 1) {
            $patternHint = 'isolated_ambiguous';
        }

        return [
            'repeatedUnwantedContact' => ($maxPeerStreak >= 3),
            'maxUnansweredPeerStreak' => $maxPeerStreak,
            'refusalThenPressure' => $pressureAfterRefusal,
            'repeatedSecrecyRequests' => $secrecyCount,
            'isolationAttempts' => $isolationCount,
            'repeatedBoundaryViolations' => $boundaryCount,
            'threateningOrCoercivePatterns' => $threatCoercionCount,
            'escalationProgression' => $escalationProgression,
            'patternClassificationHint' => $patternHint,
        ];
    }

    /**
     * Retrieve bounded authorized context for a persisted direct message.
     *
     * @return array<string, mixed>
     */
    public function buildMessageAnalysisRequest(
        PDO $pdo,
        string $messageId,
        string $childId,
        string $purpose = 'message_safety',
        ?int $windowLimit = null,
        ?array $configOverride = null
    ): array {
        $runtime = SafetyRuleEngine::getRuntimeConfig($configOverride);
        $limit = max(1, min(self::MAX_WINDOW_LIMIT, $windowLimit ?? (int)$runtime['contextLimit']));

        $msgStmt = $pdo->prepare("
            SELECT `id`, `seq`, `chat_id`, `sender_id`, `receiver_id`, `text`,
                   `attachment_file_id`, `attachment_type`, `is_read`, `created_at`
            FROM `messages`
            WHERE `id` = ? AND `deleted_at` IS NULL
            LIMIT 1
        ");
        $msgStmt->execute([$messageId]);
        $target = $msgStmt->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            throw new RuntimeException('Target message not found for safety context construction.');
        }

        $senderId = (string)$target['sender_id'];
        $receiverId = (string)$target['receiver_id'];
        if ($childId !== $senderId && $childId !== $receiverId) {
            throw new RuntimeException('Unauthorized child scope for target message context.');
        }

        $peerId = ($childId === $senderId) ? $receiverId : $senderId;
        $chatId = (string)$target['chat_id'];
        $targetSeq = (int)$target['seq'];

        // Strictly bounded conversation window up to target message sequence
        $winStmt = $pdo->prepare("
            SELECT `id`, `seq`, `sender_id`, `text`, `attachment_type`, `attachment_file_id`, `created_at`
            FROM `messages`
            WHERE `chat_id` = ?
              AND `deleted_at` IS NULL
              AND `seq` <= ?
            ORDER BY `seq` DESC
            LIMIT {$limit}
        ");
        $winStmt->execute([$chatId, $targetSeq]);
        $recentDesc = $winStmt->fetchAll(PDO::FETCH_ASSOC);
        $recentAsc = array_reverse($recentDesc);

        $childPseudo = $this->pseudonymizeParticipant($chatId, $childId, 'p_child');
        $peerPseudo = $this->pseudonymizeParticipant($chatId, $peerId, 'p_peer');

        $contextWindow = [];
        $attachmentCount = 0;
        $lateNightCount = 0;
        foreach ($recentAsc as $row) {
            $hasAtt = !empty($row['attachment_type']) || !empty($row['attachment_file_id']);
            if ($hasAtt) {
                $attachmentCount++;
            }
            $hourUtc = (int)gmdate('G', strtotime((string)$row['created_at']));
            if ($hourUtc >= 22 || $hourUtc < 6) {
                $lateNightCount++;
            }

            $rowSenderId = (string)$row['sender_id'];
            $isChildSender = ($rowSenderId === $childId);
            $contextWindow[] = [
                'messageId' => (string)$row['id'],
                'seq' => (int)$row['seq'],
                'participantRole' => ($rowSenderId === $senderId) ? 'sender' : 'recipient',
                'direction' => $isChildSender ? 'child_to_peer' : 'peer_to_child',
                'senderPseudoId' => $isChildSender ? $childPseudo : $peerPseudo,
                'recipientPseudoId' => $isChildSender ? $peerPseudo : $childPseudo,
                'isTarget' => ((string)$row['id'] === $messageId),
                'excerpt' => $this->minimizeExcerpt((string)($row['text'] ?? '')),
                'hasAttachment' => $hasAtt,
                'attachmentType' => $row['attachment_type'] ?? null,
                'timestamp' => (string)$row['created_at'],
            ];
        }

        // Metadata for sender and recipient (zero credentials/emails/phones exposed)
        $uStmt = $pdo->prepare("
            SELECT `id`, `role`, `grade`, `guardian_id`, `require_guardian_friend_approval`, `account_status`
            FROM `users`
            WHERE `id` IN (?, ?)
        ");
        $uStmt->execute([$senderId, $receiverId]);
        $usersMeta = [];
        foreach ($uStmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $usersMeta[(string)$u['id']] = [
                'userId' => (string)$u['id'],
                'role' => (string)$u['role'],
                'grade' => (string)($u['grade'] ?? ''),
                'hasGuardian' => !empty($u['guardian_id']),
                'requiresGuardianApproval' => (bool)$u['require_guardian_friend_approval'],
                'accountStatus' => (string)($u['account_status'] ?? 'active'),
            ];
        }

        // Repeated interaction patterns (high-level counts only)
        $cntStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM `messages`
            WHERE `chat_id` = ?
              AND `deleted_at` IS NULL
              AND `created_at` >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
        ");
        $cntStmt->execute([$chatId]);
        $recent24hCount = (int)$cntStmt->fetchColumn();

        // Prior authorized safety events involving either peer for this child (metadata/categories only)
        $evStmt = $pdo->prepare("
            SELECT `id`, `type`, `category`, `severity`, `status`, `created_at`
            FROM `safety_events`
            WHERE `child_id` = ?
              AND `deleted_at` IS NULL
              AND (`related_contact_id` = ? OR `related_contact_id` IS NULL)
            ORDER BY `created_at` DESC
            LIMIT 5
        ");
        $evStmt->execute([$childId, $peerId]);
        $priorEvents = array_map(static fn (array $ev): array => [
            'eventId' => (string)$ev['id'],
            'type' => (string)$ev['type'],
            'category' => (string)$ev['category'],
            'severity' => (string)$ev['severity'],
            'status' => (string)$ev['status'],
            'createdAt' => (string)$ev['created_at'],
        ], $evStmt->fetchAll(PDO::FETCH_ASSOC));

        $policy = (new SafetyRuleEngine())->getApplicablePolicy($pdo, $configOverride);
        $contextualIndicators = $this->computeContextualIndicators($contextWindow);
        $allowedMessageIds = array_values(array_unique(array_merge(
            [$messageId],
            array_map(static fn (array $item): string => (string)$item['messageId'], $contextWindow)
        )));

        $senderPseudo = ($senderId === $childId) ? $childPseudo : $peerPseudo;
        $recipientPseudo = ($receiverId === $childId) ? $childPseudo : $peerPseudo;

        return [
            'messageRef' => [
                'messageId' => $messageId,
                'seq' => $targetSeq,
                'direction' => ($senderId === $childId) ? 'child_to_peer' : 'peer_to_child',
                'senderPseudoId' => $senderPseudo,
                'recipientPseudoId' => $recipientPseudo,
                'excerpt' => $this->minimizeExcerpt((string)($target['text'] ?? '')),
                'hasAttachment' => !empty($target['attachment_type']) || !empty($target['attachment_file_id']),
                'attachmentType' => $target['attachment_type'] ?? null,
                'createdAt' => (string)$target['created_at'],
            ],
            'conversationRef' => [
                'chatId' => $chatId,
                'childId' => $childId,
                'peerId' => $peerId,
                'childPseudoId' => $childPseudo,
                'peerPseudoId' => $peerPseudo,
            ],
            'contextWindow' => $contextWindow,
            'contextualIndicators' => $contextualIndicators,
            'allowedMessageIds' => $allowedMessageIds,
            'senderMeta' => $usersMeta[$senderId] ?? ['userId' => $senderId, 'role' => 'child'],
            'recipientMeta' => $usersMeta[$receiverId] ?? ['userId' => $receiverId, 'role' => 'child'],
            'interactionPatterns' => [
                'windowCount' => count($contextWindow),
                'recent24hCount' => $recent24hCount,
                'attachmentsInWindow' => $attachmentCount,
                'lateNightMessagesInWindow' => $lateNightCount,
            ],
            'priorSafetyEvents' => $priorEvents,
            'applicablePolicy' => $policy,
            'analysisPurpose' => $purpose,
        ];
    }
}
