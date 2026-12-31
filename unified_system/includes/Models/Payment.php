<?php
/**
 * Payment Model - Handles payment operations
 */

namespace UnifiedSystem\Models;

use UnifiedSystem\Database;

class Payment
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::getInstance();
    }

    public function create(array $data): int
    {
        return $this->db->insert('unified_payments', array_merge($data, [
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ]));
    }

    public function getById(int $id): ?array
    {
        return $this->db->fetch(
            "SELECT p.*, o.order_number, o.customer_name, o.customer_phone
             FROM unified_payments p
             LEFT JOIN unified_orders o ON p.order_id = o.id
             WHERE p.id = ?",
            [$id]
        );
    }

    public function getByOrderId(int $orderId): ?array
    {
        return $this->db->fetch(
            "SELECT p.*, o.order_number, o.customer_name, o.customer_phone
             FROM unified_payments p
             LEFT JOIN unified_orders o ON p.order_id = o.id
             WHERE p.order_id = ?
             ORDER BY p.created_at DESC
             LIMIT 1",
            [$orderId]
        );
    }

    public function getByOrder(int $orderId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM unified_payments WHERE order_id = ? ORDER BY created_at DESC",
            [$orderId]
        );
    }

    public function getByTransactionId(string $transactionId): ?array
    {
        return $this->db->fetch(
            "SELECT * FROM unified_payments WHERE transaction_id = ?",
            [$transactionId]
        );
    }

    public function update(int $paymentId, array $data): bool
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return $this->db->update('unified_payments', $data, 'id = ?', [$paymentId]) > 0;
    }

    public function updateStatus(int $paymentId, string $status, string $transactionId = '', array $meta = []): bool
    {
        $updateData = [
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s')
        ];

        if ($transactionId) {
            $updateData['transaction_id'] = $transactionId;
        }

        if (!empty($meta)) {
            $existing = $this->getById($paymentId);
            $currentMeta = json_decode($existing['meta'] ?? '{}', true);
            $updateData['meta'] = json_encode(array_merge($currentMeta, $meta));
        }

        if ($status === 'paid') {
            $updateData['paid_at'] = date('Y-m-d H:i:s');
        }

        return $this->db->update('unified_payments', $updateData, 'id = ?', [$paymentId]) > 0;
    }

    public function recordPayment(array $data): int
    {
        return $this->db->transaction(function ($db) use ($data) {
            $paymentId = $db->insert('unified_payments', array_merge($data, [
                'status' => 'paid',
                'paid_at' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ]));

            // Update order payment status
            $db->update('unified_orders', [
                'payment_status' => 'paid',
                'paid_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s')
            ], 'id = ?', [$data['order_id']]);

            return $paymentId;
        });
    }

    public function getReconciliationReport(string $dateFrom, string $dateTo, ?int $deliveryBoyId = null): array
    {
        $where = ["DATE(p.created_at) BETWEEN ? AND ?", "p.status = 'paid'"];
        $params = [$dateFrom, $dateTo];

        if ($deliveryBoyId) {
            $where[] = "EXISTS (SELECT 1 FROM unified_deliveries d WHERE d.order_id = p.order_id AND d.delivery_boy_id = ?)";
            $params[] = $deliveryBoyId;
        }

        $whereClause = implode(' AND ', $where);

        $payments = $this->db->fetchAll(
            "SELECT p.*, o.order_number, o.customer_name, o.total_amount, o.payment_method,
                    d.delivery_boy_id, u.name as delivery_boy_name
             FROM unified_payments p
             JOIN unified_orders o ON p.order_id = o.id
             LEFT JOIN unified_deliveries d ON o.id = d.order_id
             LEFT JOIN users u ON d.delivery_boy_id = u.id
             WHERE {$whereClause}
             ORDER BY p.paid_at DESC",
            $params
        );

        $summary = [
            'total_payments' => count($payments),
            'total_amount' => array_sum(array_column($payments, 'amount')),
            'by_method' => [],
            'by_delivery_boy' => []
        ];

        foreach ($payments as $payment) {
            $method = $payment['payment_method'] ?? 'unknown';
            if (!isset($summary['by_method'][$method])) {
                $summary['by_method'][$method] = ['count' => 0, 'amount' => 0];
            }
            $summary['by_method'][$method]['count']++;
            $summary['by_method'][$method]['amount'] += $payment['amount'];

            if ($payment['delivery_boy_id']) {
                $dbId = $payment['delivery_boy_id'];
                if (!isset($summary['by_delivery_boy'][$dbId])) {
                    $summary['by_delivery_boy'][$dbId] = [
                        'name' => $payment['delivery_boy_name'],
                        'count' => 0,
                        'amount' => 0
                    ];
                }
                $summary['by_delivery_boy'][$dbId]['count']++;
                $summary['by_delivery_boy'][$dbId]['amount'] += $payment['amount'];
            }
        }

        return [
            'summary' => $summary,
            'payments' => $payments
        ];
    }

    public function getDailyCollection(string $date, ?int $deliveryBoyId = null): array
    {
        return $this->getReconciliationReport($date, $date, $deliveryBoyId);
    }

    public function getPendingPayments(int $limit = 50): array
    {
        return $this->db->fetchAll(
            "SELECT p.*, o.order_number, o.customer_name, o.customer_phone, o.total_amount
             FROM unified_payments p
             JOIN unified_orders o ON p.order_id = o.id
             WHERE p.status = 'pending'
             ORDER BY p.created_at ASC
             LIMIT ?",
            [$limit]
        );
    }
}