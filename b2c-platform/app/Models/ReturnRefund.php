<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;

/**
 * B2C Refunds, Support Tickets & Customer Notifications Model
 */
class ReturnRefund extends BaseModel
{
    protected string $table = 'refunds';
    protected bool $softDelete = false;

    public function generateRefundNumber(): string
    {
        return 'B2CREF-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function generateTicketNumber(): string
    {
        return 'B2CTKT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function createRefundRequest(int $paymentId, int $orderId, float $amount, string $reason): int
    {
        return $this->create([
            'refund_number' => $this->generateRefundNumber(),
            'payment_id' => $paymentId,
            'order_id' => $orderId,
            'amount' => round($amount, 2),
            'reason' => $reason,
            'status' => 'requested',
        ]);
    }

    public function approveRefund(int $refundId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE refunds
             SET status = 'processed', processed_at = NOW()
             WHERE id = :id AND status IN ('requested', 'approved')"
        );
        $stmt->execute([':id' => $refundId]);
        return $stmt->rowCount() > 0;
    }

    public function listRefunds(?string $status = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];
        if ($status !== null && $status !== '') {
            $where[] = 'r.status = :status';
            $params[':status'] = $status;
        }
        $whereSql = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM refunds r {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT r.*, o.order_number, p.payment_method, c.full_name AS customer_name
             FROM refunds r
             INNER JOIN orders o ON o.id = r.order_id
             INNER JOIN payments p ON p.id = r.payment_id
             INNER JOIN customers c ON c.id = o.customer_id
             {$whereSql}
             ORDER BY r.id DESC
             LIMIT :limit OFFSET :offset"
        );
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

    public function createTicket(int $customerId, string $subject, string $description, ?int $orderId = null): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO support_tickets (ticket_number, customer_id, order_id, subject, description, status, created_at)
             VALUES (:tnum, :cid, :oid, :subj, :descr, "open", NOW())'
        );
        $stmt->execute([
            ':tnum' => $this->generateTicketNumber(),
            ':cid' => $customerId,
            ':oid' => $orderId,
            ':subj' => $subject,
            ':descr' => $description,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function listTickets(?int $customerId = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        $where = ['st.deleted_at IS NULL'];
        $params = [];
        if ($customerId !== null) {
            $where[] = 'st.customer_id = :cid';
            $params[':cid'] = $customerId;
        }
        $whereSql = ' WHERE ' . implode(' AND ', $where);

        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM support_tickets st {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $stmt = $this->db->prepare(
            "SELECT st.*, c.full_name AS customer_name, o.order_number
             FROM support_tickets st
             INNER JOIN customers c ON c.id = st.customer_id
             LEFT JOIN orders o ON o.id = st.order_id
             {$whereSql}
             ORDER BY st.id DESC
             LIMIT :limit OFFSET :offset"
        );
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

    public function createNotification(int $customerId, string $channel, string $title, string $body): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO notifications (customer_id, channel, title, body, is_read, created_at)
             VALUES (:cid, :chan, :title, :body, 0, NOW())'
        );
        $stmt->execute([
            ':cid' => $customerId,
            ':chan' => $channel,
            ':title' => $title,
            ':body' => $body,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function listNotifications(int $customerId, int $limit = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM notifications WHERE customer_id = :cid ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue(':cid', $customerId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function markNotificationRead(int $notificationId, int $customerId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = :id AND customer_id = :cid'
        );
        $stmt->execute([':id' => $notificationId, ':cid' => $customerId]);
        return $stmt->rowCount() > 0;
    }
}
