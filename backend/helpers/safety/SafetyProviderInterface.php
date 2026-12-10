<?php
// backend/helpers/safety/SafetyProviderInterface.php - Contract for future safety-analysis providers

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

interface SafetyProviderInterface
{
    public function getProviderName(): string;

    public function getModelVersion(): string;

    public function isMock(): bool;

    /**
     * Analyze a data-minimized, authorized analysis request and return structured fields
     * validated downstream by AnalysisResultNormalizer before persistence.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    public function analyze(array $request): array;
}
