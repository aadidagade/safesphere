<?php
// backend/helpers/safety/SafetyRuleEngine.php - Central policy, mode resolution, risk taxonomy & escalation thresholds

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

class SafetyRuleEngine
{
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
            $provider = ($rawProvider === '' || $rawProvider === 'none') ? 'external' : $rawProvider;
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
        return self::FUTURE_RISK_CATEGORIES[$categoryKey] ?? ucwords(str_replace('_', ' ', $categoryKey));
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
        if (empty($normalizedResult['riskDetected'])) {
            return false;
        }
        $category = (string)($normalizedResult['riskCategory'] ?? 'none');
        if ($category === 'none' || $category === '') {
            return false;
        }

        $severity = (string)($normalizedResult['severity'] ?? 'none');
        $minSeverity = (string)($policy['minSeverity'] ?? 'medium');
        $sevRank = self::SEVERITY_RANK[$severity] ?? 0;
        $minRank = self::SEVERITY_RANK[$minSeverity] ?? 2;
        if ($sevRank < $minRank || $sevRank <= 0) {
            return false;
        }

        $confidence = (float)($normalizedResult['confidenceScore'] ?? 0.0);
        $catRule = $policy['categoryThresholds'][$category] ?? null;
        $threshold = is_array($catRule)
            ? (float)($catRule['confidenceThreshold'] ?? 0.70)
            : (float)($policy['defaultConfidenceThreshold'] ?? 0.70);

        return $confidence >= $threshold;
    }
}
