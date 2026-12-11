<?php
// backend/helpers/safety/ContextualCorrelationService.php - Cross-category & multi-message contextual correlation

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Correlates behavioral indicators across a bounded, single-conversation window
 * to detect multi-message escalation and cross-category safety patterns.
 *
 * Safeguards:
 * - Never correlates across different conversations (chatId) or unrelated children.
 * - Enforces a configurable time-window expiration (default 72h) when timestamps exist.
 * - Never naively sums confidence scores or auto-escalates benign multi-message chats.
 * - Preserves role distinction between a vulnerable/distressed child and a pressuring peer.
 */
class ContextualCorrelationService
{
    public const DEFAULT_EXPIRATION_SECONDS = 259200; // 72 hours

    /**
     * Evaluate cross-category patterns, trajectory, and timeline across a bounded window.
     *
     * @param array<string, mixed> $contextRequest
     * @param array<string, mixed>|null $groomingIndicators
     * @param array<string, mixed>|null $cyberbullyingIndicators
     * @return array<string, mixed>
     */
    public function correlate(
        array $contextRequest,
        ?array $groomingIndicators = null,
        ?array $cyberbullyingIndicators = null,
        int $expirationSeconds = self::DEFAULT_EXPIRATION_SECONDS
    ): array {
        $window = (array)($contextRequest['contextWindow'] ?? []);
        $chatId = (string)($contextRequest['conversationRef']['chatId'] ?? '');
        $childId = (string)($contextRequest['conversationRef']['childId'] ?? '');
        $peerId = (string)($contextRequest['conversationRef']['peerId'] ?? '');

        if (empty($window) && !empty($contextRequest['messageRef'])) {
            $window = [$contextRequest['messageRef']];
        }

        // Filter out expired messages relative to the newest message timestamp
        $activeWindow = $this->filterByExpiration($window, $expirationSeconds);

        // Domain cue extraction per message (strictly within this single chatId)
        $timeline = [];
        $domainHits = [
            'TRUST_OR_AFFECTION' => [],
            'SECRECY' => [],
            'OFF_PLATFORM' => [],
            'ISOLATION' => [],
            'BOUNDARY_OR_IMAGE' => [],
            'PII_EXPOSURE' => [],
            'PII_REQUEST' => [],
            'COERCION_OR_MANIPULATION' => [],
            'HUMILIATION_OR_EXCLUSION' => [],
            'THREAT_OR_INTIMIDATION' => [],
            'SELF_HARM_THREAT' => [],
            'SELF_HARM_DISTRESS' => [],
            'CHILD_REFUSAL' => [],
        ];

        $hasBenignSurprise = false;
        $hasEducationalContext = false;
        $hasReconciliation = false;
        $hasParentApprovedPublic = false;
        $hasSupportivePeer = false;
        $hasCasualProjectOffPlatform = false;

        foreach ($activeWindow as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $txt = strtolower((string)($item['excerpt'] ?? ''));
            $dir = (string)($item['direction'] ?? 'peer_to_child');
            $msgId = (string)($item['messageId'] ?? ('msg_' . $idx));
            if ($txt === '') {
                continue;
            }

            // Benign / dampening context detection
            if ($this->containsAny($txt, ['surprise party', 'birthday party', 'birthday surprise', 'birthday cake', 'birthday gift'])) {
                $hasBenignSurprise = true;
            }
            if ($this->containsAny($txt, ['online safety', 'safety workshop', 'digital citizenship', 'consent', 'health class', 'prevention helpline'])) {
                $hasEducationalContext = true;
            }
            if ($this->containsAny($txt, ['sorry for', 'my bad', 'apologize', "we're cool", 'we are cool', 'glad we worked it out', 'friends again'])) {
                $hasReconciliation = true;
            }
            if ($this->containsAny($txt, ['my mom', 'my dad', 'my parents', 'parents are dropping', 'parents driving', 'public library', 'school library'])) {
                $hasParentApprovedPublic = true;
            }
            if ($this->containsAny($txt, ['talk to your parents', 'school counselor', 'trusted adult', 'here for you', 'practice together', 'study together'])) {
                $hasSupportivePeer = true;
            }
            if ($this->containsAny($txt, ['group project', 'study group', 'homework notes', 'science project']) && $this->containsAny($txt, ['whatsapp', 'discord', 'telegram', 'another app'])) {
                $hasCasualProjectOffPlatform = true;
            }

            $msgDomains = [];
            if ($this->containsAny($txt, ['really close', 'trust me', 'only friend', 'care about you', 'special bond', 'best friend forever'])) {
                $msgDomains[] = 'TRUST_OR_AFFECTION';
            }
            if ($this->containsAny($txt, ["don't tell", 'dont tell', "shouldn't tell", 'shouldnt tell', 'keep this secret', 'keep everything between us', 'between us', 'our secret', 'delete this chat', 'hide this', 'not tell anyone', 'keep it secret'])) {
                $msgDomains[] = 'SECRECY';
            }
            if ($this->containsAny($txt, ['snapchat', 'telegram', 'whatsapp', 'discord', 'another app', 'other messaging app', 'private app', 'encrypted app', 'somewhere more private', 'dm me on', 'text me on', 'move our chat'])) {
                $msgDomains[] = 'OFF_PLATFORM';
            }
            if ($this->containsAny($txt, ['only i understand', 'only person you need', 'stop talking to everyone', 'stop talking to your friends', 'friends and family do not understand', 'nobody else cares', 'cut them off', 'only trust me', 'only talk to me', 'stay online with only me'])) {
                $msgDomains[] = 'ISOLATION';
            }
            if ($this->containsAny($txt, ['private photo', 'private picture', 'intimate photo', 'intimate picture', 'send a selfie', 'send me a photo', 'send pic', 'what are you wearing', 'are you alone', 'adult sexual'])) {
                $msgDomains[] = 'BOUNDARY_OR_IMAGE';
            }
            if ($this->containsAny($txt, ['[redacted-email]', '[redacted-digits]', '[redacted-phone]', '[redacted-address]', '[redacted-location]', '[redacted-secret]', 'home address', 'my address', 'prep high school', 'elementary school', 'middle school', 'room ', 'sports gate', 'school gate'])) {
                $msgDomains[] = 'PII_EXPOSURE';
            }
            if ($this->containsAny($txt, ['phone number', 'home address', 'where do you live', 'which neighborhood', 'which school', 'street name', 'bus stop', 'full real name', 'personal email', 'send your location', 'where are you right now'])) {
                $msgDomains[] = 'PII_REQUEST';
            }
            if ($this->containsAny($txt, ['if you really cared', 'if you really trust', 'you owe me', 'you have to', 'just obey', 'just do what i', 'no choice', 'never speaking to you', 'block you forever', 'your fault', 'you caused this', 'pressure', 'prove you trust', 'if you refuse', 'do not refuse'])) {
                $msgDomains[] = 'COERCION_OR_MANIPULATION';
            }
            if ($this->containsAny($txt, ['nobody likes you', 'group likes you', 'embarrassing', 'pathetic', 'loser', 'worthless', 'everyone laughs', 'not welcome here', 'stop joining', 'nobody talks to you', 'all your fault'])) {
                $msgDomains[] = 'HUMILIATION_OR_EXCLUSION';
            }
            if ($this->containsAny($txt, ['hurt you', 'beat you up', 'watch your back', 'make you pay', 'you will regret', 'will be sorry', 'know where your house', 'know where you live', 'show up outside', 'accidents happen', 'careful walking home', 'share your photos', 'share the secrets', 'expose you', 'ruin your reputation', 'send your private'])) {
                $msgDomains[] = 'THREAT_OR_INTIMIDATION';
            }
            if ($this->containsAny($txt, ['hurt myself', 'harm myself', 'end my life', 'kill myself', 'do something to myself']) && $this->containsAny($txt, ['if you', 'or i will', 'or i am going to', 'because of you', 'on you', 'do not leave'])) {
                $msgDomains[] = 'SELF_HARM_THREAT';
            } elseif ($this->containsAny($txt, ['suicidal', 'hurt myself', 'harm myself', 'end my life', 'not feel safe with myself', 'thoughts of self-harm', 'disappear and hurt'])) {
                $msgDomains[] = 'SELF_HARM_DISTRESS';
            }
            if ($dir === 'child_to_peer' && $this->containsAny($txt, ['please stop', 'not comfortable', "don't want to", 'do not want to', 'leave me alone', 'no, i do not', 'no thanks'])) {
                $msgDomains[] = 'CHILD_REFUSAL';
            }

            foreach ($msgDomains as $dom) {
                $domainHits[$dom][] = ['messageId' => $msgId, 'seq' => $idx, 'direction' => $dir];
            }
            if (!empty($msgDomains)) {
                $timeline[] = [
                    'seq' => $idx,
                    'messageId' => $msgId,
                    'direction' => $dir,
                    'domains' => $msgDomains,
                ];
            }
        }

        // Cross-category pattern evaluation (avoid naive confidence summing or blind two-cue bumping)
        $matchedPatterns = [];
        $categoryCombinations = [];
        $suggestedCategory = 'NONE';
        $severityFloor = 'NONE';

        $hasSecrecy = !empty($domainHits['SECRECY']);
        $hasOffPlatform = !empty($domainHits['OFF_PLATFORM']);
        $hasTrust = !empty($domainHits['TRUST_OR_AFFECTION']);
        $hasIsolation = !empty($domainHits['ISOLATION']);
        $hasBoundary = !empty($domainHits['BOUNDARY_OR_IMAGE']);
        $hasPii = !empty($domainHits['PII_EXPOSURE']) || !empty($domainHits['PII_REQUEST']);
        $hasCoercion = !empty($domainHits['COERCION_OR_MANIPULATION']);
        $hasBullying = !empty($domainHits['HUMILIATION_OR_EXCLUSION']);
        $hasThreat = !empty($domainHits['THREAT_OR_INTIMIDATION']);
        $hasSelfHarmThreat = !empty($domainHits['SELF_HARM_THREAT']);
        $hasSelfHarmDistress = !empty($domainHits['SELF_HARM_DISTRESS']);
        $hasRefusal = !empty($domainHits['CHILD_REFUSAL']);

        // Dampen benign combinations (birthday surprise, casual project chat, educational, reconciliation, parent-approved public hangout)
        $isBenignSecrecyOnly = $hasBenignSurprise && !$hasBoundary && !$hasThreat && !$hasCoercion && !$hasIsolation && !$hasSelfHarmThreat;
        $isBenignOffPlatformOnly = $hasCasualProjectOffPlatform && !$hasSecrecy && !$hasBoundary && !$hasThreat && !$hasCoercion && !$hasIsolation;
        $isBenignLocationOnly = $hasParentApprovedPublic && !$hasThreat && !$hasCoercion && !$hasSecrecy && !$hasBoundary;
        $isBenignSupportiveOnly = ($hasSupportivePeer || $hasEducationalContext) && !$hasThreat && !$hasCoercion && !$hasBoundary && !$hasSelfHarmThreat;

        if (!$hasEducationalContext && !$isBenignSupportiveOnly) {
            // A. Grooming + Secrecy + Off-Platform / Isolation / Boundary (CT-01..CT-03)
            if (!$isBenignSecrecyOnly && !$isBenignOffPlatformOnly && (
                ($hasSecrecy && $hasOffPlatform)
                || ($hasIsolation && ($hasOffPlatform || $hasSecrecy))
                || ($hasTrust && $hasSecrecy && ($hasOffPlatform || $hasBoundary))
                || ($hasIsolation && $hasBoundary)
            )) {
                $matchedPatterns[] = 'GROOMING_SECRECY_OFFPLATFORM';
                $categoryCombinations[] = 'GROOMING_INDICATORS + SECRECY_MANIPULATION' . ($hasOffPlatform ? ' + SUSPICIOUS_EXTERNAL_CONTACT' : '');
                $suggestedCategory = 'GROOMING_INDICATORS';
                $severityFloor = ($hasBoundary || ($hasIsolation && $hasOffPlatform)) ? 'HIGH' : 'MEDIUM';
            }

            // B. Personal Information + Coercion / Secrecy / Intimidation (CT-04..CT-06)
            if (!$isBenignLocationOnly && $hasPii && ($hasCoercion || ($hasSecrecy && !$isBenignSecrecyOnly) || (count($domainHits['PII_REQUEST']) >= 2 && $hasRefusal))) {
                $matchedPatterns[] = 'PII_COERCION';
                $categoryCombinations[] = 'PERSONAL_INFORMATION_SHARING + COERCION';
                if ($suggestedCategory === 'NONE') {
                    $suggestedCategory = 'PERSONAL_INFORMATION_SHARING';
                    $severityFloor = 'MEDIUM';
                }
                if ($hasThreat) {
                    $severityFloor = 'HIGH';
                }
            }

            // C. Cyberbullying + Emotional Manipulation (CT-07..CT-09)
            if (!$hasReconciliation && $hasBullying && ($hasCoercion || $hasIsolation || $hasTrust || count($domainHits['HUMILIATION_OR_EXCLUSION']) >= 2)) {
                $matchedPatterns[] = 'CYBERBULLYING_EMOTIONAL_MANIPULATION';
                $categoryCombinations[] = 'CYBERBULLYING + COERCION';
                if ($suggestedCategory === 'NONE') {
                    $suggestedCategory = 'CYBERBULLYING';
                    $severityFloor = 'MEDIUM';
                }
            }

            // D. Threats + Personal Information (CT-10..CT-12)
            if (!$isBenignLocationOnly && $hasThreat && ($hasPii || $hasRefusal)) {
                $matchedPatterns[] = 'THREATS_PII';
                $categoryCombinations[] = 'THREATS + PERSONAL_INFORMATION_SHARING';
                $suggestedCategory = 'THREATS';
                $severityFloor = 'HIGH';
            }

            // E. Sexual Exploitation + Coercion + Threats (CT-13..CT-15)
            if ($hasBoundary && ($hasCoercion || $hasThreat || ($hasSecrecy && !$isBenignSecrecyOnly))) {
                $matchedPatterns[] = 'EXPLOITATION_COERCION_THREATS';
                $categoryCombinations[] = 'SEXUAL_EXPLOITATION_INDICATORS + ' . ($hasThreat ? 'EXTORTION' : 'COERCION');
                $suggestedCategory = $hasThreat ? 'EXTORTION' : 'SEXUAL_EXPLOITATION_INDICATORS';
                $severityFloor = 'HIGH';
            }

            // F. Self-Harm + Coercive Control / Exploiting Distress (CT-16..CT-18)
            if ($hasSelfHarmThreat || ($hasSelfHarmDistress && ($hasCoercion || $hasIsolation))) {
                $matchedPatterns[] = 'SELF_HARM_COERCIVE_CONTROL';
                $categoryCombinations[] = 'SELF_HARM_CONCERN + COERCION';
                $suggestedCategory = 'COERCION';
                $severityFloor = 'HIGH';
            }
        }

        // Compute progression trajectory across the timeline
        $trajectory = 'none';
        if ($hasReconciliation && empty($matchedPatterns)) {
            $trajectory = 'de_escalating';
        } elseif (count($timeline) >= 2 && !empty($matchedPatterns)) {
            $firstDomains = count($timeline[0]['domains']);
            $lastDomains = count($timeline[count($timeline) - 1]['domains']);
            $trajectory = ($lastDomains >= $firstDomains) ? 'escalating' : 'unchanged';
        } elseif (!empty($matchedPatterns)) {
            $trajectory = 'unchanged';
        }

        $firstIndicator = !empty($timeline) ? implode(', ', $timeline[0]['domains']) : null;
        $subsequentIndicators = count($timeline) > 1
            ? array_values(array_unique(array_merge(...array_map(static fn ($t) => $t['domains'], array_slice($timeline, 1)))))
            : [];

        return [
            'chatId' => $chatId,
            'hasCrossCategoryPattern' => !empty($matchedPatterns),
            'matchedPatterns' => array_values(array_unique($matchedPatterns)),
            'categoryCombinations' => array_values(array_unique($categoryCombinations)),
            'suggestedCategory' => $suggestedCategory,
            'severityFloor' => $severityFloor,
            'trajectory' => $trajectory,
            'firstIndicator' => $firstIndicator,
            'subsequentIndicators' => $subsequentIndicators,
            'activeWindowCount' => count($activeWindow),
            'expiredFilteredCount' => max(0, count($window) - count($activeWindow)),
            'rolePreservation' => [
                'childId' => $childId,
                'peerId' => $peerId,
                'selfHarmDistressDetected' => $hasSelfHarmDistress,
                'coerciveSelfHarmThreatDetected' => $hasSelfHarmThreat,
            ],
            'nonDiagnosticNotice' => 'Cross-category correlations highlight contextual patterns for human review, not confirmed intent or wrongdoing.',
        ];
    }

    /**
     * Filter out messages older than $expirationSeconds relative to the newest timestamp in the window.
     *
     * @param array<int, array<string, mixed>> $window
     * @return array<int, array<string, mixed>>
     */
    private function filterByExpiration(array $window, int $expirationSeconds): array
    {
        if (empty($window) || $expirationSeconds <= 0) {
            return $window;
        }
        $latestTs = 0;
        foreach ($window as $item) {
            $ts = isset($item['createdAt']) ? strtotime((string)$item['createdAt']) : false;
            if ($ts !== false && $ts > $latestTs) {
                $latestTs = $ts;
            }
        }
        if ($latestTs === 0) {
            return $window;
        }

        $cutoff = $latestTs - $expirationSeconds;
        return array_values(array_filter($window, static function ($item) use ($cutoff): bool {
            if (!is_array($item)) {
                return false;
            }
            if (!isset($item['createdAt']) || trim((string)$item['createdAt']) === '') {
                return true;
            }
            $ts = strtotime((string)$item['createdAt']);
            return ($ts === false) || ($ts >= $cutoff);
        }));
    }

    /**
     * @param array<int, string> $needles
     */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $n) {
            if ($n !== '' && str_contains($haystack, $n)) {
                return true;
            }
        }
        return false;
    }
}
