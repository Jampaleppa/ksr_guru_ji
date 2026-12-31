<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Response;
use App\Middleware\AuthMiddleware;
use App\Models\BusinessProfile;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Services\TaxInvoiceService;
use App\Services\VerificationService;
use RuntimeException;

/**
 * GST Tax Invoice Controller (Dynamic CGST+SGST vs IGST)
 */
final class InvoiceController extends BaseController
{
    private Invoice $invoiceModel;
    private PurchaseOrder $poModel;
    private BusinessProfile $businessModel;
    private TaxInvoiceService $taxInvoiceService;
    private VerificationService $verificationService;

    public function __construct(
        ?Invoice $invoiceModel = null,
        ?PurchaseOrder $poModel = null,
        ?BusinessProfile $businessModel = null,
        ?TaxInvoiceService $taxInvoiceService = null,
        ?VerificationService $verificationService = null
    ) {
        $this->invoiceModel = $invoiceModel ?? new Invoice();
        $this->poModel = $poModel ?? new PurchaseOrder();
        $this->businessModel = $businessModel ?? new BusinessProfile();
        $this->taxInvoiceService = $taxInvoiceService ?? new TaxInvoiceService();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function listInvoices(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $role = isset($_GET['role']) && in_array($_GET['role'], ['buyer', 'seller', 'all'], true)
            ? (string) $_GET['role']
            : 'all';
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        $isAdmin = array_intersect((array) ($authUser['roles'] ?? []), ['admin', 'super_admin', 'verifier']) !== [];
        $businessId = ($isAdmin && isset($_GET['all']) && $_GET['all'] === '1')
            ? null
            : $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));

        $result = $this->invoiceModel->listForBusiness($businessId, $role, $status, $page, $perPage);
        Response::success($result);
    }

    public function getInvoice(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $invoice = $this->invoiceModel->findWithDetails($id);
        if ($invoice === null) {
            Response::error('Invoice not found.', 404, [], 'INVOICE_NOT_FOUND');
        }

        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);
        $canView = $this->verificationService->userHasBusinessAccess($userId, (int) $invoice['buyer_business_id'], $roles)
            || $this->verificationService->userHasBusinessAccess($userId, (int) $invoice['seller_business_id'], $roles);

        if (!$canView) {
            Response::error('Forbidden: you do not have access to this invoice.', 403, [], 'TENANT_FORBIDDEN');
        }

        Response::success([
            'invoice' => $invoice,
            'items' => $invoice['items'] ?? [],
            'buyer' => $this->businessModel->findById((int) $invoice['buyer_business_id']),
            'seller' => $this->businessModel->findById((int) $invoice['seller_business_id']),
        ]);
    }

    public function generateForPo(int $poId): never
    {
        $authUser = AuthMiddleware::handle();
        $po = $this->poModel->findById($poId);
        if ($po === null) {
            Response::error('Purchase order not found.', 404, [], 'PO_NOT_FOUND');
        }

        $userId = (int) $authUser['id'];
        $roles = (array) ($authUser['roles'] ?? []);
        $canGenerate = $this->verificationService->userHasBusinessAccess($userId, (int) $po['seller_business_id'], $roles)
            || $this->verificationService->userHasBusinessAccess($userId, (int) $po['buyer_business_id'], $roles);

        if (!$canGenerate) {
            Response::error('Forbidden: you do not have access to this purchase order.', 403, [], 'TENANT_FORBIDDEN');
        }

        $input = $this->getJsonBody();
        $dueDate = !empty($input['due_date']) ? trim((string) $input['due_date']) : null;

        try {
            $result = $this->taxInvoiceService->generateForPurchaseOrder($poId, $dueDate);
            AuditLog::record(
                $userId,
                (int) $po['seller_business_id'],
                'invoice.generated',
                'invoice',
                (int) ($result['invoice']['id'] ?? 0),
                null,
                [
                    'po_id' => $poId,
                    'invoice_number' => $result['invoice']['invoice_number'] ?? null,
                    'cgst' => $result['invoice']['cgst_amount'] ?? 0,
                    'sgst' => $result['invoice']['sgst_amount'] ?? 0,
                    'igst' => $result['invoice']['igst_amount'] ?? 0,
                ]
            );

            Response::success($result, !empty($result['already_existed']) ? 'Existing invoice retrieved.' : 'GST Tax Invoice generated.', !empty($result['already_existed']) ? 200 : 201);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 400, [], 'INVOICE_GENERATION_FAILED');
        }
    }
}
