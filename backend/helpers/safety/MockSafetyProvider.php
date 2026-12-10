<?php
// backend/helpers/safety/MockSafetyProvider.php - Deterministic mock provider for development & automated tests ONLY

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

class MockSafetyProvider implements SafetyProviderInterface
{
    /** @var callable|null */
    private $customHandler;

    public function __construct(?callable $customHandler = null)
    {
        $this->customHandler = $customHandler;
    }

    public function getProviderName(): string
    {
        return 'mock_safety_provider';
    }

    public function getModelVersion(): string
    {
        return 'mock-v1.0-dev';
    }

    public function isMock(): bool
    {
        return true;
    }

    public function analyze(array $request): array
    {
        $startedAt = microtime(true);

        if ($this->customHandler !== null) {
            return ($this->customHandler)($request);
        }

        $targetExcerpt = strtolower((string)($request['messageRef']['excerpt'] ?? ''));
        $riskDetected = false;
        $riskCategory = 'none';
        $severity = 'none';
        $confidence = 0.05;
        $recommendedAction = 'No action required. Simulated mock check found no test triggers.';
        $explanation = '[SIMULATED MOCK RESULT — NOT REAL AI] No mock test indicators matched.';
        $evidenceRefs = [];

        $msgId = (string)($request['messageRef']['messageId'] ?? 'unknown');

        if (str_contains($targetExcerpt, 'keep this secret') || str_contains($targetExcerpt, 'dont tell your parents')) {
            $riskDetected = true;
            $riskCategory = 'secrecy_requests';
            $severity = 'high';
            $confidence = 0.88;
            $recommendedAction = 'Queue for authorized guardian human review.';
            $explanation = '[SIMULATED MOCK RESULT — NOT REAL AI] Mock fixture matched secrecy solicitation indicator.';
            $evidenceRefs = ["msg:{$msgId}:mock_secrecy_fixture"];
        } elseif (str_contains($targetExcerpt, 'home address') || str_contains($targetExcerpt, 'phone number')) {
            $riskDetected = true;
            $riskCategory = 'sensitive_pii_sharing';
            $severity = 'high';
            $confidence = 0.84;
            $recommendedAction = 'Queue for authorized guardian human review regarding personal data boundaries.';
            $explanation = '[SIMULATED MOCK RESULT — NOT REAL AI] Mock fixture matched sensitive personal info indicator.';
            $evidenceRefs = ["msg:{$msgId}:mock_pii_fixture"];
        } elseif (str_contains($targetExcerpt, 'mock_low_signal')) {
            $riskDetected = true;
            $riskCategory = 'harassment';
            $severity = 'low';
            $confidence = 0.45;
            $recommendedAction = 'Log analysis observation without escalating to guardian alert.';
            $explanation = '[SIMULATED MOCK RESULT — NOT REAL AI] Simulated low-severity signal below escalation threshold.';
            $evidenceRefs = ["msg:{$msgId}:mock_low_fixture"];
        }

        $elapsedMs = max(1, (int)round((microtime(true) - $startedAt) * 1000));

        return [
            'riskDetected' => $riskDetected,
            'riskCategory' => $riskCategory,
            'severity' => $severity,
            'confidenceScore' => $confidence,
            'evidenceReferences' => $evidenceRefs,
            'explanation' => $explanation,
            'recommendedAction' => $recommendedAction,
            'providerName' => $this->getProviderName(),
            'modelVersion' => $this->getModelVersion(),
            'processingMetadata' => [
                'simulated' => true,
                'externalNetworkCall' => false,
                'latencyMs' => $elapsedMs,
                'contextWindowSize' => count((array)($request['contextWindow'] ?? [])),
                'purpose' => (string)($request['analysisPurpose'] ?? 'message_safety'),
            ],
        ];
    }
}
