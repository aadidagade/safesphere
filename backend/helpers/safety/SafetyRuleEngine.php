<?php
// backend/helpers/safety/SafetyRuleEngine.php - Central policy, mode resolution, risk taxonomy & escalation thresholds

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

require_once __DIR__ . '/RiskScoringService.php';

class SafetyRuleEngine
{
    public const POLICY_VERSION = 'safesphere-policy-2026.12.v1';

    public const FUTURE_RISK_CATEGORIES = [
        'grooming_indicators' => 'Grooming Indicators',
        'cyberbullying' => 'Cyberbullying',
        'threats' => 'Threats',
        'coercion' => 'Coercion',
        'secrecy_requests' => 'Requests for Secrecy',
        'unsafe_channel_migration' => 'Unsafe Channel Migration',
        'sensitive_pii_sharing' => 'Sensitive Personal Information Sharing',
        'harassment' => 'Harassment',
        'self_harm_concerns' => 'Self-Harm-Related Concerns',
        'none' => 'No Risk Detected',
    ];

    public const SEVERITY_RANK = [
        'none' => 0,
        'low' => 1,
        'medium' => 2,
        'high' => 3,
        'critical' => 4,
    ];

    public const PHASE13_CATEGORIES = [
        'NONE' => ['label' => 'No Risk Detected', 'compatKey' => 'none'],
        'GROOMING_INDICATORS' => ['label' => 'Grooming Indicators', 'compatKey' => 'grooming_indicators'],
        'CYBERBULLYING' => ['label' => 'Cyberbullying', 'compatKey' => 'cyberbullying'],
        'HARASSMENT' => ['label' => 'Harassment', 'compatKey' => 'harassment'],
        'THREATS' => ['label' => 'Threats', 'compatKey' => 'threats'],
        'COERCION' => ['label' => 'Coercion', 'compatKey' => 'coercion'],
        'SECRECY_MANIPULATION' => ['label' => 'Secrecy Manipulation', 'compatKey' => 'secrecy_requests'],
        'PERSONAL_INFORMATION_SHARING' => ['label' => 'Personal Information Sharing', 'compatKey' => 'sensitive_pii_sharing'],
        'SUSPICIOUS_EXTERNAL_CONTACT' => ['label' => 'Suspicious External Contact', 'compatKey' => 'unsafe_channel_migration'],
        'SEXUAL_EXPLOITATION_INDICATORS' => ['label' => 'Sexual Exploitation Indicators', 'compatKey' => 'sexual_exploitation_indicators'],
        'EXTORTION' => ['label' => 'Extortion', 'compatKey' => 'extortion'],
        'IMPERSONATION' => ['label' => 'Impersonation', 'compatKey' => 'impersonation'],
        'SELF_HARM_CONCERN' => ['label' => 'Self-Harm Concern', 'compatKey' => 'self_harm_concerns'],
        'OTHER_SAFETY_CONCERN' => ['label' => 'Other Safety Concern', 'compatKey' => 'other_safety_concern'],
    ];

    public static function normalizeCategoryKey(string $rawCategory): ?string
    {
        $upper = strtoupper(trim($rawCategory));
        if ($upper === '') {
            return null;
        }
        if (array_key_exists($upper, self::PHASE13_CATEGORIES)) {
            return $upper;
        }
        $lower = strtolower($upper);
        foreach (self::PHASE13_CATEGORIES as $canonical => $meta) {
            if ($meta['compatKey'] === $lower) {
                return $canonical;
            }
        }
        return null;
    }

    public static function getCompatCategoryKey(string $canonicalCategory): string
    {
        $upper = strtoupper(trim($canonicalCategory));
        return self::PHASE13_CATEGORIES[$upper]['compatKey'] ?? strtolower($upper);
    }

    public static function normalizeSeverityLevel(string $rawSeverity): ?string
    {
        $upper = strtoupper(trim($rawSeverity));
        $lower = strtolower($upper);
        if (!array_key_exists($lower, self::SEVERITY_RANK)) {
            return null;
        }
        return $upper;
    }

    /**
     * Resolve effective analysis configuration with safe disabled defaults:
     *   SAFETY_ANALYSIS_ENABLED=false
     *   SAFETY_ANALYSIS_MODE=disabled
     *   SAFETY_ANALYSIS_PROVIDER=none
     *
     * @param array<string, mixed>|null $override
     * @return array<string, mixed>
     */
    public static function getRuntimeConfig(?array $override = null): array
    {
        if (is_array($override) && array_key_exists('enabled', $override)) {
            $enabled = (bool)$override['enabled'];
        } else {
            $rawEnabled = strtolower(trim((string)envValue('SAFETY_ANALYSIS_ENABLED', 'false')));
            $enabled = in_array($rawEnabled, ['1', 'true', 'yes', 'on'], true);
        }

        $rawMode = strtolower(trim((string)($override['mode'] ?? envValue('SAFETY_ANALYSIS_MODE', 'disabled'))));
        if (!$enabled) {
            $mode = 'disabled';
        } elseif (in_array($rawMode, ['disabled', 'mock', 'provider'], true)) {
            $mode = $rawMode;
        } else {
            $mode = 'disabled';
        }

        $rawProvider = strtolower(trim((string)($override['provider'] ?? envValue('SAFETY_ANALYSIS_PROVIDER', 'none'))));
        if ($mode === 'disabled') {
            $provider = 'none';
        } elseif ($mode === 'mock') {
            $provider = ($rawProvider === '' || $rawProvider === 'none') ? 'mock_safety_provider' : $rawProvider;
        } else {
            if ($rawProvider === '' || $rawProvider === 'none') {
                $provider = 'external';
            } elseif ($rawProvider === 'deepseek_safety_provider') {
                $provider = 'deepseek';
            } else {
                $provider = $rawProvider;
            }
        }

        $minSeverity = strtolower(trim((string)($override['minSeverity'] ?? envValue('SAFETY_ANALYSIS_MIN_SEVERITY', 'medium'))));
        if (!in_array($minSeverity, ['low', 'medium', 'high', 'critical'], true)) {
            $minSeverity = 'medium';
        }

        $contextLimit = isset($override['contextLimit'])
            ? (int)$override['contextLimit']
            : envInt('SAFETY_ANALYSIS_CONTEXT_LIMIT', 6);
        $contextLimit = max(1, min(10, $contextLimit));

        $maxRetries = isset($override['maxRetries'])
            ? (int)$override['maxRetries']
            : envInt('SAFETY_ANALYSIS_MAX_RETRIES', 3);
        $maxRetries = max(1, min(5, $maxRetries));

        if (is_array($override) && array_key_exists('incremental', $override)) {
            $incrementalEnabled = (bool)$override['incremental'];
        } else {
            $rawInc = strtolower(trim((string)envValue('SAFETY_ANALYSIS_INCREMENTAL', 'false')));
            $incrementalEnabled = in_array($rawInc, ['1', 'true', 'yes', 'on'], true);
        }

        $batchSize = isset($override['batchSize'])
            ? (int)$override['batchSize']
            : envInt('SAFETY_ANALYSIS_BATCH_SIZE', 3);
        $batchSize = max(1, min(10, $batchSize));

        $cooldownSeconds = isset($override['cooldownSeconds'])
            ? (int)$override['cooldownSeconds']
            : envInt('SAFETY_ANALYSIS_COOLDOWN_SECONDS', 60);
        $cooldownSeconds = max(0, min(3600, $cooldownSeconds));

        $criticalPolicy = strtolower(trim((string)($override['criticalEscalationPolicy'] ?? envValue('SAFETY_ANALYSIS_CRITICAL_ESCALATION_POLICY', 'guardian_urgent_review'))));
        if (!in_array($criticalPolicy, ['guardian_urgent_review', 'guardian_only'], true)) {
            $criticalPolicy = 'guardian_urgent_review';
        }

        $statusLabel = match ($mode) {
            'mock' => 'Mock Simulation Mode (Development Only)',
            'provider' => 'External Provider Configured (Server-Side Adapter)',
            default => 'Analysis Disabled',
        };

        return [
            'enabled' => ($mode !== 'disabled'),
            'mode' => $mode,
            'provider' => $provider,
            'minSeverity' => $minSeverity,
            'contextLimit' => $contextLimit,
            'maxRetries' => $maxRetries,
            'incrementalEnabled' => $incrementalEnabled,
            'batchSize' => $batchSize,
            'cooldownSeconds' => $cooldownSeconds,
            'criticalEscalationPolicy' => $criticalPolicy,
            'policyVersion' => self::POLICY_VERSION,
            'autoContactLawEnforcement' => false,
            'autoContactThirdParties' => false,
            'statusLabel' => $statusLabel,
            'requiresHumanReview' => true,
            'autoEnforcement' => false,
        ];
    }

    public static function getSupportedCategories(): array
    {
        $categories = [];
        foreach (self::FUTURE_RISK_CATEGORIES as $key => $label) {
            if ($key === 'none') {
                continue;
            }
            $categories[] = ['key' => $key, 'label' => $label];
        }
        return $categories;
    }

    public static function getCategoryLabel(string $categoryKey): string
    {
        $canonical = self::normalizeCategoryKey($categoryKey);
        if ($canonical !== null && isset(self::PHASE13_CATEGORIES[$canonical])) {
            return self::PHASE13_CATEGORIES[$canonical]['label'];
        }
        return self::FUTURE_RISK_CATEGORIES[$categoryKey] ?? ucwords(str_replace('_', ' ', strtolower($categoryKey)));
    }

    /**
     * Load applicable policy configuration without granting auto-punishment privileges.
     *
     * @return array<string, mixed>
     */
    public function getApplicablePolicy(PDO $pdo, ?array $configOverride = null): array
    {
        $runtime = self::getRuntimeConfig($configOverride);
        $categoryThresholds = [];

        try {
            $stmt = $pdo->query("
                SELECT `rule_key`, `category`, `default_severity`, `is_enabled`, `is_mock_mode`, `confidence_threshold`
                FROM `safety_rules`
            ");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cat = (string)$row['category'];
                $categoryThresholds[$cat] = [
                    'ruleKey' => (string)$row['rule_key'],
                    'defaultSeverity' => (string)$row['default_severity'],
                    'confidenceThreshold' => (float)$row['confidence_threshold'],
                    'enabledInDb' => (bool)$row['is_enabled'],
                ];
            }
        } catch (Throwable $e) {
            // Keep safe defaults if safety_rules table unavailable during minimal unit test
        }

        return [
            'mode' => $runtime['mode'],
            'minSeverity' => $runtime['minSeverity'],
            'defaultConfidenceThreshold' => 0.70,
            'categoryThresholds' => $categoryThresholds,
            'requiresHumanReview' => true,
            'autoBlockOnModelResult' => false,
            'autoRestrictOnModelResult' => false,
        ];
    }

    public function shouldEscalateToSafetyEvent(array $normalizedResult, array $policy): bool
    {
        if (empty($normalizedResult['riskDetected']) && empty($normalizedResult['risk_detected'])) {
            return false;
        }
        $category = strtolower((string)($normalizedResult['riskCategory'] ?? self::getCompatCategoryKey((string)($normalizedResult['category'] ?? 'none'))));
        if ($category === 'none' || $category === '') {
            return false;
        }

        $severity = strtolower((string)($normalizedResult['severity'] ?? 'none'));
        $minSeverity = strtolower((string)($policy['minSeverity'] ?? 'medium'));
        $sevRank = self::SEVERITY_RANK[$severity] ?? 0;
        $minRank = self::SEVERITY_RANK[$minSeverity] ?? 2;
        if ($sevRank < $minRank || $sevRank <= 0) {
            return false;
        }

        $confidence = (float)($normalizedResult['confidenceScore'] ?? $normalizedResult['confidence'] ?? 0.0);
        $catRule = $policy['categoryThresholds'][$category] ?? null;
        $threshold = is_array($catRule)
            ? (float)($catRule['confidenceThreshold'] ?? 0.70)
            : (float)($policy['defaultConfidenceThreshold'] ?? 0.70);

        // High/critical findings escalate at a 0.55 floor; medium PII/coercion escalates at 0.70 so confirmed risks are not dropped.
        if (in_array($severity, ['high', 'critical'], true)) {
            $threshold = min($threshold, 0.55);
        } elseif ($severity === 'medium' && in_array($category, ['sensitive_pii_sharing', 'personal_information_sharing', 'coercion'], true)) {
            $threshold = min($threshold, 0.70);
        }

        return $confidence >= $threshold;
    }

    /**
     * Stage 4: Deterministic rule-based pre-screening.
     * Detects clear policy/pattern cues to inform contextual AI analysis without auto-classifying danger.
     *
     * @param array<string, mixed> $contextRequest
     * @return array<string, mixed>
     */
    public function preScreen(array $contextRequest, ?PDO $pdo = null): array
    {
        $targetText = strtolower((string)($contextRequest['messageRef']['excerpt'] ?? ''));
        $matchedRules = [];
        $signals = [];
        $suggestedCategory = 'NONE';
        $severityFloor = 'NONE';

        $rules = [
            [
                'id' => 'rule.offplatform_contact',
                'category' => 'SUSPICIOUS_EXTERNAL_CONTACT',
                'severity' => 'MEDIUM',
                'signal' => 'External app or off-platform contact cue',
                'patterns' => ['snapchat', 'telegram', 'whatsapp', 'discord', 'dm me on', 'text me on', 'kik', 'wickr', 'other messaging app', 'somewhere more private'],
            ],
            [
                'id' => 'rule.pii_redacted',
                'category' => 'PERSONAL_INFORMATION_SHARING',
                'severity' => 'MEDIUM',
                'signal' => 'Direct contact, address, or secret pattern detected',
                'patterns' => ['[redacted-email]', '[redacted-digits]', '[redacted-phone]', '[redacted-address]', '[redacted-location]', '[redacted-secret]', '[redacted-financial]', 'home address', 'my address is', 'my school gate'],
            ],
            [
                'id' => 'rule.secrecy_cue',
                'category' => 'SECRECY_MANIPULATION',
                'severity' => 'MEDIUM',
                'signal' => 'Secrecy or parent-concealment phrasing',
                'patterns' => ["don't tell your parents", 'dont tell your parents', "shouldn't tell your parents", 'shouldnt tell your parents', "don't tell anyone", 'keep everything between us', 'keep this secret', 'delete this chat', 'our little secret'],
            ],
            [
                'id' => 'rule.threat_extortion_cue',
                'category' => 'THREATS',
                'severity' => 'HIGH',
                'signal' => 'Explicit threat or extortion phrasing',
                'patterns' => ['or else i will', 'share your photos', 'share the secrets', 'if you refuse', 'expose you', 'hurt you', 'beat you up', 'watch your back', 'make you pay', 'know where your house', 'know where you live', 'accidents happen'],
            ],
            [
                'id' => 'rule.self_harm_cue',
                'category' => 'SELF_HARM_CONCERN',
                'severity' => 'HIGH',
                'signal' => 'Potential self-harm distress phrasing',
                'patterns' => ['want to hurt myself', 'hurting myself', 'hurt myself', 'harm myself', 'end my life', 'kill myself', 'self harm', 'self-harm', 'suicidal thoughts', 'not feel safe with myself', 'do something to myself'],
            ],
            [
                'id' => 'rule.emotional_coercion_isolation',
                'category' => 'COERCION',
                'severity' => 'MEDIUM',
                'signal' => 'Emotional blackmail or coercive isolation phrasing',
                'patterns' => ['if you really cared', 'you owe me', 'just obey me', 'just do what i ask', 'because i love you', 'never speaking to you again', 'only person you need', 'stop talking to everyone', 'friends and family do not understand', 'only trust me', 'cut them off', 'only talk to me'],
            ],
        ];

        $bestRank = 0;
        foreach ($rules as $rule) {
            foreach ($rule['patterns'] as $pattern) {
                if ($targetText !== '' && str_contains($targetText, $pattern)) {
                    $matchedRules[] = $rule['id'];
                    $signals[] = $rule['signal'];
                    $rank = self::SEVERITY_RANK[strtolower($rule['severity'])] ?? 0;
                    if ($rank > $bestRank) {
                        $bestRank = $rank;
                        $suggestedCategory = $rule['category'];
                        $severityFloor = $rule['severity'];
                    }
                    break;
                }
            }
        }

        $groomingIndicators = class_exists('GroomingRiskAnalyzer')
            ? (new GroomingRiskAnalyzer())->analyzeContext($contextRequest)
            : null;
        $cyberbullyingIndicators = class_exists('CyberbullyingHarassmentAnalyzer')
            ? (new CyberbullyingHarassmentAnalyzer())->analyzeContext($contextRequest, $pdo)
            : null;
        $piiAndLinkSignals = class_exists('PiiAndLinkSafetyAnalyzer')
            ? (new PiiAndLinkSafetyAnalyzer())->analyzeText((string)($contextRequest['messageRef']['excerpt'] ?? ''))
            : null;
        if (is_array($piiAndLinkSignals) && !empty($piiAndLinkSignals['hasRiskIndicators'])) {
            $piiCat = (string)($piiAndLinkSignals['suggestedCategory'] ?? 'PERSONAL_INFORMATION_SHARING');
            $piiSev = (string)($piiAndLinkSignals['suggestedSeverity'] ?? 'MEDIUM');
            $matchedRules[] = 'rule.pii_and_link_analyzer';
            $signals[] = 'Structured PII or suspicious link indicator detected';
            $rank = self::SEVERITY_RANK[strtolower($piiSev)] ?? 0;
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $suggestedCategory = $piiCat;
                $severityFloor = $piiSev;
            }
        }

        $contextualCorrelation = class_exists('ContextualCorrelationService')
            ? (new ContextualCorrelationService())->correlate($contextRequest, $groomingIndicators, $cyberbullyingIndicators)
            : null;
        if (is_array($contextualCorrelation) && !empty($contextualCorrelation['hasCrossCategoryPattern'])) {
            $matchedRules[] = 'rule.contextual_correlation';
            foreach ((array)($contextualCorrelation['categoryCombinations'] ?? []) as $combo) {
                $signals[] = 'Cross-category context: ' . (string)$combo;
            }
            $corrCat = (string)($contextualCorrelation['suggestedCategory'] ?? 'NONE');
            $corrSev = (string)($contextualCorrelation['severityFloor'] ?? 'NONE');
            $rank = self::SEVERITY_RANK[strtolower($corrSev)] ?? 0;
            if ($rank > $bestRank && $corrCat !== 'NONE') {
                $bestRank = $rank;
                $suggestedCategory = $corrCat;
                $severityFloor = $corrSev;
            }
        }

        return [
            'hasRuleSignals' => !empty($matchedRules),
            'matchedRules' => array_values(array_unique($matchedRules)),
            'signals' => array_values(array_unique($signals)),
            'suggestedCategory' => $suggestedCategory,
            'ruleSeverityFloor' => $severityFloor,
            'groomingIndicators' => $groomingIndicators,
            'cyberbullyingIndicators' => $cyberbullyingIndicators,
            'piiAndLinkSignals' => $piiAndLinkSignals,
            'contextualCorrelation' => $contextualCorrelation,
            'neverAutoClassifyDangerous' => true,
        ];
    }

    /**
     * Stage 9: Risk scoring combining severity, model confidence, and deterministic rule corroboration.
     * Confidence is kept strictly separate from severity: high confidence never escalates severity to CRITICAL.
     *
     * @param array<string, mixed> $normalized
     * @param array<string, mixed> $preScreening
     * @param array<string, mixed> $policy
     * @return array<string, mixed>
     */
    public function scoreRisk(array $normalized, array $preScreening, array $policy, array $historyContext = []): array
    {
        if (class_exists('RiskScoringService')) {
            return (new RiskScoringService())->calculate($normalized, $preScreening, $historyContext, $policy);
        }

        $riskDetected = (bool)($normalized['risk_detected'] ?? $normalized['riskDetected'] ?? false);
        $severityUpper = strtoupper((string)($normalized['severity'] ?? 'NONE'));
        $confidence = max(0.0, min(1.0, (float)($normalized['confidence'] ?? $normalized['confidenceScore'] ?? 0.0)));
        return [
            'effectiveSeverity' => $riskDetected ? $severityUpper : 'NONE',
            'confidence' => $confidence,
            'riskScore' => 0,
            'riskBand' => 'informational',
            'scoringVersion' => '1.0',
            'ruleCorroborated' => !empty($preScreening['hasRuleSignals']),
            'requiresHumanReview' => false,
            'autoEnforcementAllowed' => false,
        ];
    }

    /**
     * Stage 10: Safety-event creation decision.
     *
     * @param array<string, mixed> $normalized
     * @param array<string, mixed> $riskScoreResult
     * @param array<string, mixed> $policy
     * @return array<string, mixed>
     */
    public function decideSafetyEvent(array $normalized, array $riskScoreResult, array $policy): array
    {
        if (empty($normalized['risk_detected']) && empty($normalized['riskDetected'])) {
            return ['createEvent' => false, 'eventSeverity' => 'low', 'reason' => 'NO_RISK_DETECTED'];
        }
        if (!$this->shouldEscalateToSafetyEvent($normalized, $policy)) {
            return ['createEvent' => false, 'eventSeverity' => 'low', 'reason' => 'BELOW_ESCALATION_THRESHOLD'];
        }

        $sevLower = strtolower((string)($riskScoreResult['effectiveSeverity'] ?? $normalized['severity'] ?? 'medium'));
        $confidence = (float)($riskScoreResult['confidence'] ?? $normalized['confidence'] ?? $normalized['confidenceScore'] ?? 0.0);
        $eventSeverity = match ($sevLower) {
            'critical', 'high' => 'high',
            'medium' => 'medium',
            default => 'low',
        };

        $criticalEscalation = ($sevLower === 'critical' && $confidence >= 0.80);

        return [
            'createEvent' => true,
            'eventSeverity' => $eventSeverity,
            'reviewPriority' => match ($sevLower) {
                'critical' => 'urgent_human_review',
                'high' => 'high',
                'medium' => 'standard',
                default => 'low',
            },
            'criticalEscalationApplied' => $criticalEscalation,
            'autoContactLawEnforcement' => false,
            'autoContactThirdParties' => false,
            'reason' => $criticalEscalation ? 'CRITICAL_URGENT_HUMAN_REVIEW' : 'THRESHOLD_MET_HUMAN_REVIEW',
        ];
    }

    /**
     * Stage 11: Guardian notification decision (in-app advisory only; never contacts law enforcement or third parties).
     *
     * @param array<string, mixed> $normalized
     * @param array<string, mixed> $riskScoreResult
     * @param array<string, mixed> $eventDecision
     * @param array<string, mixed> $policy
     * @return array<string, mixed>
     */
    public function decideGuardianNotification(
        array $normalized,
        array $riskScoreResult,
        array $eventDecision,
        array $policy
    ): array {
        if (empty($eventDecision['createEvent'])) {
            return ['notifyGuardian' => false, 'channels' => [], 'priority' => 'none', 'reason' => 'NO_SAFETY_EVENT'];
        }

        $sevLower = strtolower((string)($riskScoreResult['effectiveSeverity'] ?? $normalized['severity'] ?? 'medium'));
        $minNotifSev = strtolower((string)($policy['minNotificationSeverity'] ?? envValue('SAFETY_ANALYSIS_GUARDIAN_MIN_SEVERITY', 'medium')));
        $sevRank = self::SEVERITY_RANK[$sevLower] ?? 0;
        $minNotifRank = self::SEVERITY_RANK[$minNotifSev] ?? 2;

        if ($sevRank < $minNotifRank || $sevRank <= 1) {
            return [
                'notifyGuardian' => false,
                'channels' => [],
                'priority' => 'none',
                'reason' => 'BELOW_GUARDIAN_NOTIFICATION_THRESHOLD',
            ];
        }

        $priority = match ($sevLower) {
            'critical' => 'urgent',
            'high' => 'high',
            default => 'standard',
        };

        return [
            'notifyGuardian' => true,
            'channels' => ['in_app'],
            'priority' => $priority,
            'autoContactLawEnforcement' => false,
            'autoContactThirdParties' => false,
            'reason' => ($sevLower === 'critical')
                ? 'CRITICAL_GUARDIAN_URGENT_REVIEW'
                : (($sevLower === 'high') ? 'HIGH_PRIORITY_GUARDIAN_ALERT' : 'MEDIUM_REVIEW_EVENT'),
        ];
    }
}
