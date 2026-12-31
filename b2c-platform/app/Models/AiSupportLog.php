<?php
declare(strict_types=1);

namespace B2C\Models;

use B2C\Helpers\AuditLog;
use PDO;

/**
 * B2C AI Support Interaction Logger
 * Safely records Customer Support AI, Order AI, Return AI, Product Search AI,
 * and Emergency Services Agent interactions into audit_logs and optional notifications.
 * Never auto-approves refunds, payment status, or seller actions.
 */
class AiSupportLog extends BaseModel
{
    protected string $table = 'audit_logs';
    protected bool $softDelete = false;

    public const AGENT_TYPES = [
        'customer_support',
        'order_ai',
        'return_ai',
        'product_search_ai',
        'emergency_services',
    ];

    public function logInteraction(
        ?int $customerId,
        string $agentType,
        string $queryText,
        string $responseText,
        array $metadata = [],
        bool $notifyCustomer = false
    ): bool {
        $safeAgent = in_array($agentType, self::AGENT_TYPES, true) ? $agentType : 'customer_support';

        $logged = AuditLog::record(
            $customerId,
            'ai_assist_' . $safeAgent,
            'ai_support',
            $customerId,
            null,
            [
                'agent_type' => $safeAgent,
                'query' => mb_substr(trim($queryText), 0, 500),
                'response_preview' => mb_substr(trim($responseText), 0, 500),
                'auto_approved' => false,
                'metadata' => $metadata,
            ]
        );

        if ($notifyCustomer && $customerId !== null && $customerId > 0) {
            $stmt = $this->db->prepare(
                'INSERT INTO notifications (customer_id, channel, title, body, is_read, created_at)
                 VALUES (:cid, "in_app", :title, :body, 0, NOW())'
            );
            $stmt->execute([
                ':cid' => $customerId,
                ':title' => 'AI Support Assistant (' . str_replace('_', ' ', $safeAgent) . ')',
                ':body' => mb_substr(trim($responseText), 0, 1000),
            ]);
        }

        return $logged;
    }

    public function listRecentForCustomer(int $customerId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, action, entity_type, new_values, created_at
             FROM audit_logs
             WHERE customer_id = :cid AND entity_type = 'ai_support'
             ORDER BY id DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':cid', $customerId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
