<?php
declare(strict_types=1);

namespace B2C\Models;

/**
 * B2C Idempotent Payments, Transactions & Refunds Model
 */
class Payment extends BaseModel
{
    protected string $table = 'payments';
    protected bool $softDelete = false;

    public function generatePaymentNumber(): string
    {
        return 'B2CPAY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    public function findByIdempotencyKey(string $key): ?array
    {
        return $this->findOneBy(['idempotency_key' => $key]);
    }

    public function createPayment(array $data, ?array $txData = null): int
    {
        if (empty($data['payment_number'])) {
            $data['payment_number'] = $this->generatePaymentNumber();
        }
        $paymentId = $this->create($data);

        if ($txData !== null) {
            $stmt = $this->db->prepare(
                'INSERT INTO payment_transactions
                    (payment_id, gateway_name, gateway_order_id, gateway_payment_id, amount, status, raw_response, created_at)
                 VALUES
                    (:pid, :gw, :gw_oid, :gw_pid, :amt, :status, :raw, NOW())'
            );
            $stmt->execute([
                ':pid' => $paymentId,
                ':gw' => (string) ($txData['gateway_name'] ?? 'manual'),
                ':gw_oid' => $txData['gateway_order_id'] ?? null,
                ':gw_pid' => $txData['gateway_payment_id'] ?? null,
                ':amt' => round((float) ($txData['amount'] ?? $data['amount']), 2),
                ':status' => (string) ($txData['status'] ?? 'initiated'),
                ':raw' => isset($txData['raw_response']) ? json_encode($txData['raw_response'], JSON_UNESCAPED_UNICODE) : null,
            ]);
        }

        return $paymentId;
    }
}
