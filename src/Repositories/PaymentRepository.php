<?php
declare(strict_types=1);

namespace SyntaxPay\Repositories;

use SyntaxPay\Core\Database;

final class PaymentRepository
{
    /** Allowed status transitions. Anything else is rejected. */
    public const TRANSITIONS = [
        'pending' => ['submitted', 'verified', 'review', 'expired', 'rejected'],
        'submitted' => ['verified', 'review', 'expired', 'rejected'],
        'review' => ['verified', 'rejected', 'expired'],
        'expired' => ['review'],
        'verified' => [],
        'rejected' => [],
    ];

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO payments
             (public_id, api_key_id, order_id, amount_paisa, currency, method, gateway_account_id,
              status, customer_name, customer_phone, customer_email, description,
              success_url, cancel_url, webhook_id, webhook_url, webhook_secret_enc,
              expires_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, \'pending\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['public_id'], $data['api_key_id'] ?? null, $data['order_id'] ?? null,
            (int) $data['amount_paisa'], $data['currency'] ?? 'BDT',
            $data['method'] ?? null, $data['gateway_account_id'] ?? null,
            $data['customer_name'] ?? null, $data['customer_phone'] ?? null,
            $data['customer_email'] ?? null, $data['description'] ?? null,
            $data['success_url'] ?? null, $data['cancel_url'] ?? null,
            $data['webhook_id'] ?? null, $data['webhook_url'] ?? null,
            $data['webhook_secret_enc'] ?? null,
            $data['expires_at'], now_str(), now_str(),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM payments WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByPublicId(string $publicId): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM payments WHERE public_id = ? LIMIT 1');
        $stmt->execute([$publicId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByApiOrder(int $apiKeyId, string $orderId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM payments WHERE api_key_id = ? AND order_id = ? LIMIT 1'
        );
        $stmt->execute([$apiKeyId, $orderId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByMethodTrx(string $method, string $trxId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM payments WHERE method = ? AND trx_id = ? LIMIT 1'
        );
        $stmt->execute([$method, $trxId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Lock a payment row inside a transaction. */
    public static function lockById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM payments WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function lockByMethodTrx(string $method, string $trxId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM payments WHERE method = ? AND trx_id = ? FOR UPDATE'
        );
        $stmt->execute([$method, $trxId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function updateFields(int $id, array $fields): void
    {
        $allowed = [
            'method', 'gateway_account_id', 'trx_id', 'status', 'review_reason',
            'matched_sms_id', 'verified_at', 'verified_by',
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
        $stmt = Database::pdo()->prepare('UPDATE payments SET ' . implode(', ', $sets) . ' WHERE id = ?');
        $stmt->execute($params);
    }

    public static function listFiltered(?string $status, ?string $method, ?string $search, int $limit = 100): array
    {
        $where = [];
        $params = [];
        if ($status !== null && $status !== '') {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        if ($method !== null && $method !== '') {
            $where[] = 'p.method = ?';
            $params[] = $method;
        }
        if ($search !== null && $search !== '') {
            $where[] = '(p.order_id LIKE ? OR p.trx_id LIKE ? OR p.customer_phone LIKE ? OR p.public_id LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        // Webhook delivery counts let the admin UI warn before a verified
        // payment is deleted (a delivered webhook cannot be recalled).
        $sql = 'SELECT p.*, COALESCE(w.delivered_count, 0) AS webhook_delivered_count,'
            . ' COALESCE(w.pending_count, 0) AS webhook_pending_count'
            . ' FROM payments p LEFT JOIN ('
            . '   SELECT payment_id,'
            . "     SUM(status = 'delivered') AS delivered_count,"
            . "     SUM(status IN ('pending', 'retry')) AS pending_count"
            . '   FROM webhook_logs WHERE payment_id IS NOT NULL GROUP BY payment_id'
            . ' ) w ON w.payment_id = p.id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY p.id DESC LIMIT ' . max(1, min(500, $limit));
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function stats(): array
    {
        $pdo = Database::pdo();
        $today = date('Y-m-d');
        $row = $pdo->prepare(
            "SELECT COUNT(*) AS c, COALESCE(SUM(amount_paisa),0) AS total
             FROM payments WHERE status = 'verified' AND DATE(verified_at) = ?"
        );
        $row->execute([$today]);
        $todayStats = $row->fetch() ?: ['c' => 0, 'total' => 0];
        $counts = [];
        foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM payments GROUP BY status')->fetchAll() as $r) {
            $counts[$r['status']] = (int) $r['c'];
        }
        return [
            'today_verified_count' => (int) $todayStats['c'],
            'today_verified_paisa' => (int) $todayStats['total'],
            'counts' => $counts,
        ];
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM payments WHERE id = ?');
        $stmt->execute([$id]);
    }

    /** Expire pending/submitted payments past their deadline. Returns count. */
    public static function expireOverdue(): int
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE payments SET status = 'expired', updated_at = ?
             WHERE status IN ('pending','submitted') AND expires_at < ?"
        );
        $stmt->execute([now_str(), now_str()]);
        return $stmt->rowCount();
    }
}
