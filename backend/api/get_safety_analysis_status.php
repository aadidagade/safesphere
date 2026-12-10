<?php
// backend/api/get_safety_analysis_status.php - Guardian-only operational status of future-ready AI safety architecture
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('GET');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $runtime = SafetyRuleEngine::getRuntimeConfig();
    $linkedChildIds = getGuardianLinkedChildIds($pdo, (string)$authUser['id']);
    $queueSummary = (new AnalysisQueueService())->getQueueSummaryForChildren($pdo, $linkedChildIds);

    $disclaimer = match ($runtime['mode']) {
        'mock' => 'Development MOCK mode is active. Outputs are simulated test fixtures and do not represent real AI analysis.',
        'provider' => 'External safety provider adapter is configured for server-side analysis jobs.',
        default => 'Automated AI safety analysis is DISABLED. Messages are never sent to external AI models; safety alerts come from manual reports, Emergency SOS, and optional high-level rules.',
    };

    sendSuccess('Safety analysis architecture status retrieved.', [
        'enabled' => (bool)$runtime['enabled'],
        'mode' => (string)$runtime['mode'],
        'provider' => (string)$runtime['provider'],
        'statusLabel' => (string)$runtime['statusLabel'],
        'requiresHumanReview' => true,
        'autoEnforcement' => false,
        'disclaimer' => $disclaimer,
        'futureRiskCategories' => SafetyRuleEngine::getSupportedCategories(),
        'queueSummary' => $queueSummary,
    ]);
} catch (Throwable $e) {
    safeLogException('get_safety_analysis_status', $e);
    sendError('Failed to retrieve safety analysis status.', 500, 'INTERNAL_ERROR');
}
