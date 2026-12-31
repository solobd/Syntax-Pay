<?php
declare(strict_types=1);

namespace SyntaxPay\Repositories;

use SyntaxPay\Core\Crypto;
use SyntaxPay\Core\Database;

final class ApiKeyRepository
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM api_keys ORDER BY id DESC')->fetchAll();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM api_keys WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Create a key; returns [id, plainKey]. The plain key is shown once. */
    public static function create(string $name, ?int $defaultWebhookId): array
    {
        $plain = 'sp_live_' . random_token(24);
        $stmt = Database::pdo()->prepare(
            'INSERT INTO api_keys (name, key_prefix, key_hash, default_webhook_id, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, 1, ?, ?)'
        );
        $stmt->execute([
            $name, substr($plain, 0, 16), Crypto::hash($plain),
            $defaultWebhookId, now_str(), now_str(),
        ]);
        return [(int) Database::pdo()->lastInsertId(), $plain];
    }

    public static function findByPlainKey(string $plain): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM api_keys WHERE key_hash = ? AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([Crypto::hash($plain)]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function markUsed(int $id): void
    {
        $stmt = Database::pdo()->prepare('UPDATE api_keys SET last_used_at = ? WHERE id = ?');
        $stmt->execute([now_str(), $id]);
    }

    public static function setActive(int $id, bool $active): void
    {
        $stmt = Database::pdo()->prepare('UPDATE api_keys SET is_active = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$active ? 1 : 0, now_str(), $id]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM api_keys WHERE id = ?');
        $stmt->execute([$id]);
    }
}
