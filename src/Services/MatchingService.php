<?php
declare(strict_types=1);

namespace SyntaxPay\Services;

use SyntaxPay\Core\Crypto;
use SyntaxPay\Core\Database;
use SyntaxPay\Core\PluginRegistry;
use SyntaxPay\Repositories\AuditRepository;
use SyntaxPay\Repositories\DeviceRepository;
use SyntaxPay\Repositories\GatewayAccountRepository;
use SyntaxPay\Repositories\PaymentRepository;
use SyntaxPay\Repositories\SmsLogRepository;
use SyntaxPay\Repositories\WebhookRepository;

/**
 * Payment verification engine.
 *
 * A payment is verified automatically only when method, merchant
 * account, TrxID and amount all match a money-received SMS.
 * Anything mismatched or doubtful goes to manual review.
 * Matching works whether the SMS arrives before or after the
 * customer submits the TrxID, and always runs inside a transaction
 * with row locks so a TrxID can never verify two payments.
 */
final class MatchingService
{
    /**
     * Customer submitted a TrxID on the checkout page.
     * Returns ['ok' => bool, 'status' => string, 'error' => ?string]
     */
    public static function submitTrx(
        int $paymentId,
        string $method,
        int $gatewayAccountId,
        string $trxId
    ): array {
        $pdo = Database::pdo();
        $webhookLogId = null;
        $pdo->beginTransaction();
        try {
            $payment = PaymentRepository::lockById($paymentId);
            if ($payment === null) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 'not_found', 'error' => 'Payment not found'];
            }
            if (in_array($payment['status'], ['verified', 'rejected'], true)) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => $payment['status'], 'error' => 'Payment is already ' . $payment['status']];
            }
            // The same TrxID must never belong to two payments.
            $other = PaymentRepository::lockByMethodTrx($method, $trxId);
            if ($other !== null && (int) $other['id'] !== $paymentId) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => $payment['status'], 'error' => 'This Transaction ID is already used'];
            }
            $expired = strtotime((string) $payment['expires_at']) < time()
                || $payment['status'] === 'expired';
            PaymentRepository::updateFields($paymentId, [
                'method' => $method,
                'gateway_account_id' => $gatewayAccountId,
                'trx_id' => $trxId,
                'status' => $expired ? 'review' : 'submitted',
                'review_reason' => $expired ? 'late_submission' : null,
            ]);
            $payment = PaymentRepository::lockById($paymentId);

            // SMS may have arrived first.
            $sms = SmsLogRepository::findByMethodTrx($method, $trxId);
            if ($sms !== null) {
                $sms = SmsLogRepository::lockById((int) $sms['id']);
                if ($sms !== null) {
                    $webhookLogId = self::evaluateLocked($payment, $sms, false);
                    $payment = PaymentRepository::lockById($paymentId);
                }
            }
            $status = (string) $payment['status'];
            AuditRepository::log('customer', null, 'payment.trx_submitted', 'payment', (string) $paymentId, [
                'method' => $method, 'status' => $status,
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        if ($webhookLogId !== null) {
            WebhookService::deliver($webhookLogId);
        }
        return ['ok' => true, 'status' => $status, 'error' => null];
    }

    /**
     * A forwarded SMS was stored; try to match it to a payment.
     * Returns the resulting sms status.
     */
    public static function handleSms(int $smsId, bool $adminConfirmedAccount = false): string
    {
        $pdo = Database::pdo();
        $webhookLogId = null;
        $resultStatus = 'unmatched';
        $pdo->beginTransaction();
        try {
            $sms = SmsLogRepository::lockById($smsId);
            if ($sms === null) {
                $pdo->rollBack();
                return 'not_found';
            }
            if ($sms['parsed_type'] !== 'received'
                || empty($sms['method']) || empty($sms['trx_id']) || $sms['amount_paisa'] === null) {
                SmsLogRepository::updateFields($smsId, [
                    'status' => 'review',
                    'review_reason' => $sms['parsed_type'] === 'ignored' ? 'ignored_type' : 'unparsed',
                ]);
                $pdo->commit();
                return 'review';
            }
            $payment = PaymentRepository::lockByMethodTrx((string) $sms['method'], (string) $sms['trx_id']);
            if ($payment === null) {
                // Customer has not submitted this TrxID yet; wait for checkout.
                SmsLogRepository::updateFields($smsId, ['status' => 'unmatched', 'review_reason' => null]);
                $pdo->commit();
                return 'unmatched';
            }
            $webhookLogId = self::evaluateLocked($payment, $sms, $adminConfirmedAccount);
            $smsAfter = SmsLogRepository::lockById($smsId);
            $resultStatus = (string) ($smsAfter['status'] ?? 'unmatched');
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        if ($webhookLogId !== null) {
            WebhookService::deliver($webhookLogId);
        }
        return $resultStatus;
    }

    /**
     * Admin manually assigns parsed fields to an unparsed SMS, then
     * the normal matching rules run.
     */
    public static function assignSms(
        int $smsId,
        string $method,
        string $trxId,
        int $amountPaisa,
        ?string $merchantNumber,
        bool $adminConfirmedAccount,
        int $adminId
    ): string {
        SmsLogRepository::updateFields($smsId, [
            'method' => $method,
            'parsed_type' => 'received',
            'trx_id' => $trxId,
            'amount_paisa' => $amountPaisa,
            'merchant_number' => $merchantNumber,
            'status' => 'unmatched',
            'review_reason' => null,
        ]);
        AuditRepository::log('admin', (string) $adminId, 'sms.assigned', 'sms_log', (string) $smsId, [
            'method' => $method,
        ]);
        return self::handleSms($smsId, $adminConfirmedAccount);
    }

    /**
     * Admin pasted an SMS in the panel. The body is parsed (method
     * auto-detected unless forced), stored, and run through the same
     * matching rules as a device-forwarded SMS.
     *
     * Returns a result array for display:
     *   status: matched|unmatched|review|ignored|duplicate|unparsed|ambiguous
     *   method, trx_id, amount_paisa, sender_number, sms_id, payment_status
     */
    public static function pasteSms(
        string $body,
        ?string $forceMethod,
        bool $adminConfirmedAccount,
        int $adminId
    ): array {
        $body = trim($body);
        if ($forceMethod !== null && $forceMethod !== '') {
            $plugin = PluginRegistry::get($forceMethod);
            $parsed = $plugin?->parseSms('', $body);
            $ambiguous = false;
        } else {
            ['plugin' => $plugin, 'parsed' => $parsed, 'ambiguous' => $ambiguous]
                = PluginRegistry::detect($body);
        }

        $result = [
            'status' => 'unparsed',
            'method' => $plugin?->id(),
            'trx_id' => $parsed?->trxId !== null ? strtoupper((string) $parsed->trxId) : null,
            'amount_paisa' => $parsed?->amountPaisa,
            'sender_number' => $parsed?->senderNumber,
            'sms_id' => null,
            'payment_status' => null,
        ];
        if ($ambiguous) {
            $result['status'] = 'ambiguous';
        }

        // Duplicate protection: the same method + TrxID is recorded once.
        if ($result['method'] !== null && $result['trx_id'] !== null) {
            $existing = SmsLogRepository::findByMethodTrx($result['method'], $result['trx_id']);
            if ($existing !== null) {
                $result['status'] = 'duplicate';
                $result['sms_id'] = (int) $existing['id'];
                $result['amount_paisa'] = $existing['amount_paisa'] !== null
                    ? (int) $existing['amount_paisa'] : $result['amount_paisa'];
                if (!empty($existing['payment_id'])) {
                    $payment = PaymentRepository::findById((int) $existing['payment_id']);
                    $result['payment_status'] = $payment['status'] ?? null;
                }
                AuditRepository::log('admin', (string) $adminId, 'sms.paste_duplicate', 'sms_log', (string) $existing['id'], [
                    'method' => $result['method'],
                ]);
                return $result;
            }
        }

        $type = $parsed?->type ?? 'unparsed';
        // When the admin confirms the SMS arrived on their merchant
        // number, record that number as attested so a later checkout
        // submission can still match (SMS-first flow). The SMS itself
        // does not name the merchant number.
        $merchantNumber = $parsed?->merchantNumber;
        if ($adminConfirmedAccount && $type === 'received'
            && empty($merchantNumber) && $result['method'] !== null) {
            $account = GatewayAccountRepository::firstActiveForMethod($result['method']);
            if ($account !== null) {
                $merchantNumber = (string) $account['account_number'];
            }
        }
        try {
            $smsId = SmsLogRepository::create([
                'device_id' => null,
                'sender' => 'admin-paste',
                'body' => $body,
                'sms_hash' => Crypto::hash("admin-paste\n" . $body),
                'method' => $result['method'],
                'parsed_type' => $type,
                'trx_id' => $result['trx_id'],
                'amount_paisa' => $result['amount_paisa'],
                'sender_number' => $result['sender_number'],
                'merchant_number' => $merchantNumber,
                'status' => $type === 'ignored' ? 'ignored' : 'unmatched',
                'received_at' => now_str(),
            ]);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                $result['status'] = 'duplicate';
                return $result;
            }
            throw $e;
        }
        $result['sms_id'] = $smsId;
        AuditRepository::log('admin', (string) $adminId, 'sms.pasted', 'sms_log', (string) $smsId, [
            'method' => $result['method'], 'parsed_type' => $type,
        ]);

        if ($type === 'ignored') {
            $result['status'] = 'ignored';
            return $result;
        }
        if ($type !== 'received') {
            SmsLogRepository::updateFields($smsId, [
                'status' => 'review',
                'review_reason' => $ambiguous ? 'ambiguous_method' : 'unparsed',
            ]);
            $result['status'] = $ambiguous ? 'ambiguous' : 'unparsed';
            return $result;
        }

        $result['status'] = self::handleSms($smsId, $adminConfirmedAccount);
        $sms = SmsLogRepository::findById($smsId);
        if ($sms !== null && !empty($sms['payment_id'])) {
            $payment = PaymentRepository::findById((int) $sms['payment_id']);
            $result['payment_status'] = $payment['status'] ?? null;
        }
        return $result;
    }

    /**
     * Admin manually verifies a payment (Payments list or Review Queue).
     * An expired payment may also be verified by hand — the customer may
     * have paid late — but a verified/rejected payment is final.
     */
    public static function manualVerify(int $paymentId, int $adminId): bool
    {
        $pdo = Database::pdo();
        $webhookLogId = null;
        $pdo->beginTransaction();
        try {
            $payment = PaymentRepository::lockById($paymentId);
            if ($payment === null
                || !in_array($payment['status'], ['pending', 'submitted', 'review', 'expired'], true)) {
                $pdo->rollBack();
                return false;
            }
            $previousStatus = (string) $payment['status'];
            PaymentRepository::updateFields($paymentId, [
                'status' => 'verified',
                'review_reason' => null,
                'verified_at' => now_str(),
                'verified_by' => 'admin:' . $adminId,
            ]);
            $payment = PaymentRepository::lockById($paymentId);
            $webhookLogId = WebhookService::queueVerified($payment);
            AuditRepository::log('admin', (string) $adminId, 'payment.verified_manual', 'payment', (string) $paymentId, [
                'previous_status' => $previousStatus,
                'amount_paisa' => (int) $payment['amount_paisa'],
                'method' => $payment['method'],
                'trx_id' => $payment['trx_id'],
                'order_id' => $payment['order_id'],
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        if ($webhookLogId !== null) {
            WebhookService::deliver($webhookLogId);
        }
        return true;
    }

    public static function manualReject(int $paymentId, int $adminId): bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $payment = PaymentRepository::lockById($paymentId);
            if ($payment === null
                || !in_array($payment['status'], ['pending', 'submitted', 'review', 'expired'], true)) {
                $pdo->rollBack();
                return false;
            }
            $previousStatus = (string) $payment['status'];
            PaymentRepository::updateFields($paymentId, [
                'status' => 'rejected', 'review_reason' => 'rejected_by_admin',
            ]);
            AuditRepository::log('admin', (string) $adminId, 'payment.rejected_manual', 'payment', (string) $paymentId, [
                'previous_status' => $previousStatus,
                'amount_paisa' => (int) $payment['amount_paisa'],
                'method' => $payment['method'],
                'trx_id' => $payment['trx_id'],
                'order_id' => $payment['order_id'],
            ]);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Admin expires a stuck payment now instead of waiting for cron. */
    public static function manualExpire(int $paymentId, int $adminId): bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $payment = PaymentRepository::lockById($paymentId);
            if ($payment === null
                || !in_array($payment['status'], ['pending', 'submitted', 'review'], true)) {
                $pdo->rollBack();
                return false;
            }
            $previousStatus = (string) $payment['status'];
            PaymentRepository::updateFields($paymentId, [
                'status' => 'expired', 'review_reason' => 'expired_by_admin',
            ]);
            AuditRepository::log('admin', (string) $adminId, 'payment.expired_manual', 'payment', (string) $paymentId, [
                'previous_status' => $previousStatus,
                'amount_paisa' => (int) $payment['amount_paisa'],
                'method' => $payment['method'],
                'trx_id' => $payment['trx_id'],
                'order_id' => $payment['order_id'],
            ]);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Admin permanently deletes a payment. Queued webhook deliveries are
     * cancelled so a deleted payment can never notify the site later;
     * delivered logs stay as history (payment_id becomes NULL). Linked
     * SMS are detached and can match a new payment. The full snapshot is
     * written to the audit log before the row goes.
     *
     * Returns a summary array, or null when the payment does not exist.
     */
    public static function deletePayment(int $paymentId, int $adminId): ?array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $payment = PaymentRepository::lockById($paymentId);
            if ($payment === null) {
                $pdo->rollBack();
                return null;
            }
            $counts = WebhookRepository::countsForPayment($paymentId);
            $cancelled = WebhookRepository::deletePendingForPayment($paymentId);
            $unlinkedSms = SmsLogRepository::unlinkPayment($paymentId);
            AuditRepository::log('admin', (string) $adminId, 'payment.deleted', 'payment', (string) $paymentId, [
                'previous_status' => (string) $payment['status'],
                'amount_paisa' => (int) $payment['amount_paisa'],
                'method' => $payment['method'],
                'trx_id' => $payment['trx_id'],
                'order_id' => $payment['order_id'],
                'public_id' => $payment['public_id'],
                'verified_by' => $payment['verified_by'],
                'webhook_delivered' => $counts['delivered'],
                'webhook_pending_cancelled' => $cancelled,
                'sms_unlinked' => $unlinkedSms,
            ]);
            PaymentRepository::delete($paymentId);
            $pdo->commit();
            return [
                'status' => (string) $payment['status'],
                'webhook_delivered' => $counts['delivered'],
                'webhook_pending_cancelled' => $cancelled,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Evaluate a locked payment + locked SMS pair.
     * Returns a queued webhook log id when the payment became verified.
     */
    private static function evaluateLocked(array $payment, array $sms, bool $adminConfirmedAccount): ?int
    {
        $paymentId = (int) $payment['id'];
        $smsId = (int) $sms['id'];

        if ($sms['parsed_type'] !== 'received') {
            SmsLogRepository::updateFields($smsId, ['status' => 'review', 'review_reason' => 'ignored_type']);
            return null;
        }
        if (in_array($payment['status'], ['verified', 'rejected'], true)) {
            SmsLogRepository::updateFields($smsId, [
                'status' => 'review', 'review_reason' => 'payment_already_' . $payment['status'],
                'payment_id' => $paymentId,
            ]);
            return null;
        }
        // Amount must match exactly (under- and over-payment go to review).
        if ((int) $sms['amount_paisa'] !== (int) $payment['amount_paisa']) {
            self::sendToReview($payment, $sms, 'amount_mismatch');
            return null;
        }
        // Merchant account must match.
        if (!self::accountMatches($payment, $sms, $adminConfirmedAccount)) {
            self::sendToReview($payment, $sms, 'account_unconfirmed');
            return null;
        }
        // Late SMS for an expired payment needs a human decision.
        if ($payment['status'] === 'expired'
            || ($payment['status'] === 'review' && $payment['review_reason'] === 'late_submission')) {
            self::sendToReview($payment, $sms, 'late_sms');
            return null;
        }
        if (!PaymentRepository::canTransition((string) $payment['status'], 'verified')) {
            self::sendToReview($payment, $sms, 'invalid_state');
            return null;
        }
        PaymentRepository::updateFields($paymentId, [
            'status' => 'verified',
            'review_reason' => null,
            'matched_sms_id' => $smsId,
            'verified_at' => now_str(),
            'verified_by' => 'sms',
        ]);
        SmsLogRepository::updateFields($smsId, [
            'status' => 'matched', 'review_reason' => null, 'payment_id' => $paymentId,
        ]);
        $payment = PaymentRepository::lockById($paymentId);
        $webhookLogId = WebhookService::queueVerified($payment);
        AuditRepository::log('system', null, 'payment.verified', 'payment', (string) $paymentId, [
            'method' => $payment['method'], 'sms_id' => $smsId,
        ]);
        return $webhookLogId;
    }

    private static function sendToReview(array $payment, array $sms, string $reason): void
    {
        if (PaymentRepository::canTransition((string) $payment['status'], 'review')
            || $payment['status'] === 'review') {
            PaymentRepository::updateFields((int) $payment['id'], [
                'status' => 'review', 'review_reason' => $reason,
            ]);
        }
        SmsLogRepository::updateFields((int) $sms['id'], [
            'status' => 'review', 'review_reason' => $reason,
            'payment_id' => (int) $payment['id'],
        ]);
        AuditRepository::log('system', null, 'payment.review', 'payment', (string) $payment['id'], [
            'reason' => $reason, 'sms_id' => (int) $sms['id'],
        ]);
    }

    private static function accountMatches(array $payment, array $sms, bool $adminConfirmedAccount): bool
    {
        if ($adminConfirmedAccount) {
            return true;
        }
        if (empty($payment['gateway_account_id'])) {
            return false;
        }
        $account = GatewayAccountRepository::findById((int) $payment['gateway_account_id']);
        if ($account === null) {
            return false;
        }
        if (!empty($sms['merchant_number'])) {
            return normalize_bd_number((string) $sms['merchant_number'])
                === normalize_bd_number((string) $account['account_number']);
        }
        // SMS did not name the merchant number: trust it only when the
        // forwarding device is linked to this gateway account.
        if (!empty($sms['device_id'])) {
            $accountIds = DeviceRepository::accountIds((int) $sms['device_id']);
            return in_array((int) $account['id'], $accountIds, true);
        }
        return false;
    }
}
