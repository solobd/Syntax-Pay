<?php
declare(strict_types=1);

namespace SyntaxPay\Services;

use SyntaxPay\Core\Database;
use SyntaxPay\Repositories\DeviceRepository;
use SyntaxPay\Repositories\PaymentRepository;
use SyntaxPay\Repositories\SettingsRepository;

/** Background jobs, run every minute from cron. */
final class CronService
{
    public static function run(): array
    {
        $expired = PaymentRepository::expireOverdue();
        [$attempted, $delivered] = WebhookService::deliverDue();
        DeviceRepository::cleanupNonces();
        $stmt = Database::pdo()->prepare('DELETE FROM rate_limits WHERE window_start < ?');
        $stmt->execute([date('Y-m-d H:i:s', time() - 86400)]);
        $result = [
            'expired_payments' => $expired,
            'webhooks_attempted' => $attempted,
            'webhooks_delivered' => $delivered,
        ];
        // Shown in admin -> Settings so the merchant can confirm cron runs.
        try {
            SettingsRepository::setMany([
                'cron_last_run_at' => now_str(),
                'cron_last_result' => (string) json_encode($result),
            ]);
        } catch (\Throwable $e) {
            error_log('SyntaxPay cron status: ' . $e->getMessage());
        }
        return $result;
    }
}
