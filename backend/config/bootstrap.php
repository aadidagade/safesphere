<?php
// backend/config/bootstrap.php - Unified initialization for all PHP REST endpoints

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

require_once __DIR__ . '/env.php';

loadSafeSphereEnv();

// Standardize PHP runtime clock to UTC (paired with MySQL SET time_zone = '+00:00')
date_default_timezone_set('UTC');

// Never leak raw PHP errors, SQL diagnostics, or paths in HTTP JSON output
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once dirname(__DIR__) . '/helpers/response.php';
require_once dirname(__DIR__) . '/helpers/rate_limit.php';
require_once __DIR__ . '/cors.php';
require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/helpers/validation.php';
require_once dirname(__DIR__) . '/helpers/auth.php';
require_once dirname(__DIR__) . '/helpers/authorize.php';
require_once dirname(__DIR__) . '/helpers/domain.php';
require_once dirname(__DIR__) . '/helpers/notification_service.php';
require_once dirname(__DIR__) . '/helpers/storage_service.php';
require_once dirname(__DIR__) . '/helpers/screen_time_service.php';
require_once dirname(__DIR__) . '/helpers/activity_service.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyProviderInterface.php';
require_once dirname(__DIR__) . '/helpers/safety/DisabledSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/MockSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/DeepSeekSafetyProvider.php';
require_once dirname(__DIR__) . '/helpers/safety/FutureExternalAIProviderAdapter.php';
require_once dirname(__DIR__) . '/helpers/safety/ContextualCorrelationService.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyRuleEngine.php';
require_once dirname(__DIR__) . '/helpers/safety/GroomingRiskAnalyzer.php';
require_once dirname(__DIR__) . '/helpers/safety/CyberbullyingHarassmentAnalyzer.php';
require_once dirname(__DIR__) . '/helpers/safety/PiiAndLinkSafetyAnalyzer.php';
require_once dirname(__DIR__) . '/helpers/safety/RiskScoringService.php';
require_once dirname(__DIR__) . '/helpers/safety/GuardianSummaryService.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyAssistantService.php';
require_once dirname(__DIR__) . '/helpers/safety/ContextBuilderService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisResultNormalizer.php';
require_once dirname(__DIR__) . '/helpers/safety/SafetyEventService.php';
require_once dirname(__DIR__) . '/helpers/safety/AnalysisQueueService.php';
require_once dirname(__DIR__) . '/helpers/safety/MessageAnalysisService.php';
require_once dirname(__DIR__) . '/helpers/monitoring.php';

initApiLatencyMonitor();
applyCorsAndSecurityHeaders();
