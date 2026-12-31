<?php
declare(strict_types=1);

namespace SyntaxPay\Repositories;

use SyntaxPay\Core\Database;

final class AuditRepository
{
    public static function log(
        string $actorType,
        ?string $actorId,
        string $action,
        ?string $entityType = null,
        ?string $entityId = null,
        ?array $details = null
    ): void {
        // Never pass secrets in $details.
        $stmt = Database::pdo()->prepare(
            'INSERT INTO audit_logs (actor_type, actor_id, action, entity_type, entity_id, details, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $actorType, $actorId, $action, $entityType, $entityId,
            $details === null ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
            client_ip(), now_str(),
        ]);
    }

    public static function recent(int $limit = 100): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM audit_logs ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
