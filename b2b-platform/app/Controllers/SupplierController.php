<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\BusinessProfile;
use PDO;

/**
 * Supplier Directory & Onboarding Controller
 */
final class SupplierController extends BaseController
{
    private BusinessProfile $businessModel;

    public function __construct(?BusinessProfile $businessModel = null)
    {
        $this->businessModel = $businessModel ?? new BusinessProfile();
    }

    public function listSuppliers(): never
    {
        [$page, $perPage] = $this->getPagination();
        $offset = ($page - 1) * $perPage;
        $onlyVerified = !isset($_GET['verified']) || $_GET['verified'] !== '0';
        $city = isset($_GET['city']) ? trim((string) $_GET['city']) : '';
        $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        $categoryId = $this->getQueryInt('category_id');

        $where = ['bp.deleted_at IS NULL'];
        $params = [];

        if ($onlyVerified) {
            $where[] = "bp.verification_status = 'approved'";
            $where[] = "bp.status = 'active'";
        }
        if ($city !== '') {
            $where[] = 'ba.city LIKE :city';
            $params[':city'] = '%' . $city . '%';
        }
        if ($q !== '') {
            $where[] = '(bp.trade_name LIKE :q1 OR bp.legal_name LIKE :q2 OR sp.supplier_code LIKE :q3)';
            $term = '%' . $q . '%';
            $params[':q1'] = $term;
            $params[':q2'] = $term;
            $params[':q3'] = $term;
        }
        if ($categoryId !== null && $categoryId > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM products p WHERE p.business_id = bp.id AND p.category_id = :cat_id AND p.deleted_at IS NULL)';
            $params[':cat_id'] = $categoryId;
        }

        $whereSql = ' WHERE ' . implode(' AND ', $where);
        $pdo = Database::getInstance()->getConnection();

        $countSql = "SELECT COUNT(DISTINCT sp.id)
                     FROM supplier_profiles sp
                     INNER JOIN business_profiles bp ON bp.id = sp.business_id
                     LEFT JOIN business_addresses ba ON ba.business_id = bp.id AND ba.is_default = 1
                     {$whereSql}";
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT sp.*,
                       bp.trade_name, bp.legal_name, bp.verification_status, bp.status AS business_status,
                       ba.city, ba.state, ba.pincode,
                       (SELECT COUNT(*) FROM products p WHERE p.business_id = bp.id AND p.status = 'active' AND p.deleted_at IS NULL) AS products_count
                FROM supplier_profiles sp
                INNER JOIN business_profiles bp ON bp.id = sp.business_id
                LEFT JOIN business_addresses ba ON ba.business_id = bp.id AND ba.is_default = 1
                {$whereSql}
                ORDER BY sp.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        Response::success([
            'items' => $stmt->fetchAll(),
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ]);
    }

    public function getSupplier(int $id): never
    {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'SELECT sp.*, bp.trade_name, bp.legal_name, bp.gstin, bp.verification_status, bp.status AS business_status
             FROM supplier_profiles sp
             INNER JOIN business_profiles bp ON bp.id = sp.business_id AND bp.deleted_at IS NULL
             WHERE sp.id = :sid OR sp.business_id = :bid
             LIMIT 1'
        );
        $stmt->execute([':sid' => $id, ':bid' => $id]);
        $row = $stmt->fetch();

        if ($row === false) {
            Response::error('Supplier not found.', 404, [], 'SUPPLIER_NOT_FOUND');
        }

        $businessId = (int) $row['business_id'];
        $cntStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM products WHERE business_id = :bid AND status = 'active' AND deleted_at IS NULL"
        );
        $cntStmt->execute([':bid' => $businessId]);

        Response::success([
            'supplier' => $row,
            'business' => $this->businessModel->findById($businessId),
            'products_count' => (int) $cntStmt->fetchColumn(),
        ]);
    }

    public function registerSupplier(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $requestedBid = isset($input['business_id']) ? (int) $input['business_id'] : null;
        $businessId = $this->resolveBusinessIdForUser($authUser, $requestedBid);

        $v = Validator::make($input, [
            'supplier_code' => 'nullable|string|min:2|max:40',
            'dispatch_sla_hours' => 'nullable|integer|min:1|max:720',
            'min_order_value' => 'nullable|numeric|min:0',
            'service_pincodes' => 'nullable|array',
            'return_policy' => 'nullable|string|max:2000',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $supplierCode = !empty($input['supplier_code'])
            ? strtoupper(trim((string) $input['supplier_code']))
            : 'SUP-' . str_pad((string) $businessId, 4, '0', STR_PAD_LEFT);
        $slaHours = (int) ($input['dispatch_sla_hours'] ?? 24);
        $mov = (float) ($input['min_order_value'] ?? 0);
        $pincodes = array_values(array_filter(array_map('strval', (array) ($input['service_pincodes'] ?? []))));
        $returnPolicy = isset($input['return_policy']) ? trim((string) $input['return_policy']) : null;

        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO supplier_profiles
                (business_id, supplier_code, dispatch_sla_hours, min_order_value, service_pincodes, return_policy, is_active, created_at)
             VALUES
                (:bid, :code, :sla, :mov, :pincodes, :return_policy, 1, NOW())
             ON DUPLICATE KEY UPDATE
                dispatch_sla_hours = VALUES(dispatch_sla_hours),
                min_order_value = VALUES(min_order_value),
                service_pincodes = VALUES(service_pincodes),
                return_policy = COALESCE(VALUES(return_policy), return_policy),
                updated_at = NOW()'
        );
        $stmt->execute([
            ':bid' => $businessId,
            ':code' => $supplierCode,
            ':sla' => $slaHours,
            ':mov' => $mov,
            ':pincodes' => json_encode($pincodes, JSON_UNESCAPED_UNICODE),
            ':return_policy' => $returnPolicy,
        ]);

        $sel = $pdo->prepare('SELECT * FROM supplier_profiles WHERE business_id = :bid LIMIT 1');
        $sel->execute([':bid' => $businessId]);
        $supplier = $sel->fetch();

        AuditLog::record((int) $authUser['id'], $businessId, 'supplier.registered', 'supplier_profile', (int) ($supplier['id'] ?? 0), null, $supplier ?: null);

        Response::success(['supplier' => $supplier], 'Supplier profile saved.', 201);
    }
}
