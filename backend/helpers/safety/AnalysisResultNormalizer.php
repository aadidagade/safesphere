<?php
// backend/helpers/safety/AnalysisResultNormalizer.php - Strict validation & normalization of provider responses

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

class AnalysisResultNormalizer
{
    private const REQUIRED_KEYS = [
        'riskDetected',
        'riskCategory',
        'severity',
        'confidenceScore',
        'evidenceReferences',
        'explanation',
        'recommendedAction',
        'providerName',
        'modelVersion',
        'processingMetadata',
    ];

    /**
     * Strictly validate a raw provider response before persisting or escalating.
     *
     * @param mixed $rawResponse
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    public function normalize($rawResponse, array $request, SafetyProviderInterface $provider): array
    {
        if (!is_array($rawResponse)) {
            throw new InvalidArgumentException('Provider response must be a structured array (INVALID_PROVIDER_RESPONSE).');
        }

        foreach (self::REQUIRED_KEYS as $key) {
            if (!array_key_exists($key, $rawResponse)) {
                throw new InvalidArgumentException("Provider response missing required field: {$key} (INVALID_PROVIDER_RESPONSE).");
            }
        }

        if (!is_bool($rawResponse['riskDetected'])) {
            throw new InvalidArgumentException('riskDetected must be strictly boolean (INVALID_PROVIDER_RESPONSE).');
        }
        $riskDetected = $rawResponse['riskDetected'];

        $riskCategory = strtolower(trim((string)$rawResponse['riskCategory']));
        if ($riskCategory === '' || !array_key_exists($riskCategory, SafetyRuleEngine::FUTURE_RISK_CATEGORIES)) {
            throw new InvalidArgumentException("Unsupported riskCategory: {$riskCategory} (INVALID_PROVIDER_RESPONSE).");
        }
        if ($riskDetected && $riskCategory === 'none') {
            throw new InvalidArgumentException('riskDetected=true cannot specify riskCategory=none (INVALID_PROVIDER_RESPONSE).');
        }

        $severity = strtolower(trim((string)$rawResponse['severity']));
        if (!array_key_exists($severity, SafetyRuleEngine::SEVERITY_RANK)) {
            throw new InvalidArgumentException("Invalid severity: {$severity} (INVALID_PROVIDER_RESPONSE).");
        }
        if ($riskDetected && $severity === 'none') {
            throw new InvalidArgumentException('riskDetected=true requires severity above none (INVALID_PROVIDER_RESPONSE).');
        }

        if (!is_numeric($rawResponse['confidenceScore'])) {
            throw new InvalidArgumentException('confidenceScore must be numeric (INVALID_PROVIDER_RESPONSE).');
        }
        $confidence = (float)$rawResponse['confidenceScore'];
        if (!is_finite($confidence) || $confidence < 0.0 || $confidence > 1.0) {
            throw new InvalidArgumentException('confidenceScore must be between 0.0 and 1.0 (INVALID_PROVIDER_RESPONSE).');
        }
        $confidence = round($confidence, 4);

        if (!is_array($rawResponse['evidenceReferences'])) {
            throw new InvalidArgumentException('evidenceReferences must be an array (INVALID_PROVIDER_RESPONSE).');
        }
        $evidenceRefs = [];
        foreach (array_slice($rawResponse['evidenceReferences'], 0, 10) as $ref) {
            $cleanRef = substr(trim((string)$ref), 0, 160);
            if ($cleanRef !== '') {
                $evidenceRefs[] = $cleanRef;
            }
        }

        $explanation = trim((string)$rawResponse['explanation']);
        if ($explanation === '') {
            throw new InvalidArgumentException('explanation must be a non-empty string (INVALID_PROVIDER_RESPONSE).');
        }
        if ($provider->isMock() && !str_contains(strtoupper($explanation), 'SIMULATED') && !str_contains(strtoupper($explanation), 'MOCK')) {
            $explanation = '[SIMULATED MOCK RESULT] ' . $explanation;
        }
        $explanation = substr($explanation, 0, 1000);

        $recommendedAction = substr(trim((string)$rawResponse['recommendedAction']), 0, 500);
        if ($recommendedAction === '') {
            $recommendedAction = 'Review in Guardian Safety Queue before taking any manual action.';
        }

        $providerName = substr(trim((string)$rawResponse['providerName']), 0, 64);
        $modelVersion = substr(trim((string)$rawResponse['modelVersion']), 0, 64);
        if ($providerName === '' || $modelVersion === '') {
            throw new InvalidArgumentException('providerName and modelVersion must be non-empty strings (INVALID_PROVIDER_RESPONSE).');
        }

        if (!is_array($rawResponse['processingMetadata'])) {
            throw new InvalidArgumentException('processingMetadata must be an array (INVALID_PROVIDER_RESPONSE).');
        }
        $meta = $rawResponse['processingMetadata'];
        $meta['simulated'] = $provider->isMock();
        $meta['requiresHumanReview'] = true;
        $meta['purpose'] = (string)($request['analysisPurpose'] ?? ($meta['purpose'] ?? 'message_safety'));

        return [
            'riskDetected' => $riskDetected,
            'riskCategory' => $riskCategory,
            'severity' => $severity,
            'confidenceScore' => $confidence,
            'evidenceReferences' => $evidenceRefs,
            'explanation' => $explanation,
            'recommendedAction' => $recommendedAction,
            'providerName' => $providerName,
            'modelVersion' => $modelVersion,
            'isMock' => $provider->isMock(),
            'processingMetadata' => $meta,
        ];
    }
}
