<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * B2B Analytics & Financial Reporting Model
 * Keeps GMV, platform_revenue, cash_collected, and seller_earnings strictly separate.
 */
class Analytics extends BaseModel
{
    protected string $table = 'purchase_orders';

    public function getBuyerReport(int $businessId): array
    {
        $poStmt = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_orders,
                COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','rejected') THEN total_amount ELSE 0 END), 0) AS total_spend_gmv,
                COALESCE(SUM(CASE WHEN status IN ('delivered','completed') THEN total_amount ELSE 0 END), 0) AS completed_spend,
                COALESCE(SUM(gst_amount), 0) AS total_gst_paid,
                SUM(CASE WHEN status IN ('submitted','pending_approval','approved','accepted','processing','dispatched') THEN 1 ELSE 0 END) AS active_orders
             FROM purchase_orders
             WHERE buyer_business_id = :bid AND deleted_at IS NULL"
        );
        $poStmt->execute([':bid' => $businessId]);
        $poSummary = $poStmt->fetch() ?: [];

        $payStmt = $this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0) AS cash_paid
             FROM payments
             WHERE payer_business_id = :bid AND status IN ('authorized','captured')"
        );
        $payStmt->execute([':bid' => $businessId]);
        $cashPaid = (float) $payStmt->fetchColumn();

        $creditStmt = $this->db->prepare(
            'SELECT credit_limit, available_credit, payment_terms_days, status
             FROM credit_accounts
             WHERE business_id = :bid AND deleted_at IS NULL
             LIMIT 1'
        );
        $creditStmt->execute([':bid' => $businessId]);
        $credit = $creditStmt->fetch() ?: null;

        $catStmt = $this->db->prepare(
            "SELECT c.name AS category_name,
                    COUNT(DISTINCT po.id) AS orders_count,
                    COALESCE(SUM(poi.line_total), 0) AS spend_amount
             FROM purchase_order_items poi
             INNER JOIN purchase_orders po ON po.id = poi.purchase_order_id
             INNER JOIN products p ON p.id = poi.product_id
             INNER JOIN categories c ON c.id = p.category_id
             WHERE po.buyer_business_id = :bid
               AND po.deleted_at IS NULL
               AND po.status NOT IN ('cancelled','rejected')
             GROUP BY c.id, c.name
             ORDER BY spend_amount DESC
             LIMIT 10"
        );
        $catStmt->execute([':bid' => $businessId]);

        $rfqStmt = $this->db->prepare(
            'SELECT COUNT(*) FROM rfqs WHERE buyer_business_id = :bid AND deleted_at IS NULL'
        );
        $rfqStmt->execute([':bid' => $businessId]);

        return [
            'business_id' => $businessId,
            'metrics' => [
                'gmv' => round((float) ($poSummary['total_spend_gmv'] ?? 0), 2),
                'cash_collected' => round($cashPaid, 2),
                'completed_spend' => round((float) ($poSummary['completed_spend'] ?? 0), 2),
                'total_gst_paid' => round((float) ($poSummary['total_gst_paid'] ?? 0), 2),
                'total_orders' => (int) ($poSummary['total_orders'] ?? 0),
                'active_orders' => (int) ($poSummary['active_orders'] ?? 0),
                'total_rfqs' => (int) $rfqStmt->fetchColumn(),
            ],
            'credit_summary' => $credit ? [
                'credit_limit' => (float) $credit['credit_limit'],
                'available_credit' => (float) $credit['available_credit'],
                'used_credit' => max(0.0, round((float) $credit['credit_limit'] - (float) $credit['available_credit'], 2)),
                'payment_terms_days' => (int) $credit['payment_terms_days'],
                'status' => $credit['status'],
            ] : null,
            'category_breakdown' => $catStmt->fetchAll(),
        ];
    }

    public function getSellerReport(int $businessId): array
    {
        $poStmt = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_orders,
                COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','rejected') THEN total_amount ELSE 0 END), 0) AS gmv,
                COALESCE(SUM(CASE WHEN status IN ('delivered','completed') THEN total_amount ELSE 0 END), 0) AS fulfilled_gmv,
                COALESCE(SUM(gst_amount), 0) AS total_gst_collected,
                SUM(CASE WHEN status IN ('submitted','accepted','processing') THEN 1 ELSE 0 END) AS pending_fulfillment
             FROM purchase_orders
             WHERE seller_business_id = :bid AND deleted_at IS NULL"
        );
        $poStmt->execute([':bid' => $businessId]);
        $poSummary = $poStmt->fetch() ?: [];

        $stlStmt = $this->db->prepare(
            "SELECT
                COALESCE(SUM(gross_amount), 0) AS gross_settled_base,
                COALESCE(SUM(platform_fee), 0) AS platform_fees_deducted,
                COALESCE(SUM(tds_amount), 0) AS tds_deducted,
                COALESCE(SUM(net_payout), 0) AS seller_earnings,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN net_payout ELSE 0 END), 0) AS paid_payouts,
                COALESCE(SUM(CASE WHEN status IN ('pending','scheduled') THEN net_payout ELSE 0 END), 0) AS pending_payouts
             FROM seller_settlements
             WHERE seller_business_id = :bid"
        );
        $stlStmt->execute([':bid' => $businessId]);
        $stlSummary = $stlStmt->fetch() ?: [];

        $cashStmt = $this->db->prepare(
            "SELECT COALESCE(SUM(p.amount), 0)
             FROM payments p
             INNER JOIN purchase_orders po ON po.id = p.purchase_order_id
             WHERE po.seller_business_id = :bid AND p.status IN ('authorized','captured')"
        );
        $cashStmt->execute([':bid' => $businessId]);
        $cashCollected = (float) $cashStmt->fetchColumn();

        $topSkuStmt = $this->db->prepare(
            "SELECT poi.sku, poi.product_name,
                    SUM(poi.qty) AS total_qty,
                    COALESCE(SUM(poi.line_total), 0) AS total_sales
             FROM purchase_order_items poi
             INNER JOIN purchase_orders po ON po.id = poi.purchase_order_id
             WHERE po.seller_business_id = :bid
               AND po.deleted_at IS NULL
               AND po.status NOT IN ('cancelled','rejected')
             GROUP BY poi.sku, poi.product_name
             ORDER BY total_sales DESC
             LIMIT 10"
        );
        $topSkuStmt->execute([':bid' => $businessId]);

        return [
            'business_id' => $businessId,
            'metrics' => [
                'gmv' => round((float) ($poSummary['gmv'] ?? 0), 2),
                'platform_revenue' => round((float) ($stlSummary['platform_fees_deducted'] ?? 0), 2),
                'cash_collected' => round($cashCollected, 2),
                'seller_earnings' => round((float) ($stlSummary['seller_earnings'] ?? 0), 2),
                'paid_payouts' => round((float) ($stlSummary['paid_payouts'] ?? 0), 2),
                'pending_payouts' => round((float) ($stlSummary['pending_payouts'] ?? 0), 2),
                'total_orders' => (int) ($poSummary['total_orders'] ?? 0),
                'pending_fulfillment' => (int) ($poSummary['pending_fulfillment'] ?? 0),
            ],
            'top_products' => $topSkuStmt->fetchAll(),
        ];
    }

    public function getAdminReport(): array
    {
        $gmvStmt = $this->db->query(
            "SELECT
                COUNT(*) AS total_orders,
                COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','rejected') THEN total_amount ELSE 0 END), 0) AS gmv
             FROM purchase_orders
             WHERE deleted_at IS NULL"
        );
        $poRow = $gmvStmt->fetch() ?: [];

        $cashCollected = (float) $this->db->query(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status IN ('authorized','captured')"
        )->fetchColumn();

        $stlStmt = $this->db->query(
            "SELECT
                COALESCE(SUM(platform_fee), 0) AS platform_revenue,
                COALESCE(SUM(net_payout), 0) AS seller_earnings,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN net_payout ELSE 0 END), 0) AS settled_payouts,
                COALESCE(SUM(CASE WHEN status IN ('pending','scheduled') THEN net_payout ELSE 0 END), 0) AS pending_payouts
             FROM seller_settlements"
        );
        $stlRow = $stlStmt->fetch() ?: [];

        $bizStmt = $this->db->query(
            "SELECT
                COUNT(*) AS total_businesses,
                SUM(CASE WHEN verification_status = 'approved' THEN 1 ELSE 0 END) AS verified_businesses,
                SUM(CASE WHEN verification_status IN ('pending','under_review') THEN 1 ELSE 0 END) AS pending_verifications
             FROM business_profiles
             WHERE deleted_at IS NULL"
        );
        $bizRow = $bizStmt->fetch() ?: [];

        $creditStmt = $this->db->query(
            "SELECT
                COALESCE(SUM(credit_limit), 0) AS total_credit_limit,
                COALESCE(SUM(available_credit), 0) AS total_available_credit
             FROM credit_accounts
             WHERE deleted_at IS NULL"
        );
        $creditRow = $creditStmt->fetch() ?: [];

        $totalLimit = (float) ($creditRow['total_credit_limit'] ?? 0);
        $totalAvail = (float) ($creditRow['total_available_credit'] ?? 0);

        return [
            'metrics' => [
                'gmv' => round((float) ($poRow['gmv'] ?? 0), 2),
                'platform_revenue' => round((float) ($stlRow['platform_revenue'] ?? 0), 2),
                'cash_collected' => round($cashCollected, 2),
                'seller_earnings' => round((float) ($stlRow['seller_earnings'] ?? 0), 2),
                'settled_payouts' => round((float) ($stlRow['settled_payouts'] ?? 0), 2),
                'pending_payouts' => round((float) ($stlRow['pending_payouts'] ?? 0), 2),
                'total_orders' => (int) ($poRow['total_orders'] ?? 0),
                'total_businesses' => (int) ($bizRow['total_businesses'] ?? 0),
                'verified_businesses' => (int) ($bizRow['verified_businesses'] ?? 0),
                'pending_verifications' => (int) ($bizRow['pending_verifications'] ?? 0),
                'credit_exposure' => max(0.0, round($totalLimit - $totalAvail, 2)),
            ],
        ];
    }
}
