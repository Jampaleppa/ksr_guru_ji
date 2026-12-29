<?php

namespace App\Services;

/**
 * Read-only staging marketplace connector for Stage 6 WhatsApp shopping.
 *
 * The connector calls a separate, HTTPS-only staging marketplace API to
 * search products and revalidate exact SKU price/stock. It never calls a
 * production order/payment API.
 *
 * Security rules enforced here:
 *   - MARKETPLACE_API_BASE_URL and MARKETPLACE_API_TOKEN must come from the
 *     private environment (never committed).
 *   - HTTPS only; redirects are rejected (no 3xx following).
 *   - The marketplace must return integer paise price and integer stock.
 *   - User-supplied price, stock or retailer SKU is never treated as
 *     authoritative.
 *   - All responses are treated as read-only staging data.
 *
 * Production use is gated behind the ai_* feature flags and must be reviewed
 * before being enabled. Staging only: synthetic data.
 */
class WhatsAppMarketplaceConnector {

    protected $baseUrl;
    protected $token;

    public function __construct() {
        $this->baseUrl = rtrim(getenv('MARKETPLACE_API_BASE_URL') ?: '', '/');
        $this->token   = getenv('MARKETPLACE_API_TOKEN') ?: '';
    }

    /** Whether the connector is configured (staging API base URL + token set). */
    public function isConfigured(): bool {
        return $this->baseUrl !== '' && str_starts_with($this->baseUrl, 'https://')
            && $this->token !== '';
    }

    /** Search products. Returns ['products' => [...]] or throws on invalid shape. */
    public function search(string $query, int $limit = 8): array {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Marketplace connector not configured');
        }
        $url = $this->baseUrl . '/api/ai/v1/products?' . http_build_query([
            'q' => $query,
            'limit' => (int) max(1, min(8, $limit)),
        ]);
        $products = $this->fetchJsonArray($url, 'products');
        return ['products' => $products];
    }

    /** Revalidate a single SKU. Returns the product array or throws. */
    public function revalidateSku(string $sku): array {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Marketplace connector not configured');
        }
        $url = $this->baseUrl . '/api/ai/v1/products/' . rawurlencode($sku);
        $data = $this->fetchJsonObject($url, 'product');
        return $data;
    }

    // ------------------------------------------------------------------
    // Internal: HTTP fetch with redirect rejection and shape validation
    // ------------------------------------------------------------------

    /** Fetch JSON, expect an object with a named array key, return that array. */
    private function fetchJsonArray(string $url, string $key): array {
        $decoded = $this->fetchJson($url);
        if (!is_array($decoded) || !array_key_exists($key, $decoded)
            || !is_array($decoded[$key])) {
            throw new \RuntimeException("Marketplace response missing '{$key}' array");
        }
        return array_map([$this, 'normalizeProduct'], $decoded[$key]);
    }

    /** Fetch JSON, expect an object with a named object key, return that object. */
    private function fetchJsonObject(string $url, string $key): array {
        $decoded = $this->fetchJson($url);
        if (!is_array($decoded) || !array_key_exists($key, $decoded)
            || !is_array($decoded[$key])) {
            throw new \RuntimeException("Marketplace response missing '{$key}' object");
        }
        return $this->normalizeProduct($decoded[$key]);
    }

    /** HTTP GET with redirect rejection and strict JSON parsing. */
    private function fetchJson(string $url): array {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,   // reject redirects
            CURLOPT_MAXREDIRS      => 0,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->token,
                'Accept: application/json',
            ],
        ]);
        $body = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            throw new \RuntimeException('Marketplace request failed: ' . $err);
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            throw new \RuntimeException('Marketplace API returned HTTP ' . $httpCode);
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('Marketplace response is not a JSON object');
        }
        return $decoded;
    }

    /** Normalize a product record; enforce integer paise price and stock. */
    private function normalizeProduct(array $p): array {
        $sku   = $p['sku'] ?? null;
        $name  = $p['name'] ?? null;
        $price = $p['pricepaise'] ?? $p['price_paise'] ?? null;
        $stock = $p['availablestock'] ?? $p['available_stock'] ?? null;

        if ($sku === null || $name === null || $price === null || $stock === null) {
            throw new \RuntimeException('Marketplace product missing required fields');
        }
        if (!is_int($price) || !is_int($stock)) {
            throw new \RuntimeException('Marketplace price/stock must be integers');
        }
        if ($price < 0 || $stock < 0) {
            throw new \RuntimeException('Marketplace price/stock cannot be negative');
        }

        return [
            'sku'             => (string) $sku,
            'name'            => (string) $name,
            'category'        => $p['category'] ?? $p['category'] ?? null,
            'pricepaise'      => (int) $price,
            'availablestock'  => (int) $stock,
            'sellerref'       => $p['sellerref'] ?? $p['seller_ref'] ?? null,
            'sellername'      => $p['sellername'] ?? $p['seller_name'] ?? null,
            'productretailerid' => $p['productretailerid'] ?? $p['product_retailer_id'] ?? null,
        ];
    }
}
