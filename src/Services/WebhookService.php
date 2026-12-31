<?php
declare(strict_types=1);

namespace SyntaxPay\Services;

use SyntaxPay\Core\Crypto;
use SyntaxPay\Repositories\AuditRepository;
use SyntaxPay\Repositories\PaymentRepository;
use SyntaxPay\Repositories\WebhookRepository;

final class WebhookService
{
    /** Retry delays in seconds after attempts 1..5. */
    private const RETRY_DELAYS = [60, 300, 900, 3600, 21600];

    /**
     * Queue a payment.verified event for a verified payment.
     * Returns the webhook log id, or null when no webhook is configured.
     * Call inside the verification transaction when possible.
     */
    public static function queueVerified(array $payment): ?int
    {
        $url = null;
        $webhookId = null;
        if (!empty($payment['webhook_url'])) {
            $url = (string) $payment['webhook_url'];
        } elseif (!empty($payment['webhook_id'])) {
            $webhook = WebhookRepository::findById((int) $payment['webhook_id']);
            if ($webhook !== null && (int) $webhook['is_active'] === 1) {
                $url = (string) $webhook['url'];
                $webhookId = (int) $webhook['id'];
            }
        }
        if ($url === null) {
            return null;
        }
        $payload = [
            'event_id' => 'evt_' . random_token(16),
            'type' => 'payment.verified',
            'payment_id' => (int) $payment['id'],
            'public_id' => (string) $payment['public_id'],
            'order_id' => $payment['order_id'],
            'amount_paisa' => (int) $payment['amount_paisa'],
            'currency' => (string) $payment['currency'],
            'method' => $payment['method'],
            'trx_id' => $payment['trx_id'],
            'verified_at' => $payment['verified_at']
                ? date('c', strtotime((string) $payment['verified_at']))
                : date('c'),
        ];
        return WebhookRepository::createLog([
            'event_id' => $payload['event_id'],
            'payment_id' => (int) $payment['id'],
            'webhook_id' => $webhookId,
            'url' => $url,
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'next_retry_at' => now_str(),
        ]);
    }

    /** Attempt one delivery. Returns true when delivered. */
    public static function deliver(int $logId): bool
    {
        $log = WebhookRepository::findLogById($logId);
        if ($log === null || $log['status'] === 'delivered' || $log['status'] === 'failed') {
            return $log !== null && $log['status'] === 'delivered';
        }
        $secret = self::resolveSecret($log);
        $attempts = (int) $log['attempts'] + 1;
        if ($secret === null) {
            WebhookRepository::updateLog($logId, [
                'status' => 'failed', 'attempts' => $attempts,
                'last_error' => 'Webhook secret not available',
            ]);
            return false;
        }
        // Validate and pin the IP, so DNS cannot change between the
        // SSRF check and the connection (rebinding).
        [$resolveEntries, $ssrfError] = SsrfGuard::pinnedResolve((string) $log['url']);
        if ($ssrfError !== null) {
            WebhookRepository::updateLog($logId, [
                'status' => 'failed', 'attempts' => $attempts, 'last_error' => $ssrfError,
            ]);
            return false;
        }
        $timestamp = (string) time();
        $signature = Crypto::hmac($secret, $timestamp . '.' . (string) $log['payload']);
        $ch = curl_init((string) $log['url']);
        $responseBytes = 0;
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => (string) $log['payload'],
            CURLOPT_RETURNTRANSFER => false,
            // Discard the response body (only the status code matters)
            // and stop reading after 64 KB so a hostile endpoint
            // cannot exhaust memory with an endless reply.
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$responseBytes): int {
                $responseBytes += strlen($chunk);
                return $responseBytes > 65536 ? 0 : strlen($chunk);
            },
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RESOLVE => $resolveEntries ?? [],
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-SyntaxPay-Event: payment.verified',
                'X-SyntaxPay-Timestamp: ' . $timestamp,
                'X-SyntaxPay-Signature: sha256=' . $signature,
            ],
        ]);
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($responseBytes > 65536) {
            $response = false;
            $curlError = 'Webhook response too large';
        }

        if ($response !== false && $httpCode >= 200 && $httpCode < 300) {
            WebhookRepository::updateLog($logId, [
                'status' => 'delivered', 'attempts' => $attempts,
                'last_http_code' => $httpCode, 'last_error' => null,
                'delivered_at' => now_str(), 'next_retry_at' => null,
            ]);
            return true;
        }
        $error = $curlError !== '' ? $curlError : ('HTTP ' . $httpCode);
        if ($attempts > count(self::RETRY_DELAYS)) {
            WebhookRepository::updateLog($logId, [
                'status' => 'failed', 'attempts' => $attempts,
                'last_http_code' => $httpCode ?: null, 'last_error' => substr($error, 0, 255),
                'next_retry_at' => null,
            ]);
            AuditRepository::log('system', null, 'webhook.failed', 'webhook_log', (string) $logId);
            return false;
        }
        WebhookRepository::updateLog($logId, [
            'status' => 'retry', 'attempts' => $attempts,
            'last_http_code' => $httpCode ?: null, 'last_error' => substr($error, 0, 255),
            'next_retry_at' => date('Y-m-d H:i:s', time() + self::RETRY_DELAYS[$attempts - 1]),
        ]);
        return false;
    }

    /** Deliver all due webhook logs (cron). Returns [attempted, delivered]. */
    public static function deliverDue(): array
    {
        $attempted = 0;
        $delivered = 0;
        foreach (WebhookRepository::dueLogs(20) as $log) {
            $attempted++;
            if (self::deliver((int) $log['id'])) {
                $delivered++;
            }
        }
        return [$attempted, $delivered];
    }

    private static function resolveSecret(array $log): ?string
    {
        try {
            if (!empty($log['payment_id'])) {
                $payment = PaymentRepository::findById((int) $log['payment_id']);
                if ($payment !== null && !empty($payment['webhook_secret_enc'])) {
                    return Crypto::decrypt((string) $payment['webhook_secret_enc']);
                }
            }
            if (!empty($log['webhook_id'])) {
                $webhook = WebhookRepository::findById((int) $log['webhook_id']);
                if ($webhook !== null) {
                    return Crypto::decrypt((string) $webhook['secret_enc']);
                }
            }
        } catch (\Throwable $e) {
            return null;
        }
        return null;
    }
}
