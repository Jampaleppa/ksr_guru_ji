<?php
declare(strict_types=1);

namespace KsrPay;

/**
 * PaymentRouter — Routes checkout requests to the appropriate payment method handler
 * and validates service-level payment availability.
 */
class PaymentRouter
{
    /** Default checkout routes for each payment method */
    private const METHOD_ROUTES = [
        'upi'           => '/payment-methods/upi/merchant_qr.php',
        'cod'           => '/payment-methods/cod/create_collection.php',
        'bank_transfer' => '/payment-methods/bank-transfer/instructions.php',
    ];

    public function __construct(private readonly \PDO $pdo) {}

    /**
     * Get the target checkout URL for a given payment method and payment session.
     */
    public function getCheckoutUrl(string $method, string $paymentId, int $orderId): string
    {
        $method = strtolower(trim($method));
        $route = self::METHOD_ROUTES[$method] ?? '/payment/checkout.php';

        $query = http_build_query([
            'pid' => $paymentId,
            'oid' => $orderId,
        ]);

        return "{$route}?{$query}";
    }

    /**
     * Check if a payment method is enabled in the database.
     */
    public function isMethodEnabled(string $method): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT is_enabled FROM payment_methods WHERE code = ? LIMIT 1"
        );
        $stmt->execute([strtolower(trim($method))]);
        $enabled = $stmt->fetchColumn();

        return (bool)$enabled;
    }

    /**
     * Check if a payment method is eligible for a specific service or order amount.
     * Delegates to PaymentMethodEvaluator so all real-time conditions stay unified.
     */
    public function isMethodEligible(string $method, int $amountPaise, string $serviceType = 'grocery', array $extraContext = []): array
    {
        $evaluator = new PaymentMethodEvaluator($this->pdo);
        $result = $evaluator->evaluateOne($method, array_merge($extraContext, [
            'amount_paise' => $amountPaise,
            'service_type' => $serviceType,
        ]));

        return [
            'eligible'    => (bool)$result['available'],
            'reason'      => (string)$result['reason'],
            'reason_code' => (string)$result['reason_code'],
            'evaluation'  => $result,
        ];
    }
}
