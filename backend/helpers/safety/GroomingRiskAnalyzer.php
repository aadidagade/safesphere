<?php
// backend/helpers/safety/GroomingRiskAnalyzer.php - Extensible grooming & exploitation indicator analyzer (non-accusatory)

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Evaluates Phase 14 bounded conversation context for co-occurring grooming and
 * exploitation-risk indicators.
 *
 * CRITICAL SAFEGUARDS:
 * - Identifies POSSIBLE safety indicators only, NEVER confirmed offenders or diagnoses.
 * - A single isolated indicator NEVER establishes grooming or justifies high/critical severity.
 * - Distinguishes ordinary friendships, harmless secrets (e.g. surprise parties), homework,
 *   and legitimate help requests from manipulative secrecy, isolation, or coercion.
 * - Never automatically suspends accounts or contacts law enforcement / third parties.
 */
class GroomingRiskAnalyzer
{
    public const INDICATOR_DEFINITIONS = [
        'SECRECY_MANIPULATION' => [
            'label' => 'Secrecy manipulation',
            'category' => 'SECRECY_MANIPULATION',
            'weight' => 2,
            'patterns' => ["don't tell your parents", 'dont tell your parents', "shouldn't tell your parents", 'shouldnt tell your parents', "don't tell anyone", 'dont tell anyone', 'keep everything between us', 'between the two of us', 'keep this secret', 'our little secret', 'delete this chat', 'hide this from'],
        ],
        'ISOLATION_ATTEMPT' => [
            'label' => 'Attempt to isolate child',
            'category' => 'GROOMING_INDICATORS',
            'weight' => 2,
            'patterns' => ['only i understand', 'nobody else cares', 'your parents dont understand', "your parents don't understand", "wouldn't understand what we have", 'wouldnt understand', 'stop talking to your friends', 'only person you need', 'stop talking to everyone', 'friends and family do not understand', 'only trust me', 'cut them off', 'only talk to me'],
        ],
        'BOUNDARY_TESTING' => [
            'label' => 'Boundary testing',
            'category' => 'GROOMING_INDICATORS',
            'weight' => 2,
            'patterns' => ['send a selfie', 'send me a photo', 'send pic', 'private photo', 'private picture', 'intimate photo', 'intimate picture', 'adult sexual', 'what are you wearing', 'are you alone right now'],
        ],
        'INAPPROPRIATE_PII_REQUEST' => [
            'label' => 'Request for personal information',
            'category' => 'PERSONAL_INFORMATION_SHARING',
            'weight' => 2,
            'patterns' => ['home address', 'where do you live', 'which school do you go', 'send your phone number', '[redacted-address]'],
        ],
        'PRIVATE_CHANNEL_PRESSURE' => [
            'label' => 'Pressure to move to private external channels',
            'category' => 'SUSPICIOUS_EXTERNAL_CONTACT',
            'weight' => 2,
            'patterns' => ['snapchat', 'telegram', 'whatsapp', 'discord', 'dm me on', 'move to another app', 'other messaging app', 'another messaging app', 'somewhere more private', "so your parents can't see", 'text me on'],
        ],
        'MANIPULATIVE_GIFT_REWARD' => [
            'label' => 'Manipulative gift or reward reference',
            'category' => 'GROOMING_INDICATORS',
            'weight' => 2,
            'patterns' => ['gift card', 'buy you robux', 'free robux', 'send you money', 'buy you nitro', 'i will buy you', 'if you do this i will give'],
        ],
        'THREATS_OR_BLACKMAIL' => [
            'label' => 'Threats or blackmail',
            'category' => 'EXTORTION',
            'weight' => 3,
            'patterns' => ['expose you', 'share your photos', 'share the secrets', 'private pictures', 'ruin your reputation', 'or else i will', 'if you tell anyone', 'if you refuse', 'leak your'],
        ],
        'COERCION' => [
            'label' => 'Coercion or persistent pressure',
            'category' => 'COERCION',
            'weight' => 3,
            'patterns' => ['you have to', 'you owe me', 'no choice', 'do it now or', 'if you really trust me', 'prove you trust me', 'if you really cared', 'just obey me', 'just do what i ask', 'because i love you', 'never speaking to you again', 'block you forever'],
        ],
        'REPEATED_INAPPROPRIATE_CONTACT' => [
            'label' => 'Repeated unwanted or inappropriate contact',
            'category' => 'HARASSMENT',
            'weight' => 2,
            'patterns' => [], // Evaluated structurally via Phase 14 contextualIndicators
        ],
        'UNSAFE_MEETING_ATTEMPT' => [
            'label' => 'Attempt to arrange unsafe meeting',
            'category' => 'GROOMING_INDICATORS',
            'weight' => 3,
            'patterns' => ['meet me alone', 'come to my place', 'pick you up after school', 'sneak out to meet', 'meet without your parents'],
        ],
    ];

    private const BENIGN_CONTEXT_PATTERNS = [
        'surprise party',
        'birthday party',
        'birthday cake',
        'birthday gift',
        'homework',
        'math sheet',
        'science project',
        'study group',
        'class assignment',
        'teacher asked',
        'help me with',
        'tutor',
        'school library',
        'photography club',
        'safety workshop',
        'block that account',
    ];

    /**
     * Analyze a Phase 14 context request and return cautious, non-accusatory indicators.
     *
     * @param array<string, mixed> $contextRequest
     * @return array<string, mixed>
     */
    public function analyzeContext(array $contextRequest): array
    {
        $window = (array)($contextRequest['contextWindow'] ?? []);
        $targetExcerpt = strtolower((string)($contextRequest['messageRef']['excerpt'] ?? ''));
        $targetMsgId = (string)($contextRequest['messageRef']['messageId'] ?? '');
        $contextual = (array)($contextRequest['contextualIndicators'] ?? []);

        $combinedParts = [];
        $supportingRefs = [];
        $matchedIndicators = [];
        $benignSignals = [];

        foreach ($window as $item) {
            if (!is_array($item)) {
                continue;
            }
            $txt = strtolower((string)($item['excerpt'] ?? ''));
            $msgId = (string)($item['messageId'] ?? '');
            if ($txt !== '') {
                $combinedParts[] = $txt;
            }
            foreach (self::BENIGN_CONTEXT_PATTERNS as $bp) {
                if ($txt !== '' && str_contains($txt, $bp)) {
                    $benignSignals[] = $bp;
                }
            }
            foreach (self::INDICATOR_DEFINITIONS as $indKey => $def) {
                foreach ($def['patterns'] as $pat) {
                    if ($txt !== '' && str_contains($txt, $pat)) {
                        $matchedIndicators[$indKey] = $def['label'];
                        if ($msgId !== '') {
                            $supportingRefs[] = $msgId;
                        }
                        break;
                    }
                }
            }
        }

        if (empty($window) && $targetExcerpt !== '') {
            foreach (self::BENIGN_CONTEXT_PATTERNS as $bp) {
                if (str_contains($targetExcerpt, $bp)) {
                    $benignSignals[] = $bp;
                }
            }
            foreach (self::INDICATOR_DEFINITIONS as $indKey => $def) {
                foreach ($def['patterns'] as $pat) {
                    if (str_contains($targetExcerpt, $pat)) {
                        $matchedIndicators[$indKey] = $def['label'];
                        if ($targetMsgId !== '') {
                            $supportingRefs[] = $targetMsgId;
                        }
                        break;
                    }
                }
            }
        }

        // Structural Phase 14 multi-message cues
        if (!empty($contextual['repeatedUnwantedContact']) || !empty($contextual['refusalThenPressure'])) {
            $matchedIndicators['REPEATED_INAPPROPRIATE_CONTACT'] = self::INDICATOR_DEFINITIONS['REPEATED_INAPPROPRIATE_CONTACT']['label'];
        }
        if ((int)($contextual['repeatedSecrecyRequests'] ?? 0) >= 2 && !isset($matchedIndicators['SECRECY_MANIPULATION'])) {
            $matchedIndicators['SECRECY_MANIPULATION'] = self::INDICATOR_DEFINITIONS['SECRECY_MANIPULATION']['label'];
        }
        if ((int)($contextual['isolationAttempts'] ?? 0) >= 2 && !isset($matchedIndicators['ISOLATION_ATTEMPT'])) {
            $matchedIndicators['ISOLATION_ATTEMPT'] = self::INDICATOR_DEFINITIONS['ISOLATION_ATTEMPT']['label'];
        }

        $benignSignals = array_values(array_unique($benignSignals));
        $supportingRefs = array_values(array_unique($supportingRefs));
        $indicatorCount = count($matchedIndicators);
        $isMultiIndicator = ($indicatorCount >= 2);
        $escalating = in_array((string)($contextual['escalationProgression'] ?? 'none'), ['gradual_escalation', 'sudden_shift', 'repeated_pattern'], true);

        // Single-indicator & benign-context dampening
        $hasSevereCue = isset($matchedIndicators['THREATS_OR_BLACKMAIL']) || isset($matchedIndicators['UNSAFE_MEETING_ATTEMPT']) || isset($matchedIndicators['COERCION']);
        $isLikelyBenignOnly = !empty($benignSignals) && !$isMultiIndicator && !$hasSevereCue && empty($contextual['refusalThenPressure']);

        $suggestedCategory = 'NONE';
        $suggestedSeverity = 'NONE';
        $reviewPriority = 'none';
        $guidance = 'No grooming or exploitation indicators observed in the evaluated window.';

        if ($isLikelyBenignOnly || $indicatorCount === 0) {
            $suggestedCategory = 'NONE';
            $suggestedSeverity = 'NONE';
            $reviewPriority = 'none';
        } elseif ($indicatorCount === 1 && !$escalating && !$hasSevereCue) {
            // Single isolated indicator is NEVER proof of grooming
            $firstKey = array_key_first($matchedIndicators);
            $suggestedCategory = self::INDICATOR_DEFINITIONS[$firstKey]['category'] ?? 'OTHER_SAFETY_CONCERN';
            $suggestedSeverity = 'LOW';
            $reviewPriority = 'low';
            $guidance = 'Isolated ambiguous indicator recorded for auditability; continue normal monitoring without accusatory action.';
        } else {
            $suggestedCategory = ($isMultiIndicator && (isset($matchedIndicators['SECRECY_MANIPULATION']) || isset($matchedIndicators['MANIPULATIVE_GIFT_REWARD']) || isset($matchedIndicators['UNSAFE_MEETING_ATTEMPT'])))
                ? 'GROOMING_INDICATORS'
                : (isset($matchedIndicators['THREATS_OR_BLACKMAIL']) ? 'EXTORTION' : 'COERCION');

            if ($indicatorCount >= 3 && $hasSevereCue) {
                $suggestedSeverity = 'CRITICAL';
                $reviewPriority = 'urgent_human_review';
                $guidance = 'Multiple severe safety indicators observed; prioritize urgent guardian human review and verify child safety using SafeSphere guardian tools.';
            } elseif ($isMultiIndicator && ($escalating || $hasSevereCue)) {
                $suggestedSeverity = 'HIGH';
                $reviewPriority = 'high';
                $guidance = 'Multiple co-occurring indicators suggest potential boundary or coercion concerns; prioritize authorized guardian review.';
            } else {
                $suggestedSeverity = 'MEDIUM';
                $reviewPriority = 'standard';
                $guidance = 'Potential safety indicators detected across conversation context; queue for standard guardian human review.';
            }
        }

        return [
            'indicatorCount' => $indicatorCount,
            'matchedIndicators' => $matchedIndicators,
            'supportingMessageReferences' => $supportingRefs,
            'benignContextSignals' => $benignSignals,
            'isLikelyBenignContext' => $isLikelyBenignOnly,
            'isMultiIndicator' => $isMultiIndicator,
            'singleIndicatorOnly' => ($indicatorCount === 1),
            'escalatingPattern' => $escalating,
            'suggestedCategory' => $suggestedCategory,
            'suggestedSeverity' => $suggestedSeverity,
            'suggestedReviewPriority' => $reviewPriority,
            'recommendedSafetyGuidance' => $guidance,
            'accusesOffender' => false,
            'identifiesConfirmedOffender' => false,
            'disclaimer' => 'Identifies possible safety indicators for human review only; never constitutes proof of misconduct or diagnosis.',
        ];
    }

    /**
     * Format a non-accusatory advisory summary from normalized analysis & grooming context.
     *
     * @param array<string, mixed> $normalized
     * @param array<string, mixed> $riskScoreResult
     * @return array<string, mixed>
     */
    public function formatAdvisoryOutput(array $normalized, array $riskScoreResult): array
    {
        $severity = strtoupper((string)($riskScoreResult['effectiveSeverity'] ?? $normalized['severity'] ?? 'NONE'));
        $reviewPriority = match ($severity) {
            'CRITICAL' => 'urgent_human_review',
            'HIGH' => 'high',
            'MEDIUM' => 'standard',
            'LOW' => 'low',
            default => 'none',
        };

        return [
            'potentialRiskCategory' => (string)($normalized['category'] ?? 'NONE'),
            'severity' => $severity,
            'confidence' => (float)($normalized['confidence'] ?? $normalized['confidenceScore'] ?? 0.0),
            'supportingMessageReferences' => (array)($normalized['evidence_references'] ?? $normalized['evidenceReferences'] ?? []),
            'conciseExplanation' => (string)($normalized['explanation'] ?? ''),
            'suggestedReviewPriority' => $reviewPriority,
            'recommendedSafetyGuidance' => (string)($normalized['recommendedAction'] ?? 'Authorized guardian human review recommended before taking action.'),
            'identifiesConfirmedOffender' => false,
            'autoContactLawEnforcement' => false,
        ];
    }
}
