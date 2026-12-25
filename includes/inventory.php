<?php
// ============================================================
// includes/inventory.php — Inventory Reservations, Live Stock Sync & History
// Works uniformly across both MySQL and SQLite.
// ============================================================
declare(strict_types=1);

if (!function_exists('ensureInventoryReservationTables')) {
    function ensureInventoryReservationTables(PDO $pdo): void
    {
        static $ensured = [];
        $key = spl_object_id($pdo);
        if (isset($ensured[$key])) {
            return;
        }
        $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');

        $resDdl = $isSqlite
            ? "CREATE TABLE IF NOT EXISTS inventory_reservations (
                reservation_id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id     INTEGER NOT NULL,
                quantity       INTEGER NOT NULL,
                session_id     TEXT NOT NULL,
                expires_at     TEXT NOT NULL,
                created_at     TEXT NOT NULL DEFAULT (datetime('now'))
            )"
            : "CREATE TABLE IF NOT EXISTS inventory_reservations (
                reservation_id BIGINT AUTO_INCREMENT PRIMARY KEY,
                product_id     INT NOT NULL,
                quantity       INT NOT NULL,
                session_id     VARCHAR(128) NOT NULL,
                expires_at     DATETIME NOT NULL,
                created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_product (product_id),
                INDEX idx_session (session_id),
                INDEX idx_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $shDdl = $isSqlite
            ? "CREATE TABLE IF NOT EXISTS stock_history (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id   INTEGER NOT NULL,
                old_quantity INTEGER NOT NULL DEFAULT 0,
                new_quantity INTEGER NOT NULL DEFAULT 0,
                change_type  TEXT DEFAULT 'adjustment',
                note         TEXT,
                created_by   INTEGER,
                created_at   TEXT DEFAULT (datetime('now', 'localtime'))
            )"
            : "CREATE TABLE IF NOT EXISTS stock_history (
                id           BIGINT AUTO_INCREMENT PRIMARY KEY,
                product_id   INT NOT NULL,
                old_quantity INT NOT NULL DEFAULT 0,
                new_quantity INT NOT NULL DEFAULT 0,
                change_type  VARCHAR(50) DEFAULT 'adjustment',
                note         VARCHAR(255) DEFAULT NULL,
                created_by   INT DEFAULT NULL,
                created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $invDdl = $isSqlite
            ? "CREATE TABLE IF NOT EXISTS inventory (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL UNIQUE,
                quantity   INTEGER NOT NULL DEFAULT 10,
                updated_at TEXT DEFAULT (datetime('now', 'localtime'))
            )"
            : "CREATE TABLE IF NOT EXISTS inventory (
                id         INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL UNIQUE,
                quantity   INT NOT NULL DEFAULT 10,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $restoreDdl = $isSqlite
            ? "CREATE TABLE IF NOT EXISTS inventory_order_restores (
                order_id       INTEGER PRIMARY KEY,
                restored_count INTEGER NOT NULL DEFAULT 0,
                note           TEXT,
                restored_by    INTEGER,
                restored_at    TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
            )"
            : "CREATE TABLE IF NOT EXISTS inventory_order_restores (
                order_id       INT PRIMARY KEY,
                restored_count INT NOT NULL DEFAULT 0,
                note           VARCHAR(255) DEFAULT NULL,
                restored_by    INT DEFAULT NULL,
                restored_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        try {
            $pdo->exec($resDdl);
            $pdo->exec($shDdl);
            $pdo->exec($invDdl);
            $pdo->exec($restoreDdl);
            $ensured[$key] = true;
        } catch (Throwable $e) {
            error_log('ensureInventoryReservationTables error: ' . $e->getMessage());
        }
    }
}

if (!function_exists('ksrPurgeExpiredReservations')) {
    function ksrPurgeExpiredReservations(PDO $pdo): int
    {
        ensureInventoryReservationTables($pdo);
        $nowSql = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("DELETE FROM inventory_reservations WHERE expires_at <= ?");
        $stmt->execute([$nowSql]);
        return $stmt->rowCount();
    }
}

if (!function_exists('ksrGetReservedQuantity')) {
    /**
     * Sum active reservations held by OTHER sessions for a given product.
     */
    function ksrGetReservedQuantity(PDO $pdo, int $productId, string $excludeSessionId = ''): int
    {
        if ($productId <= 0) {
            return 0;
        }
        ensureInventoryReservationTables($pdo);
        $nowSql = date('Y-m-d H:i:s');
        if ($excludeSessionId !== '') {
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(quantity), 0)
                   FROM inventory_reservations
                  WHERE product_id = ? AND expires_at > ? AND session_id != ?"
            );
            $stmt->execute([$productId, $nowSql, $excludeSessionId]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(quantity), 0)
                   FROM inventory_reservations
                  WHERE product_id = ? AND expires_at > ?"
            );
            $stmt->execute([$productId, $nowSql]);
        }
        return max(0, (int)$stmt->fetchColumn());
    }
}

if (!function_exists('ksrReserveProductStock')) {
    function ksrReserveProductStock(PDO $pdo, int $productId, int $qty, string $sessionId, int $ttlSeconds = 600): void
    {
        if ($productId <= 0 || $qty <= 0 || $sessionId === '') {
            return;
        }
        ensureInventoryReservationTables($pdo);
        $expiresAt = date('Y-m-d H:i:s', time() + $ttlSeconds);
        $pdo->prepare("DELETE FROM inventory_reservations WHERE product_id = ? AND session_id = ?")
            ->execute([$productId, $sessionId]);
        $pdo->prepare(
            "INSERT INTO inventory_reservations (product_id, quantity, session_id, expires_at)
             VALUES (?, ?, ?, ?)"
        )->execute([$productId, $qty, $sessionId, $expiresAt]);
    }
}

if (!function_exists('ksrReleaseSessionReservations')) {
    function ksrReleaseSessionReservations(PDO $pdo, string $sessionId): void
    {
        if ($sessionId === '') {
            return;
        }
        ensureInventoryReservationTables($pdo);
        $pdo->prepare("DELETE FROM inventory_reservations WHERE session_id = ?")
            ->execute([$sessionId]);
    }
}

if (!function_exists('ksrRecordStockHistory')) {
    function ksrRecordStockHistory(
        PDO $pdo,
        int $productId,
        int $oldQty,
        int $newQty,
        string $changeType = 'order',
        string $note = '',
        ?int $createdBy = null
    ): void {
        if ($productId <= 0) {
            return;
        }
        ensureInventoryReservationTables($pdo);
        $stmt = $pdo->prepare(
            "INSERT INTO stock_history (product_id, old_quantity, new_quantity, change_type, note, created_by)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$productId, $oldQty, $newQty, $changeType, $note, $createdBy]);
    }
}

if (!function_exists('ksrSyncInventoryQuantityOnly')) {
    /**
     * Upsert inventory.quantity for a product without rewriting products.stock.
     */
    function ksrSyncInventoryQuantityOnly(PDO $pdo, int $productId, int $newStock): void
    {
        if ($productId <= 0) {
            return;
        }
        ensureInventoryReservationTables($pdo);
        $clamped = max(0, $newStock);
        $nowSql = date('Y-m-d H:i:s');

        try {
            $chk = $pdo->prepare("SELECT id FROM inventory WHERE product_id = ? LIMIT 1");
            $chk->execute([$productId]);
            $exists = $chk->fetchColumn();
            if ($exists !== false) {
                try {
                    $pdo->prepare("UPDATE inventory SET quantity = ?, updated_at = ? WHERE product_id = ?")
                        ->execute([$clamped, $nowSql, $productId]);
                } catch (Throwable $e) {
                    $pdo->prepare("UPDATE inventory SET quantity = ? WHERE product_id = ?")
                        ->execute([$clamped, $productId]);
                }
            } else {
                try {
                    $pdo->prepare("INSERT INTO inventory (product_id, quantity, updated_at) VALUES (?, ?, ?)")
                        ->execute([$productId, $clamped, $nowSql]);
                } catch (Throwable $e) {
                    $pdo->prepare("INSERT INTO inventory (product_id, quantity) VALUES (?, ?)")
                        ->execute([$productId, $clamped]);
                }
            }
        } catch (Throwable $e) {
            error_log('ksrSyncInventoryQuantityOnly error: ' . $e->getMessage());
        }
    }
}

if (!function_exists('ksrSyncInventoryTable')) {
    /**
     * Keep products.stock AND inventory.quantity in sync, inserting missing inventory row if absent.
     */
    function ksrSyncInventoryTable(PDO $pdo, int $productId, int $newStock): void
    {
        if ($productId <= 0) {
            return;
        }
        ensureInventoryReservationTables($pdo);
        $clamped = max(0, $newStock);
        try {
            $pdo->prepare("UPDATE products SET stock = ? WHERE id = ?")
                ->execute([$clamped, $productId]);
        } catch (Throwable $e) {
            error_log('ksrSyncInventoryTable products update error: ' . $e->getMessage());
        }
        ksrSyncInventoryQuantityOnly($pdo, $productId, $clamped);
    }
}

if (!function_exists('ksrCheckProductAvailability')) {
    /**
     * Check live availability of a canonical product, subtracting active reservations held by other sessions.
     *
     * @return array{
     *   available: bool,
     *   product_id: int,
     *   name: string,
     *   status: int,
     *   stock: int,
     *   inventory_quantity: ?int,
     *   reserved_by_others: int,
     *   available_stock: int,
     *   requested_qty: int,
     *   reason_code: string,
     *   reason: string
     * }
     */
    function ksrCheckProductAvailability(PDO $pdo, int $productId, int $qty, string $excludeSessionId = ''): array
    {
        $qty = max(0, $qty);
        if ($productId <= 0) {
            return [
                'available'          => false,
                'product_id'         => $productId,
                'name'               => '',
                'status'             => 0,
                'stock'              => 0,
                'inventory_quantity' => null,
                'reserved_by_others' => 0,
                'available_stock'    => 0,
                'requested_qty'      => $qty,
                'reason_code'        => 'not_found',
                'reason'             => 'Invalid product ID.',
            ];
        }

        ensureInventoryReservationTables($pdo);
        try {
            ksrPurgeExpiredReservations($pdo);
        } catch (Throwable $e) {
            // Non-fatal if caller is read-only
        }

        $stmt = $pdo->prepare("SELECT id, name, stock, status FROM products WHERE id = ? LIMIT 1");
        $stmt->execute([$productId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return [
                'available'          => false,
                'product_id'         => $productId,
                'name'               => '',
                'status'             => 0,
                'stock'              => 0,
                'inventory_quantity' => null,
                'reserved_by_others' => 0,
                'available_stock'    => 0,
                'requested_qty'      => $qty,
                'reason_code'        => 'not_found',
                'reason'             => 'Product is no longer listed.',
            ];
        }

        $name = (string)($row['name'] ?? 'Product');
        $status = (int)($row['status'] ?? 0);
        $stock = max(0, (int)($row['stock'] ?? 0));

        $invQty = null;
        try {
            $invStmt = $pdo->prepare("SELECT quantity FROM inventory WHERE product_id = ? LIMIT 1");
            $invStmt->execute([$productId]);
            $invVal = $invStmt->fetchColumn();
            if ($invVal !== false) {
                $invQty = max(0, (int)$invVal);
            }
        } catch (Throwable $e) {
        }

        if ($status !== 1) {
            return [
                'available'          => false,
                'product_id'         => $productId,
                'name'               => $name,
                'status'             => $status,
                'stock'              => $stock,
                'inventory_quantity' => $invQty,
                'reserved_by_others' => 0,
                'available_stock'    => 0,
                'requested_qty'      => $qty,
                'reason_code'        => 'disabled',
                'reason'             => $name . ' is temporarily disabled by the seller.',
            ];
        }

        $reservedByOthers = ksrGetReservedQuantity($pdo, $productId, $excludeSessionId);
        $availableStock = max(0, $stock - $reservedByOthers);

        if ($availableStock <= 0) {
            return [
                'available'          => false,
                'product_id'         => $productId,
                'name'               => $name,
                'status'             => $status,
                'stock'              => $stock,
                'inventory_quantity' => $invQty,
                'reserved_by_others' => $reservedByOthers,
                'available_stock'    => 0,
                'requested_qty'      => $qty,
                'reason_code'        => 'out_of_stock',
                'reason'             => $name . ' is currently out of stock.',
            ];
        }

        if ($qty > 0 && $availableStock < $qty) {
            return [
                'available'          => false,
                'product_id'         => $productId,
                'name'               => $name,
                'status'             => $status,
                'stock'              => $stock,
                'inventory_quantity' => $invQty,
                'reserved_by_others' => $reservedByOthers,
                'available_stock'    => $availableStock,
                'requested_qty'      => $qty,
                'reason_code'        => 'insufficient_stock',
                'reason'             => $name . ': only ' . $availableStock . ' left in stock (requested ' . $qty . ').',
            ];
        }

        return [
            'available'          => true,
            'product_id'         => $productId,
            'name'               => $name,
            'status'             => $status,
            'stock'              => $stock,
            'inventory_quantity' => $invQty,
            'reserved_by_others' => $reservedByOthers,
            'available_stock'    => $availableStock,
            'requested_qty'      => $qty,
            'reason_code'        => 'ok',
            'reason'             => 'Available',
        ];
    }
}

if (!function_exists('ksrAdjustProductStock')) {
    /**
     * Atomically adjust product stock (with status=1 & stock>=dec guard on decrement),
     * synchronize inventory.quantity, and record stock_history.
     */
    function ksrAdjustProductStock(
        PDO $pdo,
        int $productId,
        int $delta,
        string $changeType,
        string $note = '',
        ?int $actorId = null
    ): array {
        if ($productId <= 0) {
            return [
                'success'     => false,
                'product_id'  => $productId,
                'old_stock'   => 0,
                'new_stock'   => 0,
                'delta'       => $delta,
                'reason_code' => 'invalid_product',
                'error'       => 'Invalid product ID.',
            ];
        }

        ensureInventoryReservationTables($pdo);
        $isMysql = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite');
        $startedTx = false;

        try {
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $startedTx = true;
            }

            $lockSql = $isMysql
                ? "SELECT id, name, stock, status FROM products WHERE id = ? FOR UPDATE"
                : "SELECT id, name, stock, status FROM products WHERE id = ?";
            $stmt = $pdo->prepare($lockSql);
            $stmt->execute([$productId]);
            $prod = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$prod) {
                if ($startedTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'success'     => false,
                    'product_id'  => $productId,
                    'old_stock'   => 0,
                    'new_stock'   => 0,
                    'delta'       => $delta,
                    'reason_code' => 'not_found',
                    'error'       => 'Product not found.',
                ];
            }

            $oldStock = max(0, (int)($prod['stock'] ?? 0));
            $status = (int)($prod['status'] ?? 0);

            if ($delta === 0) {
                ksrSyncInventoryQuantityOnly($pdo, $productId, $oldStock);
                if ($startedTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return [
                    'success'     => true,
                    'product_id'  => $productId,
                    'old_stock'   => $oldStock,
                    'new_stock'   => $oldStock,
                    'delta'       => 0,
                    'reason_code' => 'ok',
                ];
            }

            if ($delta < 0) {
                $dec = abs($delta);
                if ($status !== 1) {
                    if ($startedTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'success'     => false,
                        'product_id'  => $productId,
                        'old_stock'   => $oldStock,
                        'new_stock'   => $oldStock,
                        'delta'       => $delta,
                        'reason_code' => 'disabled',
                        'error'       => (string)($prod['name'] ?? 'Product') . ' is disabled.',
                    ];
                }

                $upd = $pdo->prepare(
                    "UPDATE products SET stock = stock - ? WHERE id = ? AND status = 1 AND stock >= ?"
                );
                $upd->execute([$dec, $productId, $dec]);
                if ($upd->rowCount() !== 1) {
                    if ($startedTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'success'         => false,
                        'product_id'      => $productId,
                        'old_stock'       => $oldStock,
                        'new_stock'       => $oldStock,
                        'available_stock' => $oldStock,
                        'delta'           => $delta,
                        'reason_code'     => 'insufficient_stock',
                        'error'           => (string)($prod['name'] ?? 'Product') . ': insufficient stock (available ' . $oldStock . ').',
                    ];
                }
            } else {
                $inc = $delta;
                $upd = $pdo->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
                $upd->execute([$inc, $productId]);
            }

            $chk = $pdo->prepare("SELECT stock FROM products WHERE id = ? LIMIT 1");
            $chk->execute([$productId]);
            $newStock = max(0, (int)$chk->fetchColumn());

            ksrSyncInventoryQuantityOnly($pdo, $productId, $newStock);
            ksrRecordStockHistory($pdo, $productId, $oldStock, $newStock, $changeType, $note, $actorId);

            if ($startedTx && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return [
                'success'     => true,
                'product_id'  => $productId,
                'old_stock'   => $oldStock,
                'new_stock'   => $newStock,
                'delta'       => $delta,
                'reason_code' => 'ok',
            ];
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ksrAdjustProductStock error: ' . $e->getMessage());
            return [
                'success'     => false,
                'product_id'  => $productId,
                'old_stock'   => 0,
                'new_stock'   => 0,
                'delta'       => $delta,
                'reason_code' => 'db_error',
                'error'       => 'Stock update failed.',
            ];
        }
    }
}

if (!function_exists('ksrRestoreOrderStock')) {
    /**
     * Idempotently restore products.stock + inventory.quantity for order_items of a cancelled/failed order.
     * Returns number of order_items lines restored (0 if already restored or none eligible).
     */
    function ksrRestoreOrderStock(PDO $pdo, int $orderId, string $note = 'order_cancelled', ?int $actorId = null): int
    {
        if ($orderId <= 0) {
            return 0;
        }
        ensureInventoryReservationTables($pdo);
        $isSqlite = ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $startedTx = false;

        try {
            if (!$pdo->inTransaction()) {
                $pdo->beginTransaction();
                $startedTx = true;
            }

            // Atomic DB-level idempotency guard: only the first restore call for $orderId inserts a row.
            $insSql = $isSqlite
                ? "INSERT OR IGNORE INTO inventory_order_restores (order_id, restored_count, note, restored_by) VALUES (?, 0, ?, ?)"
                : "INSERT IGNORE INTO inventory_order_restores (order_id, restored_count, note, restored_by) VALUES (?, 0, ?, ?)";
            $ins = $pdo->prepare($insSql);
            $ins->execute([$orderId, $note, $actorId]);
            if ($ins->rowCount() !== 1) {
                if ($startedTx && $pdo->inTransaction()) {
                    $pdo->commit();
                }
                return 0;
            }

            $orderRef = '#' . $orderId;
            try {
                $ordStmt = $pdo->prepare("SELECT order_number FROM orders WHERE id = ? LIMIT 1");
                $ordStmt->execute([$orderId]);
                $ordNum = $ordStmt->fetchColumn();
                if (is_string($ordNum) && trim($ordNum) !== '') {
                    $orderRef = '#' . trim($ordNum);
                }
            } catch (Throwable $e) {
            }

            $itemStmt = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
            $itemStmt->execute([$orderId]);
            $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

            $restoredLines = 0;
            $historyNote = 'Order ' . $orderRef . ($note !== '' ? ' (' . $note . ')' : '');
            foreach ($items as $item) {
                $pid = (int)($item['product_id'] ?? 0);
                $qty = (int)($item['quantity'] ?? 0);
                if ($pid <= 0 || $qty <= 0) {
                    continue;
                }
                $adj = ksrAdjustProductStock($pdo, $pid, $qty, 'order_cancelled', $historyNote, $actorId);
                if (!empty($adj['success'])) {
                    $restoredLines++;
                }
            }

            $pdo->prepare("UPDATE inventory_order_restores SET restored_count = ? WHERE order_id = ?")
                ->execute([$restoredLines, $orderId]);

            if ($startedTx && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $restoredLines;
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ksrRestoreOrderStock error: ' . $e->getMessage());
            return 0;
        }
    }
}
