<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Notifications & Support Tickets Model
 */
class Notification extends BaseModel
{
    protected string $table = 'notifications';
    protected bool $softDelete = false;

    public function generateTicketNumber(): string
    {
        return 'TKT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function createNotification(
        int $userId,
        ?int $businessId,
        string $channel,
        string $title,
        string $message
    ): int {
        return $this->create([
            'user_id' => $userId,
            'channel' => $channel,
            'title' => $title,
            'body' => $message,
            'reference_type' => $businessId !== null ? 'business' : null,
            'reference_id' => $businessId,
            'is_read' => 0,
        ]);
    }

    public function listForUser(int $userId, int $limit = 50): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM notifications WHERE user_id = :uid ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function markRead(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public function createTicket(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO support_tickets
                (ticket_number, user_id, business_id, subject, description, priority, status, created_at)
             VALUES
                (:tnum, :uid, :bid, :subject, :description, :priority, :status, NOW())'
        );
        $stmt->execute([
            ':tnum' => $data['ticket_number'] ?? $this->generateTicketNumber(),
            ':uid' => (int) $data['user_id'],
            ':bid' => isset($data['business_id']) ? (int) $data['business_id'] : null,
            ':subject' => (string) $data['subject'],
            ':description' => (string) $data['description'],
            ':priority' => (string) ($data['priority'] ?? 'medium'),
            ':status' => (string) ($data['status'] ?? 'open'),
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function listTickets(
        ?int $businessId = null,
        ?string $status = null,
        int $page = 1,
        int $perPage = 20
    ): array {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['st.deleted_at IS NULL'];
        $params = [];

        if ($businessId !== null) {
            $where[] = 'st.business_id = :bid';
            $params[':bid'] = $businessId;
        }
        if ($status !== null && $status !== '') {
            $where[] = 'st.status = :status';
            $params[':status'] = $status;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM support_tickets st {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT st.*, u.full_name AS user_name, bp.trade_name AS business_name
                FROM support_tickets st
                INNER JOIN users u ON u.id = st.user_id
                LEFT JOIN business_profiles bp ON bp.id = st.business_id
                {$whereSql}
                ORDER BY st.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(),
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }
}
