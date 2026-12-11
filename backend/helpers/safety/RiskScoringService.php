<?php
// backend/helpers/safety/RiskScoringService.php - Deterministic, configurable, versioned risk aggregation

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Aggregates signals from AI providers, GroomingRiskAnalyzer, CyberbullyingHarassmentAnalyzer,
 * PiiAndLinkSafetyAnalyzer, and conversation/incident history into a 0-100 risk score.
 *
 * IMPORTANT:
 * - Risk bands (0-19, 20-39, 40-59, 60-79, 80-100) are initial engineering thresholds,
 *   not clinically or scientifically validated risk thresholds.
 * - Model confidence is NEVER treated as a probability that abuse occurred.
 * - AI outputs NEVER authorize automatic bans, account deletions, SOS, or law enforcement contact.
 */
class RiskScoringService
{
    public const SCORING_VERSION = '1.0';

    public const DEFAULT_BANDS = [
        'informational' => [0, 19],
        'low' => [20, 39],
        'medium' => [40, 59],
        'high' => [60, 79],
        'critical' => [80, 100],
    ];

    public const DEFAULT_WEIGHTS = [
        'severityBase' => [
            'NONE' => 0,
            'LOW' => 20,
            'MEDIUM' => 40,
            'HIGH' => 55,
            'CRITICAL' => 75,
        ],
        'confidenceMaxPoints' => 8,
        'perIndicatorPoints' => 3,
        'maxIndicatorPoints' => 12,
        'perRepeatIncidentPoints' => 5,
        'maxRepeatIncidentPoints' => 10,
        'escalationBonus' => 8,
        'priorConfirmedBonus' => 5,
        'priorFalsePositiveDampen' => 8,
        'ruleSignalBonus' => 5,
    ];

    /** @var array<string, mixed> */
    private array $weights;

    /** @var array<string, array{0: int, 1: int}> */
    private array $bands;

    /**
     * @param array<string, mixed> $configOverride
     */
    public function __construct(array $configOverride = [])
    {
        $this->weights = array_replace_recursive(self::DEFAULT_WEIGHTS, (array)($configOverride['weights'] ?? []));
        $this->bands = array_replace(self::DEFAULT_BANDS, (array)($configOverride['bands'] ?? []));
    }

    /**
     * Compute a deterministic 0-100 risk score and transparent breakdown.
     *
     * @param array<string, mixed> $normalized
     * @param array<string, mixed> $preScreening
     * @param array<string, mixed> $historyContext
     * @param array<string, mixed> $policy
     * @return array<string, mixed>
     */
    public function calculate(
        array $normalized,
        array $preScreening = [],
        array $historyContext = [],
        array $policy = []
    ): array {
        $riskDetected = (bool)($normalized['risk_detected'] ?? $normalized['riskDetected'] ?? false);
        $severityUpper = strtoupper((string)($normalized['severity'] ?? 'NONE'));
        $confidence = max(0.0, min(1.0, (float)($normalized['confidence'] ?? $normalized['confidenceScore'] ?? 0.0)));
        $ruleCorroborated = !empty($preScreening['hasRuleSignals']);

        if (!$riskDetected || $severityUpper === 'NONE') {
            return [
                'effectiveSeverity' => 'NONE',
                'confidence' => $confidence,
                'riskScore' => 0,
                'riskBand' => 'informational',
                'scoringVersion' => self::SCORING_VERSION,
                'isEngineeringThreshold' => true,
                'confidenceIsNotAbuseProbability' => true,
                'ruleCorroborated' => $ruleCorroborated,
                'requiresHumanReview' => false,
                'autoEnforcementAllowed' => false,
                'automatedActionBoundaries' => self::getAutomatedActionBoundaries(),
                'componentBreakdown' => [
                    'severityPoints' => 0,
                    'confidencePoints' => 0,
                    'indicatorPoints' => 0,
                    'repeatIncidentPoints' => 0,
                    'escalationPoints' => 0,
                    'crossCategoryBonus' => 0,
                    'priorEventAdjustment' => 0,
                    'ruleSignalPoints' => 0,
                ],
            ];
        }

        $severityPoints = (int)($this->weights['severityBase'][$severityUpper] ?? 20);
        // Confidence adjusts priority slightly within band; high confidence never turns LOW into CRITICAL
        $confidencePoints = (int)round($confidence * (int)$this->weights['confidenceMaxPoints']);

        $indicatorCount = $this->countSupportingIndicators($normalized, $preScreening);
        $indicatorPoints = min(
            (int)$this->weights['maxIndicatorPoints'],
            $indicatorCount * (int)$this->weights['perIndicatorPoints']
        );

        $repeatIncidents = max(0, (int)($historyContext['repeatedIncidentsCount'] ?? 0));
        $repeatIncidentPoints = min(
            (int)$this->weights['maxRepeatIncidentPoints'],
            $repeatIncidents * (int)$this->weights['perRepeatIncidentPoints']
        );

        $hasRecentEscalation = !empty($historyContext['recentEscalation'])
            || !empty($preScreening['groomingIndicators']['escalatingPattern'])
            || in_array((string)($historyContext['escalationProgression'] ?? 'none'), ['gradual_escalation', 'sudden_shift', 'repeated_pattern'], true);
        $escalationPoints = $hasRecentEscalation ? (int)$this->weights['escalationBonus'] : 0;

        $crossCategoryBonus = !empty($preScreening['contextualCorrelation']['hasCrossCategoryPattern']) ? 5 : 0;

        $priorConfirmed = max(0, (int)($historyContext['priorConfirmedEventsCount'] ?? 0));
        $priorFalsePositives = max(0, (int)($historyContext['priorFalsePositiveCount'] ?? 0));
        $priorAdjustment = ($priorConfirmed > 0 ? (int)$this->weights['priorConfirmedBonus'] : 0)
            - ($priorFalsePositives > 0 ? (int)$this->weights['priorFalsePositiveDampen'] : 0);

        $ruleSignalPoints = $ruleCorroborated ? (int)$this->weights['ruleSignalBonus'] : 0;

        $rawScore = $severityPoints
            + $confidencePoints
            + $indicatorPoints
            + $repeatIncidentPoints
            + $escalationPoints
            + $crossCategoryBonus
            + $priorAdjustment
            + $ruleSignalPoints;

        $riskScore = max(0, min(100, $rawScore));
        $riskBand = $this->resolveRiskBand($riskScore);

        $shouldEscalate = (new SafetyRuleEngine())->shouldEscalateToSafetyEvent($normalized, $policy);

        return [
            'effectiveSeverity' => $severityUpper,
            'confidence' => $confidence,
            'riskScore' => $riskScore,
            'riskBand' => $riskBand,
            'scoringVersion' => self::SCORING_VERSION,
            'isEngineeringThreshold' => true,
            'confidenceIsNotAbuseProbability' => true,
            'ruleCorroborated' => $ruleCorroborated,
            'supportingIndicatorCount' => $indicatorCount,
            'requiresHumanReview' => $shouldEscalate || !empty($normalized['recommended_review']),
            'autoEnforcementAllowed' => false,
            'automatedActionBoundaries' => self::getAutomatedActionBoundaries(),
            'componentBreakdown' => [
                'severityPoints' => $severityPoints,
                'confidencePoints' => $confidencePoints,
                'indicatorPoints' => $indicatorPoints,
                'repeatIncidentPoints' => $repeatIncidentPoints,
                'escalationPoints' => $escalationPoints,
                'crossCategoryBonus' => $crossCategoryBonus,
                'priorEventAdjustment' => $priorAdjustment,
                'ruleSignalPoints' => $ruleSignalPoints,
            ],
        ];
    }

    public function resolveRiskBand(int $score): string
    {
        foreach ($this->bands as $band => [$min, $max]) {
            if ($score >= $min && $score <= $max) {
                return $band;
            }
        }
        return $score >= 80 ? 'critical' : 'informational';
    }

    /**
     * @param array<string, mixed> $normalized
     * @param array<string, mixed> $preScreening
     */
    private function countSupportingIndicators(array $normalized, array $preScreening): int
    {
        $signalsCount = count((array)($normalized['signals'] ?? []));
        $groomCount = (int)($preScreening['groomingIndicators']['indicatorCount'] ?? 0);
        $cbCount = count((array)($preScreening['cyberbullyingIndicators']['matchedIndicators'] ?? []));
        $piiCount = count((array)($preScreening['piiAndLinkSignals']['pii']['detectedTypes'] ?? []));
        $urlCount = count((array)($preScreening['piiAndLinkSignals']['links']['suspiciousUrls'] ?? []));

        return max($signalsCount, $groomCount + $cbCount + $piiCount + $urlCount);
    }

    /**
     * @return array<string, bool>
     */
    public static function getAutomatedActionBoundaries(): array
    {
        return [
            'banAccount' => false,
            'permanentlyBlockChild' => false,
            'deleteAccount' => false,
            'accuseCriminalActivity' => false,
            'contactLawEnforcement' => false,
            'triggerSos' => false,
        ];
    }
}
