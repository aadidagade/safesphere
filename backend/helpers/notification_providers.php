<?php
// backend/helpers/notification_providers.php - Production-gated SMS (India DLT), Email, and Web Push adapters

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * India-ready SMS adapter (e.g. MSG91 / DLT template flow) with strict E.164/+91 normalization,
 * retry handling for transient HTTP 429/5xx/timeouts, and development safety gating.
 */
class IndiaSmsNotificationAdapter extends AbstractNotificationAdapter
{
    private string $providerName;
    private string $apiKey;
    private string $senderId;
    private string $baseUrl;
    private string $dltSosTemplateId;
    private string $twilioAccountSid;
    private string $twilioAuthToken;
    private string $twilioFromNumber;
    private int $maxRetries;
    private bool $realDeliveryEnabled;

    /** @var callable|null */
    private $httpClient;

    /** @var callable|null */
    private $sleepFn;

    /**
     * @param array<string, mixed> $configOverride
     */
    public function __construct(array $configOverride = [], ?callable $httpClient = null, ?callable $sleepFn = null)
    {
        $this->providerName = trim((string)($configOverride['provider'] ?? envValue('SMS_PROVIDER', 'msg91'))) ?: 'msg91';
        $this->apiKey = trim((string)($configOverride['apiKey'] ?? envValue('SMS_API_KEY', '')));
        $this->senderId = trim((string)($configOverride['senderId'] ?? envValue('SMS_SENDER_ID', 'SAFESP'))) ?: 'SAFESP';
        $this->baseUrl = trim((string)($configOverride['baseUrl'] ?? envValue('SMS_BASE_URL', 'https://control.msg91.com/api/v5/flow/'))) ?: 'https://control.msg91.com/api/v5/flow/';
        $this->dltSosTemplateId = trim((string)($configOverride['dltSosTemplateId'] ?? envValue('SMS_DLT_TEMPLATE_SOS', '')));
        $this->twilioAccountSid = trim((string)($configOverride['twilioAccountSid'] ?? envValue('TWILIO_ACCOUNT_SID', '')));
        $this->twilioAuthToken = trim((string)($configOverride['twilioAuthToken'] ?? envValue('TWILIO_AUTH_TOKEN', '')));
        $this->twilioFromNumber = trim((string)($configOverride['twilioFromNumber'] ?? envValue('TWILIO_FROM_NUMBER', '')));
        $this->maxRetries = max(0, min(3, (int)($configOverride['maxRetries'] ?? envInt('SMS_MAX_RETRIES', 2))));
        $this->realDeliveryEnabled = array_key_exists('realDeliveryEnabled', $configOverride)
            ? (bool)$configOverride['realDeliveryEnabled']
            : NotificationDispatcher::isRealDeliveryEnabled();
        $this->httpClient = $httpClient;
        $this->sleepFn = $sleepFn;
    }

    public function getChannel(): string
    {
        return 'sms';
    }

    public function getProviderName(): string
    {
        return $this->realDeliveryEnabled ? "india_sms_{$this->providerName}" : 'mock_sms_adapter';
    }

    public function isSimulated(): bool
    {
        return !$this->realDeliveryEnabled;
    }

    public function normalizeIndianOrE164Phone(string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?: '';
        if (strlen($digits) === 10 && preg_match('/^[6-9]\d{9}$/', $digits)) {
            return '91' . $digits;
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return $digits;
        }
        if (strlen($digits) >= 10 && strlen($digits) <= 15) {
            return $digits;
        }
        return null;
    }

    public function renderTemplate(string $templateKey, array $payload): string
    {
        $childName = trim((string)($payload['childName'] ?? 'your child'));
        return match ($templateKey) {
            'sos_alert' => "SafeSphere SOS Alert: {$childName} triggered an emergency SOS. Please open SafeSphere Guardian Portal immediately.",
            'safety_event' => "SafeSphere Safety Alert: A reviewable safety event was recorded for {$childName}. Check Guardian Portal.",
            default => (string)($payload['body'] ?? $payload['title'] ?? 'SafeSphere safety notification.'),
        };
    }

    public function send(array $payload): array
    {
        if ($this->shouldSimulateFailure($payload)) {
            return $this->buildResult(false, 'failed', null, 'SMS_DELIVERY_FAILED', 'Simulated SMS gateway failure.');
        }

        $normalizedPhone = $this->normalizeIndianOrE164Phone((string)($payload['destination'] ?? ''));
        if ($normalizedPhone === null) {
            return $this->buildResult(false, 'failed', null, 'INVALID_PHONE_FORMAT', 'Invalid Indian/E.164 phone number.');
        }

        if (!$this->realDeliveryEnabled) {
            return $this->buildResult(true, 'simulated', 'sim_sms_' . bin2hex(random_bytes(6)));
        }

        $templateKey = (string)($payload['template'] ?? ($payload['type'] === 'sos' ? 'sos_alert' : 'safety_event'));
        $bodyText = $this->renderTemplate($templateKey, $payload);

        if (strtolower($this->providerName) === 'twilio') {
            if ($this->twilioAccountSid === '' || $this->twilioAuthToken === '' || $this->twilioFromNumber === '') {
                return $this->buildResult(false, 'failed', null, 'MISSING_SMS_CREDENTIALS', 'TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, or TWILIO_FROM_NUMBER is not configured.');
            }
            $targetUrl = "https://api.twilio.com/2010-04-01/Accounts/{$this->twilioAccountSid}/Messages.json";
            $requestBody = http_build_query([
                'To' => '+' . $normalizedPhone,
                'From' => $this->twilioFromNumber,
                'Body' => $bodyText,
            ]);
            $headers = [
                'Authorization: Basic ' . base64_encode($this->twilioAccountSid . ':' . $this->twilioAuthToken),
                'Content-Type: application/x-www-form-urlencoded',
            ];
        } elseif (strtolower($this->providerName) === 'fast2sms') {
            if ($this->apiKey === '') {
                return $this->buildResult(false, 'failed', null, 'MISSING_SMS_CREDENTIALS', 'SMS_API_KEY is not configured.');
            }
            $targetUrl = ($this->baseUrl !== '' && !str_contains($this->baseUrl, 'msg91.com'))
                ? $this->baseUrl
                : 'https://www.fast2sms.com/dev/bulkV2';
            $tenDigit = strlen($normalizedPhone) >= 10 ? substr($normalizedPhone, -10) : $normalizedPhone;
            $requestBody = json_encode([
                'route' => 'q',
                'message' => $bodyText,
                'language' => 'english',
                'flash' => 0,
                'numbers' => $tenDigit,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers = [
                'authorization: ' . $this->apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ];
        } else {
            if ($this->apiKey === '') {
                return $this->buildResult(false, 'failed', null, 'MISSING_SMS_CREDENTIALS', 'SMS_API_KEY is not configured.');
            }
            $targetUrl = $this->baseUrl;
            $requestBody = json_encode([
                'sender' => $this->senderId,
                'template_id' => $this->dltSosTemplateId !== '' ? $this->dltSosTemplateId : null,
                'mobiles' => $normalizedPhone,
                'message' => $bodyText,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers = [
                'authkey: ' . $this->apiKey,
                'Content-Type: application/json',
            ];
        }

        $attempts = 1 + $this->maxRetries;
        for ($i = 1; $i <= $attempts; $i++) {
            $resp = $this->httpClient !== null
                ? ($this->httpClient)($targetUrl, $headers, (string)$requestBody, 15)
                : $this->curlPost($targetUrl, $headers, (string)$requestBody, 15);

            $status = (int)($resp['status'] ?? 0);
            $errno = (int)($resp['errno'] ?? 0);
            if ($errno === 0 && $status >= 200 && $status < 300) {
                $decoded = json_decode((string)($resp['body'] ?? ''), true);
                if (strtolower($this->providerName) === 'fast2sms' && is_array($decoded) && (($decoded['return'] ?? true) === false)) {
                    $errCode = 'FAST2SMS_' . (string)($decoded['status_code'] ?? $status);
                    $errMsg = is_string($decoded['message'] ?? null) ? $decoded['message'] : 'Fast2SMS rejected delivery.';
                    return $this->buildResult(false, 'failed', null, $errCode, $errMsg);
                }
                $msgId = is_array($decoded) ? (string)($decoded['sid'] ?? $decoded['request_id'] ?? $decoded['id'] ?? ('sms_' . bin2hex(random_bytes(6)))) : ('sms_' . bin2hex(random_bytes(6)));
                return $this->buildResult(true, 'sent', $msgId);
            }

            $retryable = ($errno !== 0 || $status === 0 || $status === 429 || $status >= 500);
            if ($retryable && $i < $attempts) {
                if ($this->sleepFn !== null) {
                    ($this->sleepFn)(100 * $i);
                }
                continue;
            }
            return $this->buildResult(false, 'failed', null, "SMS_HTTP_{$status}", 'SMS provider rejected or failed delivery.');
        }

        return $this->buildResult(false, 'failed', null, 'SMS_EXHAUSTED', 'SMS retries exhausted.');
    }

    private function curlPost(string $url, array $headers, string $body, int $timeout): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'errno' => 1, 'body' => ''];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $status, 'errno' => $errno, 'body' => is_string($raw) ? $raw : ''];
    }
}

/**
 * Transactional Email adapter supporting verification, password reset, safety events, and SOS.
 */
class TransactionalEmailAdapter extends AbstractNotificationAdapter
{
    private string $providerName;
    private string $apiKey;
    private string $fromAddress;
    private string $baseUrl;
    private int $maxRetries;
    private bool $realDeliveryEnabled;

    /** @var callable|null */
    private $httpClient;

    public function __construct(array $configOverride = [], ?callable $httpClient = null)
    {
        $this->providerName = trim((string)($configOverride['provider'] ?? envValue('EMAIL_PROVIDER', 'resend'))) ?: 'resend';
        $this->apiKey = trim((string)($configOverride['apiKey'] ?? envValue('EMAIL_API_KEY', '')));
        $this->fromAddress = trim((string)($configOverride['from'] ?? envValue('EMAIL_FROM', 'no-reply@safesphere.local'))) ?: 'no-reply@safesphere.local';
        $this->baseUrl = trim((string)($configOverride['baseUrl'] ?? envValue('EMAIL_BASE_URL', 'https://api.resend.com/emails'))) ?: 'https://api.resend.com/emails';
        $this->maxRetries = max(0, min(3, (int)($configOverride['maxRetries'] ?? envInt('EMAIL_MAX_RETRIES', 2))));
        $this->realDeliveryEnabled = array_key_exists('realDeliveryEnabled', $configOverride)
            ? (bool)$configOverride['realDeliveryEnabled']
            : NotificationDispatcher::isRealDeliveryEnabled();
        $this->httpClient = $httpClient;
    }

    public function getChannel(): string
    {
        return 'email';
    }

    public function getProviderName(): string
    {
        return $this->realDeliveryEnabled ? "email_{$this->providerName}" : 'mock_email_adapter';
    }

    public function isSimulated(): bool
    {
        return !$this->realDeliveryEnabled;
    }

    public function send(array $payload): array
    {
        if ($this->shouldSimulateFailure($payload)) {
            return $this->buildResult(false, 'failed', null, 'EMAIL_DELIVERY_FAILED', 'Simulated email transport failure.');
        }

        $email = trim((string)($payload['destination'] ?? ''));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->buildResult(false, 'failed', null, 'INVALID_EMAIL_ADDRESS', 'Valid destination email is required.');
        }

        if (!$this->realDeliveryEnabled) {
            return $this->buildResult(true, 'simulated', 'sim_mail_' . bin2hex(random_bytes(6)));
        }

        if ($this->apiKey === '') {
            return $this->buildResult(false, 'failed', null, 'MISSING_EMAIL_CREDENTIALS', 'EMAIL_API_KEY is not configured.');
        }

        $subject = (string)($payload['title'] ?? 'SafeSphere Notification');
        $body = (string)($payload['body'] ?? 'Please sign in to SafeSphere to view details.');

        $requestBody = json_encode([
            'from' => $this->fromAddress,
            'to' => [$email],
            'subject' => $subject,
            'text' => $body,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
        ];

        $attempts = 1 + $this->maxRetries;
        for ($i = 1; $i <= $attempts; $i++) {
            $resp = $this->httpClient !== null
                ? ($this->httpClient)($this->baseUrl, $headers, (string)$requestBody, 15)
                : $this->curlPost($this->baseUrl, $headers, (string)$requestBody, 15);

            $status = (int)($resp['status'] ?? 0);
            $errno = (int)($resp['errno'] ?? 0);
            if ($errno === 0 && $status >= 200 && $status < 300) {
                $decoded = json_decode((string)($resp['body'] ?? ''), true);
                $msgId = is_array($decoded) ? (string)($decoded['id'] ?? ('mail_' . bin2hex(random_bytes(6)))) : ('mail_' . bin2hex(random_bytes(6)));
                return $this->buildResult(true, 'sent', $msgId);
            }
            if (($errno !== 0 || $status === 429 || $status >= 500) && $i < $attempts) {
                continue;
            }
            return $this->buildResult(false, 'failed', null, "EMAIL_HTTP_{$status}", 'Email provider failed delivery.');
        }

        return $this->buildResult(false, 'failed', null, 'EMAIL_EXHAUSTED', 'Email retries exhausted.');
    }

    private function curlPost(string $url, array $headers, string $body, int $timeout): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'errno' => 1, 'body' => ''];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $status, 'errno' => $errno, 'body' => is_string($raw) ? $raw : ''];
    }
}

/**
 * Web Push adapter that distinguishes gateway acceptance ('accepted') from confirmed device delivery,
 * and automatically marks 404/410 expired subscriptions in `push_subscriptions`.
 */
class WebPushNotificationAdapter extends AbstractNotificationAdapter
{
    private ?PDO $pdo;
    private string $vapidPublicKey;
    private bool $realDeliveryEnabled;

    /** @var callable|null */
    private $httpClient;

    public function __construct(?PDO $pdo = null, array $configOverride = [], ?callable $httpClient = null)
    {
        $this->pdo = $pdo;
        $this->vapidPublicKey = trim((string)($configOverride['vapidPublicKey'] ?? envValue('WEB_PUSH_VAPID_PUBLIC_KEY', '')));
        $this->realDeliveryEnabled = array_key_exists('realDeliveryEnabled', $configOverride)
            ? (bool)$configOverride['realDeliveryEnabled']
            : NotificationDispatcher::isRealDeliveryEnabled();
        $this->httpClient = $httpClient;
    }

    public function getChannel(): string
    {
        return 'push';
    }

    public function getProviderName(): string
    {
        return $this->realDeliveryEnabled ? 'web_push_vapid' : 'mock_push_adapter';
    }

    public function isSimulated(): bool
    {
        return !$this->realDeliveryEnabled;
    }

    public function send(array $payload): array
    {
        if ($this->shouldSimulateFailure($payload)) {
            return $this->buildResult(false, 'failed', null, 'PUSH_DELIVERY_FAILED', 'Simulated push service failure.');
        }

        $dest = trim((string)($payload['destination'] ?? ''));
        if ($dest === '') {
            return $this->buildResult(false, 'failed', null, 'MISSING_PUSH_TARGET', 'Push endpoint or target missing.');
        }

        if (!$this->realDeliveryEnabled) {
            return $this->buildResult(true, 'simulated', 'sim_push_' . bin2hex(random_bytes(6)));
        }

        if ($this->vapidPublicKey === '') {
            return $this->buildResult(false, 'failed', null, 'MISSING_VAPID_KEYS', 'WEB_PUSH_VAPID_PUBLIC_KEY not configured.');
        }

        $resp = $this->httpClient !== null
            ? ($this->httpClient)($dest, ['TTL: 60', 'Content-Type: application/json'], json_encode(['title' => (string)($payload['title'] ?? ''), 'body' => (string)($payload['body'] ?? '')]), 10)
            : ['status' => 0, 'errno' => 1, 'body' => ''];

        $status = (int)($resp['status'] ?? 0);
        if ($status === 404 || $status === 410) {
            if ($this->pdo !== null) {
                try {
                    $this->pdo->prepare("UPDATE `push_subscriptions` SET `status` = 'expired' WHERE `endpoint` = ?")->execute([$dest]);
                } catch (Throwable $ignore) {
                }
            }
            return $this->buildResult(false, 'failed', null, 'PUSH_SUBSCRIPTION_EXPIRED', 'Push subscription expired (HTTP 404/410) and marked expired.');
        }

        if ($status >= 200 && $status < 300) {
            // Honest status: 'accepted' by push gateway, NOT confirmed delivered to user screen
            $res = $this->buildResult(true, 'accepted', 'push_acc_' . bin2hex(random_bytes(6)));
            $res['deliveredConfirmed'] = false;
            return $res;
        }

        return $this->buildResult(false, 'failed', null, "PUSH_HTTP_{$status}", 'Web push gateway rejected notification.');
    }
}
