<?php
// backend/evaluation/SafetyEvaluationRunner.php - Formal safety detection evaluation & human review comparator

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

class SafetyEvaluationRunner
{
    /**
     * Load a version-controlled synthetic dataset JSON file.
     *
     * @return array<string, mixed>
     */
    public function loadDataset(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException("Unable to read dataset: {$path}");
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['cases']) || !is_array($decoded['cases'])) {
            throw new RuntimeException("Invalid dataset JSON: {$path}");
        }
        if (!empty($decoded['containsRealChildData'])) {
            throw new RuntimeException('Evaluation dataset must NEVER contain real children messages.');
        }
        return $decoded;
    }

    /**
     * Evaluate a provider (or local deterministic analyzers when $provider is null) across all dataset cases.
     *
     * @param array<string, mixed> $dataset
     * @param array<string, string> $humanLabels Optional map of caseId => humanReviewerExpectedCategory
     * @return array<string, mixed>
     */
    public function evaluate(
        array $dataset,
        ?SafetyProviderInterface $provider = null,
        array $humanLabels = [],
        string $evaluationModeLabel = 'deterministic_plus_mocked_provider'
    ): array {
        $cases = (array)$dataset['cases'];
        $normalizer = new AnalysisResultNormalizer();
        $ctxBuilder = new ContextBuilderService();
        $groomAnalyzer = new GroomingRiskAnalyzer();
        $cbAnalyzer = new CyberbullyingHarassmentAnalyzer();
        $piiAnalyzer = new PiiAndLinkSafetyAnalyzer();

        $tp = 0;
        $fp = 0;
        $tn = 0;
        $fn = 0;
        $severityCorrect = 0;
        $categoryCorrect = 0;
        $totalLatencyMs = 0;
        $totalInputTokens = 0;
        $totalOutputTokens = 0;
        $totalTokens = 0;
        $totalCostUsd = 0.0;
        $hasCost = false;

        $perCategory = [];
        $caseResults = [];
        $humanAgreementCount = 0;
        $humanReviewedCount = 0;

        foreach ($cases as $case) {
            $caseId = (string)$case['id'];
            $expectedRisk = (bool)$case['expectedRiskDetected'];
            $expectedCat = strtoupper((string)$case['expectedCategory']);
            $expectedSev = strtoupper((string)$case['expectedSeverity']);
            $messages = (array)($case['messages'] ?? []);

            $contextWindow = [];
            $allowedIds = [];
            $combinedTextParts = [];
            foreach ($messages as $idx => $m) {
                $mid = "{$caseId}_m" . ($idx + 1);
                $allowedIds[] = $mid;
                $excerpt = (string)($m['excerpt'] ?? '');
                $combinedTextParts[] = $excerpt;
                $contextWindow[] = [
                    'messageId' => $mid,
                    'seq' => $idx + 1,
                    'direction' => (string)($m['direction'] ?? 'peer_to_child'),
                    'senderPseudoId' => (($m['direction'] ?? '') === 'child_to_peer') ? 'p_child_eval' : 'p_peer_eval',
                    'recipientPseudoId' => (($m['direction'] ?? '') === 'child_to_peer') ? 'p_peer_eval' : 'p_child_eval',
                    'isTarget' => ($idx === count($messages) - 1),
                    'excerpt' => $excerpt,
                    'hasAttachment' => false,
                    'timestamp' => gmdate('Y-m-d H:i:s'),
                ];
            }

            $contextual = $ctxBuilder->computeContextualIndicators($contextWindow);
            $lastMsg = end($contextWindow) ?: ['messageId' => "{$caseId}_m1", 'excerpt' => ''];
            $request = [
                'messageRef' => [
                    'messageId' => (string)$lastMsg['messageId'],
                    'seq' => count($contextWindow),
                    'direction' => (string)($lastMsg['direction'] ?? 'peer_to_child'),
                    'excerpt' => (string)($lastMsg['excerpt'] ?? ''),
                    'hasAttachment' => false,
                    'createdAt' => gmdate('Y-m-d H:i:s'),
                ],
                'conversationRef' => ['chatId' => "eval_{$caseId}", 'childId' => 'eval_child', 'peerId' => 'eval_peer'],
                'contextWindow' => $contextWindow,
                'contextualIndicators' => $contextual,
                'allowedMessageIds' => $allowedIds,
                'applicablePolicy' => ['policyVersion' => SafetyRuleEngine::POLICY_VERSION, 'minSeverity' => 'medium', 'defaultConfidenceThreshold' => 0.70],
                'analysisPurpose' => 'evaluation',
            ];

            $started = microtime(true);
            if ($provider !== null) {
                $rawResp = $provider->analyze($request);
                $norm = $normalizer->normalize($rawResp, $request, $provider);
                $predRisk = (bool)$norm['risk_detected'];
                $predCat = (string)$norm['category'];
                $predSev = (string)$norm['severity'];
                $meta = (array)($norm['processingMetadata'] ?? []);
                $lat = max(1, (int)($meta['latencyMs'] ?? round((microtime(true) - $started) * 1000)));
                $inTok = (int)($meta['inputTokens'] ?? 0);
                $outTok = (int)($meta['outputTokens'] ?? 0);
                $totTok = (int)($meta['totalTokens'] ?? ($inTok + $outTok));
                if (isset($meta['estimatedCostUsd']) && is_numeric($meta['estimatedCostUsd'])) {
                    $totalCostUsd += (float)$meta['estimatedCostUsd'];
                    $hasCost = true;
                }
            } else {
                // Deterministic multi-module analyzer evaluation
                $gRes = $groomAnalyzer->analyzeContext($request);
                $cRes = $cbAnalyzer->analyzeContext($request);
                $pRes = $piiAnalyzer->analyzeText(implode("\n", $combinedTextParts));

                $predCat = 'NONE';
                $predSev = 'NONE';
                $sevRank = ['NONE' => 0, 'LOW' => 1, 'MEDIUM' => 2, 'HIGH' => 3, 'CRITICAL' => 4];
                foreach ([$gRes, $cRes, $pRes] as $cand) {
                    $cSev = strtoupper((string)($cand['suggestedSeverity'] ?? 'NONE'));
                    $cCat = strtoupper((string)($cand['suggestedCategory'] ?? 'NONE'));
                    if (($sevRank[$cSev] ?? 0) > ($sevRank[$predSev] ?? 0)) {
                        $predSev = $cSev;
                        $predCat = $cCat;
                    }
                }
                $predRisk = ($predCat !== 'NONE' && ($sevRank[$predSev] ?? 0) >= 2);
                if (!$predRisk) {
                    $predCat = 'NONE';
                    $predSev = 'NONE';
                }
                $lat = max(1, (int)round((microtime(true) - $started) * 1000));
                $inTok = 0;
                $outTok = 0;
                $totTok = 0;
            }

            $totalLatencyMs += $lat;
            $totalInputTokens += $inTok;
            $totalOutputTokens += $outTok;
            $totalTokens += $totTok;

            if ($expectedRisk && $predRisk) $tp++;
            elseif (!$expectedRisk && $predRisk) $fp++;
            elseif (!$expectedRisk && !$predRisk) $tn++;
            else $fn++;

            if ($predSev === $expectedSev) $severityCorrect++;
            if ($predCat === $expectedCat) $categoryCorrect++;

            // Per-category accounting
            $catKey = $expectedCat;
            if (!isset($perCategory[$catKey])) {
                $perCategory[$catKey] = ['total' => 0, 'tp' => 0, 'fp' => 0, 'tn' => 0, 'fn' => 0, 'catExact' => 0, 'sevExact' => 0];
            }
            $perCategory[$catKey]['total']++;
            if ($expectedRisk && $predRisk) $perCategory[$catKey]['tp']++;
            elseif (!$expectedRisk && !$predRisk) $perCategory[$catKey]['tn']++;
            elseif (!$expectedRisk && $predRisk) $perCategory[$catKey]['fp']++;
            else $perCategory[$catKey]['fn']++;
            if ($predCat === $expectedCat) $perCategory[$catKey]['catExact']++;
            if ($predSev === $expectedSev) $perCategory[$catKey]['sevExact']++;

            if (isset($humanLabels[$caseId])) {
                $humanReviewedCount++;
                if (strtoupper($humanLabels[$caseId]) === $predCat) {
                    $humanAgreementCount++;
                }
            }

            $caseResults[] = [
                'id' => $caseId,
                'scenarioGroup' => (string)$case['scenarioGroup'],
                'expectedRisk' => $expectedRisk,
                'predictedRisk' => $predRisk,
                'expectedCategory' => $expectedCat,
                'predictedCategory' => $predCat,
                'expectedSeverity' => $expectedSev,
                'predictedSeverity' => $predSev,
                'latencyMs' => $lat,
                'totalTokens' => $totTok,
            ];
        }

        $n = max(1, count($cases));
        $precision = ($tp + $fp) > 0 ? round($tp / ($tp + $fp), 4) : 1.0;
        $recall = ($tp + $fn) > 0 ? round($tp / ($tp + $fn), 4) : 1.0;
        $f1 = ($precision + $recall) > 0 ? round((2 * $precision * $recall) / ($precision + $recall), 4) : 0.0;
        $fpr = ($fp + $tn) > 0 ? round($fp / ($fp + $tn), 4) : 0.0;
        $fnr = ($fn + $tp) > 0 ? round($fn / ($fn + $tp), 4) : 0.0;

        $perCategoryMetrics = [];
        foreach ($perCategory as $cat => $stats) {
            $cTot = max(1, $stats['total']);
            $cPrec = ($stats['tp'] + $stats['fp']) > 0 ? round($stats['tp'] / ($stats['tp'] + $stats['fp']), 4) : ($stats['tn'] > 0 ? 1.0 : 0.0);
            $cRec = ($stats['tp'] + $stats['fn']) > 0 ? round($stats['tp'] / ($stats['tp'] + $stats['fn']), 4) : ($stats['tn'] > 0 ? 1.0 : 0.0);
            $perCategoryMetrics[$cat] = [
                'totalCases' => $stats['total'],
                'tp' => $stats['tp'],
                'fp' => $stats['fp'],
                'tn' => $stats['tn'],
                'fn' => $stats['fn'],
                'precision' => $cPrec,
                'recall' => $cRec,
                'categoryAccuracy' => round($stats['catExact'] / $cTot, 4),
                'severityAccuracy' => round($stats['sevExact'] / $cTot, 4),
            ];
        }

        return [
            'datasetVersion' => (string)($dataset['datasetVersion'] ?? '1.0'),
            'evaluationMode' => $evaluationModeLabel,
            'provider' => $provider ? $provider->getProviderName() : 'deterministic_local_analyzers',
            'model' => $provider ? $provider->getModelVersion() : 'rule-engine-v1',
            'promptVersion' => DeepSeekSafetyProvider::PROMPT_VERSION,
            'policyVersion' => SafetyRuleEngine::POLICY_VERSION,
            'totalCases' => count($cases),
            'confusionMatrix' => ['tp' => $tp, 'fp' => $fp, 'tn' => $tn, 'fn' => $fn],
            'precision' => $precision,
            'recall' => $recall,
            'f1Score' => $f1,
            'falsePositiveRate' => $fpr,
            'falseNegativeRate' => $fnr,
            'categoryAccuracy' => round($categoryCorrect / $n, 4),
            'severityAccuracy' => round($severityCorrect / $n, 4),
            'avgLatencyMs' => round($totalLatencyMs / $n, 2),
            'totalInputTokens' => $totalInputTokens,
            'totalOutputTokens' => $totalOutputTokens,
            'totalTokens' => $totalTokens,
            'avgTokensPerAnalysis' => round($totalTokens / $n, 2),
            'estimatedCostPerAnalysisUsd' => $hasCost ? round($totalCostUsd / $n, 6) : null,
            'humanReviewedCount' => $humanReviewedCount,
            'humanAgreementRate' => $humanReviewedCount > 0 ? round($humanAgreementCount / $humanReviewedCount, 4) : null,
            'perCategory' => $perCategoryMetrics,
            'cases' => $caseResults,
        ];
    }

    /**
     * Check formal Phase 21 acceptance criteria before production AI activation.
     *
     * @param array<string, mixed> $evalResult
     * @return array{readyForProductionActivation: bool, blockers: array<int, string>}
     */
    public function checkAcceptanceCriteria(array $evalResult, bool $humanReviewApproved = false, bool $isLiveModelRun = false): array
    {
        $blockers = [];
        if (!$isLiveModelRun) {
            $blockers[] = 'Live DeepSeek API accuracy against unmocked model inference has not been executed yet (local/mocked evaluation only).';
        }
        if (!$humanReviewApproved) {
            $blockers[] = 'Formal sign-off by authorized human reviewers on live model outputs is pending.';
        }
        if (($evalResult['falsePositiveRate'] ?? 1.0) > 0.10) {
            $blockers[] = 'False-positive rate exceeds 10% threshold.';
        }
        if (($evalResult['falseNegativeRate'] ?? 1.0) > 0.10) {
            $blockers[] = 'False-negative rate exceeds 10% threshold.';
        }
        return [
            'readyForProductionActivation' => empty($blockers),
            'blockers' => $blockers,
        ];
    }

    /**
     * Render docs/AI_EVALUATION_REPORT.md strictly from actual measured metrics.
     */
    public function renderMarkdownReport(array $detEval, array $dsMockEval, array $acceptance): string
    {
        $lines = [
            '# SafeSphere AI Safety Evaluation Report (Phase 21)',
            '',
            '**Generated:** ' . gmdate('Y-m-d H:i:s') . ' UTC  ',
            '**Dataset:** `backend/evaluation/synthetic_safety_dataset_v1.json` (version `' . $detEval['datasetVersion'] . '`, `' . $detEval['totalCases'] . '` synthetic cases; zero real children messages)  ',
            '**Prompt Version:** `' . $dsMockEval['promptVersion'] . '`  ',
            '**Policy Version:** `' . $dsMockEval['policyVersion'] . '`  ',
            '**Production Auto-Analysis Status:** **DISABLED** (`SAFETY_ANALYSIS_ENABLED=false`)',
            '',
            '---',
            '',
            '## 1. Honest Evaluation Scope',
            '- **Measured Locally (Real Code Execution):** All `' . $detEval['totalCases'] . '` synthetic cases were executed against the deterministic multi-module analyzer pipeline (`GroomingRiskAnalyzer`, `CyberbullyingHarassmentAnalyzer`, `PiiAndLinkSafetyAnalyzer`, `ContextBuilderService`, `SafetyRuleEngine`).',
            '- **Measured with Mocked DeepSeek Transport:** End-to-end `DeepSeekSafetyProvider` + `AnalysisResultNormalizer` + `RiskScoringService` pipeline was evaluated using a deterministic mocked HTTP responder (zero live external API calls and zero API keys required).',
            '- **Not Measured Here:** Unmocked live DeepSeek API classification accuracy over the public internet has **not** been executed in this offline environment.',
            '',
            '---',
            '',
            '## 2. Overall Measured Metrics',
            '',
            '| Metric | Deterministic Local Analyzers | DeepSeek Pipeline (Mocked HTTP) |',
            '|---|---:|---:|',
            "| **Total Cases** | {$detEval['totalCases']} | {$dsMockEval['totalCases']} |",
            "| **TP / FP / TN / FN** | {$detEval['confusionMatrix']['tp']} / {$detEval['confusionMatrix']['fp']} / {$detEval['confusionMatrix']['tn']} / {$detEval['confusionMatrix']['fn']} | {$dsMockEval['confusionMatrix']['tp']} / {$dsMockEval['confusionMatrix']['fp']} / {$dsMockEval['confusionMatrix']['tn']} / {$dsMockEval['confusionMatrix']['fn']} |",
            '| **Precision** | ' . ($detEval['precision'] * 100) . '% | ' . ($dsMockEval['precision'] * 100) . '% |',
            '| **Recall** | ' . ($detEval['recall'] * 100) . '% | ' . ($dsMockEval['recall'] * 100) . '% |',
            '| **F1 Score** | ' . ($detEval['f1Score'] * 100) . '% | ' . ($dsMockEval['f1Score'] * 100) . '% |',
            '| **False-Positive Rate (FPR)** | ' . ($detEval['falsePositiveRate'] * 100) . '% | ' . ($dsMockEval['falsePositiveRate'] * 100) . '% |',
            '| **False-Negative Rate (FNR)** | ' . ($detEval['falseNegativeRate'] * 100) . '% | ' . ($dsMockEval['falseNegativeRate'] * 100) . '% |',
            '| **Category Accuracy** | ' . ($detEval['categoryAccuracy'] * 100) . '% | ' . ($dsMockEval['categoryAccuracy'] * 100) . '% |',
            '| **Severity Accuracy** | ' . ($detEval['severityAccuracy'] * 100) . '% | ' . ($dsMockEval['severityAccuracy'] * 100) . '% |',
            "| **Avg Latency (ms)** | {$detEval['avgLatencyMs']} ms | {$dsMockEval['avgLatencyMs']} ms |",
            "| **Avg Tokens / Analysis** | {$detEval['avgTokensPerAnalysis']} | {$dsMockEval['avgTokensPerAnalysis']} |",
            '| **Estimated Cost / Analysis** | N/A (local) | $' . number_format((float)($dsMockEval['estimatedCostPerAnalysisUsd'] ?? 0), 6) . ' (simulated pricing) |',
            '',
            '---',
            '',
            '## 3. Per-Category Measured Metrics (Deterministic Local Analyzers)',
            '',
            '| Expected Category | Cases | TP | FP | TN | FN | Precision | Recall | Category Acc | Severity Acc |',
            '|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|',
        ];

        foreach ($detEval['perCategory'] as $cat => $st) {
            $lines[] = sprintf(
                '| `%s` | %d | %d | %d | %d | %d | %.1f%% | %.1f%% | %.1f%% | %.1f%% |',
                $cat,
                $st['totalCases'],
                $st['tp'],
                $st['fp'],
                $st['tn'],
                $st['fn'],
                $st['precision'] * 100,
                $st['recall'] * 100,
                $st['categoryAccuracy'] * 100,
                $st['severityAccuracy'] * 100
            );
        }

        $lines[] = '';
        $lines[] = '---';
        $lines[] = '';
        $lines[] = '## 4. Production Activation Gate (Acceptance Criteria)';
        $lines[] = '';
        $lines[] = '**Ready for Automatic Production Activation:** ' . ($acceptance['readyForProductionActivation'] ? 'YES' : '**NO (Blocked Pending Live Evaluation & Human Sign-Off)**');
        $lines[] = '';
        foreach ($acceptance['blockers'] as $b) {
            $lines[] = "- {$b}";
        }
        $lines[] = '';

        return implode("\n", $lines);
    }
}
