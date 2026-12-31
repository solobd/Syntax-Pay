<?php
declare(strict_types=1);

namespace SyntaxPay\Repositories;

use SyntaxPay\Core\Crypto;
use SyntaxPay\Core\Database;

final class DeviceRepository
{
    public static function all(): array
    {
        return Database::pdo()->query('SELECT * FROM devices ORDER BY id DESC')->fetchAll();
    }

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM devices WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function findByPublicId(string $publicId): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM devices WHERE public_id = ? LIMIT 1');
        $stmt->execute([$publicId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function create(string $name, string $secretEnc): array
    {
        $publicId = 'dev_' . random_token(10);
        $stmt = Database::pdo()->prepare(
            'INSERT INTO devices (public_id, name, secret_enc, is_active, created_at, updated_at)
             VALUES (?, ?, ?, 1, ?, ?)'
        );
        $stmt->execute([$publicId, $name, $secretEnc, now_str(), now_str()]);
        return ['id' => (int) Database::pdo()->lastInsertId(), 'public_id' => $publicId];
    }

    public static function revoke(int $id): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE devices SET is_active = 0, revoked_at = ?, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([now_str(), now_str(), $id]);
    }

    /** Permanently remove a device. SMS history stays (device_id is set
     *  NULL by the foreign key); trusted accounts and nonces cascade. */
    public static function delete(int $id): void
    {
        $stmt = Database::pdo()->prepare('DELETE FROM devices WHERE id = ?');
        $stmt->execute([$id]);
    }

    public static function markSeen(int $id): void
    {
        $stmt = Database::pdo()->prepare('UPDATE devices SET last_seen_at = ? WHERE id = ?');
        $stmt->execute([now_str(), $id]);
    }

    /** Gateway account ids this device is trusted to receive SMS for. */
    public static function accountIds(int $deviceId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT gateway_account_id FROM device_accounts WHERE device_id = ?'
        );
        $stmt->execute([$deviceId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function setAccounts(int $deviceId, array $accountIds): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM device_accounts WHERE device_id = ?')->execute([$deviceId]);
        $stmt = $pdo->prepare(
            'INSERT INTO device_accounts (device_id, gateway_account_id) VALUES (?, ?)'
        );
        foreach ($accountIds as $accountId) {
            $stmt->execute([$deviceId, (int) $accountId]);
        }
    }

    /** Create a single-use pairing code; returns the plain code (shown once). */
    public static function createPairingCode(?int $createdBy): string
    {
        $code = strtoupper(substr(random_token(8), 0, 10));
        $stmt = Database::pdo()->prepare(
            'INSERT INTO device_pairing_codes (code_hash, expires_at, created_by, created_at)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            Crypto::hash($code),
            date('Y-m-d H:i:s', time() + 600),
            $createdBy,
            now_str(),
        ]);
        return $code;
    }

    /** Consume a pairing code. Returns true when valid and now used. */
    public static function consumePairingCode(string $code): bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT * FROM device_pairing_codes
                 WHERE code_hash = ? AND used_at IS NULL AND expires_at > ? FOR UPDATE'
            );
            $stmt->execute([Crypto::hash(strtoupper(trim($code))), now_str()]);
            $row = $stmt->fetch();
            if ($row === false) {
                $pdo->rollBack();
                return false;
            }
            $pdo->prepare('UPDATE device_pairing_codes SET used_at = ? WHERE id = ?')
                ->execute([now_str(), (int) $row['id']]);
            $pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Record a nonce; false when it was already used (replay). */
    public static function recordNonce(int $deviceId, string $nonce): bool
    {
        try {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO device_nonces (device_id, nonce, created_at) VALUES (?, ?, ?)'
            );
            $stmt->execute([$deviceId, $nonce, now_str()]);
            return true;
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }

    public static function cleanupNonces(): void
    {
        $stmt = Database::pdo()->prepare(
            'DELETE FROM device_nonces WHERE created_at < ?'
        );
        $stmt->execute([date('Y-m-d H:i:s', time() - 3600)]);
    }
}
