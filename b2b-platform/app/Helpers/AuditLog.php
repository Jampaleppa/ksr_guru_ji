<?php
declare(strict_types=1);

namespace App\Helpers;

use Throwable;

/**
 * Immutable Audit Logging Helper
 */
final class AuditLog
{
    public static function record(
        ?int $userId,
        ?int $businessId,
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): bool {
        try {
            $pdo = Database::getInstance()->getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs
                    (user_id, business_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent, created_at)
                 VALUES
                    (:user_id, :business_id, :action, :entity_type, :entity_id, :old_values, :new_values, :ip_address, :user_agent, NOW())'
            );

            return $stmt->execute([
                ':user_id' => $userId,
                ':business_id' => $businessId,
                ':action' => $action,
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
                ':old_values' => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                ':new_values' => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                ':ip_address' => $ipAddress ?? ($_SERVER['REMOTE_ADDR'] ?? null),
                ':user_agent' => $userAgent ?? substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
            ]);
        } catch (Throwable $e) {
            error_log('AuditLog::record failed: ' . $e->getMessage());
            return false;
        }
    }
}
