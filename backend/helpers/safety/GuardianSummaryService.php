<?php
// backend/helpers/safety/GuardianSummaryService.php - Privacy-preserving guardian overview & AI-grounded event summaries

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

/**
 * Generates high-level guardian safety summaries and strictly evidence-grounded
 * AI event summaries without exposing unrestricted private chat transcripts.
 */
class GuardianSummaryService
{
    /**
     * Build aggregated safety overview metrics without a single numerical child-safety score.
     *
     * @param array<int, string> $scopeChildIds
     * @return array<string, mixed>
     */
    public function buildGuardianSafetyOverview(
        PDO $pdo,
        array $scopeChildIds,
        int $pendingApprovals = 0,
        int $activeSos = 0,
        int $reportsReview = 0
    ): array {
        if (empty($scopeChildIds)) {
            return [
                'overallSafetyStatus' => 'ALL_CLEAR',
                'eventsRequiringReviewCount' => 0,
                'resolvedEventsCount' => 0,
                'connectionSafetyAlertsCount' => $pendingApprovals,
                'riskCategories' => [],
                'trendSummary' => ['current7d' => 0, 'previous7d' => 0, 'direction' => 'stable'],
            ];
        }

        $placeholders = implode(',', array_fill(0, count($scopeChildIds), '?'));

        $countsStmt = $pdo->prepare("
            SELECT
                SUM(CASE WHEN `status` IN ('open', 'reviewed') THEN 1 ELSE 0 END) AS `requiring_review`,
                SUM(CASE WHEN `status` = 'resolved' THEN 1 ELSE 0 END) AS `resolved_count`,
                SUM(CASE WHEN `status` = 'open' AND `severity` = 'high' THEN 1 ELSE 0 END) AS `open_high_count`,
                SUM(CASE WHEN `status` IN ('open', 'reviewed') AND (`type` IN ('block', 'restriction', 'friend_alert') OR LOWER(`category`) LIKE '%connection%' OR LOWER(`category`) LIKE '%contact%') THEN 1 ELSE 0 END) AS `connection_alerts`
            FROM `safety_events`
            WHERE `child_id` IN ({$placeholders}) AND `deleted_at` IS NULL
        ");
        $countsStmt->execute($scopeChildIds);
        $counts = $countsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $requiringReview = (int)($counts['requiring_review'] ?? 0);
        $resolvedCount = (int)($counts['resolved_count'] ?? 0);
        $openHigh = (int)($counts['open_high_count'] ?? 0);
        $connEvents = (int)($counts['connection_alerts'] ?? 0);

        $catStmt = $pdo->prepare("
            SELECT `category`,
                   COUNT(*) AS `total_cnt`,
                   SUM(CASE WHEN `status` IN ('open', 'reviewed') THEN 1 ELSE 0 END) AS `open_cnt`
            FROM `safety_events`
            WHERE `child_id` IN ({$placeholders}) AND `deleted_at` IS NULL
            GROUP BY `category`
            ORDER BY `open_cnt` DESC, `total_cnt` DESC
            LIMIT 8
        ");
        $catStmt->execute($scopeChildIds);
        $riskCategories = array_map(static fn (array $r): array => [
            'category' => (string)$r['category'],
            'count' => (int)$r['total_cnt'],
            'openCount' => (int)$r['open_cnt'],
        ], $catStmt->fetchAll(PDO::FETCH_ASSOC));

        $trendStmt = $pdo->prepare("
            SELECT
                SUM(CASE WHEN `created_at` >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS `cur7`,
                SUM(CASE WHEN `created_at` >= DATE_SUB(NOW(), INTERVAL 14 DAY) AND `created_at` < DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS `prev7`
            FROM `safety_events`
            WHERE `child_id` IN ({$placeholders}) AND `deleted_at` IS NULL
        ");
        $trendStmt->execute($scopeChildIds);
        $trendRow = $trendStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $cur7 = (int)($trendRow['cur7'] ?? 0);
        $prev7 = (int)($trendRow['prev7'] ?? 0);
        $direction = $cur7 > $prev7 ? 'up' : ($cur7 < $prev7 ? 'down' : 'stable');

        $overallStatus = 'ALL_CLEAR';
        if ($activeSos > 0 || $openHigh > 0) {
            $overallStatus = 'ATTENTION_NEEDED';
        } elseif ($requiringReview > 0 || $pendingApprovals > 0 || $reportsReview > 0) {
            $overallStatus = 'REVIEW_RECOMMENDED';
        }

        return [
            'overallSafetyStatus' => $overallStatus,
            'eventsRequiringReviewCount' => $requiringReview,
            'resolvedEventsCount' => $resolvedCount,
            'connectionSafetyAlertsCount' => $pendingApprovals + $connEvents,
            'riskCategories' => $riskCategories,
            'trendSummary' => [
                'current7d' => $cur7,
                'previous7d' => $prev7,
                'direction' => $direction,
            ],
        ];
    }

    /**
     * Generate a concise, strictly evidence-grounded summary for an authorized guardian's safety event.
     *
     * @param callable|null $httpClient Optional mocked HTTP client for DeepSeek testing
     * @param array<string, mixed>|null $configOverride
     * @return array<string, mixed>
     */
    public function summarizeEvent(
        PDO $pdo,
        string $eventId,
        string $guardianId,
        ?callable $httpClient = null,
        ?array $configOverride = null
    ): array {
        $stmt = $pdo->prepare("
            SELECT se.*, c.`name` AS `child_name`
            FROM `safety_events` se
            LEFT JOIN `users` c ON c.`id` = se.`child_id`
            WHERE se.`id` = ? AND se.`deleted_at` IS NULL
            LIMIT 1
        ");
        $stmt->execute([$eventId]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$event) {
            throw new RuntimeException('Safety event not found (NOT_FOUND).');
        }

        assertGuardianOwnsChild($pdo, $guardianId, (string)$event['child_id']);

        $signals = json_decode((string)($event['signals'] ?? '[]'), true);
        if (!is_array($signals)) {
            $signals = [];
        }
        $evidenceRefs = json_decode((string)($event['evidence_references'] ?? '[]'), true);
        if (!is_array($evidenceRefs)) {
            $evidenceRefs = [];
        }

        $linkedAnalysis = null;
        if (($event['source_type'] ?? '') === 'analysis_result' && !empty($event['source_id'])) {
            $aStmt = $pdo->prepare("
                SELECT `id`, `risk_category`, `severity`, `confidence_score`, `explanation`, `signal_references`, `model_version`, `analysis_version`
                FROM `safety_analysis_results`
                WHERE `id` = ? AND `deleted_at` IS NULL
                LIMIT 1
            ");
            $aStmt->execute([(string)$event['source_id']]);
            $linkedAnalysis = $aStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($linkedAnalysis && !empty($linkedAnalysis['signal_references'])) {
                $extraRefs = json_decode((string)$linkedAnalysis['signal_references'], true);
                if (is_array($extraRefs)) {
                    $evidenceRefs = array_values(array_unique(array_merge($evidenceRefs, $extraRefs)));
                }
            }
        }

        $allowedRefs = array_values(array_unique(array_filter(array_merge(
            [(string)$event['id']],
            $evidenceRefs,
            !empty($event['source_id']) ? [(string)$event['source_id']] : []
        ))));

        $runtime = SafetyRuleEngine::getRuntimeConfig($configOverride);
        $confirmedFacts = [
            "Event {$event['id']} recorded under category {$event['category']} ({$event['severity']} severity).",
            'Current workflow status: ' . (string)($event['review_workflow_status'] ?? $event['status'] ?? 'new') . '.',
        ];
        if (!empty($event['incident_count']) && (int)$event['incident_count'] > 1) {
            $confirmedFacts[] = 'Linked incident occurrences: ' . (int)$event['incident_count'] . '.';
        }
        $possibleConcerns = [
            (string)($event['detail'] ?? 'Potential safety indicator awaiting guardian human review.'),
        ];

        $canUseDeepSeek = (($runtime['mode'] ?? 'disabled') === 'provider' && ($runtime['provider'] ?? '') === 'deepseek') || $httpClient !== null;
        if (!$canUseDeepSeek || (isset($configOverride['mode']) && $configOverride['mode'] === 'disabled')) {
            return [
                'eventId' => (string)$event['id'],
                'aiGenerated' => false,
                'mode' => (string)($runtime['mode'] ?? 'disabled'),
                'summary' => (string)$event['detail'],
                'confirmedFacts' => $confirmedFacts,
                'possibleConcerns' => $possibleConcerns,
                'referencedEventId' => (string)$event['id'],
                'groundedEvidenceRefs' => $evidenceRefs,
                'aiDisclosure' => 'Automated AI summarization is currently disabled; showing recorded event facts only.',
            ];
        }

        // Build DeepSeek summary request strictly from recorded event metadata (zero private chat transcripts)
        $apiKey = trim((string)($configOverride['apiKey'] ?? envValue('DEEPSEEK_API_KEY', '')));
        $baseUrl = rtrim((string)($configOverride['baseUrl'] ?? envValue('DEEPSEEK_BASE_URL', 'https://api.deepseek.com')), '/');
        $model = (string)($configOverride['model'] ?? envValue('DEEPSEEK_MODEL', 'deepseek-flash'));
        $timeout = (int)($configOverride['timeout'] ?? envInt('DEEPSEEK_TIMEOUT', 30));

        if ($apiKey === '') {
            throw new RuntimeException('DeepSeek API key is not configured (MISSING_API_KEY).');
        }

        $systemPrompt = implode(' ', [
            'You summarize child-safety events for an authorized guardian.',
            'Use ONLY the supplied event metadata and evidence references; NEVER invent facts, names, quotes, or message IDs.',
            'Distinguish clearly between confirmed facts and possible concerns.',
            'Reference the supplied eventId exactly and avoid unnecessary private message disclosure.',
            'Return ONLY valid JSON:',
            '{"summary": string, "confirmed_facts": string[], "possible_concerns": string[], "referenced_event_id": string, "grounded_evidence_refs": string[], "ai_disclosed": true}',
        ]);

        $payload = json_encode([
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => json_encode([
                    'eventId' => (string)$event['id'],
                    'category' => (string)$event['category'],
                    'severity' => (string)$event['severity'],
                    'status' => (string)($event['review_workflow_status'] ?? $event['status']),
                    'incidentCount' => (int)($event['incident_count'] ?? 1),
                    'detail' => (string)$event['detail'],
                    'signals' => $signals,
                    'evidenceReferences' => $evidenceRefs,
                    'linkedAnalysisExplanation' => $linkedAnalysis['explanation'] ?? null,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.1,
            'max_tokens' => 350,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $headers = [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'X-Request-ID: dssum_' . bin2hex(random_bytes(6)),
        ];

        $resp = $httpClient !== null
            ? $httpClient($baseUrl . '/chat/completions', $headers, (string)$payload, $timeout)
            : $this->sendCurlPost($baseUrl . '/chat/completions', $headers, (string)$payload, $timeout);

        if ((int)($resp['errno'] ?? 0) !== 0 || (int)($resp['status'] ?? 0) < 200 || (int)($resp['status'] ?? 0) >= 300) {
            throw new RuntimeException('Failed to generate AI event summary (SUMMARY_PROVIDER_UNAVAILABLE).');
        }

        $outer = json_decode((string)($resp['body'] ?? ''), true);
        $content = is_array($outer) ? ($outer['choices'][0]['message']['content'] ?? null) : null;
        $parsed = is_string($content) ? json_decode(trim($content), true) : null;
        if (!is_array($parsed)) {
            throw new InvalidArgumentException('Invalid summary JSON from DeepSeek (INVALID_SUMMARY_OUTPUT).');
        }

        return $this->validateSummaryOutput($parsed, (string)$event['id'], $allowedRefs);
    }

    /**
     * Reject hallucinated event IDs or ungrounded evidence references.
     *
     * @param array<string, mixed> $parsed
     * @param array<int, string> $allowedRefs
     * @return array<string, mixed>
     */
    public function validateSummaryOutput(array $parsed, string $expectedEventId, array $allowedRefs): array
    {
        $summary = trim((string)($parsed['summary'] ?? ''));
        $refEventId = trim((string)($parsed['referenced_event_id'] ?? ''));
        $confirmed = $parsed['confirmed_facts'] ?? null;
        $concerns = $parsed['possible_concerns'] ?? null;
        $groundedRefs = $parsed['grounded_evidence_refs'] ?? [];

        if ($summary === '' || $refEventId !== $expectedEventId || !is_array($confirmed) || !is_array($concerns) || !is_array($groundedRefs)) {
            throw new InvalidArgumentException('Summary output failed schema or event-reference validation (INVALID_SUMMARY_OUTPUT).');
        }

        foreach ($groundedRefs as $ref) {
            $clean = trim((string)$ref);
            if ($clean !== '' && !in_array($clean, $allowedRefs, true)) {
                throw new InvalidArgumentException("Summary hallucinated ungrounded evidence reference: {$clean} (INVALID_SUMMARY_OUTPUT).");
            }
        }

        return [
            'eventId' => $expectedEventId,
            'aiGenerated' => true,
            'mode' => 'provider',
            'summary' => substr($summary, 0, 800),
            'confirmedFacts' => array_values(array_slice(array_map(static fn ($x) => substr(trim((string)$x), 0, 250), $confirmed), 0, 6)),
            'possibleConcerns' => array_values(array_slice(array_map(static fn ($x) => substr(trim((string)$x), 0, 250), $concerns), 0, 6)),
            'referencedEventId' => $expectedEventId,
            'groundedEvidenceRefs' => array_values(array_filter(array_map(static fn ($x) => trim((string)$x), $groundedRefs))),
            'aiDisclosure' => 'AI-generated summary (DeepSeek) grounded strictly in recorded event metadata; private message transcripts were not disclosed.',
        ];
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
