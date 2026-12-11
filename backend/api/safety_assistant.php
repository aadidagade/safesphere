<?php
// backend/api/safety_assistant.php - Authenticated child-only AI Safety Assistant endpoint
require_once __DIR__ . '/../config/bootstrap.php';

requireMethods(['GET', 'POST']);

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['child']);

    $childId = (string)$authUser['id'];
    $service = new SafetyAssistantService();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        sendSuccess('Safety assistant state retrieved.', $service->getSessionState($pdo, $childId));
    }

    $input = readJsonInput();
    $action = validateEnumValue(
        validateOptionalString($input, ['action'], 'Action', 20, 'ask'),
        ['ask', 'reset'],
        'assistant action'
    );

    if ($action === 'reset') {
        $service->resetSession($pdo, $childId);
        sendSuccess('Safety assistant conversation reset.', $service->getSessionState($pdo, $childId));
    }

    // Rate limit per child account (max 20 questions per 60 seconds)
    recordRateLimitHit($pdo, buildRateLimitBucketKey('safety_assistant', $childId), 20, 60);

    $message = validateRequiredString($input, ['message', 'question'], 'message', 1, SafetyAssistantService::MAX_MESSAGE_CHARS);
    $reply = $service->askQuestion($pdo, $childId, $message);

    sendSuccess('Safety assistant response ready.', $reply);
} catch (InvalidArgumentException $e) {
    sendError($e->getMessage(), 400, 'VALIDATION_ERROR');
} catch (Throwable $e) {
    safeLogException('safety_assistant', $e);
    sendError('Safety assistant is temporarily unavailable.', 500, 'INTERNAL_ERROR');
}
