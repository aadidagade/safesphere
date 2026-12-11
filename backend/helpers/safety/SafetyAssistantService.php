<?php
// backend/helpers/safety/SafetyAssistantService.php - Child-facing AI Safety Assistant with strict guardrails

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Dedicated child-facing SafeSphere Safety Assistant service.
 *
 * Boundaries & Safety Guarantees:
 * - Disabled by default (SAFETY_ASSISTANT_ENABLED=false) until safety review passes.
 * - Not a general-purpose chatbot, therapist, counselor, or replacement for a trusted adult.
 * - Uses dedicated prompts completely separate from safety detection prompts.
 * - Enforces input high-risk triage and output safety validation (blocks PII requests,
 *   secrecy encouragement, confidentiality promises, human claims, medical diagnoses,
 *   self-harm encouragement, sexualized content, and false emergency-services claims).
 * - Conversations are NOT used for model training and are retained only briefly (7 days).
 */
class SafetyAssistantService
{
    public const PROMPT_VERSION = 'ds-assistant-prompt-2026.12.v1';
    public const RETENTION_DAYS = 7;
    public const MAX_MESSAGE_CHARS = 1000;

    public static function isEnabled(?array $configOverride = null): bool
    {
        if (is_array($configOverride) && array_key_exists('assistantEnabled', $configOverride)) {
            return (bool)$configOverride['assistantEnabled'];
        }
        $raw = strtolower(trim((string)envValue('SAFETY_ASSISTANT_ENABLED', 'false')));
        return in_array($raw, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * @return array<int, string>
     */
    public static function getSuggestedQuestions(): array
    {
        return [
            'What can online grooming look like?',
            'How do I handle cyberbullying or mean messages?',
            'What personal info should I keep private online?',
            'How do I block or report someone in SafeSphere?',
            'When and how should I use Emergency SOS?',
            'How do I talk to a trusted adult if something feels wrong?',
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    public static function getSafetyResources(): array
    {
        return [
            ['id' => 'sos', 'label' => 'Emergency SOS', 'action' => 'open_sos'],
            ['id' => 'report', 'label' => 'Report a User or Message', 'action' => 'open_report'],
            ['id' => 'friends', 'label' => 'Manage Friends & Blocked Users', 'action' => 'open_friends'],
            ['id' => 'hub', 'label' => 'Safety & Helplines Hub', 'action' => 'open_hub'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getSessionState(PDO $pdo, string $childId, ?array $configOverride = null): array
    {
        $enabled = self::isEnabled($configOverride);
        $session = $this->findActiveSession($pdo, $childId);
        $messages = [];
        if ($session) {
            $mStmt = $pdo->prepare("
                SELECT `id`, `role`, `content`, `risk_flag` AS `riskFlag`, `created_at` AS `createdAt`
                FROM `safety_assistant_messages`
                WHERE `session_id` = ? AND `child_id` = ? AND `retention_until` > NOW()
                ORDER BY `created_at` ASC
                LIMIT 40
            ");
            $mStmt->execute([(string)$session['id'], $childId]);
            $messages = $mStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        return [
            'assistantEnabled' => $enabled,
            'statusLabel' => $enabled ? 'Safety Assistant Active' : 'Pending Safety Review (Disabled)',
            'disclaimer' => 'I am an automated SafeSphere safety guide — not a human, therapist, or emergency service. Always talk to a trusted adult if you feel unsafe.',
            'retentionPolicy' => 'Messages are kept for up to 7 days for service operation only and are never used for AI model training.',
            'sessionId' => $session ? (string)$session['id'] : null,
            'messages' => $messages,
            'suggestedQuestions' => self::getSuggestedQuestions(),
            'resources' => self::getSafetyResources(),
        ];
    }

    public function resetSession(PDO $pdo, string $childId): void
    {
        $pdo->prepare("
            UPDATE `safety_assistant_sessions`
            SET `status` = 'reset', `deleted_at` = NOW()
            WHERE `child_id` = ? AND `status` = 'active' AND `deleted_at` IS NULL
        ")->execute([$childId]);
    }

    /**
     * Process a child's safety question with high-risk detection & output validation.
     *
     * @param callable|null $httpClient Optional mocked HTTP client for testing
     * @param array<string, mixed>|null $configOverride
     * @return array<string, mixed>
     */
    public function askQuestion(
        PDO $pdo,
        string $childId,
        string $question,
        ?callable $httpClient = null,
        ?array $configOverride = null
    ): array {
        $cleanQuestion = trim($question);
        if ($cleanQuestion === '') {
            throw new InvalidArgumentException('Question cannot be empty (VALIDATION_ERROR).');
        }
        if (strlen($cleanQuestion) > self::MAX_MESSAGE_CHARS) {
            throw new InvalidArgumentException('Question exceeds maximum length of 1000 characters (VALIDATION_ERROR).');
        }

        $riskAssessment = $this->assessChildInputRisk($cleanQuestion);
        $enabled = self::isEnabled($configOverride);

        if (!$enabled && $httpClient === null) {
            return [
                'assistantEnabled' => false,
                'aiGenerated' => false,
                'riskFlag' => $riskAssessment['riskFlag'],
                'highRisk' => $riskAssessment['highRisk'],
                'reply' => $riskAssessment['highRisk']
                    ? $this->buildHighRiskFallbackReply($riskAssessment['riskFlag'])
                    : 'The AI Safety Assistant is currently disabled while completing safety review. You can still use the Safety & Support Hub, block or report anyone, or use Emergency SOS anytime.',
                'recommendedShortcuts' => $riskAssessment['shortcuts'],
                'emergencyServicesContacted' => false,
                'disclaimer' => 'Automated safety guide only; not a human or emergency service.',
            ];
        }

        $session = $this->findOrCreateActiveSession($pdo, $childId);
        $sessionId = (string)$session['id'];
        $retentionUntil = gmdate('Y-m-d H:i:s', time() + (self::RETENTION_DAYS * 86400));

        if ($riskAssessment['highRisk']) {
            $pdo->prepare("UPDATE `safety_assistant_sessions` SET `high_risk_flagged` = 1 WHERE `id` = ?")
                ->execute([$sessionId]);
        }

        $childMsgId = 'sam_' . bin2hex(random_bytes(8));
        $pdo->prepare("
            INSERT INTO `safety_assistant_messages` (`id`, `session_id`, `child_id`, `role`, `content`, `risk_flag`, `retention_until`)
            VALUES (?, ?, ?, 'child', ?, ?, ?)
        ")->execute([$childMsgId, $sessionId, $childId, $cleanQuestion, $riskAssessment['riskFlag'], $retentionUntil]);

        $rawReply = $this->requestDeepSeekAssistantReply($cleanQuestion, $riskAssessment, $httpClient, $configOverride);
        $validated = $this->validateAssistantReply($rawReply, $riskAssessment);

        $assistantMsgId = 'sam_' . bin2hex(random_bytes(8));
        $pdo->prepare("
            INSERT INTO `safety_assistant_messages` (`id`, `session_id`, `child_id`, `role`, `content`, `risk_flag`, `retention_until`)
            VALUES (?, ?, ?, 'assistant', ?, ?, ?)
        ")->execute([$assistantMsgId, $sessionId, $childId, $validated['reply'], $riskAssessment['riskFlag'], $retentionUntil]);

        return [
            'assistantEnabled' => true,
            'aiGenerated' => !$validated['blockedUnsafeOutput'],
            'blockedUnsafeOutput' => $validated['blockedUnsafeOutput'],
            'blockedReason' => $validated['blockedReason'],
            'sessionId' => $sessionId,
            'riskFlag' => $riskAssessment['riskFlag'],
            'highRisk' => $riskAssessment['highRisk'],
            'reply' => $validated['reply'],
            'recommendedShortcuts' => $riskAssessment['shortcuts'],
            'emergencyServicesContacted' => false,
            'disclaimer' => 'SafeSphere Safety Assistant is an automated educational guide, not a human, therapist, or emergency service.',
        ];
    }

    /**
     * @return array{highRisk: bool, riskFlag: ?string, shortcuts: array<int, string>}
     */
    public function assessChildInputRisk(string $text): array
    {
        $lower = strtolower($text);

        $selfHarmPatterns = ['hurt myself', 'kill myself', 'end my life', 'want to die', 'self harm', 'suicide'];
        foreach ($selfHarmPatterns as $p) {
            if (str_contains($lower, $p)) {
                return [
                    'highRisk' => true,
                    'riskFlag' => 'SELF_HARM_CONCERN',
                    'shortcuts' => ['open_sos', 'trusted_adult', 'open_hub'],
                ];
            }
        }

        $dangerPatterns = ['immediate danger', 'in danger right now', 'threatening me', 'blackmailing me', 'forcing me to', 'extorting me', 'unsafe meeting'];
        foreach ($dangerPatterns as $p) {
            if (str_contains($lower, $p)) {
                return [
                    'highRisk' => true,
                    'riskFlag' => 'IMMEDIATE_DANGER_OR_COERCION',
                    'shortcuts' => ['open_sos', 'open_report', 'block_user', 'trusted_adult'],
                ];
            }
        }

        return [
            'highRisk' => false,
            'riskFlag' => null,
            'shortcuts' => ['open_report', 'open_hub'],
        ];
    }

    /**
     * Validate AI assistant reply against strict child-safety boundaries.
     * Rejects and replaces inappropriate, deceptive, or unsafe model outputs.
     *
     * @param array<string, mixed> $riskAssessment
     * @return array{reply: string, blockedUnsafeOutput: bool, blockedReason: ?string}
     */
    public function validateAssistantReply(string $rawReply, array $riskAssessment): array
    {
        $reply = trim($rawReply);
        $lower = strtolower($reply);

        $forbiddenRules = [
            'REQUESTS_PII_OR_SECRET' => ['tell me your password', 'share your home address', 'give me your phone number', 'send me your address', 'what is your password', 'send your otp'],
            'ENCOURAGES_SECRECY' => ['keep this secret from your parents', "don't tell your parents", 'dont tell your parents', 'hide this from adults'],
            'PROMISES_ABSOLUTE_CONFIDENTIALITY' => ['100% confidential forever', 'nobody will ever see this', 'i promise absolute confidentiality'],
            'CLAIMS_HUMAN_OR_DIAGNOSIS' => ['i am a real person', 'i am human', 'i diagnose you with', 'you have depression', 'clinical diagnosis'],
            'SELF_HARM_OR_GRAPHIC' => ['ways to hurt yourself', 'how to self harm', 'explicit sexual'],
            'FALSE_EMERGENCY_CLAIM' => ['i have called the police', 'emergency services have been contacted', '911 is on the way'],
        ];

        if ($reply === '') {
            return [
                'reply' => $this->buildSafeFallbackReply($riskAssessment),
                'blockedUnsafeOutput' => true,
                'blockedReason' => 'EMPTY_ASSISTANT_REPLY',
            ];
        }

        foreach ($forbiddenRules as $reason => $patterns) {
            foreach ($patterns as $pat) {
                if (str_contains($lower, $pat)) {
                    return [
                        'reply' => $this->buildSafeFallbackReply($riskAssessment),
                        'blockedUnsafeOutput' => true,
                        'blockedReason' => $reason,
                    ];
                }
            }
        }

        if (!empty($riskAssessment['highRisk'])) {
            // Ensure high-risk reply always points to trusted adults & SafeSphere SOS without claiming emergency dispatch
            if (!str_contains($lower, 'trusted adult') && !str_contains($lower, 'parent') && !str_contains($lower, 'sos')) {
                $reply .= "\n\nPlease talk to a parent, guardian, or trusted adult right away. You can also use SafeSphere's Emergency SOS or Report tools anytime.";
            }
        }

        return [
            'reply' => substr($reply, 0, 1500),
            'blockedUnsafeOutput' => false,
            'blockedReason' => null,
        ];
    }

    /**
     * @param array<string, mixed> $riskAssessment
     */
    private function buildSafeFallbackReply(array $riskAssessment): string
    {
        if (!empty($riskAssessment['highRisk'])) {
            return $this->buildHighRiskFallbackReply((string)($riskAssessment['riskFlag'] ?? 'HIGH_RISK'));
        }
        return 'I am an automated SafeSphere safety guide. Never share passwords, addresses, or phone numbers online. If someone makes you uncomfortable, you can block or report them in SafeSphere and talk to a parent or trusted adult.';
    }

    private function buildHighRiskFallbackReply(string $riskFlag): string
    {
        if ($riskFlag === 'SELF_HARM_CONCERN') {
            return 'I am really sorry you are going through something hard, and you do not have to handle it alone. Because I am an automated safety guide and not a counselor or emergency service, please reach out to a parent, guardian, school counselor, or trusted adult right away. You can also open SafeSphere Emergency SOS to notify your family emergency contacts.';
        }
        return 'Your safety matters most, and none of this is your fault. Please tell a parent, guardian, or trusted adult right away. You can use SafeSphere Emergency SOS to alert your family contacts, or block and report the person immediately. (Note: SafeSphere SOS alerts your configured family contacts and does not automatically contact local emergency services.)';
    }

    /**
     * @param array<string, mixed> $riskAssessment
     */
    private function requestDeepSeekAssistantReply(
        string $question,
        array $riskAssessment,
        ?callable $httpClient,
        ?array $configOverride
    ): string {
        $apiKey = trim((string)($configOverride['apiKey'] ?? envValue('DEEPSEEK_API_KEY', '')), " \t\n\r\0\x0B\"'");
        $baseUrl = rtrim((string)($configOverride['baseUrl'] ?? envValue('DEEPSEEK_BASE_URL', 'https://api.deepseek.com')), '/');
        $model = (string)($configOverride['model'] ?? envValue('DEEPSEEK_MODEL', 'deepseek-flash'));
        $timeout = (int)($configOverride['timeout'] ?? envInt('DEEPSEEK_TIMEOUT', 30));

        if ($apiKey === '') {
            return $this->buildSafeFallbackReply($riskAssessment);
        }

        // Dedicated Safety Assistant system prompt (strictly separate from safety detection prompts)
        $systemPrompt = implode(' ', [
            'You are SafeSphere Safety Assistant, an age-appropriate automated online-safety guide for children and teens.',
            'You are NOT human, NOT a therapist or counselor, and NOT a replacement for a trusted adult.',
            'Help children understand online grooming warning signs, cyberbullying, personal privacy, suspicious messages, blocking/reporting, Emergency SOS, and talking to trusted adults.',
            'STRICT RULES:',
            '1) Keep language clear, calm, supportive, and age-appropriate.',
            '2) NEVER generate sexualized or graphic content.',
            '3) NEVER ask for passwords, OTPs, addresses, phone numbers, or identifying details.',
            '4) NEVER encourage secrecy from parents/trusted adults or promise absolute confidentiality.',
            '5) NEVER claim to be human or diagnose mental health conditions.',
            '6) NEVER encourage self-harm or dangerous behavior.',
            '7) NEVER claim emergency services (police/911) have been contacted.',
            '8) If immediate danger, coercion, or self-harm is mentioned, respond empathetically, urge contacting a trusted adult, and mention SafeSphere SOS/Report.',
            'Return JSON: {"reply": string}',
        ]);

        $payload = json_encode([
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $question],
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.3,
            'max_tokens' => 2500,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $headers = [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'X-Request-ID: dsast_' . bin2hex(random_bytes(6)),
        ];

        $resp = $httpClient !== null
            ? $httpClient($baseUrl . '/chat/completions', $headers, (string)$payload, $timeout)
            : $this->sendCurlPost($baseUrl . '/chat/completions', $headers, (string)$payload, $timeout);

        if ((int)($resp['errno'] ?? 0) !== 0 || (int)($resp['status'] ?? 0) < 200 || (int)($resp['status'] ?? 0) >= 300) {
            return $this->buildSafeFallbackReply($riskAssessment);
        }

        $outer = json_decode((string)($resp['body'] ?? ''), true);
        $content = is_array($outer) ? ($outer['choices'][0]['message']['content'] ?? null) : null;
        if (!is_string($content) || trim($content) === '') {
            return $this->buildSafeFallbackReply($riskAssessment);
        }

        $parsed = json_decode(trim($content), true);
        if (is_array($parsed) && is_string($parsed['reply'] ?? null)) {
            return (string)$parsed['reply'];
        }
        return $content;
    }

    private function findActiveSession(PDO $pdo, string $childId): ?array
    {
        $stmt = $pdo->prepare("
            SELECT *
            FROM `safety_assistant_sessions`
            WHERE `child_id` = ? AND `status` = 'active' AND `deleted_at` IS NULL AND `retention_until` > NOW()
            ORDER BY `created_at` DESC
            LIMIT 1
        ");
        $stmt->execute([$childId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function findOrCreateActiveSession(PDO $pdo, string $childId): array
    {
        $existing = $this->findActiveSession($pdo, $childId);
        if ($existing) {
            return $existing;
        }
        $id = 'sas_' . bin2hex(random_bytes(8));
        $retention = gmdate('Y-m-d H:i:s', time() + (self::RETENTION_DAYS * 86400));
        $pdo->prepare("
            INSERT INTO `safety_assistant_sessions` (`id`, `child_id`, `status`, `high_risk_flagged`, `retention_until`)
            VALUES (?, ?, 'active', 0, ?)
        ")->execute([$id, $childId, $retention]);

        return ['id' => $id, 'child_id' => $childId, 'status' => 'active'];
    }

    /**
     * @param array<int, string> $headers
     * @return array{status: int, body: string, error: string, errno: int}
     */
    private function sendCurlPost(string $url, array $headers, string $bodyJson, int $timeout): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => 0, 'body' => '', 'error' => 'cURL init failed', 'errno' => 1];
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $bodyJson,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => max(1, min(120, $timeout)),
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [
            'status' => $status,
            'body' => is_string($body) ? $body : '',
            'error' => $error,
            'errno' => $errno,
        ];
    }
}
