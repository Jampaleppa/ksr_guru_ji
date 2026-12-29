<?php

namespace App\Services;

use App\Models\Communication as CommunicationModel;

/**
 * Command-led WhatsApp shopping assistant (Stage 6).
 *
 * Handles explicit customer commands routed by the inbox worker BEFORE the
 * general AI chat agent:
 *
 *   SHOP / HELP           Show shopping commands
 *   SEARCH <query>        Search staging marketplace products
 *   ADD <SKU> <qty>       Add a SKU from this recipient's own recent search
 *   CART                  Show items and subtotal
 *   REMOVE <SKU>          Remove an item
 *   CLEAR                 Empty the cart
 *   AREA <area>           Set delivery area for staging quote
 *   CHECKOUT              Revalidate all SKUs/prices/stock, show summary
 *   CONFIRM               Save a local staging_draft_only draft record
 *
 * Kannada command aliases are included for menu, search, add, cart, remove,
 * clear, area, checkout and confirmation.
 *
 * Rules enforced:
 *   - Search results and carts are per WhatsApp contact, never shared.
 *   - ADD only allows a SKU returned by that contact's own search within the
 *     last 30 minutes.
 *   - CHECKOUT/CONFIRM call the exact-SKU revalidation endpoint again.
 *   - User-supplied price, stock or retailer SKU is never authoritative.
 *   - CONFIRM does not call a production order API, does not reserve stock,
 *     does not choose COD/UPI, does not collect payment.
 *   - The customer is explicitly told the draft is not a live order.
 *   - Platform fee ₹5 (500 paise); Gajendragad staging delivery ₹15 (1500 paise).
 *
 * Production use is gated behind the ai_* feature flags and must be reviewed
 * before being enabled. Staging only: synthetic data.
 */
class WhatsAppShoppingAgent {

    protected $db;
    protected $comm;
    protected $marketplace;

    // ---- Kannada command aliases (lowercase) ----
    public const ALIASES = [
        // menu / help
        'ಛাঁದ' => 'SHOP', // ಕನ್ನಡ: open/shops (placeholder alias)
        'ಮೆニュー' => 'SHOP',
        'ಸಹಾಯ' => 'HELP',
        // search
        'ಹುಡುಕು' => 'SEARCH',
        'ಶೋಧ' => 'SEARCH',
        // add
        'ಸೇರಿಸು' => 'ADD',
        'ಸೇರ್ಪಡೆ' => 'ADD',
        // cart
        'ಕಾರ್ಟ್' => 'CART',
        'ಸಲಕರಣೆ' => 'CART',
        // remove
        'ತೆಗೆದುಹಾಕು' => 'REMOVE',
        'ತೆಗೆದು' => 'REMOVE',
        // clear
        'ಖಾಲಿ' => 'CLEAR',
        'ತೆಗೆದುಹಾಕು affects everything' => 'CLEAR',
        // area
        'ಪ್ರದೇಶ' => 'AREA',
        'ನಿಲುವು' => 'AREA',
        // checkout
        'ಚೌಕಟ್ಟು' => 'CHECKOUT',
        'ಪಾವತಿ ಪೂರ್ವ' => 'CHECKOUT',
        // confirm
        'ಓಧಿ' => 'CONFIRM',
        'ಖಚಿತ' => 'CONFIRM',
    ];

    public function __construct($dbConnection = null, WhatsAppMarketplaceConnector $marketplace = null) {
        $this->db         = $dbConnection;
        $this->comm       = new CommunicationModel($dbConnection);
        $this->marketplace = $marketplace ?? new WhatsAppMarketplaceConnector();
    }

    /** Entry point: route a customer message to a command handler. Returns reply text. */
    public function handle(string $contactId, string $message): string {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return $this->menu();
        }

        $parts = preg_split('/\s+/', $trimmed);
        $rawCommand = strtoupper(array_shift($parts));
        $command = self::ALIASES[$rawCommand] ?? $rawCommand;
        $args = implode(' ', $parts);

        return match ($command) {
            'SHOP', 'HELP' => $this->menu(),
            'SEARCH' => $this->search($contactId, $args),
            'ADD' => $this->add($contactId, $args),
            'CART' => $this->cart($contactId),
            'REMOVE' => $this->remove($contactId, $args),
            'CLEAR' => $this->clear($contactId),
            'AREA' => $this->area($contactId, $args),
            'CHECKOUT' => $this->checkout($contactId),
            'CONFIRM' => $this->confirm($contactId),
            default => $this->unknown($trimmed),
        };
    }

    // ------------------------------------------------------------------
    // Commands
    // ------------------------------------------------------------------

    protected function menu(): string {
        return
            "*KSR Staging Shopping Assistant (demo)*\n" .
            "Commands:\n" .
            "• SEARCH <item> — search products\n" .
            "• ADD <SKU> <qty> — add from your search results\n" .
            "• CART — show items and subtotal\n" .
            "• REMOVE <SKU> — remove an item\n" .
            "• CLEAR — empty the cart\n" .
            "• AREA <area> — set delivery area\n" .
            "• CHECKOUT — revalidate and show summary\n" .
            "• CONFIRM — save a staging draft only (not a live order)\n" .
            "\nKannada aliases: hoeENU, {\"ಶೋಧ\"}, {\"ಹುಡುಕು\"}, {\"ಸೇರಿಸು\"}, {\"ಕಾರ್ಟ್\"}, {\"ತೆಗೆದುಹಾಕು\"}, {\"ಖಾಲಿ\"}, {\"ಪ್ರದೇಶ\"}, {\"ಓಧಿ\"}, {\"ಖಚಿತ\"}\n" .
            "\n*This is staging only — no live order or payment.*";
    }

    protected function search(string $contactId, string $query): string {
        if ($query === '') {
            return "Usage: SEARCH <item>\nExample: SEARCH rice";
        }
        try {
            $result = $this->marketplace->search($query, 8);
            $products = $result['products'] ?? [];
        } catch (\Throwable $e) {
            return "Search failed: " . $e->getMessage() . "\nTry again later.";
        }

        if (empty($products)) {
            return "No products found for \"{$query}\".";
        }

        // Persist per-contact search results (expires in 30 minutes).
        $this->saveSearchResults($contactId, $query, $result);

        $lines = [];
        foreach ($products as $p) {
            $price = $this->paiseToRupees($p['pricepaise']);
            $lines[] = sprintf(
                "• %s — ₹%s (stock: %d) SKU: %s",
                htmlspecialchars((string) $p['name']),
                $price,
                (int) $p['availablestock'],
                htmlspecialchars((string) $p['sku'])
            );
        }
        return
            "Search results for \"{$query}\":\n" .
            implode("\n", $lines) .
            "\nUse: ADD <SKU> <qty>\n" .
            "Results expire in 30 minutes.\n" .
            "*Staging only — not a live order.*";
    }

    protected function add(string $contactId, string $args): string {
        $parts = preg_split('/\s+/', trim($args));
        $sku = strtoupper($parts[0] ?? '');
        $qty = (int) ($parts[1] ?? 1);
        if ($sku === '' || $qty < 1) {
            return "Usage: ADD <SKU> <qty>\nExample: ADD SKU-123 2";
        }

        // Only allow a SKU from this contact's own recent search (last 30 min).
        $search = $this->getRecentSearch($contactId, $sku);
        if (!$search) {
            return "SKU {$sku} is not in your recent search results.\nRun SEARCH <item> first, then ADD the SKU you want.\nResults expire in 30 minutes.";
        }

        $product = null;
        $decoded = json_decode($search['marketplace_response_json'] ?? '[]', true);
        $searchProducts = is_array($decoded) && is_array($decoded['products'] ?? null)
            ? $decoded['products']
            : [];
        foreach ($searchProducts as $p) {
            if ((string) ($p['sku'] ?? '') === $sku) {
                $product = $p;
                break;
            }
        }
        if (!$product) {
            return "SKU {$sku} is not in your recent search results.";
        }

        $pricePaise = (int) $product['pricepaise'];
        $stock = (int) $product['availablestock'];
        if ($qty > $stock) {
            return "Only {$stock} in stock for {$sku}.";
        }

        $this->upsertCart($contactId, $sku, (string) $product['name'], $pricePaise, $qty,
            $product['sellerref'] ?? null, $product['sellername'] ?? null);

        return
            "Added {$qty} x {$product['name']} (SKU {$sku}) to your cart.\n" .
            "Run CART to see items and subtotal.\n" .
            "*Staging only — not a live order.*";
    }

    protected function cart(string $contactId): string {
        $items = $this->getCart($contactId);
        if (empty($items)) {
            return "Your cart is empty.\nUse SEARCH <item> then ADD <SKU> <qty>.\n*Staging only.*";
        }
        $subtotal = 0;
        $lines = [];
        foreach ($items as $it) {
            $lineTotal = (int) $it['price_paise'] * (int) $it['qty'];
            $subtotal += $lineTotal;
            $lines[] = sprintf(
                "• %s (SKU %s) x%d — ₹%s",
                htmlspecialchars((string) $it['name']),
                htmlspecialchars((string) $it['sku']),
                (int) $it['qty'],
                $this->paiseToRupees($lineTotal)
            );
        }
        return
            "*Your cart (staging):*\n" .
            implode("\n", $lines) .
            "\nSubtotal: ₹" . $this->paiseToRupees($subtotal) .
            "\nUse CHECKOUT to revalidate, or CONFIRM to save a staging draft.\n" .
            "*Staging only — not a live order.*";
    }

    protected function remove(string $contactId, string $sku): string {
        $sku = strtoupper(trim($sku));
        if ($sku === '') {
            return "Usage: REMOVE <SKU>";
        }
        $deleted = $this->deleteCartItem($contactId, $sku);
        return $deleted
            ? "Removed {$sku} from your cart.\nRun CART to see items.\n*Staging only.*"
            : "{$sku} was not in your cart.";
    }

    protected function clear(string $contactId): string {
        $this->emptyCart($contactId);
        return "Your cart is empty.\n*Staging only.*";
    }

    protected function area(string $contactId, string $area): string {
        $area = trim($area);
        if ($area === '') {
            return "Usage: AREA <area>\nExample: AREA Gajendragad";
        }
        $this->setDeliveryArea($contactId, $area);
        $deliveryFee = strtolower($area) === 'gajendragad' ? 1500 : 0;
        return
            "Delivery area set to: {$area}\n" .
            "Staging delivery fee: ₹" . $this->paiseToRupees($deliveryFee) .
            "\n(Outside Gajendragad delivery is not quoted in this stage.)\n" .
            "*Staging only — not a live order.*";
    }

    protected function checkout(string $contactId): string {
        $items = $this->getCart($contactId);
        if (empty($items)) {
            return "Your cart is empty.\nUse SEARCH <item> then ADD <SKU> <qty>.";
        }

        $area = $this->getDeliveryArea($contactId);
        $subtotal = 0;
        $lines = [];
        foreach ($items as $it) {
            // Revalidate exact SKU price/stock again (never trust cart cache).
            try {
                $fresh = $this->marketplace->revalidateSku((string) $it['sku']);
            } catch (\Throwable $e) {
                return "Revalidation failed for {$it['sku']}: " . $e->getMessage() .
                    "\nPlease try again later.";
            }
            $pricePaise = (int) $fresh['pricepaise'];
            $stock = (int) $fresh['availablestock'];
            $qty = (int) $it['qty'];
            if ($qty > $stock) {
                return "Only {$stock} left in stock for {$it['sku']} — reduce quantity.";
            }
            $lineTotal = $pricePaise * $qty;
            $subtotal += $lineTotal;
            $lines[] = sprintf(
                "• %s (SKU %s) x%d — ₹%s (stock ok: %d)",
                htmlspecialchars((string) $it['name']),
                htmlspecialchars((string) $it['sku']),
                $qty,
                $this->paiseToRupees($lineTotal),
                $stock
            );
        }

        $deliveryFee = strtolower($area ?? '') === 'gajendragad' ? 1500 : 0;
        $platformFee = 500;
        $total = $subtotal + $deliveryFee + $platformFee;

        return
            "*Checkout summary (staging revalidation):*\n" .
            implode("\n", $lines) .
            "\nSubtotal: ₹" . $this->paiseToRupees($subtotal) .
            "\nPlatform fee: ₹5\n" .
            "Delivery fee (" . ($area ?? 'not set') . "): ₹" . $this->paiseToRupees($deliveryFee) .
            "\nTotal: ₹" . $this->paiseToRupees($total) .
            "\nRun CONFIRM to save a staging draft only (not a live order).\n" .
            "*Staging only — no payment, no stock reservation.*";
    }

    protected function confirm(string $contactId): string {
        $items = $this->getCart($contactId);
        if (empty($items)) {
            return "Your cart is empty. Nothing to confirm.\n*Staging only.*";
        }

        // Second stock/price revalidation before saving the draft.
        $subtotal = 0;
        foreach ($items as $it) {
            try {
                $fresh = $this->marketplace->revalidateSku((string) $it['sku']);
            } catch (\Throwable $e) {
                return "Final revalidation failed for {$it['sku']}: " . $e->getMessage() .
                    "\nPlease try again later.";
            }
            $stock = (int) $fresh['availablestock'];
            $qty = (int) $it['qty'];
            if ($qty > $stock) {
                return "Only {$stock} left in stock for {$it['sku']} — reduce quantity before CONFIRM.";
            }
            $subtotal += (int) $fresh['pricepaise'] * $qty;
        }

        $area = $this->getDeliveryArea($contactId);
        $deliveryFee = strtolower($area ?? '') === 'gajendragad' ? 1500 : 0;
        $platformFee = 500;
        $total = $subtotal + $deliveryFee + $platformFee;

        // Upsert a single staging-only draft per contact.
        $this->upsertDraft($contactId, $area, $platformFee, $deliveryFee, $subtotal, $total);

        return
            "*Staging draft saved (NOT a live order):*\n" .
            "Delivery area: " . ($area ?? 'not set') . "\n" .
            "Subtotal: ₹" . $this->paiseToRupees($subtotal) .
            "\nPlatform fee: ₹5\n" .
            "Delivery fee: ₹" . $this->paiseToRupees($deliveryFee) .
            "\nTotal: ₹" . $this->paiseToRupees($total) .
            "\nThis is a local staging_draft_only record.\n" .
            "It is NOT a live order, no stock is reserved, no payment is collected.\n" .
            "Complete verified checkout on the KSR website/app for a real order.\n" .
            "*Staging only.*";
    }

    protected function unknown(string $raw): string {
        return
            "I didn't understand: \"{$raw}\"\n" .
            "Send SHOP for shopping commands, or type your question for general help.\n" .
            "*Staging only.*";
    }

    // ------------------------------------------------------------------
    // Data access helpers
    // ------------------------------------------------------------------

    protected function saveSearchResults(string $contactId, string $query, array $result): void {
        if ($this->db === null) {
            return;
        }
        $expires = (new \DateTimeImmutable('+30 minutes'))->format('Y-m-d H:i:s');
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = $this->db->prepare('
            INSERT INTO `ai_wa_search_results`
                (`contact_id`, `query`, `marketplace_response_json`, `expires_at`)
            VALUES (:cid, :q, :json, :exp)
        ');
        $stmt->execute([
            ':cid' => $contactId,
            ':q'   => $query,
            ':json'=> $json,
            ':exp' => $expires,
        ]);
    }

    /** Return the most recent unexpired search result containing the given SKU, or null. */
    protected function getRecentSearch(string $contactId, string $sku): ?array {
        if ($this->db === null) {
            return null;
        }
        $now = (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $stmt = $this->db->prepare('
            SELECT * FROM `ai_wa_search_results`
            WHERE `contact_id` = :cid AND `expires_at` > :now
            ORDER BY `fetched_at` DESC LIMIT 1
        ');
        $stmt->execute([':cid' => $contactId, ':now' => $now]);
        return $stmt->fetch() ?: null;
    }

    protected function getCart(string $contactId): array {
        if ($this->db === null) {
            return [];
        }
        $stmt = $this->db->prepare('
            SELECT * FROM `ai_wa_cart` WHERE `contact_id` = :cid ORDER BY `id`
        ');
        $stmt->execute([':cid' => $contactId]);
        return $stmt->fetchAll() ?: [];
    }

    protected function upsertCart(string $contactId, string $sku, string $name, int $pricePaise, int $qty, ?string $sellerRef, ?string $sellerName): bool {
        if ($this->db === null) {
            return false;
        }
        $stmt = $this->db->prepare('
            INSERT INTO `ai_wa_cart`
                (`contact_id`, `sku`, `name`, `price_paise`, `qty`, `seller_ref`, `seller_name`)
            VALUES (:cid, :sku, :name, :price, :qty, :ref, :seller)
            ON DUPLICATE KEY UPDATE
                `name` = VALUES(`name`),
                `price_paise` = VALUES(`price_paise`),
                `qty` = VALUES(`qty`),
                `seller_ref` = VALUES(`seller_ref`),
                `seller_name` = VALUES(`seller_name`),
                `updated_at` = CURRENT_TIMESTAMP
        ');
        return $stmt->execute([
            ':cid'   => $contactId,
            ':sku'   => $sku,
            ':name'  => $name,
            ':price' => $pricePaise,
            ':qty'   => $qty,
            ':ref'   => $sellerRef,
            ':seller'=> $sellerName,
        ]);
    }

    protected function deleteCartItem(string $contactId, string $sku): bool {
        if ($this->db === null) {
            return false;
        }
        $stmt = $this->db->prepare('
            DELETE FROM `ai_wa_cart` WHERE `contact_id` = :cid AND `sku` = :sku
        ');
        $stmt->execute([':cid' => $contactId, ':sku' => $sku]);
        return $stmt->rowCount() > 0;
    }

    protected function emptyCart(string $contactId): bool {
        if ($this->db === null) {
            return false;
        }
        $stmt = $this->db->prepare('DELETE FROM `ai_wa_cart` WHERE `contact_id` = :cid');
        return $stmt->execute([':cid' => $contactId]);
    }

    protected function setDeliveryArea(string $contactId, string $area): bool {
        if ($this->db === null) {
            return false;
        }
        $stmt = $this->db->prepare("
            INSERT INTO `ai_wa_order_drafts` (`contact_id`, `delivery_area`, `status`)
            VALUES (:cid, :area, 'staging_draft_only')
            ON DUPLICATE KEY UPDATE `delivery_area` = VALUES(`delivery_area`),
                `updated_at` = CURRENT_TIMESTAMP
        ");
        return $stmt->execute([':cid' => $contactId, ':area' => $area]);
    }

    protected function getDeliveryArea(string $contactId): ?string {
        if ($this->db === null) {
            return null;
        }
        $stmt = $this->db->prepare('
            SELECT `delivery_area` FROM `ai_wa_order_drafts` WHERE `contact_id` = :cid LIMIT 1
        ');
        $stmt->execute([':cid' => $contactId]);
        $row = $stmt->fetch();
        return $row ? $row['delivery_area'] : null;
    }

    protected function upsertDraft(string $contactId, ?string $area, int $platformFee, int $deliveryFee, int $subtotal, int $total): bool {
        if ($this->db === null) {
            return false;
        }
        $stmt = $this->db->prepare("
            INSERT INTO `ai_wa_order_drafts`
                (`contact_id`, `delivery_area`, `platform_fee_paise`, `delivery_fee_paise`,
                 `subtotal_paise`, `total_paise`, `status`, `confirmed_at`, `revalidated_at`)
            VALUES (:cid, :area, :pf, :df, :sub, :tot, 'staging_draft_only', NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                `delivery_area` = VALUES(`delivery_area`),
                `platform_fee_paise` = VALUES(`platform_fee_paise`),
                `delivery_fee_paise` = VALUES(`delivery_fee_paise`),
                `subtotal_paise` = VALUES(`subtotal_paise`),
                `total_paise` = VALUES(`total_paise`),
                `status` = 'staging_draft_only',
                `confirmed_at` = NOW(),
                `revalidated_at` = NOW(),
                `updated_at` = CURRENT_TIMESTAMP
        ");
        return $stmt->execute([
            ':cid'  => $contactId,
            ':area' => $area,
            ':pf'   => $platformFee,
            ':df'   => $deliveryFee,
            ':sub'  => $subtotal,
            ':tot'  => $total,
        ]);
    }

    protected function paiseToRupees(int $paise): string {
        $r = $paise / 100;
        return number_format($r, 2);
    }
}
