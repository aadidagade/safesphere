<?php
// backend/api/summarize_safety_event.php - Guardian-only evidence-grounded AI summary for a safety event
require_once __DIR__ . '/../config/bootstrap.php';

requireMethod('POST');

try {
    $pdo = getDbConnection();
    $authUser = requireAuth($pdo);
    requireRole($authUser, ['guardian']);

    $input = readJsonInput();
    $eventId = validateIdentifierId(
        validateRequiredString($input, ['eventId', 'event_id', 'id'], 'eventId', 1, 64),
        'eventId'
    );

    $result = (new GuardianSummaryService())->summarizeEvent($pdo, $eventId, (string)$authUser['id']);
    sendSuccess('Safety event summary retrieved.', $result);
} catch (RuntimeException $e) {
    if (str_contains($e->getMessage(), 'NOT_FOUND')) {
        sendError('Safety event not found.', 404, 'NOT_FOUND');
    }
    safeLogException('summarize_safety_event', $e);
    sendError('Unable to generate safety event summary right now.', 503, 'SUMMARY_UNAVAILABLE');
} catch (Throwable $e) {
    safeLogException('summarize_safety_event', $e);
    sendError('Failed to summarize safety event.', 500, 'INTERNAL_ERROR');
}
