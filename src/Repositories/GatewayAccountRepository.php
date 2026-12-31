<?php
declare(strict_types=1);

namespace SyntaxPay\Repositories;

use SyntaxPay\Core\Database;

final class GatewayAccountRepository
{
    public static function all(): array
    {
        return Database::pdo()
            ->query('SELECT * FROM gateway_accounts ORDER BY method, sort_order, id')
            ->fetchAll();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM gateway_accounts WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** First active account for a method, honouring sort_order. */
    public static function firstActiveForMethod(string $method): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM gateway_accounts WHERE method = ? AND is_active = 1
             ORDER BY sort_order, id LIMIT 1'
        );
        $stmt->execute([$method]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Methods that currently have at least one active account. */
    public static function activeMethods(): array
    {
        return Database::pdo()
            ->query('SELECT DISTINCT method FROM gateway_accounts WHERE is_active = 1')
            ->fetchAll(\PDO::FETCH_COLUMN);
    }

    public static function create(array $data): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO gateway_accounts
             (method, account_number, account_name, account_type, instructions, sort_order, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['method'], $data['account_number'], $data['account_name'] ?? null,
            $data['account_type'] ?? 'personal', $data['instructions'] ?? null,
            (int) ($data['sort_order'] ?? 0), !empty($data['is_active']) ? 1 : 0,
            now_str(), now_str(),
        ]);
        return (int) Database::pdo()->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE gateway_accounts SET method = ?, account_number = ?, account_name = ?,
             account_type = ?, instructions = ?, sort_order = ?, is_active = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $data['method'], $data['account_number'], $data['account_name'] ?? null,
            $data['account_type'] ?? 'personal', $data['instructions'] ?? null,
            (int) ($data['sort_order'] ?? 0), !empty($data['is_active']) ? 1 : 0,
            now_str(), $id,
        ]);
    }

    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM gateway_accounts WHERE id = ?');
        $stmt->execute([$id]);
    }
}
