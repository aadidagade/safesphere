<?php
// backend/helpers/notification_service.php - Abstract notification delivery service with mock SMS/email/push & DB in-app adapters

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

interface NotificationChannelAdapter
{
    public function getChannel(): string;

    public function getProviderName(): string;

    public function isSimulated(): bool;

    /**
     * @param array<string, mixed> $payload
     * @return array{ok:bool,status:string,provider:string,isSimulated:bool,providerMessageId:?string,errorCode:?string,errorMessage:?string}
     */
    public function send(array $payload): array;
}

abstract class AbstractNotificationAdapter implements NotificationChannelAdapter
{
    protected function buildResult(
        bool $ok,
        string $status,
        ?string $providerMessageId = null,
        ?string $errorCode = null,
        ?string $errorMessage = null
    ): array {
        return [
            'ok' => $ok,
            'status' => $status,
            'provider' => $this->getProviderName(),
            'isSimulated' => $this->isSimulated(),
            'providerMessageId' => $providerMessageId,
            'errorCode' => $errorCode,
            'errorMessage' => $errorMessage,
        ];
    }

    protected function shouldSimulateFailure(array $payload): bool
    {
        if (!empty($payload['simulateFailure'])) {
            return true;
        }
        $dest = trim((string)($payload['destination'] ?? ''));
        return strcasecmp($dest, 'fail') === 0 || str_contains(strtolower($dest), 'simulate-fail');
    }
}

class InAppNotificationAdapter extends AbstractNotificationAdapter
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function getChannel(): string
    {
        return 'in_app';
    }

    public function getProviderName(): string
    {
        return 'safesphere_in_app_db';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function send(array $payload): array
    {
        if ($this->shouldSimulateFailure($payload)) {
            return $this->buildResult(false, 'failed', null, 'SIMULATED_IN_APP_FAILURE', 'In-app delivery test failure triggered.');
        }

        $userId = trim((string)($payload['recipientId'] ?? ''));
        if ($userId === '') {
            return $this->buildResult(false, 'failed', null, 'MISSING_USER_ID', 'Target user ID is missing for in-app alert.');
        }

        $notifId = createUserNotification(
            $this->pdo,
            $userId,
            isset($payload['actorUserId']) ? (string)$payload['actorUserId'] : null,
            (string)($payload['type'] ?? 'sos'),
            (string)($payload['title'] ?? 'Emergency SOS Alert'),
            isset($payload['body']) ? (string)$payload['body'] : null,
            isset($payload['referenceType']) ? (string)$payload['referenceType'] : 'sos_request',
            isset($payload['referenceId']) ? (string)$payload['referenceId'] : null
        );

        return $this->buildResult(true, 'sent', $notifId);
    }
}

class MockSmsNotificationAdapter extends AbstractNotificationAdapter
{
    public function getChannel(): string
    {
        return 'sms';
    }

    public function getProviderName(): string
    {
        return 'mock_sms_adapter';
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function send(array $payload): array
    {
        if ($this->shouldSimulateFailure($payload)) {
            return $this->buildResult(false, 'failed', null, 'MOCK_SMS_DELIVERY_FAILED', 'Simulated SMS gateway failure (development mock).');
        }

        $phone = trim((string)($payload['destination'] ?? ''));
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if (strlen($digits) < 7) {
            return $this->buildResult(false, 'failed', null, 'INVALID_PHONE_FORMAT', 'Cannot dispatch SMS: phone number has fewer than 7 digits.');
        }

        return $this->buildResult(true, 'simulated', 'sim_sms_' . bin2hex(random_bytes(6)));
    }
}

class MockEmailNotificationAdapter extends AbstractNotificationAdapter
{
    public function getChannel(): string
    {
        return 'email';
    }

    public function getProviderName(): string
    {
        return 'mock_email_adapter';
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function send(array $payload): array
    {
        if ($this->shouldSimulateFailure($payload)) {
            return $this->buildResult(false, 'failed', null, 'MOCK_EMAIL_DELIVERY_FAILED', 'Simulated Email transport failure (development mock).');
        }

        $email = trim((string)($payload['destination'] ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->buildResult(false, 'failed', null, 'INVALID_EMAIL_ADDRESS', 'Cannot dispatch Email: valid email address is required.');
        }

        return $this->buildResult(true, 'simulated', 'sim_mail_' . bin2hex(random_bytes(6)));
    }
}

class MockPushNotificationAdapter extends AbstractNotificationAdapter
{
    public function getChannel(): string
    {
        return 'push';
    }

    public function getProviderName(): string
    {
        return 'mock_push_adapter';
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function send(array $payload): array
    {
        if ($this->shouldSimulateFailure($payload)) {
            return $this->buildResult(false, 'failed', null, 'MOCK_PUSH_DELIVERY_FAILED', 'Simulated Push service failure (development mock).');
        }

        $dest = trim((string)($payload['destination'] ?? ''));
        if ($dest === '') {
            return $this->buildResult(false, 'failed', null, 'MISSING_PUSH_TARGET', 'Push target identifier missing.');
        }

        return $this->buildResult(true, 'simulated', 'sim_push_' . bin2hex(random_bytes(6)));
    }
}

class NotificationDispatcher
{
    private PDO $pdo;

    /** @var array<string, NotificationChannelAdapter> */
    private array $adapters = [];

    public static function isRealDeliveryEnabled(): bool
    {
        $appEnv = strtolower(trim((string)envValue('APP_ENV', 'development')));
        $rawReal = strtolower(trim((string)envValue('NOTIFICATIONS_REAL_DELIVERY', 'false')));
        return $appEnv === 'production' && in_array($rawReal, ['1', 'true', 'yes', 'on'], true);
    }

    public function __construct(PDO $pdo, array $customAdapters = [])
    {
        $this->pdo = $pdo;
        $defaults = [
            new InAppNotificationAdapter($pdo),
            new IndiaSmsNotificationAdapter(),
            new TransactionalEmailAdapter(),
            new WebPushNotificationAdapter($pdo),
        ];
        foreach (array_merge($defaults, $customAdapters) as $adapter) {
            if ($adapter instanceof NotificationChannelAdapter) {
                $this->adapters[$adapter->getChannel()] = $adapter;
            }
        }
    }

    public function getAdapter(string $channel): ?NotificationChannelAdapter
    {
        return $this->adapters[$channel] ?? null;
    }

    /**
     * Dispatch a persistent notification across one or more channels (e.g. ['in_app'], ['in_app', 'email', 'sms', 'push']).
     * External channels remain clean mocked/simulated adapters unless configured.
     *
     * @param array<string, mixed> $payload
     * @param array<int, string> $channels
     * @return array<string, array<string, mixed>>
     */
    public function dispatchNotification(array $payload, array $channels = ['in_app']): array
    {
        $results = [];
        foreach ($channels as $channel) {
            $ch = strtolower(trim((string)$channel));
            $adapter = $this->getAdapter($ch);
            if (!$adapter) {
                $results[$ch] = [
                    'ok' => false,
                    'status' => 'failed',
                    'provider' => 'unconfigured_adapter',
                    'isSimulated' => true,
                    'providerMessageId' => null,
                    'errorCode' => 'ADAPTER_NOT_FOUND',
                    'errorMessage' => "Unsupported delivery channel: {$ch}",
                ];
                continue;
            }
            $results[$ch] = $adapter->send($payload);
        }
        return $results;
    }

    /**
     * Dispatch and log an array of SOS targets cleanly.
     *
     * @param array<int, array<string, mixed>> $targets
     * @return array{logs:array<int,array<string,mixed>>,sentCount:int,simulatedCount:int,failedCount:int,allFailed:bool}
     */
    public function dispatchSosTargets(string $sosId, array $targets, int $attemptNumber = 1): array
    {
        $logs = [];
        $sentCount = 0;
        $simulatedCount = 0;
        $failedCount = 0;

        $insStmt = $this->pdo->prepare("
            INSERT INTO `sos_dispatch_logs`
            (`id`, `sos_request_id`, `recipient_type`, `recipient_id`, `recipient_name`, `recipient_destination`,
             `channel`, `provider`, `is_simulated`, `status`, `attempt_number`, `provider_message_id`, `error_code`, `error_message`, `dispatched_at`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        foreach ($targets as $target) {
            $channel = (string)($target['channel'] ?? 'in_app');
            $adapter = $this->getAdapter($channel);
            $logId = 'sdl_' . bin2hex(random_bytes(8));

            if (!$adapter) {
                $res = [
                    'ok' => false,
                    'status' => 'failed',
                    'provider' => 'unconfigured_adapter',
                    'isSimulated' => true,
                    'providerMessageId' => null,
                    'errorCode' => 'ADAPTER_NOT_FOUND',
                    'errorMessage' => "Unsupported delivery channel: {$channel}",
                ];
            } else {
                $res = $adapter->send($target);
            }

            if ($res['status'] === 'sent') {
                $sentCount++;
            } elseif ($res['status'] === 'simulated') {
                $simulatedCount++;
            } else {
                $failedCount++;
            }

            $dispatchedAt = $res['ok'] ? date('Y-m-d H:i:s') : null;
            $recipientType = (($target['recipientType'] ?? 'emergency_contact') === 'guardian') ? 'guardian' : 'emergency_contact';

            $insStmt->execute([
                $logId,
                $sosId,
                $recipientType,
                isset($target['recipientId']) ? (string)$target['recipientId'] : null,
                substr((string)($target['recipientName'] ?? 'Responder'), 0, 120),
                isset($target['destination']) ? substr((string)$target['destination'], 0, 150) : null,
                $channel,
                substr((string)$res['provider'], 0, 64),
                $res['isSimulated'] ? 1 : 0,
                $res['status'],
                max(1, $attemptNumber),
                $res['providerMessageId'],
                $res['errorCode'],
                $res['errorMessage'] !== null ? substr((string)$res['errorMessage'], 0, 255) : null,
                $dispatchedAt,
            ]);

            $logs[] = [
                'id' => $logId,
                'sosRequestId' => $sosId,
                'recipientType' => $recipientType,
                'recipientId' => $target['recipientId'] ?? null,
                'recipientName' => (string)($target['recipientName'] ?? 'Responder'),
                'recipientDestination' => $target['destination'] ?? null,
                'channel' => $channel,
                'provider' => (string)$res['provider'],
                'isSimulated' => (bool)$res['isSimulated'],
                'status' => (string)$res['status'],
                'attemptNumber' => max(1, $attemptNumber),
                'providerMessageId' => $res['providerMessageId'],
                'errorCode' => $res['errorCode'],
                'errorMessage' => $res['errorMessage'],
                'dispatchedAt' => $dispatchedAt,
            ];
        }

        $total = count($logs);
        return [
            'logs' => $logs,
            'sentCount' => $sentCount,
            'simulatedCount' => $simulatedCount,
            'failedCount' => $failedCount,
            'allFailed' => ($total > 0 && ($sentCount + $simulatedCount) === 0),
        ];
    }

    /**
     * Retry all failed dispatch log rows for a given SOS request.
     */
    public function retryFailedDispatches(string $sosId, array $contextPayload = []): array
    {
        $sel = $this->pdo->prepare("
            SELECT *
            FROM `sos_dispatch_logs`
            WHERE `sos_request_id` = ? AND `status` IN ('failed', 'queued')
            ORDER BY `created_at` ASC
        ");
        $sel->execute([$sosId]);
        $failedRows = $sel->fetchAll(PDO::FETCH_ASSOC);

        if (empty($failedRows)) {
            return [
                'retriedCount' => 0,
                'succeededCount' => 0,
                'failedCount' => 0,
                'logs' => [],
            ];
        }

        $upd = $this->pdo->prepare("
            UPDATE `sos_dispatch_logs`
            SET `status` = ?,
                `attempt_number` = `attempt_number` + 1,
                `provider_message_id` = ?,
                `error_code` = ?,
                `error_message` = ?,
                `dispatched_at` = COALESCE(?, `dispatched_at`)
            WHERE `id` = ?
        ");

        $retriedLogs = [];
        $succeededCount = 0;
        $stillFailedCount = 0;

        foreach ($failedRows as $row) {
            $channel = (string)$row['channel'];
            $adapter = $this->getAdapter($channel);
            $payload = array_merge($contextPayload, [
                'recipientId' => $row['recipient_id'],
                'recipientName' => $row['recipient_name'],
                'destination' => $row['recipient_destination'],
                'referenceType' => 'sos_request',
                'referenceId' => $sosId,
            ]);
            unset($payload['simulateFailure']);
            if (!empty($contextPayload['simulateFailure'])) {
                $payload['simulateFailure'] = true;
            }

            $res = $adapter ? $adapter->send($payload) : [
                'ok' => false,
                'status' => 'failed',
                'provider' => 'unconfigured_adapter',
                'isSimulated' => true,
                'providerMessageId' => null,
                'errorCode' => 'ADAPTER_NOT_FOUND',
                'errorMessage' => "Unsupported delivery channel: {$channel}",
            ];

            if ($res['ok']) {
                $succeededCount++;
            } else {
                $stillFailedCount++;
            }

            $dispatchedAt = $res['ok'] ? date('Y-m-d H:i:s') : null;
            $upd->execute([
                $res['status'],
                $res['providerMessageId'],
                $res['errorCode'],
                $res['errorMessage'] !== null ? substr((string)$res['errorMessage'], 0, 255) : null,
                $dispatchedAt,
                $row['id'],
            ]);

            $retriedLogs[] = [
                'id' => $row['id'],
                'sosRequestId' => $sosId,
                'channel' => $channel,
                'status' => $res['status'],
                'isSimulated' => (bool)$res['isSimulated'],
                'attemptNumber' => ((int)$row['attempt_number']) + 1,
                'errorCode' => $res['errorCode'],
                'errorMessage' => $res['errorMessage'],
            ];
        }

        return [
            'retriedCount' => count($failedRows),
            'succeededCount' => $succeededCount,
            'failedCount' => $stillFailedCount,
            'logs' => $retriedLogs,
        ];
    }

    /**
     * Phase 22: Dispatch notification with idempotency, preference separation, and persistent delivery logging.
     * Emergency ('sos') notifications bypass ordinary digest/push suppression unless explicitly blocked.
     *
     * @param array<string, mixed> $payload
     * @param array<int, string> $channels
     * @return array<string, array<string, mixed>>
     */
    public function dispatchWithReliability(
        array $payload,
        array $channels = ['in_app'],
        ?string $idempotencyKey = null
    ): array {
        $notifType = (string)($payload['type'] ?? 'general');
        $isEmergency = ($notifType === 'sos' || !empty($payload['isEmergency']));
        $recipientId = isset($payload['recipientId']) ? (string)$payload['recipientId'] : null;

        // Check ordinary notification preferences for non-emergency alerts
        $prefs = null;
        if (!$isEmergency && $recipientId !== null && $recipientId !== '' && function_exists('getGuardianPreferencesDto')) {
            try {
                $prefs = getGuardianPreferencesDto($this->pdo, $recipientId);
            } catch (Throwable $ignore) {
            }
        }

        $results = [];
        foreach ($channels as $chRaw) {
            $ch = strtolower(trim((string)$chRaw));
            $chanIdem = ($idempotencyKey !== null && trim($idempotencyKey) !== '')
                ? substr(trim($idempotencyKey) . ":{$ch}", 0, 128)
                : null;

            if ($chanIdem !== null) {
                $dup = $this->pdo->prepare("SELECT * FROM `notification_delivery_logs` WHERE `idempotency_key` = ? LIMIT 1");
                $dup->execute([$chanIdem]);
                $existing = $dup->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $results[$ch] = [
                        'ok' => in_array($existing['status'], ['sent', 'accepted', 'simulated'], true),
                        'duplicate' => true,
                        'status' => (string)$existing['status'],
                        'provider' => (string)$existing['provider'],
                        'isSimulated' => (bool)$existing['is_simulated'],
                        'providerMessageId' => $existing['provider_message_id'],
                        'errorCode' => $existing['error_code'],
                        'errorMessage' => $existing['error_message'],
                    ];
                    continue;
                }
            }

            // Ordinary preference gate (never suppresses emergency SOS!)
            if (!$isEmergency && is_array($prefs)) {
                if ($ch === 'push' && empty($prefs['pushAlertsEnabled'])) {
                    $res = [
                        'ok' => true,
                        'status' => 'suppressed',
                        'provider' => 'preference_policy',
                        'isSimulated' => true,
                        'providerMessageId' => null,
                        'errorCode' => 'PREFERENCE_DISABLED',
                        'errorMessage' => 'Ordinary push alert suppressed by user preference.',
                    ];
                    $this->logDelivery($chanIdem, $recipientId, $ch, $notifType, (string)($payload['destination'] ?? ''), $res);
                    $results[$ch] = $res;
                    continue;
                }
            }

            $adapter = $this->getAdapter($ch);
            $res = $adapter
                ? $adapter->send($payload)
                : [
                    'ok' => false,
                    'status' => 'failed',
                    'provider' => 'unconfigured_adapter',
                    'isSimulated' => true,
                    'providerMessageId' => null,
                    'errorCode' => 'ADAPTER_NOT_FOUND',
                    'errorMessage' => "Unsupported delivery channel: {$ch}",
                ];

            $this->logDelivery($chanIdem, $recipientId, $ch, $notifType, (string)($payload['destination'] ?? ''), $res);
            $results[$ch] = $res;
        }

        return $results;
    }

    private function logDelivery(
        ?string $idempotencyKey,
        ?string $userId,
        string $channel,
        string $notifType,
        string $destination,
        array $res
    ): void {
        $masked = $destination !== '' ? substr($destination, 0, 3) . '***' . substr($destination, -3) : null;
        try {
            $this->pdo->prepare("
                INSERT INTO `notification_delivery_logs`
                (`id`, `idempotency_key`, `user_id`, `channel`, `provider`, `notification_type`,
                 `destination_masked`, `is_simulated`, `status`, `attempt_count`, `provider_message_id`, `error_code`, `error_message`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)
            ")->execute([
                'ndl_' . bin2hex(random_bytes(8)),
                $idempotencyKey,
                $userId,
                $channel,
                substr((string)($res['provider'] ?? 'unknown'), 0, 64),
                substr($notifType, 0, 64),
                $masked !== null ? substr($masked, 0, 150) : null,
                !empty($res['isSimulated']) ? 1 : 0,
                (string)($res['status'] ?? 'failed'),
                $res['providerMessageId'] ?? null,
                $res['errorCode'] ?? null,
                isset($res['errorMessage']) ? substr((string)$res['errorMessage'], 0, 255) : null,
            ]);
        } catch (Throwable $ignore) {
        }
    }

    public static function createVerificationToken(
        PDO $pdo,
        string $userId,
        string $purpose,
        int $ttlMinutes = 30
    ): string {
        $plaintext = bin2hex(random_bytes(24));
        $hash = hash('sha256', $plaintext);
        $id = 'vtk_' . bin2hex(random_bytes(8));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + (max(1, $ttlMinutes) * 60));

        $pdo->prepare("
            INSERT INTO `verification_tokens` (`id`, `user_id`, `purpose`, `token_hash`, `expires_at`)
            VALUES (?, ?, ?, ?, ?)
        ")->execute([$id, $userId, $purpose, $hash, $expiresAt]);

        return $plaintext;
    }

    public static function consumeVerificationToken(PDO $pdo, string $plaintextToken, string $purpose): ?array
    {
        $clean = trim($plaintextToken);
        if ($clean === '') {
            return null;
        }
        $hash = hash('sha256', $clean);
        $stmt = $pdo->prepare("
            SELECT *
            FROM `verification_tokens`
            WHERE `token_hash` = ? AND `purpose` = ? AND `used_at` IS NULL AND `expires_at` > UTC_TIMESTAMP()
            LIMIT 1
        ");
        $stmt->execute([$hash, $purpose]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $pdo->prepare("UPDATE `verification_tokens` SET `used_at` = UTC_TIMESTAMP() WHERE `id` = ?")
            ->execute([(string)$row['id']]);
        return $row;
    }
}

require_once __DIR__ . '/notification_providers.php';
