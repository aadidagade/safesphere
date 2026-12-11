<?php

declare(strict_types=1);

/**
 * Phase 22: Real Notification Delivery Integration & Unit Test Suite
 *
 * Tests:
 * 1. Dev/test gating (real delivery disabled by default).
 * 2. IndiaSmsNotificationAdapter (+91 normalization, DLT template rendering, transient retries, invalid phone, failure handling).
 * 3. TransactionalEmailAdapter + email_verification.php + password_reset.php (guardian verification, token expiry/reuse, password reset + session revocation).
 * 4. WebPushNotificationAdapter + push_subscriptions.php (HTTPS validation, accepted != deliveredConfirmed, 410 expired subscription cleanup).
 * 5. NotificationDispatcher::dispatchWithReliability (idempotency deduplication, ordinary preference suppression, SOS emergency bypass, delivery logs).
 */

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/domain.php';
require_once __DIR__ . '/../helpers/screen_time_service.php';
require_once __DIR__ . '/../helpers/activity_service.php';
require_once __DIR__ . '/../helpers/notification_service.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function assertEq($actual, $expected, string $label): void {
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n";
    }
}

function apiRequest(string $method, string $path, ?array $body = null, ?string $token = null): array {
    $base = rtrim(getenv('SAFESPHERE_TEST_BASE_URL') ?: 'http://127.0.0.1:80/api', '/');
    $url = $base . '/' . ltrim($path, '/');
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    return ['status' => $status, 'body' => $decoded, 'raw' => $raw];
}

$pdo = getDbConnection();
$tempUsers = [];

try {
    echo "\n=== Phase 22: Real Notification Delivery Tests ===\n";

    // 1. Production Gating
    echo "\n[1] Production gating\n";
    assertEq(NotificationDispatcher::isRealDeliveryEnabled(), false, 'Real delivery is disabled in dev/test environment');
    $dispatcher = new NotificationDispatcher($pdo);
    $simSms = $dispatcher->getAdapter('sms')->send([
        'destination' => '+919876543210',
        'body' => 'Test SOS',
        'type' => 'sos',
    ]);
    assertEq($simSms['status'] ?? null, 'simulated', 'Default SMS adapter simulates delivery in dev');
    assertEq($simSms['isSimulated'] ?? null, true, 'Default SMS adapter marks isSimulated=true');

    // 2. IndiaSmsNotificationAdapter
    echo "\n[2] IndiaSmsNotificationAdapter\n";
    $smsAttempts = 0;
    $smsCapturedBody = null;
    $smsMockHttp = function (string $url, array $headers, string $body, int $timeout) use (&$smsAttempts, &$smsCapturedBody): array {
        $smsAttempts++;
        $smsCapturedBody = json_decode($body, true);
        if ($smsAttempts === 1) {
            return ['status' => 500, 'errno' => 0, 'body' => '{"error":"transient"}'];
        }
        return ['status' => 200, 'errno' => 0, 'body' => '{"request_id":"msg_in_123"}'];
    };
    $smsAdapter = new IndiaSmsNotificationAdapter([
        'provider' => 'msg91',
        'apiKey' => 'test_sms_key',
        'senderId' => 'SFSPHR',
        'baseUrl' => 'https://control.msg91.com/api/v5/flow/',
        'dltSosTemplateId' => 'DLT_SOS_001',
        'maxRetries' => 2,
        'realDeliveryEnabled' => true,
    ], $smsMockHttp, function (int $ms): void {});

    $smsRes = $smsAdapter->send([
        'destination' => '9876543210',
        'childName' => 'Aarav',
        'type' => 'sos',
    ]);
    assertEq($smsRes['ok'] ?? false, true, 'IndiaSmsNotificationAdapter succeeds after transient 500 retry');
    assertEq($smsAttempts, 2, 'IndiaSmsNotificationAdapter retried transient HTTP 500 once');
    assertEq($smsRes['status'] ?? null, 'sent', 'IndiaSmsNotificationAdapter returns status=sent');
    assertEq($smsRes['providerMessageId'] ?? null, 'msg_in_123', 'IndiaSmsNotificationAdapter extracts providerMessageId');
    assertEq($smsCapturedBody['mobiles'] ?? null, '919876543210', 'IndiaSmsNotificationAdapter normalizes 10-digit Indian number to 91');
    assertEq($smsCapturedBody['template_id'] ?? null, 'DLT_SOS_001', 'IndiaSmsNotificationAdapter attaches DLT template ID for SOS');

    $badPhoneRes = $smsAdapter->send(['destination' => '12345', 'body' => 'Hi', 'type' => 'sos']);
    assertEq($badPhoneRes['ok'] ?? true, false, 'IndiaSmsNotificationAdapter rejects invalid phone');
    assertEq($badPhoneRes['errorCode'] ?? null, 'INVALID_PHONE_FORMAT', 'IndiaSmsNotificationAdapter returns INVALID_PHONE_FORMAT');

    $alwaysFailAdapter = new IndiaSmsNotificationAdapter([
        'provider' => 'msg91',
        'apiKey' => 'test_sms_key',
        'baseUrl' => 'https://example.invalid/sms',
        'maxRetries' => 1,
        'realDeliveryEnabled' => true,
    ], fn() => ['status' => 429, 'errno' => 0, 'body' => 'rate limited'], function (int $ms): void {});
    $failSmsRes = $alwaysFailAdapter->send(['destination' => '+919876543210', 'body' => 'Test', 'type' => 'sos']);
    assertEq($failSmsRes['ok'] ?? true, false, 'IndiaSmsNotificationAdapter fails after exhausting retries on 429');
    assertEq($failSmsRes['errorCode'] ?? null, 'SMS_HTTP_429', 'IndiaSmsNotificationAdapter records SMS_HTTP_429 error code');

    $twilioCaptured = null;
    $twilioAdapter = new IndiaSmsNotificationAdapter([
        'provider' => 'twilio',
        'twilioAccountSid' => 'ACtest123',
        'twilioAuthToken' => 'tokentest123',
        'twilioFromNumber' => '+17372508034',
        'maxRetries' => 0,
        'realDeliveryEnabled' => true,
    ], function (string $url, array $headers, string $body, int $timeout) use (&$twilioCaptured): array {
        $twilioCaptured = ['url' => $url, 'headers' => $headers, 'body' => $body];
        return ['status' => 201, 'errno' => 0, 'body' => '{"sid":"SM_TWILIO_123"}'];
    });
    $twilioRes = $twilioAdapter->send(['destination' => '8010823391', 'childName' => 'Aadi', 'type' => 'sos']);
    assertEq($twilioRes['ok'] ?? false, true, 'IndiaSmsNotificationAdapter supports Twilio provider');
    assertEq($twilioRes['providerMessageId'] ?? null, 'SM_TWILIO_123', 'Twilio adapter extracts sid');
    assertTrue(str_contains((string)($twilioCaptured['body'] ?? ''), 'To=%2B918010823391'), 'Twilio adapter formats E.164 +91 To param');

    $f2sCaptured = null;
    $f2sAdapter = new IndiaSmsNotificationAdapter([
        'provider' => 'fast2sms',
        'apiKey' => 'test_f2s_key',
        'maxRetries' => 0,
        'realDeliveryEnabled' => true,
    ], function (string $url, array $headers, string $body, int $timeout) use (&$f2sCaptured): array {
        $f2sCaptured = ['url' => $url, 'headers' => $headers, 'body' => json_decode($body, true)];
        return ['status' => 200, 'errno' => 0, 'body' => '{"return":true,"request_id":"f2s_req_99"}'];
    });
    $f2sRes = $f2sAdapter->send(['destination' => '+918010823391', 'childName' => 'Aadi', 'type' => 'sos']);
    assertEq($f2sRes['ok'] ?? false, true, 'IndiaSmsNotificationAdapter supports Fast2SMS provider');
    assertEq($f2sRes['providerMessageId'] ?? null, 'f2s_req_99', 'Fast2SMS adapter extracts request_id');
    assertEq($f2sCaptured['body']['numbers'] ?? null, '8010823391', 'Fast2SMS adapter sends 10-digit numbers');

    // 3. TransactionalEmailAdapter + email_verification.php + password_reset.php
    echo "\n[3] TransactionalEmailAdapter, email_verification.php, password_reset.php\n";
    $emailAdapter = new TransactionalEmailAdapter([
        'provider' => 'resend',
        'apiKey' => 'test_email_key',
        'from' => 'noreply@safesphere.test',
        'baseUrl' => 'https://api.resend.com/emails',
        'maxRetries' => 1,
        'realDeliveryEnabled' => true,
    ], fn() => ['status' => 200, 'errno' => 0, 'body' => '{"id":"email_abc_1"}']);
    $emailRes = $emailAdapter->send([
        'destination' => 'guardian@safesphere.test',
        'title' => 'Verify your SafeSphere email',
        'body' => 'Please verify your email.',
        'type' => 'email_verification',
    ]);
    assertEq($emailRes['ok'] ?? false, true, 'TransactionalEmailAdapter sends valid email via mocked HTTP');
    assertEq($emailRes['providerMessageId'] ?? null, 'email_abc_1', 'TransactionalEmailAdapter captures email ID');

    $badEmailRes = $emailAdapter->send(['destination' => 'not-an-email', 'body' => 'Hi']);
    assertEq($badEmailRes['ok'] ?? true, false, 'TransactionalEmailAdapter rejects invalid email');
    assertEq($badEmailRes['errorCode'] ?? null, 'INVALID_EMAIL_ADDRESS', 'TransactionalEmailAdapter returns INVALID_EMAIL_ADDRESS');

    // Create isolated temporary guardian user for API tests
    $tempGuardianId = 'usr_p22_g_' . bin2hex(random_bytes(4));
    $tempEmail = 'p22guardian_' . bin2hex(random_bytes(4)) . '@safesphere.test';
    $tempPass = 'TempGuard!123';
    $stmt = $pdo->prepare("INSERT INTO users (id, name, email, password_hash, role, email_verified) VALUES (?, 'P22 Guardian', ?, ?, 'guardian', 0)");
    $stmt->execute([$tempGuardianId, $tempEmail, password_hash($tempPass, PASSWORD_DEFAULT)]);
    $tempUsers[] = $tempGuardianId;

    $loginRes = apiRequest('POST', 'login.php', [
        'role' => 'guardian',
        'identifier' => $tempEmail,
        'password' => $tempPass,
    ]);
    assertEq($loginRes['status'], 200, 'Temp guardian logs in successfully');
    $guardianToken = $loginRes['body']['data']['token'] ?? '';
    assertTrue($guardianToken !== '', 'Temp guardian receives session token');

    $reqVerifyRes = apiRequest('POST', 'email_verification.php', ['action' => 'request'], $guardianToken);
    assertEq($reqVerifyRes['status'], 200, 'POST email_verification.php action=request returns 200');
    $devVerifyToken = $reqVerifyRes['body']['data']['devTokenPreview'] ?? '';
    assertTrue($devVerifyToken !== '', 'email_verification.php returns devTokenPreview in dev mode');

    $verifyRes = apiRequest('POST', 'email_verification.php', ['action' => 'verify', 'token' => $devVerifyToken], $guardianToken);
    assertEq($verifyRes['status'], 200, 'POST email_verification.php action=verify returns 200');
    assertEq($verifyRes['body']['data']['emailVerified'] ?? false, true, 'email_verification.php marks emailVerified=true');

    $reuseVerifyRes = apiRequest('POST', 'email_verification.php', ['action' => 'verify', 'token' => $devVerifyToken], $guardianToken);
    assertEq($reuseVerifyRes['status'], 400, 'Reusing verification token is rejected with 400');

    // Test expired token rejection directly
    $expiredPlain = NotificationDispatcher::createVerificationToken($pdo, $tempGuardianId, 'email_verification', 10);
    $pdo->prepare("UPDATE verification_tokens SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR) WHERE token_hash = ?")
        ->execute([hash('sha256', $expiredPlain)]);
    $expiredConsume = NotificationDispatcher::consumeVerificationToken($pdo, $expiredPlain, 'email_verification');
    assertEq($expiredConsume, null, 'Expired verification token is rejected');

    // Password reset request (non-enumerating) & confirm + session revocation
    $resetReqRes = apiRequest('POST', 'password_reset.php', ['action' => 'request', 'email' => $tempEmail]);
    assertEq($resetReqRes['status'], 200, 'POST password_reset.php action=request returns 200');

    // Also test non-existent email returns same 200 non-enumerating response
    $resetUnknownRes = apiRequest('POST', 'password_reset.php', ['action' => 'request', 'email' => 'nobody_nonexistent@safesphere.test']);
    assertEq($resetUnknownRes['status'], 200, 'password_reset.php does not leak account existence');

    // Generate a deterministic reset token server-side to complete confirm test without leaking tokens in HTTP responses
    $resetToken = NotificationDispatcher::createVerificationToken($pdo, $tempGuardianId, 'password_reset', 15);
    $newPass = 'UpdatedGuard!456';
    $resetConfirmRes = apiRequest('POST', 'password_reset.php', [
        'action' => 'confirm',
        'token' => $resetToken,
        'newPassword' => $newPass,
    ]);
    assertEq($resetConfirmRes['status'], 200, 'POST password_reset.php action=confirm returns 200');

    // Old session should be revoked
    $afterRevoke = apiRequest('GET', 'push_subscriptions.php', null, $guardianToken);
    assertEq($afterRevoke['status'], 401, 'Old session token is revoked after password reset');

    // Login with new password
    $reloginRes = apiRequest('POST', 'login.php', [
        'role' => 'guardian',
        'identifier' => $tempEmail,
        'password' => $newPass,
    ]);
    assertEq($reloginRes['status'], 200, 'Login succeeds with new password after reset');
    $guardianToken2 = $reloginRes['body']['data']['token'] ?? '';

    // 4. WebPushNotificationAdapter + push_subscriptions.php
    echo "\n[4] WebPushNotificationAdapter & push_subscriptions.php\n";
    $httpSubRes = apiRequest('POST', 'push_subscriptions.php', [
        'action' => 'subscribe',
        'endpoint' => 'http://insecure.example.com/push',
        'p256dh' => 'key1',
        'auth' => 'auth1',
    ], $guardianToken2);
    assertEq($httpSubRes['status'], 400, 'push_subscriptions.php rejects non-HTTPS endpoint with 400');

    $endpoint = 'https://push.example.test/sub/' . bin2hex(random_bytes(4));
    $subRes = apiRequest('POST', 'push_subscriptions.php', [
        'action' => 'subscribe',
        'endpoint' => $endpoint,
        'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
        'auth' => 'tBHItJI5svbpez7KI4CCXg',
    ], $guardianToken2);
    assertEq($subRes['status'], 201, 'push_subscriptions.php subscribes valid HTTPS endpoint with 201');

    $listSubRes = apiRequest('GET', 'push_subscriptions.php', null, $guardianToken2);
    assertEq($listSubRes['status'], 200, 'GET push_subscriptions.php returns 200');
    assertEq(count($listSubRes['body']['data']['subscriptions'] ?? []), 1, 'Subscription persisted in push_subscriptions table');

    $pushAcceptedAdapter = new WebPushNotificationAdapter($pdo, [
        'vapidPublicKey' => 'BTestVapidPublicKeyForUnitTest123456',
        'realDeliveryEnabled' => true,
    ], fn() => ['status' => 201, 'errno' => 0, 'body' => '']);
    $pushAccepted = $pushAcceptedAdapter->send([
        'destination' => $endpoint,
        'title' => 'Alert',
        'body' => 'Test Push',
        'type' => 'safety_event',
    ]);
    assertEq($pushAccepted['ok'] ?? false, true, 'WebPushNotificationAdapter accepts HTTP 201');
    assertEq($pushAccepted['status'] ?? null, 'accepted', 'WebPushNotificationAdapter returns status=accepted (not delivered)');
    assertEq($pushAccepted['deliveredConfirmed'] ?? true, false, 'WebPushNotificationAdapter sets deliveredConfirmed=false');

    $pushExpiredAdapter = new WebPushNotificationAdapter($pdo, [
        'vapidPublicKey' => 'BTestVapidPublicKeyForUnitTest123456',
        'realDeliveryEnabled' => true,
    ], fn() => ['status' => 410, 'errno' => 0, 'body' => 'Gone']);
    $pushExpired = $pushExpiredAdapter->send([
        'destination' => $endpoint,
        'title' => 'Alert',
        'body' => 'Test Push',
        'type' => 'safety_event',
    ]);
    assertEq($pushExpired['ok'] ?? true, false, 'WebPushNotificationAdapter fails on HTTP 410 Gone');
    assertEq($pushExpired['errorCode'] ?? null, 'PUSH_SUBSCRIPTION_EXPIRED', 'WebPushNotificationAdapter returns PUSH_SUBSCRIPTION_EXPIRED');

    $subStatusStmt = $pdo->prepare("SELECT status FROM push_subscriptions WHERE endpoint = ?");
    $subStatusStmt->execute([$endpoint]);
    assertEq($subStatusStmt->fetchColumn(), 'expired', 'HTTP 410 marks subscription status=expired in DB');

    // 5. NotificationDispatcher::dispatchWithReliability
    echo "\n[5] NotificationDispatcher::dispatchWithReliability (idempotency & SOS policy bypass)\n";
    $pdo->prepare("INSERT INTO guardian_preferences (guardian_id, sms_alerts_enabled, push_alerts_enabled, email_digest_enabled, sos_instant_alert, weekly_activity_digest) VALUES (?, 1, 0, 1, 1, 1)")
        ->execute([$tempGuardianId]);

    $idempKey = 'p22_idemp_' . bin2hex(random_bytes(6));
    $firstDispatch = $dispatcher->dispatchWithReliability([
        'recipientId' => $tempGuardianId,
        'destination' => $endpoint,
        'type' => 'safety_event',
        'title' => 'Safety Notice',
        'body' => 'Notice 1',
    ], ['in_app', 'push'], $idempKey);
    assertEq($firstDispatch['in_app']['status'] ?? null, 'sent', 'In-app notification sent');
    assertEq($firstDispatch['push']['status'] ?? null, 'suppressed', 'Ordinary push suppressed when push_alerts_enabled=0');

    $dupDispatch = $dispatcher->dispatchWithReliability([
        'recipientId' => $tempGuardianId,
        'destination' => $endpoint,
        'type' => 'safety_event',
        'title' => 'Safety Notice',
        'body' => 'Notice 1',
    ], ['in_app', 'push'], $idempKey);
    assertEq($dupDispatch['in_app']['duplicate'] ?? false, true, 'Duplicate idempotencyKey is suppressed for in_app');
    assertEq($dupDispatch['push']['duplicate'] ?? false, true, 'Duplicate idempotencyKey is suppressed for push');

    $sosIdempKey = 'p22_sos_' . bin2hex(random_bytes(6));
    $sosDispatch = $dispatcher->dispatchWithReliability([
        'recipientId' => $tempGuardianId,
        'destination' => '+919876543210',
        'type' => 'sos',
        'title' => 'Emergency SOS',
        'body' => 'SOS triggered!',
    ], ['in_app', 'sms'], $sosIdempKey);
    assertEq($sosDispatch['sms']['status'] ?? null, 'simulated', 'SOS emergency alert bypasses ordinary preference suppression');

    $logCountStmt = $pdo->prepare("SELECT COUNT(*) FROM notification_delivery_logs WHERE idempotency_key LIKE ?");
    $logCountStmt->execute([$idempKey . '%']);
    assertTrue((int)$logCountStmt->fetchColumn() >= 2, 'Delivery logs persisted in notification_delivery_logs');

} finally {
    foreach ($tempUsers as $uid) {
        $pdo->prepare("DELETE FROM notification_delivery_logs WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM push_subscriptions WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM verification_tokens WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM guardian_preferences WHERE guardian_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM user_sessions WHERE user_id = ?")->execute([$uid]);
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
    }
    $pdo->exec("DELETE FROM notification_delivery_logs WHERE idempotency_key LIKE 'p22_%'");
}

echo "\n=== Phase 22 Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
