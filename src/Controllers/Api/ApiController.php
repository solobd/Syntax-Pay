<?php
declare(strict_types=1);

namespace SyntaxPay\Controllers\Api;

use SyntaxPay\Core\Config;
use SyntaxPay\Core\Crypto;
use SyntaxPay\Core\PluginRegistry;
use SyntaxPay\Core\RateLimiter;
use SyntaxPay\Repositories\ApiKeyRepository;
use SyntaxPay\Repositories\AuditRepository;
use SyntaxPay\Repositories\DeviceRepository;
use SyntaxPay\Repositories\GatewayAccountRepository;
use SyntaxPay\Repositories\PaymentRepository;
use SyntaxPay\Repositories\SettingsRepository;
use SyntaxPay\Repositories\SmsLogRepository;
use SyntaxPay\Repositories\WebhookRepository;
use SyntaxPay\Services\MatchingService;
use SyntaxPay\Services\SsrfGuard;

/**
 * REST API v1. One error format everywhere:
 * { "ok": false, "error": { "code": "...", "message": "..." } }
 * Success: { "ok": true, "data": { ... } }
 */
final class ApiController
{
    private static function json(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    private static function ok(array $data, int $status = 200): void
    {
        self::json($status, ['ok' => true, 'data' => $data]);
    }

    private static function error(int $status, string $code, string $message): void
    {
        self::json($status, ['ok' => false, 'error' => ['code' => $code, 'message' => $message]]);
    }

    /** Raw request body, capped so a huge payload cannot exhaust memory/storage. */
    private static function rawBody(): ?string
    {
        $raw = (string) file_get_contents('php://input', false, null, 0, 65537);
        return strlen($raw) > 65536 ? null : $raw;
    }

    private static function body(): array
    {
        $raw = self::rawBody();
        if ($raw === null) {
            self::error(413, 'PAYLOAD_TOO_LARGE', 'Request body is too large');
            exit;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /** Authenticate a site API key. Returns the key row or null (error sent). */
    private static function requireApiKey(): ?array
    {
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            self::error(401, 'UNAUTHORIZED', 'Missing API key');
            return null;
        }
        $key = ApiKeyRepository::findByPlainKey(trim($m[1]));
        if ($key === null) {
            // Slow down key guessing from one address.
            if (!RateLimiter::hit('api-auth-fail:' . client_ip(), 60, 600)) {
                self::error(429, 'RATE_LIMITED', 'Too many failed attempts');
                return null;
            }
            self::error(401, 'UNAUTHORIZED', 'Invalid API key');
            return null;
        }
        if (!RateLimiter::hit('api:' . $key['id'], 120, 60)) {
            self::error(429, 'RATE_LIMITED', 'Too many requests');
            return null;
        }
        ApiKeyRepository::markUsed((int) $key['id']);
        return $key;
    }

    private static function paymentData(array $payment): array
    {
        return [
            'id' => (int) $payment['id'],
            'public_id' => $payment['public_id'],
            'order_id' => $payment['order_id'],
            'amount_paisa' => (int) $payment['amount_paisa'],
            'currency' => $payment['currency'],
            'method' => $payment['method'],
            'trx_id' => $payment['trx_id'],
            'status' => $payment['status'],
            'checkout_url' => Config::baseUrl() . '/pay/' . $payment['public_id'],
            'success_url' => $payment['success_url'] ?? null,
            'cancel_url' => $payment['cancel_url'] ?? null,
            'expires_at' => $payment['expires_at'],
            'verified_at' => $payment['verified_at'],
            'created_at' => $payment['created_at'],
        ];
    }

    public static function health(): void
    {
        self::ok([
            'name' => SettingsRepository::siteName(),
            'version' => '1.4.1',
            'status' => SettingsRepository::maintenanceMode() ? 'maintenance' : 'ok',
            'time' => date('c'),
        ]);
    }

    public static function createPayment(): void
    {
        $key = self::requireApiKey();
        if ($key === null) {
            return;
        }
        if (SettingsRepository::maintenanceMode()) {
            self::error(503, 'MAINTENANCE', SettingsRepository::maintenanceMessage());
            return;
        }
        $input = self::body();
        // Amount: integer paisa preferred; taka string also accepted.
        $amountPaisa = null;
        if (isset($input['amount_paisa'])) {
            $amountPaisa = is_int($input['amount_paisa']) ? $input['amount_paisa'] : null;
        } elseif (isset($input['amount_taka'])) {
            $amountPaisa = paisa_from_taka((string) $input['amount_taka']);
        }
        if ($amountPaisa === null || $amountPaisa <= 0 || $amountPaisa > 100000000000) {
            self::error(400, 'VALIDATION', 'amount_paisa must be a positive integer (or send amount_taka as a string)');
            return;
        }
        $orderId = isset($input['order_id']) ? trim((string) $input['order_id']) : null;
        if ($orderId === '') {
            $orderId = null;
        }
        if ($orderId !== null && strlen($orderId) > 120) {
            self::error(400, 'VALIDATION', 'order_id is too long');
            return;
        }
        // Idempotency: same API key + order_id returns the existing payment.
        if ($orderId !== null) {
            $existing = PaymentRepository::findByApiOrder((int) $key['id'], $orderId);
            if ($existing !== null) {
                self::ok(self::paymentData($existing));
                return;
            }
        }
        $method = isset($input['method']) ? (string) $input['method'] : null;
        $accountId = null;
        if ($method !== null && $method !== '') {
            if (!PluginRegistry::exists($method)) {
                self::error(400, 'VALIDATION', 'Unknown payment method');
                return;
            }
            if (!SettingsRepository::methodEnabled($method)) {
                self::error(422, 'METHOD_UNAVAILABLE', 'This payment method is turned off');
                return;
            }
            $account = GatewayAccountRepository::firstActiveForMethod($method);
            if ($account === null) {
                self::error(422, 'METHOD_UNAVAILABLE', 'No active gateway account for this method');
                return;
            }
            $accountId = (int) $account['id'];
        } else {
            $method = null;
        }
        // success_url (alias: redirect_url) — where the customer is sent
        // after a verified payment; cancel_url — return link if it expires.
        $successUrl = trim((string) ($input['success_url'] ?? $input['redirect_url'] ?? ''));
        $cancelUrl = trim((string) ($input['cancel_url'] ?? ''));
        foreach (['success_url' => $successUrl, 'cancel_url' => $cancelUrl] as $field => $value) {
            if ($value !== '') {
                $err = SsrfGuard::validateRedirectUrl($value);
                if ($err !== null) {
                    self::error(400, 'VALIDATION', $field . ': ' . $err);
                    return;
                }
            }
        }
        // Webhook: inline url+secret, or a saved webhook id, or key default.
        $webhookId = null;
        $webhookUrl = null;
        $webhookSecretEnc = null;
        if (!empty($input['webhook_url'])) {
            if (empty($input['webhook_secret']) || strlen((string) $input['webhook_secret']) < 16) {
                self::error(400, 'VALIDATION', 'webhook_secret is required with webhook_url and must be at least 16 characters');
                return;
            }
            $err = SsrfGuard::validateWebhookUrl((string) $input['webhook_url']);
            if ($err !== null) {
                self::error(400, 'VALIDATION', 'webhook_url: ' . $err);
                return;
            }
            $webhookUrl = (string) $input['webhook_url'];
            $webhookSecretEnc = Crypto::encrypt((string) $input['webhook_secret']);
        } elseif (!empty($input['webhook_id'])) {
            $webhook = WebhookRepository::findById((int) $input['webhook_id']);
            if ($webhook === null || (int) $webhook['is_active'] !== 1) {
                self::error(400, 'VALIDATION', 'Unknown webhook_id');
                return;
            }
            $webhookId = (int) $webhook['id'];
        } elseif (!empty($key['default_webhook_id'])) {
            $webhookId = (int) $key['default_webhook_id'];
        }
        $expiry = isset($input['expiry_minutes'])
            ? max(5, min(1440, (int) $input['expiry_minutes']))
            : SettingsRepository::expiryMinutes();
        try {
            $id = PaymentRepository::create([
                'public_id' => random_token(16),
                'api_key_id' => (int) $key['id'],
                'order_id' => $orderId,
                'amount_paisa' => $amountPaisa,
                'currency' => 'BDT',
                'method' => $method,
                'gateway_account_id' => $accountId,
                'customer_name' => isset($input['customer_name']) ? substr((string) $input['customer_name'], 0, 120) : null,
                'customer_phone' => isset($input['customer_phone']) ? substr((string) $input['customer_phone'], 0, 30) : null,
                'customer_email' => isset($input['customer_email']) ? substr((string) $input['customer_email'], 0, 190) : null,
                'description' => isset($input['description']) ? substr((string) $input['description'], 0, 255) : null,
                'success_url' => $successUrl !== '' ? $successUrl : null,
                'cancel_url' => $cancelUrl !== '' ? $cancelUrl : null,
                'webhook_id' => $webhookId,
                'webhook_url' => $webhookUrl,
                'webhook_secret_enc' => $webhookSecretEnc,
                'expires_at' => date('Y-m-d H:i:s', time() + $expiry * 60),
            ]);
        } catch (\PDOException $e) {
            // Concurrent duplicate order_id: return the winner.
            if ($orderId !== null) {
                $existing = PaymentRepository::findByApiOrder((int) $key['id'], $orderId);
                if ($existing !== null) {
                    self::ok(self::paymentData($existing));
                    return;
                }
            }
            throw $e;
        }
        AuditRepository::log('api', (string) $key['id'], 'payment.created', 'payment', (string) $id);
        self::ok(self::paymentData(PaymentRepository::findById($id)), 201);
    }

    public static function paymentStatus(string $id): void
    {
        $key = self::requireApiKey();
        if ($key === null) {
            return;
        }
        $payment = ctype_digit($id)
            ? PaymentRepository::findById((int) $id)
            : PaymentRepository::findByPublicId($id);
        if ($payment === null || (int) ($payment['api_key_id'] ?? 0) !== (int) $key['id']) {
            self::error(404, 'PAYMENT_NOT_FOUND', 'Payment not found');
            return;
        }
        if (in_array($payment['status'], ['pending', 'submitted'], true)
            && strtotime((string) $payment['expires_at']) < time()) {
            PaymentRepository::updateFields((int) $payment['id'], ['status' => 'expired']);
            $payment['status'] = 'expired';
        }
        self::ok(self::paymentData($payment));
    }

    public static function pairDevice(): void
    {
        if (!RateLimiter::hit('pair:' . client_ip(), 10, 600)) {
            self::error(429, 'RATE_LIMITED', 'Too many pairing attempts');
            return;
        }
        $input = self::body();
        $code = (string) ($input['code'] ?? '');
        $name = trim((string) ($input['device_name'] ?? 'Android phone'));
        if ($code === '' || !DeviceRepository::consumePairingCode($code)) {
            self::error(401, 'INVALID_PAIRING_CODE', 'Pairing code is invalid or expired');
            return;
        }
        $secret = random_token(32);
        $device = DeviceRepository::create(substr($name, 0, 120), Crypto::encrypt($secret));
        AuditRepository::log('device', $device['public_id'], 'device.paired', 'device', (string) $device['id']);
        $data = self::deviceConfigData($device);
        $data['device_secret'] = $secret;
        self::ok($data, 201);
    }

    /**
     * Authenticate a signed device request. Signature is
     * HMAC-SHA256(secret, timestamp + "." + nonce + "." + rawBody)
     * sent in X-Signature, with X-Device-Id, X-Timestamp, X-Nonce.
     * Returns the device row or null (error already sent).
     */
    private static function requireDevice(string $raw): ?array
    {
        $devicePublicId = (string) ($_SERVER['HTTP_X_DEVICE_ID'] ?? '');
        $timestamp = (string) ($_SERVER['HTTP_X_TIMESTAMP'] ?? '');
        $nonce = (string) ($_SERVER['HTTP_X_NONCE'] ?? '');
        $signature = (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? '');
        $device = $devicePublicId !== '' ? DeviceRepository::findByPublicId($devicePublicId) : null;
        if ($device === null || (int) $device['is_active'] !== 1) {
            self::error(401, 'UNAUTHORIZED', 'Unknown or revoked device');
            return null;
        }
        if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            self::error(401, 'STALE_TIMESTAMP', 'Request timestamp is too old or in the future');
            return null;
        }
        if ($nonce === '' || strlen($nonce) > 80) {
            self::error(400, 'VALIDATION', 'Missing nonce');
            return null;
        }
        try {
            $secret = Crypto::decrypt((string) $device['secret_enc']);
        } catch (\Throwable $e) {
            self::error(500, 'SERVER_ERROR', 'Device secret unavailable');
            return null;
        }
        $expected = Crypto::hmac($secret, $timestamp . '.' . $nonce . '.' . $raw);
        if (!Crypto::equals($expected, strtolower($signature))) {
            // Rate-limit the audit write too, so bad signatures cannot
            // be used to fill the audit log.
            if (RateLimiter::hit('device-bad-sig:' . $device['id'] . ':' . client_ip(), 30, 600)) {
                AuditRepository::log('device', $devicePublicId, 'device.bad_signature', 'device', (string) $device['id']);
            }
            self::error(401, 'BAD_SIGNATURE', 'Signature verification failed');
            return null;
        }
        if (!DeviceRepository::recordNonce((int) $device['id'], $nonce)) {
            self::error(409, 'REPLAY', 'This request was already processed');
            return null;
        }
        return $device;
    }

    /** Methods + approved SMS sender IDs, for the companion app. */
    private static function deviceConfigData(array $device): array
    {
        $senderIds = [];
        $methods = [];
        foreach (PluginRegistry::all() as $entry) {
            if (!SettingsRepository::methodEnabled((string) $entry['meta']['id'])) {
                continue;
            }
            $methods[] = $entry['meta']['id'];
            $senderIds = array_merge(
                $senderIds,
                $entry['plugin']->senderIds(),
                (array) ($entry['meta']['sender_ids'] ?? [])
            );
        }
        return [
            'device_id' => $device['public_id'],
            'device_name' => $device['name'],
            'methods' => $methods,
            'sender_ids' => array_values(array_unique($senderIds)),
            'server_time' => date('c'),
        ];
    }

    /**
     * Signed config refresh for the companion app: confirms the device
     * is still paired (401 when revoked) and returns the current
     * method / sender ID list. Sign with an empty body.
     */
    public static function deviceConfig(): void
    {
        $device = self::requireDevice('');
        if ($device === null) {
            return;
        }
        DeviceRepository::markSeen((int) $device['id']);
        self::ok(self::deviceConfigData($device));
    }

    public static function submitSms(): void
    {
        $raw = self::rawBody();
        if ($raw === null) {
            self::error(413, 'PAYLOAD_TOO_LARGE', 'Request body is too large');
            return;
        }
        $device = self::requireDevice($raw);
        if ($device === null) {
            return;
        }
        $devicePublicId = (string) $device['public_id'];
        if (!RateLimiter::hit('sms:' . $device['id'], 120, 60)) {
            self::error(429, 'RATE_LIMITED', 'Too many SMS submissions');
            return;
        }
        $input = json_decode($raw, true);
        if (!is_array($input) || empty($input['sender']) || !isset($input['body'])) {
            self::error(400, 'VALIDATION', 'sender and body are required');
            return;
        }
        $sender = substr((string) $input['sender'], 0, 40);
        $body = (string) $input['body'];
        if (strlen($body) > 2000) {
            self::error(400, 'VALIDATION', 'SMS body is too long');
            return;
        }
        $clientId = isset($input['client_id']) ? substr((string) $input['client_id'], 0, 80) : '';
        $receivedAt = isset($input['received_at']) && is_numeric($input['received_at'])
            ? date('Y-m-d H:i:s', (int) $input['received_at']) : null;
        DeviceRepository::markSeen((int) $device['id']);

        $plugin = PluginRegistry::bySender($sender);
        $parsed = $plugin?->parseSms($sender, $body);
        $data = [
            'device_id' => (int) $device['id'],
            'sender' => $sender,
            'body' => $body,
            'sms_hash' => Crypto::hash($sender . "\n" . $body . "\n" . $clientId),
            'method' => $plugin?->id(),
            'parsed_type' => $parsed?->type ?? 'unparsed',
            'trx_id' => $parsed?->trxId !== null ? strtoupper($parsed->trxId) : null,
            'amount_paisa' => $parsed?->amountPaisa,
            'sender_number' => $parsed?->senderNumber,
            'merchant_number' => $parsed?->merchantNumber,
            'status' => ($parsed?->type === 'ignored') ? 'ignored' : 'unmatched',
            'received_at' => $receivedAt,
        ];
        try {
            $smsId = SmsLogRepository::create($data);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                self::ok(['duplicate' => true, 'status' => 'duplicate']);
                return;
            }
            throw $e;
        }
        $status = $data['status'];
        if ($status !== 'ignored') {
            $status = MatchingService::handleSms($smsId);
        }
        AuditRepository::log('device', $devicePublicId, 'sms.received', 'sms_log', (string) $smsId, [
            'method' => $data['method'], 'status' => $status,
        ]);
        self::ok(['sms_id' => $smsId, 'duplicate' => false, 'status' => $status], 201);
    }
}
