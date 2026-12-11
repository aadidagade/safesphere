<?php
// backend/helpers/safety/AnalysisResultNormalizer.php - Strict validation & normalization of provider responses

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

class AnalysisResultNormalizer
{
    private const LEGACY_REQUIRED_KEYS = [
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

    private const CANONICAL_REQUIRED_KEYS = [
        'risk_detected',
        'category',
        'severity',
        'confidence',
        'evidence_references',
        'explanation',
        'signals',
        'recommended_review',
        'analysis_version',
    ];

    /**
     * Strictly validate a raw provider response before risk scoring, persistence, or escalation.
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

        $hasCanonical = array_key_exists('risk_detected', $rawResponse) || array_key_exists('category', $rawResponse);
        $hasLegacy = array_key_exists('riskDetected', $rawResponse) || array_key_exists('riskCategory', $rawResponse);

        if ($hasCanonical) {
            foreach (self::CANONICAL_REQUIRED_KEYS as $key) {
                if (!array_key_exists($key, $rawResponse)) {
                    throw new InvalidArgumentException("Provider response missing required field: {$key} (INVALID_PROVIDER_RESPONSE).");
                }
            }
        } elseif ($hasLegacy) {
            foreach (self::LEGACY_REQUIRED_KEYS as $key) {
                if (!array_key_exists($key, $rawResponse)) {
                    throw new InvalidArgumentException("Provider response missing required field: {$key} (INVALID_PROVIDER_RESPONSE).");
                }
            }
        } else {
            throw new InvalidArgumentException('Provider response missing safety classification fields (INVALID_PROVIDER_RESPONSE).');
        }

        $rawRiskDetected = $hasCanonical ? $rawResponse['risk_detected'] : $rawResponse['riskDetected'];
        if (!is_bool($rawRiskDetected)) {
            throw new InvalidArgumentException('risk_detected must be strictly boolean (INVALID_PROVIDER_RESPONSE).');
        }
        $riskDetected = $rawRiskDetected;

        $rawCategory = (string)($hasCanonical ? $rawResponse['category'] : $rawResponse['riskCategory']);
        $canonicalCategory = SafetyRuleEngine::normalizeCategoryKey($rawCategory);
        if ($canonicalCategory === null) {
            throw new InvalidArgumentException("Unsupported risk category: {$rawCategory} (INVALID_PROVIDER_RESPONSE).");
        }
        if ($riskDetected && $canonicalCategory === 'NONE') {
            throw new InvalidArgumentException('risk_detected=true cannot specify category=NONE (INVALID_PROVIDER_RESPONSE).');
        }

        $severityUpper = SafetyRuleEngine::normalizeSeverityLevel((string)$rawResponse['severity']);
        if ($severityUpper === null) {
            throw new InvalidArgumentException("Invalid severity: {$rawResponse['severity']} (INVALID_PROVIDER_RESPONSE).");
        }
        if ($riskDetected && $severityUpper === 'NONE') {
            throw new InvalidArgumentException('risk_detected=true requires severity above NONE (INVALID_PROVIDER_RESPONSE).');
        }

        $rawConfidence = $hasCanonical ? $rawResponse['confidence'] : $rawResponse['confidenceScore'];
        if (!is_numeric($rawConfidence)) {
            throw new InvalidArgumentException('confidence must be numeric (INVALID_PROVIDER_RESPONSE).');
        }
        $confidence = (float)$rawConfidence;
        if (!is_finite($confidence) || $confidence < 0.0 || $confidence > 1.0) {
            throw new InvalidArgumentException('confidence must be between 0.0 and 1.0 (INVALID_PROVIDER_RESPONSE).');
        }
        $confidence = round($confidence, 4);

        $rawEvidence = $hasCanonical ? $rawResponse['evidence_references'] : $rawResponse['evidenceReferences'];
        if (!is_array($rawEvidence)) {
            throw new InvalidArgumentException('evidence_references must be an array (INVALID_PROVIDER_RESPONSE).');
        }

        $allowedMessageIds = $this->extractAllowedMessageIds($request);
        $evidenceRefs = [];
        foreach (array_slice($rawEvidence, 0, 10) as $ref) {
            $cleanRef = substr(trim((string)$ref), 0, 160);
            if ($cleanRef === '') {
                continue;
            }
            if (!empty($allowedMessageIds) && !$this->isReferenceGrounded($cleanRef, $allowedMessageIds)) {
                throw new InvalidArgumentException("Evidence reference {$cleanRef} does not match any supplied message ID (INVALID_PROVIDER_RESPONSE).");
            }
            $evidenceRefs[] = $cleanRef;
        }

        if (!is_string($rawResponse['explanation'])) {
            throw new InvalidArgumentException('explanation must be a string (INVALID_PROVIDER_RESPONSE).');
        }
        $explanation = trim($rawResponse['explanation']);
        if ($riskDetected && $explanation === '') {
            throw new InvalidArgumentException('explanation must be non-empty when risk_detected=true (INVALID_PROVIDER_RESPONSE).');
        }
        if (!$riskDetected && $explanation === '' && !$hasCanonical) {
            throw new InvalidArgumentException('explanation must be a non-empty string (INVALID_PROVIDER_RESPONSE).');
        }
        if ($provider->isMock() && $explanation !== '' && !str_contains(strtoupper($explanation), 'SIMULATED') && !str_contains(strtoupper($explanation), 'MOCK')) {
            $explanation = '[SIMULATED MOCK RESULT] ' . $explanation;
        }
        $explanation = substr($explanation, 0, 1000);

        $signals = [];
        if (array_key_exists('signals', $rawResponse)) {
            if (!is_array($rawResponse['signals'])) {
                throw new InvalidArgumentException('signals must be an array (INVALID_PROVIDER_RESPONSE).');
            }
            foreach (array_slice($rawResponse['signals'], 0, 12) as $sig) {
                $cleanSig = substr(trim((string)$sig), 0, 160);
                if ($cleanSig !== '') {
                    $signals[] = $cleanSig;
                }
            }
        }

        if (array_key_exists('recommended_review', $rawResponse)) {
            if (!is_bool($rawResponse['recommended_review'])) {
                throw new InvalidArgumentException('recommended_review must be strictly boolean (INVALID_PROVIDER_RESPONSE).');
            }
            $recommendedReview = $rawResponse['recommended_review'];
        } else {
            $recommendedReview = $riskDetected && $severityUpper !== 'NONE';
        }

        $analysisVersion = substr(trim((string)($rawResponse['analysis_version'] ?? '1.0')), 0, 32);
        if ($analysisVersion === '') {
            $analysisVersion = '1.0';
        }

        $recommendedAction = substr(trim((string)($rawResponse['recommendedAction'] ?? '')), 0, 500);
        if ($recommendedAction === '') {
            $recommendedAction = $recommendedReview
                ? 'Review in Guardian Safety Queue before taking any manual action.'
                : 'No action required.';
        }

        $providerName = substr(trim((string)($rawResponse['providerName'] ?? $provider->getProviderName())), 0, 64);
        $modelVersion = substr(trim((string)($rawResponse['modelVersion'] ?? $provider->getModelVersion())), 0, 64);
        if ($providerName === '' || $modelVersion === '') {
            throw new InvalidArgumentException('providerName and modelVersion must be non-empty strings (INVALID_PROVIDER_RESPONSE).');
        }

        $rawMeta = $rawResponse['processingMetadata'] ?? [];
        if (!is_array($rawMeta)) {
            throw new InvalidArgumentException('processingMetadata must be an array (INVALID_PROVIDER_RESPONSE).');
        }
        $meta = $rawMeta;
        $meta['simulated'] = $provider->isMock();
        $meta['requiresHumanReview'] = true;
        $meta['purpose'] = (string)($request['analysisPurpose'] ?? ($meta['purpose'] ?? 'message_safety'));
        $meta['analysisVersion'] = $analysisVersion;

        $compatCategory = SafetyRuleEngine::getCompatCategoryKey($canonicalCategory);
        $severityLower = strtolower($severityUpper);

        return [
            // Canonical Phase 13 fields
            'risk_detected' => $riskDetected,
            'category' => $canonicalCategory,
            'severity' => $severityUpper,
            'confidence' => $confidence,
            'evidence_references' => $evidenceRefs,
            'explanation' => $explanation,
            'signals' => $signals,
            'recommended_review' => $recommendedReview,
            'analysis_version' => $analysisVersion,

            // Phase 10 / 12 compatible fields
            'riskDetected' => $riskDetected,
            'riskCategory' => $compatCategory,
            'severityLower' => $severityLower,
            'confidenceScore' => $confidence,
            'evidenceReferences' => $evidenceRefs,
            'recommendedAction' => $recommendedAction,
            'providerName' => $providerName,
            'modelVersion' => $modelVersion,
            'isMock' => $provider->isMock(),
            'processingMetadata' => $meta,
        ];
    }

    /**
     * @param array<string, mixed> $request
     * @return array<int, string>
     */
    private function extractAllowedMessageIds(array $request): array
    {
        $ids = [];
        if (!empty($request['allowedMessageIds']) && is_array($request['allowedMessageIds'])) {
            foreach ($request['allowedMessageIds'] as $id) {
                $clean = trim((string)$id);
                if ($clean !== '') {
                    $ids[] = $clean;
                }
            }
        }
        if (!empty($request['messageRef']['messageId'])) {
            $ids[] = trim((string)$request['messageRef']['messageId']);
        }
        if (!empty($request['contextWindow']) && is_array($request['contextWindow'])) {
            foreach ($request['contextWindow'] as $item) {
                if (!empty($item['messageId'])) {
                    $ids[] = trim((string)$item['messageId']);
                }
            }
        }
        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * Ensure every cited evidence reference corresponds to a supplied message ID
     * (either exact `<msgId>` or structured `msg:<msgId>:...` tag).
     *
     * @param array<int, string> $allowedMessageIds
     */
    private function isReferenceGrounded(string $ref, array $allowedMessageIds): bool
    {
        if (in_array($ref, $allowedMessageIds, true)) {
            return true;
        }
        if (str_starts_with($ref, 'msg:')) {
            $parts = explode(':', $ref, 3);
            if (isset($parts[1]) && in_array(trim($parts[1]), $allowedMessageIds, true)) {
                return true;
            }
        }
        return false;
    }
}
