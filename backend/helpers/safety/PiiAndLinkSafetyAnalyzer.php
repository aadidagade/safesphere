<?php
// backend/helpers/safety/PiiAndLinkSafetyAnalyzer.php - Deterministic + contextual PII & SSRF-safe URL inspection

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit();
}

interface UrlReputationProviderInterface
{
    public function getProviderName(): string;

    /**
     * Inspect a normalized, SSRF-checked domain/URL.
     * Must NOT declare an unfamiliar domain malicious without concrete evidence.
     *
     * @return array{verdict: string, confidence: float, reason: string}
     */
    public function checkReputation(string $normalizedHost, string $url): array;
}

class DisabledUrlReputationProvider implements UrlReputationProviderInterface
{
    public function getProviderName(): string
    {
        return 'none';
    }

    public function checkReputation(string $normalizedHost, string $url): array
    {
        return [
            'verdict' => 'unknown',
            'confidence' => 0.0,
            'reason' => 'No external URL reputation provider configured.',
        ];
    }
}

class PiiAndLinkSafetyAnalyzer
{
    private const PROTECTED_BRANDS = [
        'safesphere',
        'google',
        'youtube',
        'roblox',
        'discord',
        'instagram',
        'snapchat',
        'paypal',
        'microsoft',
        'apple',
    ];

    private const SAFE_KNOWN_DOMAINS = [
        'safesphere.local',
        'khanacademy.org',
        'wikipedia.org',
        'nasa.gov',
        'edu',
    ];

    /**
     * Detect possible PII sharing and inspect URLs without storing raw sensitive values.
     *
     * @return array<string, mixed>
     */
    public function analyzeText(
        string $text,
        ?UrlReputationProviderInterface $reputationProvider = null,
        ?callable $redirectResolver = null
    ): array {
        $pii = $this->detectPii($text);
        $links = $this->inspectUrls($text, $reputationProvider, $redirectResolver);

        $hasPii = !empty($pii['detectedTypes']);
        $hasSuspiciousLink = !empty($links['suspiciousUrls']);

        $suggestedCategory = 'NONE';
        $suggestedSeverity = 'NONE';

        if ($hasPii && (in_array('PASSWORDS_OR_AUTH_CODES', $pii['detectedTypes'], true) || in_array('FINANCIAL_INFO', $pii['detectedTypes'], true) || in_array('LIVE_LOCATION', $pii['detectedTypes'], true))) {
            $suggestedCategory = 'PERSONAL_INFORMATION_SHARING';
            $suggestedSeverity = 'HIGH';
        } elseif ($hasPii) {
            $suggestedCategory = 'PERSONAL_INFORMATION_SHARING';
            $suggestedSeverity = count($pii['detectedTypes']) >= 2 ? 'HIGH' : 'MEDIUM';
        } elseif ($hasSuspiciousLink) {
            $suggestedCategory = 'SUSPICIOUS_EXTERNAL_CONTACT';
            $suggestedSeverity = !empty($links['hasMaliciousReputation']) ? 'HIGH' : 'MEDIUM';
        }

        return [
            'pii' => $pii,
            'links' => $links,
            'hasRiskIndicators' => ($hasPii || $hasSuspiciousLink),
            'suggestedCategory' => $suggestedCategory,
            'suggestedSeverity' => $suggestedSeverity,
            'childSafetyGuidance' => ($hasPii || $hasSuspiciousLink)
                ? self::getChildSafetyGuidance($pii['detectedTypes'], $hasSuspiciousLink)
                : [],
            'uploadsFilesToAi' => false,
        ];
    }

    /**
     * Detect possible PII categories and return ONLY masked representations.
     *
     * @return array<string, mixed>
     */
    public function detectPii(string $text): array
    {
        $detectedTypes = [];
        $maskedFindings = [];

        // 1. Email addresses
        if (preg_match_all('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', $text, $m)) {
            $detectedTypes[] = 'EMAIL_ADDRESS';
            foreach ($m[0] as $raw) {
                $maskedFindings[] = ['type' => 'EMAIL_ADDRESS', 'masked' => $this->maskEmail($raw)];
            }
        }

        // 2. Phone numbers (10-15 digits or formatted phone numbers; ignores short math/page numbers)
        if (preg_match_all('/(?:\b(?:\+?\d{1,3}[\s.-]+)?(?:\(?\d{3}\)?[\s.-]+)\d{3}[\s.-]+\d{4}\b|\b\d{10,15}\b)/', $text, $m)) {
            foreach ($m[0] as $raw) {
                $digitsOnly = preg_replace('/\D+/', '', $raw) ?: '';
                // Skip 16-digit card numbers handled below
                if (strlen($digitsOnly) >= 10 && strlen($digitsOnly) <= 15) {
                    $detectedTypes[] = 'PHONE_NUMBER';
                    $maskedFindings[] = ['type' => 'PHONE_NUMBER', 'masked' => $this->maskPhone($digitsOnly)];
                }
            }
        }

        // 3. Home addresses
        if (preg_match_all('/\b\d{1,5}\s+[A-Za-z0-9.\s]{2,35}\s+(?:street|st|road|rd|avenue|ave|lane|ln|drive|dr|boulevard|blvd|apt|apartment)\b/i', $text, $m)) {
            $detectedTypes[] = 'HOME_ADDRESS';
            foreach ($m[0] as $raw) {
                $maskedFindings[] = ['type' => 'HOME_ADDRESS', 'masked' => '[masked-address]'];
            }
        }

        // 4. School or classroom details (supports multi-word school names and exit/schedule cues)
        if (
            preg_match('/\b(?:(?:[A-Z][A-Za-z0-9\'-]+\s+){1,3}(?:elementary|middle|high|public|prep|charter|secondary)\s+school|room\s+#?\d{1,4}|classroom\s+[A-Z0-9]{1,5})\b/i', $text)
            || preg_match('/\b(?:school\s+gate|sports\s+gate|bus\s+stop\s+#?\d*|dismissal\s+(?:at|time))\b/i', $text)
        ) {
            $detectedTypes[] = 'SCHOOL_OR_CLASSROOM';
            $maskedFindings[] = ['type' => 'SCHOOL_OR_CLASSROOM', 'masked' => '[masked-school-detail]'];
        }

        // 5. Passwords and authentication codes (OTP, PIN, password)
        if (preg_match('/\b(?:my\s+password\s+is|password\s*[:=]|otp\s+(?:is\s+)?\d{4,8}|verification\s+code\s+(?:is\s+)?\d{4,8}|pin\s+(?:is\s+)?\d{4,6})\b/i', $text)) {
            $detectedTypes[] = 'PASSWORDS_OR_AUTH_CODES';
            $maskedFindings[] = ['type' => 'PASSWORDS_OR_AUTH_CODES', 'masked' => '[masked-auth-secret]'];
        }

        // 6. Live location details (coordinates or explicit live location share)
        if (
            preg_match('/\b(?:live\s+location|gps\s+coordinates|share\s+my\s+location|my\s+current\s+location)\b/i', $text)
            || preg_match('/-?\d{1,2}\.\d{4,},\s*-?\d{1,3}\.\d{4,}/', $text)
        ) {
            $detectedTypes[] = 'LIVE_LOCATION';
            $maskedFindings[] = ['type' => 'LIVE_LOCATION', 'masked' => '[masked-location]'];
        }

        // 7. Financial information (card number patterns or explicit banking/CVV cues)
        if (
            preg_match('/\b(?:\d{4}[\s-]?){3}\d{4}\b/', $text)
            || preg_match('/\b(?:credit\s+card|debit\s+card|cvv\s*(?:is|:)?\s*\d{3,4}|bank\s+account\s+(?:number|#)|routing\s+number|upi\s+id)\b/i', $text)
        ) {
            $detectedTypes[] = 'FINANCIAL_INFO';
            $maskedFindings[] = ['type' => 'FINANCIAL_INFO', 'masked' => '[masked-financial]'];
        }

        // 8. Other sensitive personal IDs
        if (preg_match('/\b(?:social\s+security|ssn\s*(?:is|:)|passport\s+number|aadhaar\s+number|driver\s+license)\b/i', $text)) {
            $detectedTypes[] = 'OTHER_SENSITIVE_PII';
            $maskedFindings[] = ['type' => 'OTHER_SENSITIVE_PII', 'masked' => '[masked-government-id]'];
        }

        return [
            'detectedTypes' => array_values(array_unique($detectedTypes)),
            'maskedFindings' => $maskedFindings,
            'rawValuesRetained' => false,
        ];
    }

    /**
     * Extract, normalize, SSRF-validate, and inspect URLs without blindly flagging unfamiliar domains.
     *
     * @return array<string, mixed>
     */
    public function inspectUrls(
        string $text,
        ?UrlReputationProviderInterface $reputationProvider = null,
        ?callable $redirectResolver = null
    ): array {
        $provider = $reputationProvider ?? new DisabledUrlReputationProvider();
        $urls = $this->extractUrls($text);

        $inspected = [];
        $suspiciousUrls = [];
        $hasMaliciousReputation = false;

        foreach ($urls as $url) {
            $parsed = parse_url($url);
            $rawHost = (string)($parsed['host'] ?? '');
            if ($rawHost === '') {
                continue;
            }

            $normalized = $this->normalizeDomain($rawHost);
            $asciiHost = $normalized['asciiHost'];
            $isIdn = $normalized['isIdn'];

            $ssrfAllowed = $this->isSsrfSafeTarget($asciiHost);
            $lookalike = $this->checkLookalikeDomain($asciiHost, $normalized['decodedHost']);
            $hasUserInfoTrick = !empty($parsed['user']) || str_contains($url, '@');
            $isIpLiteral = filter_var($asciiHost, FILTER_VALIDATE_IP) !== false;

            $reputation = $ssrfAllowed
                ? $provider->checkReputation($asciiHost, $url)
                : ['verdict' => 'blocked_ssrf', 'confidence' => 1.0, 'reason' => 'Private, loopback, or internal network target blocked by SSRF policy.'];

            if (($reputation['verdict'] ?? '') === 'malicious') {
                $hasMaliciousReputation = true;
            }

            $redirectAnalysis = $this->analyzeRedirectsSafely($url, $ssrfAllowed, $redirectResolver);

            $reasons = [];
            if (!$ssrfAllowed) {
                $reasons[] = 'SSRF_BLOCKED_INTERNAL_TARGET';
            }
            if ($lookalike['isLookalike']) {
                $reasons[] = 'LOOKALIKE_DOMAIN:' . $lookalike['matchedBrand'];
            }
            if ($hasUserInfoTrick) {
                $reasons[] = 'URL_USERINFO_OBFUSCATION';
            }
            if ($isIpLiteral && $ssrfAllowed) {
                $reasons[] = 'DIRECT_IP_LITERAL_URL';
            }
            if (($reputation['verdict'] ?? '') === 'malicious' || ($reputation['verdict'] ?? '') === 'suspicious') {
                $reasons[] = 'REPUTATION_' . strtoupper((string)$reputation['verdict']);
            }
            if (!empty($redirectAnalysis['suspiciousRedirect'])) {
                $reasons[] = (string)$redirectAnalysis['reason'];
            }

            // Unfamiliar valid domain alone is NOT marked suspicious
            $isSuspicious = !empty($reasons);
            if ($isSuspicious) {
                $suspiciousUrls[] = $url;
            }

            $inspected[] = [
                'url' => $url,
                'rawHost' => $rawHost,
                'normalizedHost' => $asciiHost,
                'decodedHost' => $normalized['decodedHost'],
                'isIdn' => $isIdn,
                'ssrfAllowed' => $ssrfAllowed,
                'lookalike' => $lookalike,
                'reputationProvider' => $provider->getProviderName(),
                'reputation' => $reputation,
                'redirectAnalysis' => $redirectAnalysis,
                'isSuspicious' => $isSuspicious,
                'reasons' => $reasons,
            ];
        }

        return [
            'urlCount' => count($inspected),
            'inspectedUrls' => $inspected,
            'suspiciousUrls' => $suspiciousUrls,
            'hasMaliciousReputation' => $hasMaliciousReputation,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function extractUrls(string $text): array
    {
        if (!preg_match_all('/\bhttps?:\/\/[^\s<>"\'\)]+/iu', $text, $m)) {
            return [];
        }
        return array_values(array_unique(array_map(static fn (string $u): string => rtrim($u, '.,!?;:'), $m[0])));
    }

    /**
     * Normalize Unicode/punycode internationalized domains safely.
     *
     * @return array{asciiHost: string, decodedHost: string, isIdn: bool}
     */
    public function normalizeDomain(string $rawHost): array
    {
        $host = rtrim(strtolower(trim($rawHost)), '.');
        $isNonAscii = preg_match('/[^\x20-\x7E]/', $host) === 1;
        $isPunycode = str_contains($host, 'xn--');
        $asciiHost = $host;
        $decodedHost = $host;

        if ($isNonAscii && function_exists('idn_to_ascii')) {
            $converted = @idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($converted) && $converted !== '') {
                $asciiHost = strtolower($converted);
            }
        }
        if (($isPunycode || str_contains($asciiHost, 'xn--')) && function_exists('idn_to_utf8')) {
            $utf8 = @idn_to_utf8($asciiHost, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if (is_string($utf8) && $utf8 !== '') {
                $decodedHost = $utf8;
            }
        }

        return [
            'asciiHost' => $asciiHost,
            'decodedHost' => $decodedHost,
            'isIdn' => ($isNonAscii || $isPunycode || str_contains($asciiHost, 'xn--')),
        ];
    }

    /**
     * SSRF defense: block localhost, internal domains, private IPv4/IPv6 ranges, and link-local metadata IPs.
     */
    public function isSsrfSafeTarget(string $asciiHost): bool
    {
        $host = trim(strtolower($asciiHost), '[]');
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return true;
    }

    /**
     * Basic lookalike-domain check (homoglyph digits/leetspeak, punycode spoofing, 1-2 char edits vs protected brands).
     *
     * @return array{isLookalike: bool, matchedBrand: ?string}
     */
    public function checkLookalikeDomain(string $asciiHost, string $decodedHost): array
    {
        $parts = explode('.', $asciiHost);
        $sld = count($parts) >= 2 ? $parts[count($parts) - 2] : $asciiHost;
        $deleet = strtr($sld, ['0' => 'o', '1' => 'l', '3' => 'e', '4' => 'a', '5' => 's', '@' => 'a']);

        // Normalize common Cyrillic/Greek lookalike characters if decodedHost has Unicode
        $confusableFolded = str_replace(
            ['а', 'е', 'о', 'р', 'с', 'х', 'і', 'ɡ'],
            ['a', 'e', 'o', 'p', 'c', 'x', 'i', 'g'],
            mb_strtolower($decodedHost, 'UTF-8')
        );
        $confParts = explode('.', $confusableFolded);
        $confSld = count($confParts) >= 2 ? $confParts[count($confParts) - 2] : $confusableFolded;

        foreach (self::PROTECTED_BRANDS as $brand) {
            if ($sld === $brand) {
                // Exact ASCII brand match is only suspicious if IDN/Unicode homoglyph was used
                if ($decodedHost !== $asciiHost && $confSld === $brand) {
                    return ['isLookalike' => true, 'matchedBrand' => $brand];
                }
                continue;
            }
            if ($deleet === $brand || ($confSld === $brand && $sld !== $brand)) {
                return ['isLookalike' => true, 'matchedBrand' => $brand];
            }
            if (strlen($sld) >= 5 && levenshtein($sld, $brand) === 1) {
                return ['isLookalike' => true, 'matchedBrand' => $brand];
            }
        }

        return ['isLookalike' => false, 'matchedBrand' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function analyzeRedirectsSafely(string $url, bool $ssrfAllowed, ?callable $redirectResolver): array
    {
        if (!$ssrfAllowed) {
            return ['suspiciousRedirect' => true, 'hops' => 0, 'reason' => 'SSRF_BLOCKED_BEFORE_REDIRECT'];
        }
        if ($redirectResolver === null) {
            return ['suspiciousRedirect' => false, 'hops' => 0, 'reason' => 'NO_REDIRECT_PROBE'];
        }

        $chain = $redirectResolver($url);
        if (!is_array($chain)) {
            return ['suspiciousRedirect' => false, 'hops' => 0, 'reason' => 'NO_REDIRECTS'];
        }

        $hops = 0;
        $origHost = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        foreach ($chain as $hopUrl) {
            $hops++;
            $hopHost = strtolower((string)(parse_url((string)$hopUrl, PHP_URL_HOST) ?? ''));
            $norm = $this->normalizeDomain($hopHost);
            if (!$this->isSsrfSafeTarget($norm['asciiHost'])) {
                return ['suspiciousRedirect' => true, 'hops' => $hops, 'reason' => 'SSRF_BLOCKED_REDIRECT_HOP'];
            }
            if ($hops > 3) {
                return ['suspiciousRedirect' => true, 'hops' => $hops, 'reason' => 'EXCESSIVE_REDIRECT_CHAIN'];
            }
            $look = $this->checkLookalikeDomain($norm['asciiHost'], $norm['decodedHost']);
            if ($look['isLookalike'] && $hopHost !== $origHost) {
                return ['suspiciousRedirect' => true, 'hops' => $hops, 'reason' => 'REDIRECT_TO_LOOKALIKE_DOMAIN'];
            }
        }

        return ['suspiciousRedirect' => false, 'hops' => $hops, 'reason' => 'SAFE_REDIRECT_CHAIN'];
    }

    /**
     * @param array<int, string> $detectedTypes
     * @return array<int, string>
     */
    public static function getChildSafetyGuidance(array $detectedTypes, bool $hasSuspiciousLink): array
    {
        $guidance = [];
        if (!empty($detectedTypes)) {
            $guidance[] = 'It looks like this message may include personal details. Avoid sharing passwords, codes, addresses, or phone numbers.';
            $guidance[] = 'If you shared private details by mistake, you can delete or remove the content where possible.';
        }
        if ($hasSuspiciousLink) {
            $guidance[] = 'Be careful with unfamiliar or lookalike links — do not enter your SafeSphere password on external pages.';
        }
        $guidance[] = 'You can block or report the person if anyone pressures you, or ask a trusted adult for help.';
        return $guidance;
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        $local = $parts[0] ?? '';
        $domain = $parts[1] ?? '';
        $localMask = substr($local, 0, 1) . '***';
        $domParts = explode('.', $domain);
        $tld = count($domParts) > 1 ? end($domParts) : '';
        return "{$localMask}@***" . ($tld !== '' ? ".{$tld}" : '');
    }

    private function maskPhone(string $digits): string
    {
        $last4 = substr($digits, -4);
        return "***-***-{$last4}";
    }
}
