<?php
// backend/helpers/safety/FutureExternalAIProviderAdapter.php - Server-side adapter stub for a future external AI provider

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Architectural extension point for future server-side external AI model integration
 * (e.g., an isolated HTTPS moderation service configured solely via server-side environment secrets).
 *
 * IMPORTANT:
 * - Never performs external network requests or requires API keys in Phase 10.
 * - Frontend clients must NEVER configure or receive provider API keys.
 */
class FutureExternalAIProviderAdapter implements SafetyProviderInterface
{
    private string $configuredProvider;

    public function __construct(string $configuredProvider = 'external')
    {
        $this->configuredProvider = trim($configuredProvider) ?: 'external';
    }

    public function getProviderName(): string
    {
        return $this->configuredProvider;
    }

    public function getModelVersion(): string
    {
        return 'unconfigured-external-stub';
    }

    public function isMock(): bool
    {
        return false;
    }

    public function analyze(array $request): array
    {
        throw new RuntimeException(
            'External AI safety inference is not active in this SafeSphere build (PROVIDER_NOT_CONFIGURED).'
        );
    }
}
