<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use PDO;
use RuntimeException;

/**
 * Dynamic GST Tax Invoice Service
 * Computes intra-state (CGST + SGST) vs inter-state (IGST) per item tax rate.
 */
final class TaxInvoiceService
{
    public function calculateTaxBreakdown(
        float $taxableAmount,
        float $gstRate,
        string $sellerState,
        string $buyerState
    ): array {
        $cleanAmount = max(0.0, round($taxableAmount, 2));
        $cleanRate = max(0.0, $gstRate);
        $totalTax = round($cleanAmount * ($cleanRate / 100), 2);

        $sState = strtolower(trim($sellerState));
        $bState = strtolower(trim($buyerState));
        $isIntraState = ($sState !== '' && $bState !== '' && $sState === $bState);

        if ($isIntraState) {
            $cgst = round($totalTax / 2, 2);
            $sgst = round($totalTax - $cgst, 2);
            return [
                'tax_type' => 'intra_state',
                'gst_rate' => $cleanRate,
                'cgst_amount' => $cgst,
                'sgst_amount' => $sgst,
                'igst_amount' => 0.0,
                'total_tax' => $totalTax,
                'line_total' => round($cleanAmount + $totalTax, 2),
            ];
        }

        return [
            'tax_type' => 'inter_state',
            'gst_rate' => $cleanRate,
            'cgst_amount' => 0.0,
            'sgst_amount' => 0.0,
            'igst_amount' => $totalTax,
            'total_tax' => $totalTax,
            'line_total' => round($cleanAmount + $totalTax, 2),
        ];
    }

    public function calculateInvoiceLines(array $items, string $sellerState, string $buyerState): array
    {
        $subtotal = 0.0;
        $cgstTotal = 0.0;
        $sgstTotal = 0.0;
        $igstTotal = 0.0;
        $computedItems = [];

        foreach ($items as $item) {
            $qty = max(1, (int) ($item['qty'] ?? 1));
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            $gstRate = (float) ($item['gst_rate'] ?? 0);
            $taxable = round($qty * $unitPrice, 2);

            $tax = $this->calculateTaxBreakdown($taxable, $gstRate, $sellerState, $buyerState);

            $subtotal += $taxable;
            $cgstTotal += $tax['cgst_amount'];
            $sgstTotal += $tax['sgst_amount'];
            $igstTotal += $tax['igst_amount'];

            $computedItems[] = [
                'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                'description' => (string) ($item['product_name'] ?? $item['description'] ?? 'Item'),
                'hsn_code' => $item['hsn_code'] ?? null,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'gst_rate' => $gstRate,
                'tax_amount' => $tax['total_tax'],
                'line_total' => $tax['line_total'],
            ];
        }

        $subtotal = round($subtotal, 2);
        $cgstTotal = round($cgstTotal, 2);
        $sgstTotal = round($sgstTotal, 2);
        $igstTotal = round($igstTotal, 2);
        $totalAmount = round($subtotal + $cgstTotal + $sgstTotal + $igstTotal, 2);

        return [
            'tax_type' => ($igstTotal > 0.0 && $cgstTotal === 0.0) ? 'inter_state' : 'intra_state',
            'seller_state' => $sellerState,
            'buyer_state' => $buyerState,
            'subtotal' => $subtotal,
            'cgst_amount' => $cgstTotal,
            'sgst_amount' => $sgstTotal,
            'igst_amount' => $igstTotal,
            'total_amount' => $totalAmount,
            'items' => $computedItems,
        ];
    }

    public function generateForPurchaseOrder(int $poId, ?string $dueDate = null): array
    {
        $pdo = Database::getInstance()->getConnection();

        $poStmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = :id AND deleted_at IS NULL LIMIT 1');
        $poStmt->execute([':id' => $poId]);
        $po = $poStmt->fetch();
        if ($po === false) {
            throw new RuntimeException('Purchase order not found.');
        }

        $existingStmt = $pdo->prepare("SELECT * FROM invoices WHERE purchase_order_id = :po_id AND status != 'cancelled' AND deleted_at IS NULL LIMIT 1");
        $existingStmt->execute([':po_id' => $poId]);
        $existing = $existingStmt->fetch();
        if ($existing !== false) {
            $itemStmt = $pdo->prepare('SELECT * FROM invoice_items WHERE invoice_id = :iid');
            $itemStmt->execute([':iid' => (int) $existing['id']]);
            return [
                'invoice' => $existing,
                'items' => $itemStmt->fetchAll(),
                'already_existed' => true,
            ];
        }

        $itemsStmt = $pdo->prepare('SELECT * FROM purchase_order_items WHERE purchase_order_id = :po_id');
        $itemsStmt->execute([':po_id' => $poId]);
        $poItems = $itemsStmt->fetchAll();

        $sellerState = $this->getBusinessState($pdo, (int) $po['seller_business_id']);
        $buyerState = $this->getBusinessState($pdo, (int) $po['buyer_business_id'], $po['shipping_address_id'] ? (int) $po['shipping_address_id'] : null);

        $calc = $this->calculateInvoiceLines($poItems, $sellerState, $buyerState);

        return Database::getInstance()->transaction(function (PDO $tx) use ($po, $calc, $dueDate): array {
            $invNumber = 'INV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $invDate = date('Y-m-d');
            $effectiveDue = $dueDate ?? date('Y-m-d', strtotime('+15 days'));

            $ins = $tx->prepare(
                'INSERT INTO invoices
                    (invoice_number, purchase_order_id, seller_business_id, buyer_business_id, invoice_date, due_date, subtotal, cgst_amount, sgst_amount, igst_amount, total_amount, status, created_at)
                 VALUES
                    (:num, :po_id, :seller_id, :buyer_id, :inv_date, :due_date, :sub, :cgst, :sgst, :igst, :total, "issued", NOW())'
            );
            $ins->execute([
                ':num' => $invNumber,
                ':po_id' => (int) $po['id'],
                ':seller_id' => (int) $po['seller_business_id'],
                ':buyer_id' => (int) $po['buyer_business_id'],
                ':inv_date' => $invDate,
                ':due_date' => $effectiveDue,
                ':sub' => $calc['subtotal'],
                ':cgst' => $calc['cgst_amount'],
                ':sgst' => $calc['sgst_amount'],
                ':igst' => $calc['igst_amount'],
                ':total' => $calc['total_amount'],
            ]);
            $invoiceId = (int) $tx->lastInsertId();

            $lineIns = $tx->prepare(
                'INSERT INTO invoice_items
                    (invoice_id, product_id, description, hsn_code, qty, unit_price, gst_rate, tax_amount, line_total)
                 VALUES
                    (:inv_id, :pid, :desc, :hsn, :qty, :price, :rate, :tax, :total)'
            );
            foreach ($calc['items'] as $line) {
                $lineIns->execute([
                    ':inv_id' => $invoiceId,
                    ':pid' => $line['product_id'],
                    ':desc' => $line['description'],
                    ':hsn' => $line['hsn_code'],
                    ':qty' => $line['qty'],
                    ':price' => $line['unit_price'],
                    ':rate' => $line['gst_rate'],
                    ':tax' => $line['tax_amount'],
                    ':total' => $line['line_total'],
                ]);
            }

            $invStmt = $tx->prepare('SELECT * FROM invoices WHERE id = :id');
            $invStmt->execute([':id' => $invoiceId]);
            $itemStmt = $tx->prepare('SELECT * FROM invoice_items WHERE invoice_id = :id');
            $itemStmt->execute([':id' => $invoiceId]);

            return [
                'invoice' => $invStmt->fetch(),
                'items' => $itemStmt->fetchAll(),
                'tax_type' => $calc['tax_type'],
                'already_existed' => false,
            ];
        });
    }

    private function getBusinessState(PDO $pdo, int $businessId, ?int $addressId = null): string
    {
        if ($addressId !== null) {
            $stmt = $pdo->prepare('SELECT state FROM business_addresses WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $addressId]);
            $state = $stmt->fetchColumn();
            if (is_string($state) && $state !== '') {
                return $state;
            }
        }

        $stmt = $pdo->prepare(
            'SELECT state FROM business_addresses WHERE business_id = :bid ORDER BY is_default DESC, id ASC LIMIT 1'
        );
        $stmt->execute([':bid' => $businessId]);
        $state = $stmt->fetchColumn();
        return is_string($state) && $state !== '' ? $state : 'Karnataka';
    }
}
