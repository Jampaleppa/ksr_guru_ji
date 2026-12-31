<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\Response;
use B2C\Models\Product;
use B2C\Models\Shop;
use B2C\Services\B2bBridgeService;

/**
 * B2C Catalogue, Categories, Shops & Product Detail Controller
 */
final class CatalogueController extends BaseController
{
    private Product $productModel;
    private Shop $shopModel;
    private B2bBridgeService $bridgeService;

    public function __construct(?Product $productModel = null, ?Shop $shopModel = null, ?B2bBridgeService $bridgeService = null)
    {
        $this->productModel = $productModel ?? new Product();
        $this->shopModel = $shopModel ?? new Shop();
        $this->bridgeService = $bridgeService ?? new B2bBridgeService();
    }

    public function listCategories(): never
    {
        Response::success(['items' => $this->productModel->getCategories()]);
    }

    public function listShops(): never
    {
        [$page, $perPage] = $this->getPagination();
        $city = isset($_GET['city']) ? trim((string) $_GET['city']) : null;
        $pincode = isset($_GET['pincode']) ? trim((string) $_GET['pincode']) : null;

        Response::success($this->shopModel->listActive($city, $pincode, $page, $perPage));
    }

    public function getShop(int $id): never
    {
        $shop = $this->shopModel->findWithSeller($id);
        if ($shop === null) {
            Response::error('Shop not found.', 404, [], 'SHOP_NOT_FOUND');
        }

        $products = $this->productModel->searchCatalogue(['shop_id' => $id], 1, 50);

        Response::success([
            'shop' => $shop,
            'seller' => [
                'id' => (int) $shop['seller_id'],
                'business_name' => $shop['seller_name'] ?? '',
                'verification_status' => $shop['verification_status'] ?? 'pending',
                'b2b_seller_id' => $shop['b2b_seller_id'] ?? null,
            ],
            'products_count' => $products['pagination']['total'] ?? 0,
            'products' => $products['items'] ?? [],
        ]);
    }

    public function listProducts(): never
    {
        [$page, $perPage] = $this->getPagination();
        $filters = [
            'category_id' => $this->getQueryInt('category_id'),
            'shop_id' => $this->getQueryInt('shop_id'),
            'q' => isset($_GET['q']) ? trim((string) $_GET['q']) : '',
            'deal_only' => isset($_GET['deal_only']) && $_GET['deal_only'] === '1',
        ];

        $result = $this->productModel->searchCatalogue($filters, $page, $perPage);
        $result['categories'] = $this->productModel->getCategories();
        Response::success($result);
    }

    public function getProduct(int $id): never
    {
        $product = $this->productModel->findWithDetails($id);
        if ($product === null) {
            Response::error('Product not found.', 404, [], 'PRODUCT_NOT_FOUND');
        }

        $etaMins = (int) ($product['delivery_eta_mins'] ?? 45);
        $b2bBridge = $this->bridgeService->getLinkedB2bInfo($id);

        Response::success([
            'product' => $product,
            'variants' => $product['variants'] ?? [],
            'images' => $product['images'] ?? [],
            'shop' => [
                'id' => (int) $product['shop_id'],
                'name' => $product['shop_name'] ?? '',
                'city' => $product['shop_city'] ?? 'Gajendragad',
                'pincode' => $product['shop_pincode'] ?? '582114',
                'delivery_eta_mins' => $etaMins,
            ],
            'seller' => [
                'id' => (int) $product['seller_id'],
                'business_name' => $product['seller_name'] ?? '',
                'verification_status' => $product['seller_verification_status'] ?? 'pending',
            ],
            'inventory_summary' => [
                'available_stock' => (int) ($product['available_stock'] ?? 0),
                'in_stock' => ((int) ($product['available_stock'] ?? 0)) > 0,
            ],
            'reviews' => $product['reviews'] ?? [],
            'delivery_estimate' => "Estimated delivery in {$etaMins} mins",
            'b2b_bridge' => $b2bBridge,
        ]);
    }

    public function b2bBridgeCatalogue(): never
    {
        $q = isset($_GET['q']) ? trim((string) $_GET['q']) : null;
        $limit = max(1, min(20, (int) ($_GET['limit'] ?? 6)));
        Response::success($this->bridgeService->getWholesaleCatalogueLinks($q, $limit));
    }
}
