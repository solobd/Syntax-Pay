<?php
declare(strict_types=1);

namespace SyntaxPay\Repositories;

use SyntaxPay\Core\Database;

final class WebhookRepository
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM webhooks ORDER BY id DESC')->fetchAll();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM webhooks WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function create(string $name, string $url, string $secretEnc): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO webhooks (name, url, secret_enc, is_active, created_at, updated_at)
             VALUES (?, ?, ?, 1, ?, ?)'
        );
        $stmt->execute([$name, $url, $secretEnc, now_str(), now_str()]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, string $name, string $url, ?string $secretEnc, bool $active): void
    {
        if ($secretEnc !== null) {
            $stmt = Database::pdo()->prepare(
                'UPDATE webhooks SET name = ?, url = ?, secret_enc = ?, is_active = ?, updated_at = ? WHERE id = ?'
            );
            $stmt->execute([$name, $url, $secretEnc, $active ? 1 : 0, now_str(), $id]);
        } else {
            $stmt = Database::pdo()->prepare(
                'UPDATE webhooks SET name = ?, url = ?, is_active = ?, updated_at = ? WHERE id = ?'
            );
            $stmt->execute([$name, $url, $active ? 1 : 0, now_str(), $id]);
        }
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM webhooks WHERE id = ?');
        $stmt->execute([$id]);
    }

    /** Cancel queued deliveries for a payment being deleted. Delivered
     *  and failed logs stay as history. Returns how many were cancelled. */
    public static function deletePendingForPayment(int $paymentId): int
    {
        $stmt = Database::pdo()->prepare(
            "DELETE FROM webhook_logs WHERE payment_id = ? AND status IN ('pending', 'retry')"
        );
        $stmt->execute([$paymentId]);
        return $stmt->rowCount();
    }

    /** Cancel queued deliveries for a webhook being deleted, so a removed
     *  webhook never sends again. Returns how many were cancelled. */
    public static function deletePendingForWebhook(int $webhookId): int
    {
        $stmt = Database::pdo()->prepare(
            "DELETE FROM webhook_logs WHERE webhook_id = ? AND status IN ('pending', 'retry')"
        );
        $stmt->execute([$webhookId]);
        return $stmt->rowCount();
    }

    /** Delivered / pending delivery counts for one payment. */
    public static function countsForPayment(int $paymentId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT SUM(status = 'delivered') AS delivered,
                    SUM(status IN ('pending', 'retry')) AS pending
             FROM webhook_logs WHERE payment_id = ?"
        );
        $stmt->execute([$paymentId]);
        $row = $stmt->fetch() ?: [];
        return [
            'delivered' => (int) ($row['delivered'] ?? 0),
            'pending' => (int) ($row['pending'] ?? 0),
        ];
    }

    public static function createLog(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO webhook_logs
             (event_id, payment_id, webhook_id, url, payload, status, attempts, next_retry_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, \'pending\', 0, ?, ?, ?)'
        );
        $stmt->execute([
            $data['event_id'], $data['payment_id'] ?? null, $data['webhook_id'] ?? null,
            $data['url'], $data['payload'], $data['next_retry_at'] ?? now_str(),
            now_str(), now_str(),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function findLogById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM webhook_logs WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function updateLog(int $id, array $fields): void
    {
        $allowed = ['status', 'attempts', 'next_retry_at', 'last_http_code', 'last_error', 'delivered_at'];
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
        $stmt = Database::pdo()->prepare('UPDATE webhook_logs SET ' . implode(', ', $sets) . ' WHERE id = ?');
        $stmt->execute($params);
    }

    /** Logs due for a delivery attempt. */
    public static function dueLogs(int $limit = 20): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM webhook_logs
             WHERE status IN ('pending','retry') AND (next_retry_at IS NULL OR next_retry_at <= ?)
             ORDER BY id ASC LIMIT " . max(1, min(100, $limit))
        );
        $stmt->execute([now_str()]);
        return $stmt->fetchAll();
    }

    public static function recentLogs(int $limit = 100): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM webhook_logs ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
