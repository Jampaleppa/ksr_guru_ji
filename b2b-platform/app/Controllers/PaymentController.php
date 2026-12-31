<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Services\CreditService;
use App\Services\VerificationService;
use RuntimeException;

/**
 * B2B Payments & Credit Line Controller
 */
final class PaymentController extends BaseController
{
    private Payment $paymentModel;
    private PurchaseOrder $poModel;
    private CreditService $creditService;
    private VerificationService $verificationService;

    public function __construct(
        ?Payment $paymentModel = null,
        ?PurchaseOrder $poModel = null,
        ?CreditService $creditService = null,
        ?VerificationService $verificationService = null
    ) {
        $this->paymentModel = $paymentModel ?? new Payment();
        $this->poModel = $poModel ?? new PurchaseOrder();
        $this->creditService = $creditService ?? new CreditService();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function createPayment(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'purchase_order_id' => 'required|integer|min:1',
            'invoice_id' => 'nullable|integer|min:1',
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'required|in:upi,neft,rtgs,imps,bank_transfer,neft_rtgs,netbanking,card,credit_line,cash,cash_on_delivery',
            'transaction_reference' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $poId = (int) $input['purchase_order_id'];
        $po = $this->poModel->findById($poId);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $buyerBusinessId = $this->resolveBusinessIdForUser($authUser, (int) $po['buyer_business_id']);
        $amount = round((float) $input['amount'], 2);

        $rawMethod = (string) $input['payment_method'];
        $dbMethod = match ($rawMethod) {
            'neft', 'rtgs', 'imps', 'bank_transfer' => 'neft_rtgs',
            'cash' => 'cash_on_delivery',
            default => $rawMethod,
        };

        try {
            $result = Database::getInstance()->transaction(function () use ($poId, $input, $buyerBusinessId, $amount, $dbMethod, $rawMethod): array {
                $creditAccount = null;
                if ($dbMethod === 'credit_line') {
                    $creditAccount = $this->creditService->debitCredit(
                        $buyerBusinessId,
                        $amount,
                        'purchase_order',
                        $poId,
                        (string) ($input['notes'] ?? 'PO credit payment')
                    );
                }

                $paymentId = $this->paymentModel->createPayment([
                    'invoice_id' => !empty($input['invoice_id']) ? (int) $input['invoice_id'] : null,
                    'purchase_order_id' => $poId,
                    'payer_business_id' => $buyerBusinessId,
                    'amount' => $amount,
                    'currency' => 'INR',
                    'payment_method' => $dbMethod,
                    'status' => 'captured',
                    'paid_at' => date('Y-m-d H:i:s'),
                ], [
                    'gateway_name' => $rawMethod,
                    'gateway_payment_id' => $input['transaction_reference'] ?? null,
                    'amount' => $amount,
                    'status' => 'success',
                    'raw_response' => ['notes' => $input['notes'] ?? null],
                ]);

                if (!empty($input['invoice_id'])) {
                    $pdo = Database::getInstance()->getConnection();
                    $updInv = $pdo->prepare("UPDATE invoices SET status = 'paid', updated_at = NOW() WHERE id = :id");
                    $updInv->execute([':id' => (int) $input['invoice_id']]);
                }

                return [
                    'payment' => $this->paymentModel->findWithDetails($paymentId),
                    'credit_account' => $creditAccount ?? $this->creditService->getAccount($buyerBusinessId),
                ];
            });

            AuditLog::record(
                (int) $authUser['id'],
                $buyerBusinessId,
                'payment.recorded',
                'payment',
                (int) ($result['payment']['id'] ?? 0),
                null,
                [
                    'purchase_order_id' => $poId,
                    'amount' => $amount,
                    'payment_method' => $dbMethod,
                ]
            );

            Response::success($result, 'Payment recorded successfully.', 201);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 422, [], 'PAYMENT_FAILED');
        }
    }

    public function getPayment(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $payment = $this->paymentModel->findWithDetails($id);
        if ($payment === null) {
            Response::error('Payment not found.', 404, [], 'PAYMENT_NOT_FOUND');
        }

        $po = $this->poModel->findById((int) $payment['purchase_order_id']);
        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);

        $canView = $this->verificationService->userHasBusinessAccess($userId, (int) $payment['payer_business_id'], $roles)
            || ($po !== null && $this->verificationService->userHasBusinessAccess($userId, (int) $po['seller_business_id'], $roles));

        if (!$canView) {
            Response::error('Forbidden: you do not have access to this payment.', 403, [], 'TENANT_FORBIDDEN');
        }

        Response::success([
            'payment' => $payment,
            'transactions' => $payment['transactions'] ?? [],
        ]);
    }

    public function getMyCreditAccount(): never
    {
        $authUser = AuthMiddleware::handle();
        $businessId = $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));
        $account = $this->paymentModel->getCreditAccount($businessId);

        Response::success([
            'credit_account' => $account,
            'ledger' => $account['ledger'] ?? [],
        ]);
    }
}
