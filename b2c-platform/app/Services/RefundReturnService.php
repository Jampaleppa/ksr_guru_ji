<?php
declare(strict_types=1);

namespace B2C\Services;

use B2C\Helpers\AuditLog;
use B2C\Helpers\Database;
use B2C\Models\Order;
use B2C\Models\ReturnRefund;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * B2C Return Eligibility & Refund Initiation Service
 * Enforces manual human/admin approval — AI/automation NEVER auto-approves refunds.
 */
final class RefundReturnService
{
    public const ELIGIBLE_ORDER_STATUSES = ['delivered', 'completed', 'return_requested'];

    private ReturnRefund $returnRefundModel;
    private Order $orderModel;

    public function __construct(?ReturnRefund $returnRefundModel = null, ?Order $orderModel = null)
    {
        $this->returnRefundModel = $returnRefundModel ?? new ReturnRefund();
        $this->orderModel = $orderModel ?? new Order();
    }

    public function validateReturnEligibility(array $order, float $requestedAmount): array
    {
        $status = (string) ($order['status'] ?? '');
        if (!in_array($status, self::ELIGIBLE_ORDER_STATUSES, true)) {
            return [
                'eligible' => false,
                'reason' => "Order in status '{$status}' is not eligible for return/refund.",
            ];
        }

        $maxAmount = (float) ($order['final_payable'] ?? 0);
        if ($requestedAmount <= 0 || $requestedAmount > $maxAmount) {
            return [
                'eligible' => false,
                'reason' => "Refund amount must be between 0.01 and INR {$maxAmount}.",
            ];
        }

        return ['eligible' => true, 'max_refundable' => $maxAmount];
    }

    public function requestReturn(int $customerId, int $orderId, string $reason, ?float $amount = null): array
    {
        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 5) {
            throw new InvalidArgumentException('Return reason must be at least 5 characters.');
        }

        $order = $this->orderModel->findWithDetails($orderId, $customerId);
        if ($order === null) {
            throw new RuntimeException('Order not found for this customer.');
        }

        $refundAmount = $amount !== null && $amount > 0
            ? round($amount, 2)
            : round((float) ($order['final_payable'] ?? 0), 2);

        $eligibility = $this->validateReturnEligibility($order, $refundAmount);
        if (!$eligibility['eligible']) {
            throw new RuntimeException((string) $eligibility['reason']);
        }

        $pdo = Database::getInstance()->getConnection();
        $payStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = :oid ORDER BY id DESC LIMIT 1');
        $payStmt->execute([':oid' => $orderId]);
        $payment = $payStmt->fetch();
        if ($payment === false) {
            throw new RuntimeException('No payment record found for this order.');
        }

        return Database::getInstance()->transaction(function (PDO $tx) use ($customerId, $orderId, $payment, $refundAmount, $cleanReason): array {
            $refundId = $this->returnRefundModel->createRefundRequest(
                (int) $payment['id'],
                $orderId,
                $refundAmount,
                $cleanReason
            );

            $tx->prepare("UPDATE orders SET status = 'return_requested', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => $orderId]);

            AuditLog::record($customerId, 'return.requested', 'refund', $refundId, null, [
                'order_id' => $orderId,
                'payment_id' => (int) $payment['id'],
                'amount' => $refundAmount,
                'reason' => $cleanReason,
                'auto_approved' => false,
            ]);

            $stmt = $tx->prepare('SELECT * FROM refunds WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $refundId]);
            return [
                'refund' => $stmt->fetch(),
                'status' => 'requested',
                'auto_approved' => false,
            ];
        });
    }

    public function reviewRefund(int $refundId, int $adminUserId, string $decision, ?string $notes = null): array
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new InvalidArgumentException('Decision must be approved or rejected.');
        }

        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare('SELECT * FROM refunds WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $refundId]);
        $refund = $stmt->fetch();
        if ($refund === false) {
            throw new RuntimeException('Refund request not found.');
        }

        if (($refund['status'] ?? '') !== 'requested') {
            throw new RuntimeException('Only pending requested refunds can be reviewed.');
        }

        return Database::getInstance()->transaction(function (PDO $tx) use ($refundId, $refund, $adminUserId, $decision, $notes): array {
            if ($decision === 'approved') {
                $this->returnRefundModel->approveRefund($refundId);
                $tx->prepare("UPDATE orders SET status = 'refunded', payment_status = 'refunded', updated_at = NOW() WHERE id = :oid")
                    ->execute([':oid' => (int) $refund['order_id']]);
            } else {
                $tx->prepare("UPDATE refunds SET status = 'rejected', processed_at = NOW() WHERE id = :id")
                    ->execute([':id' => $refundId]);
            }

            AuditLog::record(
                $adminUserId,
                'admin.refund_' . $decision,
                'refund',
                $refundId,
                ['status' => $refund['status']],
                ['status' => $decision, 'notes' => $notes]
            );

            $sel = $tx->prepare('SELECT * FROM refunds WHERE id = :id LIMIT 1');
            $sel->execute([':id' => $refundId]);
            return $sel->fetch() ?: [];
        });
    }
}
