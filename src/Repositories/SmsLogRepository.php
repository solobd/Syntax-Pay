<?php
declare(strict_types=1);

namespace SyntaxPay\Repositories;

use SyntaxPay\Core\Database;

final class SmsLogRepository
{
    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO sms_logs
             (device_id, sender, body, sms_hash, method, parsed_type, trx_id, amount_paisa,
              sender_number, merchant_number, status, review_reason, received_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['device_id'] ?? null, $data['sender'], $data['body'], $data['sms_hash'],
            $data['method'] ?? null, $data['parsed_type'] ?? 'unparsed',
            $data['trx_id'] ?? null, $data['amount_paisa'] ?? null,
            $data['sender_number'] ?? null, $data['merchant_number'] ?? null,
            $data['status'] ?? 'unmatched', $data['review_reason'] ?? null,
            $data['received_at'] ?? null, now_str(), now_str(),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM sms_logs WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function lockById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM sms_logs WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByMethodTrx(string $method, string $trxId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM sms_logs WHERE method = ? AND trx_id = ? LIMIT 1'
        );
        $stmt->execute([$method, $trxId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function updateFields(int $id, array $fields): void
    {
        $allowed = [
            'method', 'parsed_type', 'trx_id', 'amount_paisa', 'sender_number',
            'merchant_number', 'status', 'payment_id', 'review_reason',
        ];
        $sets = [];
        $params = [];
        foreach ($fields as $key => $value) {
            if (in_array($key, $allowed, true)) {
                $sets[] = $key . ' = ?';
                $params[] = $value;
            }
        }
        if ($sets === []) {
            return;
        }
        $sets[] = 'updated_at = ?';
        $params[] = now_str();
        $params[] = $id;
        $stmt = Database::pdo()->prepare('UPDATE sms_logs SET ' . implode(', ', $sets) . ' WHERE id = ?');
        $stmt->execute($params);
    }

    public static function delete(int $id): void
    {
        $pdo = Database::pdo();
        // payments.matched_sms_id has no foreign key; clear it by hand.
        $pdo->prepare('UPDATE payments SET matched_sms_id = NULL WHERE matched_sms_id = ?')
            ->execute([$id]);
        $pdo->prepare('DELETE FROM sms_logs WHERE id = ?')->execute([$id]);
    }

    /**
     * Detach SMS from a payment that is about to be deleted. A matched or
     * review SMS becomes unmatched again, so the same TrxID can still be
     * matched to a new payment instead of being stuck forever.
     */
    public static function unlinkPayment(int $paymentId): int
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE sms_logs
             SET payment_id = NULL,
                 status = CASE WHEN status IN ('matched', 'review') THEN 'unmatched' ELSE status END,
                 review_reason = CASE WHEN status IN ('matched', 'review') THEN NULL ELSE review_reason END,
                 updated_at = ?
             WHERE payment_id = ?"
        );
        $stmt->execute([now_str(), $paymentId]);
        return $stmt->rowCount();
    }

    /** SMS waiting for manual review (unparsed, unmatched or mismatched). */
    public static function reviewQueue(int $limit = 100): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM sms_logs WHERE status IN ('unmatched','review')
             ORDER BY id DESC LIMIT " . max(1, min(500, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function recent(int $limit = 50): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM sms_logs ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
