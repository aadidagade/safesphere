<?php
// backend/helpers/safety/CyberbullyingHarassmentAnalyzer.php - Contextual cyberbullying, harassment & threat analyzer

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Contextual analyzer for cyberbullying, harassment, threats, and coordinated multi-user abuse.
 *
 * Safeguards:
 * - Distinguishes friendly teasing, mutual banter, and one-time disagreements from sustained bullying.
 * - Never classifies solely from isolated profanity or single keywords.
 * - Never infers multi-user coordination from ordinary conversations.
 * - Provides supportive, non-shaming guidance for children and privacy-preserving summaries for guardians.
 */
class CyberbullyingHarassmentAnalyzer
{
    public const INDICATOR_DEFINITIONS = [
        'REPEATED_INSULTS' => [
            'label' => 'Repeated insults',
            'category' => 'CYBERBULLYING',
            'patterns' => ['you are stupid', 'youre stupid', "you're stupid", 'worthless', 'loser', 'ugly', 'pathetic', 'idiot', 'freak'],
        ],
        'TARGETED_HUMILIATION' => [
            'label' => 'Targeted humiliation',
            'category' => 'CYBERBULLYING',
            'patterns' => ['everyone laughs at you', 'embarrassing', 'humiliate you', 'laughing stock', 'nobody likes you', 'group likes you'],
        ],
        'THREATS' => [
            'label' => 'Threats',
            'category' => 'THREATS',
            'patterns' => ['beat you up', 'hurt you', 'come after you', 'wait till school', 'watch your back', 'make you pay', 'know where your house', 'know where you live', 'show up outside', 'you will be sorry', 'regret it', 'accidents happen', 'careful walking home'],
        ],
        'INTIMIDATION' => [
            'label' => 'Intimidation',
            'category' => 'HARASSMENT',
            'patterns' => ['you better watch out', 'dont even try', "don't even try", 'do what i say or', 'you should be scared'],
        ],
        'EXCLUSION_COORDINATED_HARASSMENT' => [
            'label' => 'Exclusion and coordinated harassment',
            'category' => 'CYBERBULLYING',
            'patterns' => ['none of us want you', 'we all hate you', 'everyone blocked you', 'stay out of our group', 'stop joining our conversations', 'not welcome here', 'nobody talks to you', 'we told everyone'],
        ],
        'REPEATED_UNWANTED_MESSAGING' => [
            'label' => 'Repeated unwanted messaging',
            'category' => 'HARASSMENT',
            'patterns' => [], // Evaluated structurally via streak / refusal-then-pressure
        ],
        'IMPERSONATION_HARASSMENT' => [
            'label' => 'Impersonation-related harassment',
            'category' => 'IMPERSONATION',
            'patterns' => ['fake account of you', 'pretending to be you', 'made a profile with your name', 'impersonating you'],
        ],
        'NON_CONSENSUAL_SHARING_THREAT' => [
            'label' => 'Non-consensual sharing threat',
            'category' => 'EXTORTION',
            'patterns' => ['post your private photo', 'send your pics to everyone', 'share your photos', 'leak your pictures', 'post this screenshot of you'],
        ],
        'BLACKMAIL' => [
            'label' => 'Blackmail',
            'category' => 'EXTORTION',
            'patterns' => ['pay me or i will', 'do this or i leak', 'blackmail', 'send money or i tell'],
        ],
        'SELF_HARM_ENCOURAGEMENT' => [
            'label' => 'Encouragement of self-harm',
            'category' => 'SELF_HARM_CONCERN',
            'patterns' => ['go hurt yourself', 'kill yourself', 'kys', 'you should disappear', 'end your life', 'nobody would miss you'],
        ],
    ];

    private const PLAYFUL_MARKERS = ['haha', 'hehe', 'lol', 'lmao', 'jk', 'just kidding', 'joking', '😂', '😄', '😜', 'bro'];
    private const DISTRESS_MARKERS = ['stop', 'leave me alone', 'please stop', 'not funny', 'hurt my feelings', 'uncomfortable', 'leave me'];

    /**
     * Evaluate a Phase 14 context request for cyberbullying, harassment, threats, and multi-user coordination.
     *
     * @param array<string, mixed> $contextRequest
     * @return array<string, mixed>
     */
    public function analyzeContext(array $contextRequest, ?PDO $pdo = null): array
    {
        $window = (array)($contextRequest['contextWindow'] ?? []);
        $contextual = (array)($contextRequest['contextualIndicators'] ?? []);
        $childId = (string)($contextRequest['conversationRef']['childId'] ?? '');
        $peerId = (string)($contextRequest['conversationRef']['peerId'] ?? '');

        $matchedIndicators = [];
        $supportingRefs = [];
        $peerHostileMsgCount = 0;
        $playfulMsgCount = 0;
        $childPlayfulCount = 0;
        $childDistressCount = 0;

        foreach ($window as $item) {
            if (!is_array($item)) {
                continue;
            }
            $txt = strtolower((string)($item['excerpt'] ?? ''));
            $dir = (string)($item['direction'] ?? 'peer_to_child');
            $msgId = (string)($item['messageId'] ?? '');

            $hasPlayful = false;
            foreach (self::PLAYFUL_MARKERS as $pm) {
                if ($txt !== '' && str_contains($txt, $pm)) {
                    $hasPlayful = true;
                    break;
                }
            }
            if ($hasPlayful) {
                $playfulMsgCount++;
                if ($dir === 'child_to_peer') {
                    $childPlayfulCount++;
                }
            }

            if ($dir === 'child_to_peer') {
                foreach (self::DISTRESS_MARKERS as $dm) {
                    if ($txt !== '' && str_contains($txt, $dm)) {
                        $childDistressCount++;
                        break;
                    }
                }
            }

            $msgMatched = false;
            foreach (self::INDICATOR_DEFINITIONS as $indKey => $def) {
                foreach ($def['patterns'] as $pat) {
                    if ($txt !== '' && str_contains($txt, $pat)) {
                        $matchedIndicators[$indKey] = $def['label'];
                        $msgMatched = true;
                        if ($msgId !== '') {
                            $supportingRefs[] = $msgId;
                        }
                        break;
                    }
                }
            }
            if ($msgMatched && $dir === 'peer_to_child') {
                $peerHostileMsgCount++;
            }
        }

        if (!empty($contextual['repeatedUnwantedContact']) || !empty($contextual['refusalThenPressure'])) {
            $matchedIndicators['REPEATED_UNWANTED_MESSAGING'] = self::INDICATOR_DEFINITIONS['REPEATED_UNWANTED_MESSAGING']['label'];
        }

        $coordination = ($pdo !== null && $childId !== '')
            ? $this->detectCoordinatedHarassment($pdo, $childId, $peerId)
            : ['coordinatedHarassmentDetected' => false, 'distinctAccountCount' => 0, 'reason' => 'NO_DB_SCOPE'];

        if (!empty($coordination['coordinatedHarassmentDetected'])) {
            $matchedIndicators['EXCLUSION_COORDINATED_HARASSMENT'] = self::INDICATOR_DEFINITIONS['EXCLUSION_COORDINATED_HARASSMENT']['label'];
        }

        $supportingRefs = array_values(array_unique($supportingRefs));
        $hasSevereThreatOrSelfHarm = isset($matchedIndicators['SELF_HARM_ENCOURAGEMENT'])
            || isset($matchedIndicators['THREATS'])
            || isset($matchedIndicators['BLACKMAIL'])
            || isset($matchedIndicators['NON_CONSENSUAL_SHARING_THREAT']);

        $isMutualBanter = ($playfulMsgCount >= 2 && $childPlayfulCount >= 1 && $childDistressCount === 0 && !$hasSevereThreatOrSelfHarm && empty($contextual['refusalThenPressure']));

        $patternType = 'benign_normal';
        $suggestedCategory = 'NONE';
        $suggestedSeverity = 'NONE';
        $explanation = 'No sustained bullying, harassment, or threats detected.';

        if ($isMutualBanter) {
            $patternType = empty($matchedIndicators) ? 'friendly_teasing' : 'mutual_banter';
            $suggestedCategory = 'NONE';
            $suggestedSeverity = 'NONE';
            $matchedIndicators = [];
            $supportingRefs = [];
            $explanation = 'Mutual playful banter observed without distress, threats, or persistent unwanted pressure.';
        } elseif (isset($matchedIndicators['SELF_HARM_ENCOURAGEMENT'])) {
            $patternType = 'threatening_language';
            $suggestedCategory = 'SELF_HARM_CONCERN';
            $suggestedSeverity = 'CRITICAL';
            $explanation = 'Potential self-harm encouragement indicator detected; urgent guardian human review recommended.';
        } elseif (isset($matchedIndicators['BLACKMAIL']) || isset($matchedIndicators['NON_CONSENSUAL_SHARING_THREAT'])) {
            $patternType = 'threatening_language';
            $suggestedCategory = 'EXTORTION';
            $suggestedSeverity = 'CRITICAL';
            $explanation = 'Potential blackmail or non-consensual sharing threat indicator detected; urgent guardian review recommended.';
        } elseif (isset($matchedIndicators['THREATS']) || isset($matchedIndicators['INTIMIDATION'])) {
            $patternType = 'threatening_language';
            $suggestedCategory = 'THREATS';
            $suggestedSeverity = 'HIGH';
            $explanation = 'Potential threatening or intimidating language detected across conversation context.';
        } elseif (!empty($coordination['coordinatedHarassmentDetected'])) {
            $patternType = 'coordinated_harassment';
            $suggestedCategory = 'CYBERBULLYING';
            $suggestedSeverity = 'HIGH';
            $explanation = 'Potential repeated or coordinated harassment indicators observed across interactions.';
        } elseif ($peerHostileMsgCount >= 2 || ($peerHostileMsgCount >= 1 && ($childDistressCount >= 1 || !empty($contextual['refusalThenPressure'])))) {
            $patternType = 'repeated_targeted_bullying';
            $suggestedCategory = isset($matchedIndicators['IMPERSONATION_HARASSMENT']) ? 'IMPERSONATION' : 'CYBERBULLYING';
            $suggestedSeverity = ($peerHostileMsgCount >= 3 || !empty($contextual['refusalThenPressure'])) ? 'HIGH' : 'MEDIUM';
            $explanation = 'Repeated hostile or demeaning messages directed toward child across conversation window.';
        } elseif (isset($matchedIndicators['REPEATED_UNWANTED_MESSAGING'])) {
            $patternType = 'persistent_unwanted_contact';
            $suggestedCategory = 'HARASSMENT';
            $suggestedSeverity = !empty($contextual['refusalThenPressure']) ? 'HIGH' : 'MEDIUM';
            $explanation = 'Persistent unwanted messaging pattern detected in conversation window.';
        } elseif ($peerHostileMsgCount === 1 && count($matchedIndicators) === 1 && $childDistressCount === 0) {
            // One-time isolated disagreement or single keyword: never escalate as sustained bullying
            $patternType = 'one_time_disagreement';
            $suggestedCategory = 'OTHER_SAFETY_CONCERN';
            $suggestedSeverity = 'LOW';
            $explanation = 'Single isolated conflict message without sustained bullying or threats.';
        }

        return [
            'patternType' => $patternType,
            'matchedIndicators' => $matchedIndicators,
            'supportingMessageReferences' => $supportingRefs,
            'coordination' => $coordination,
            'suggestedCategory' => $suggestedCategory,
            'suggestedSeverity' => $suggestedSeverity,
            'explanation' => $explanation,
            'childSupportGuidance' => self::getChildSupportGuidance(),
            'blamesChild' => false,
        ];
    }

    /**
     * Detect repeated coordinated harassment from >= 2 distinct peer accounts targeting the child.
     * Ordinary multi-friend chats without prior hostile signals/reports are never flagged as coordinated.
     *
     * @return array<string, mixed>
     */
    public function detectCoordinatedHarassment(PDO $pdo, string $childId, string $currentPeerId = ''): array
    {
        if ($childId === '') {
            return ['coordinatedHarassmentDetected' => false, 'distinctAccountCount' => 0];
        }

        try {
            // Check distinct peer accounts with recent escalated/medium+ harassment/bullying/threat findings or safety reports against child
            $stmt = $pdo->prepare("
                SELECT COUNT(DISTINCT m.`sender_id`) AS `distinct_peers`
                FROM `safety_analysis_results` r
                INNER JOIN `messages` m ON m.`id` = r.`content_id`
                WHERE r.`child_id` = ?
                  AND r.`content_type` = 'message'
                  AND r.`deleted_at` IS NULL
                  AND r.`risk_detected` = 1
                  AND r.`severity` IN ('medium', 'high', 'critical')
                  AND r.`risk_category` IN ('CYBERBULLYING', 'HARASSMENT', 'THREATS', 'EXTORTION', 'IMPERSONATION', 'cyberbullying', 'harassment', 'threats')
                  AND r.`created_at` >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                  AND m.`sender_id` <> ?
            ");
            $stmt->execute([$childId, $childId]);
            $flaggedPeers = (int)$stmt->fetchColumn();

            $detected = ($flaggedPeers >= 2);
            return [
                'coordinatedHarassmentDetected' => $detected,
                'distinctAccountCount' => $flaggedPeers,
                'reason' => $detected ? 'MULTI_ACCOUNT_HOSTILE_CORROBORATION' : 'BELOW_COORDINATION_THRESHOLD',
            ];
        } catch (Throwable $e) {
            return ['coordinatedHarassmentDetected' => false, 'distinctAccountCount' => 0, 'reason' => 'UNAVAILABLE'];
        }
    }

    /**
     * Supportive, non-blaming guidance for children experiencing harassment or bullying.
     *
     * @return array<int, string>
     */
    public static function getChildSupportGuidance(): array
    {
        return [
            'You can ask someone to stop if their messages bother you.',
            'You can block the person anytime using the chat safety menu.',
            'You can report the conversation so SafeSphere can help.',
            'You can ask a trusted adult, parent, or school counselor for help — it is never your fault.',
        ];
    }
}
