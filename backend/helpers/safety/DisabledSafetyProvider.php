<?php
// backend/helpers/safety/DisabledSafetyProvider.php - Explicit no-op safety provider when AI analysis is disabled

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

class DisabledSafetyProvider implements SafetyProviderInterface
{
    public function getProviderName(): string
    {
        return 'disabled';
    }

    public function getModelVersion(): string
    {
        return 'disabled';
    }

    public function isMock(): bool
    {
        return false;
    }

    public function analyze(array $request): array
    {
        throw new RuntimeException('Safety analysis is disabled by server configuration (ANALYSIS_DISABLED).');
    }
}
