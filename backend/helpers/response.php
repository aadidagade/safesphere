<?php
// backend/helpers/response.php - Consistent JSON API response helpers

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

function sendJsonResponse(array $payload, int $statusCode = 200): void {
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit();
}

function sendSuccess(string $message = 'Operation completed', $data = null, int $statusCode = 200): void {
    if ($data === null || (is_array($data) && count($data) === 0)) {
        $data = new stdClass();
    }

    sendJsonResponse([
        'success' => true,
        'message' => $message,
        'data' => $data,
    ], $statusCode);
}

function sendError(string $message, int $statusCode = 400, string $code = 'BAD_REQUEST', $errors = null): void {
    $payload = [
        'success' => false,
        'message' => $message,
        'error' => $message,
        'code' => $code,
        'data' => $errors !== null ? $errors : new stdClass(),
    ];

    sendJsonResponse($payload, $statusCode);
}

function safeLogException(string $context, Throwable $e): void {
    error_log("[SafeSphere][{$context}] " . get_class($e) . ": " . $e->getMessage());
}
