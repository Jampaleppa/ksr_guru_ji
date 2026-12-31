<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\RoleMiddleware;
use App\Models\Analytics;

/**
 * B2B Analytics & CSV Export Controller
 * Keeps GMV, platform_revenue, cash_collected, and seller_earnings strictly separate.
 */
final class ReportController extends BaseController
{
    private const ADMIN_ROLES = ['admin', 'super_admin', 'verifier'];

    private Analytics $analyticsModel;

    public function __construct(?Analytics $analyticsModel = null)
    {
        $this->analyticsModel = $analyticsModel ?? new Analytics();
    }

    public function buyerReport(): never
    {
        $authUser = AuthMiddleware::handle();
        $businessId = $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));
        $report = $this->analyticsModel->getBuyerReport($businessId);
        Response::success($report);
    }

    public function sellerReport(): never
    {
        $authUser = AuthMiddleware::handle();
        $businessId = $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));
        $report = $this->analyticsModel->getSellerReport($businessId);
        Response::success($report);
    }

    public function adminReport(): never
    {
        RoleMiddleware::handle(self::ADMIN_ROLES);
        $report = $this->analyticsModel->getAdminReport();
        Response::success($report);
    }

    public function exportCsv(): never
    {
        $type = isset($_GET['type']) ? strtolower(trim((string) $_GET['type'])) : 'buyer';
        if (!in_array($type, ['buyer', 'seller', 'admin'], true)) {
            Response::error('Invalid export type. Must be buyer, seller, or admin.', 422, [], 'VALIDATION_ERROR');
        }

        if ($type === 'admin') {
            RoleMiddleware::handle(self::ADMIN_ROLES);
            $report = $this->analyticsModel->getAdminReport();
        } else {
            $authUser = AuthMiddleware::handle();
            $businessId = $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));
            $report = $type === 'seller'
                ? $this->analyticsModel->getSellerReport($businessId)
                : $this->analyticsModel->getBuyerReport($businessId);
        }

        $filename = 'ksr-b2b-' . $type . '-report-' . date('Ymd-His') . '.csv';
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('X-Content-Type-Options: nosniff');
        }

        $out = fopen('php://output', 'wb');
        fputcsv($out, ['Metric', 'Value']);
        foreach ((array) ($report['metrics'] ?? []) as $metric => $value) {
            fputcsv($out, [$metric, $value]);
        }

        if (!empty($report['top_products'])) {
            fputcsv($out, []);
            fputcsv($out, ['SKU', 'Product Name', 'Total Qty', 'Total Sales']);
            foreach ($report['top_products'] as $row) {
                fputcsv($out, [
                    $row['sku'] ?? '',
                    $row['product_name'] ?? '',
                    $row['total_qty'] ?? 0,
                    $row['total_sales'] ?? 0,
                ]);
            }
        }

        if (!empty($report['category_breakdown'])) {
            fputcsv($out, []);
            fputcsv($out, ['Category', 'Orders Count', 'Spend Amount']);
            foreach ($report['category_breakdown'] as $row) {
                fputcsv($out, [
                    $row['category_name'] ?? '',
                    $row['orders_count'] ?? 0,
                    $row['spend_amount'] ?? 0,
                ]);
            }
        }

        fclose($out);
        exit;
    }
}
