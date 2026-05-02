<?php

if (!function_exists('mhnz_inventory_table_name_is_valid')) {
    function mhnz_inventory_table_name_is_valid(string $tableName): bool
    {
        return $tableName !== '' && (bool) preg_match('/^[A-Za-z0-9_]+$/', $tableName);
    }
}

if (!function_exists('mhnz_fetch_inventory_table_columns')) {
    function mhnz_fetch_inventory_table_columns(PDO $pdo, string $tableName): array
    {
        static $columnCache = [];

        if (!mhnz_inventory_table_name_is_valid($tableName)) {
            return [];
        }

        if (!array_key_exists($tableName, $columnCache)) {
            try {
                $columnCache[$tableName] = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
            } catch (Throwable $e) {
                $columnCache[$tableName] = [];
            }
        }

        return $columnCache[$tableName];
    }
}

if (!function_exists('mhnz_ensure_order_item_inventory_columns')) {
    function mhnz_ensure_order_item_inventory_columns(PDO $pdo): void
    {
        static $ensured = false;

        if ($ensured) {
            return;
        }

        $columns = $pdo->query("SHOW COLUMNS FROM `order_items`")->fetchAll(PDO::FETCH_COLUMN);

        if (!in_array('table_name', $columns, true)) {
            $pdo->exec("ALTER TABLE `order_items` ADD COLUMN `table_name` VARCHAR(255) NULL AFTER `shop_name`");
        }

        if (!in_array('inventory_deducted', $columns, true)) {
            $pdo->exec("ALTER TABLE `order_items` ADD COLUMN `inventory_deducted` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_cancelled`");
        }

        if (!in_array('inventory_restored', $columns, true)) {
            $pdo->exec("ALTER TABLE `order_items` ADD COLUMN `inventory_restored` TINYINT(1) NOT NULL DEFAULT 0 AFTER `inventory_deducted`");
        }

        $ensured = true;
    }
}

if (!function_exists('mhnz_fetch_variant_inventory_snapshot')) {
    function mhnz_fetch_variant_inventory_snapshot(PDO $pdo, int $variantId, string $tableName): ?array
    {
        if ($variantId <= 0 || !mhnz_inventory_table_name_is_valid($tableName)) {
            return null;
        }

        $variantColumns = mhnz_fetch_inventory_table_columns($pdo, $tableName);
        if ($variantColumns === []) {
            return null;
        }

        $hasQuantity = in_array('quantity', $variantColumns, true);
        $hasVariantName = in_array('variant_name', $variantColumns, true);
        $hasProductName = in_array('product_name', $variantColumns, true);
        $hasFinalPrice = in_array('final_selling_price', $variantColumns, true);
        $hasSellingPrice = in_array('selling_price', $variantColumns, true);
        $hasMrp = in_array('mrp', $variantColumns, true);
        $hasProductId = in_array('product_id', $variantColumns, true);
        $hasPurchasePrice = in_array('purchase_price', $variantColumns, true);

        $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
        $productsColumns = mhnz_fetch_inventory_table_columns($pdo, $productsTableName);
        $productsTableExists = $productsColumns !== [];
        $productsHasShopId = in_array('shop_id', $productsColumns, true);
        $productsHasName = in_array('name', $productsColumns, true);
        $productsHasProductName = in_array('product_name', $productsColumns, true);

        $joinProducts = $productsTableExists && $hasProductId;
        $variantNameExpr = $hasVariantName ? 'v.variant_name' : ($hasProductName ? 'v.product_name' : "''");
        $productNameExpr = $hasProductName ? 'v.product_name' : $variantNameExpr;

        if ($joinProducts && $productsHasName) {
            $productNameExpr = "COALESCE(NULLIF(TRIM(p.name), ''), {$productNameExpr})";
        } elseif ($joinProducts && $productsHasProductName) {
            $productNameExpr = "COALESCE(NULLIF(TRIM(p.product_name), ''), {$productNameExpr})";
        }

        if ($hasFinalPrice && $hasSellingPrice) {
            $priceExpr = 'COALESCE(v.final_selling_price, v.selling_price)';
        } elseif ($hasFinalPrice) {
            $priceExpr = 'v.final_selling_price';
        } elseif ($hasSellingPrice) {
            $priceExpr = 'v.selling_price';
        } else {
            $priceExpr = '0';
        }

        $mrpExpr = $hasMrp ? "COALESCE(v.mrp, {$priceExpr})" : $priceExpr;
        $quantityExpr = $hasQuantity ? 'v.quantity' : '0';
        $shopIdExpr = $joinProducts && $productsHasShopId ? 'p.shop_id' : 'NULL';
        $shopNameExpr = $joinProducts && $productsHasShopId ? "COALESCE(s.shop_name, '')" : "''";
        $purchasePriceExpr = $hasPurchasePrice ? 'COALESCE(v.purchase_price, 0)' : '0';

        $query = "
            SELECT
                v.id AS variant_id,
                {$quantityExpr} AS quantity,
                {$priceExpr} AS selling_price,
                {$mrpExpr} AS mrp,
                {$purchasePriceExpr} AS purchase_price,
                {$variantNameExpr} AS variant_name,
                {$productNameExpr} AS product_name,
                {$shopIdExpr} AS shop_id,
                {$shopNameExpr} AS shop_name
            FROM `$tableName` v
            " . ($joinProducts ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : '') . "
            " . ($joinProducts && $productsHasShopId ? "LEFT JOIN shops s ON s.id = p.shop_id" : '') . "
            WHERE v.id = ?
            LIMIT 1
        ";

        $stmt = $pdo->prepare($query);
        $stmt->execute([$variantId]);
        $snapshot = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$snapshot) {
            return null;
        }

        $snapshot['table_name'] = $tableName;
        $snapshot['shop_id'] = isset($snapshot['shop_id']) ? (int) $snapshot['shop_id'] : 0;
        $snapshot['quantity'] = isset($snapshot['quantity']) ? (float) $snapshot['quantity'] : 0.0;
        $snapshot['selling_price'] = isset($snapshot['selling_price']) ? (float) $snapshot['selling_price'] : 0.0;
        $snapshot['mrp'] = isset($snapshot['mrp']) ? (float) $snapshot['mrp'] : $snapshot['selling_price'];
        $snapshot['purchase_price'] = isset($snapshot['purchase_price']) ? (float) $snapshot['purchase_price'] : 0.0;

        return $snapshot;
    }
}

if (!function_exists('mhnz_build_order_item_payload')) {
    function mhnz_build_order_item_payload(PDO $pdo, array $cartItem): array
    {
        mhnz_ensure_order_item_inventory_columns($pdo);

        $variantId = (int) ($cartItem['variant_id'] ?? 0);
        $qty = max(1, (int) ($cartItem['qty'] ?? 0));
        $tableName = trim((string) ($cartItem['table_name'] ?? ''));

        if ($variantId <= 0 || !mhnz_inventory_table_name_is_valid($tableName)) {
            throw new RuntimeException('One of the cart items has invalid inventory mapping. Please remove it and add again.');
        }

        $snapshot = mhnz_fetch_variant_inventory_snapshot($pdo, $variantId, $tableName);
        if (!$snapshot) {
            throw new RuntimeException('One of the selected items is no longer available in inventory.');
        }

        $productName = trim((string) ($cartItem['product_name'] ?? $snapshot['product_name'] ?? ''));
        $variantName = trim((string) ($cartItem['variant_name'] ?? $snapshot['variant_name'] ?? ''));
        $shopName = trim((string) ($cartItem['shop_name'] ?? $snapshot['shop_name'] ?? ''));
        $price = (float) ($cartItem['price'] ?? $snapshot['selling_price'] ?? 0);
        $mrp = max((float) ($cartItem['mrp'] ?? $snapshot['mrp'] ?? $price), $price);
        $purchasePrice = (float) ($snapshot['purchase_price'] ?? 0);

        return [
            'variant_id' => $variantId,
            'shop_id' => (int) ($snapshot['shop_id'] ?? 0),
            'shop_name' => $shopName,
            'table_name' => $tableName,
            'product_name' => $productName,
            'variant_name' => $variantName,
            'price' => $price,
            'mrp' => $mrp,
            'purchase_price' => $purchasePrice,
            'qty' => $qty,
            'total_amount' => $price * $qty,
        ];
    }
}

if (!function_exists('mhnz_inventory_order_item_label')) {
    function mhnz_inventory_order_item_label(array $item): string
    {
        $productName = trim((string) ($item['product_name'] ?? 'Product'));
        $variantName = trim((string) ($item['variant_name'] ?? ''));

        if ($variantName !== '' && strtoupper($variantName) !== 'SYSTEM') {
            return $productName . ' (' . $variantName . ')';
        }

        return $productName;
    }
}

if (!function_exists('mhnz_validate_and_clean_cart')) {
    function mhnz_validate_and_clean_cart(PDO $pdo, array &$cart): array
    {
        $removedItems = [];
        $validCart = [];

        foreach ($cart as $index => $item) {
            $variantId = (int) ($item['variant_id'] ?? 0);
            $tableName = trim((string) ($item['table_name'] ?? ''));

            if ($variantId <= 0 || !mhnz_inventory_table_name_is_valid($tableName)) {
                $removedItems[] = mhnz_inventory_order_item_label($item);
                continue;
            }

            $snapshot = mhnz_fetch_variant_inventory_snapshot($pdo, $variantId, $tableName);
            if (!$snapshot) {
                $removedItems[] = mhnz_inventory_order_item_label($item);
                continue;
            }

            $validCart[] = $item;
        }

        $cart = $validCart;
        return $removedItems;
    }
}

if (!function_exists('mhnz_deduct_order_inventory')) {
    function mhnz_deduct_order_inventory(PDO $pdo, int $orderId): void
    {
        mhnz_ensure_order_item_inventory_columns($pdo);

        if ($orderId <= 0) {
            return;
        }

        $stmt = $pdo->prepare("
            SELECT *
            FROM order_items
            WHERE order_id = ?
            ORDER BY id ASC
        ");
        $stmt->execute([$orderId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$items) {
            return;
        }

        $markDeductedStmt = $pdo->prepare("
            UPDATE order_items
            SET inventory_deducted = 1,
                inventory_restored = 0
            WHERE id = ?
        ");

        foreach ($items as $item) {
            if ((int) ($item['is_cancelled'] ?? 0) === 1 || (int) ($item['inventory_deducted'] ?? 0) === 1) {
                continue;
            }

            $variantId = (int) ($item['variant_id'] ?? 0);
            $qty = max(1, (int) ($item['qty'] ?? 0));
            $tableName = trim((string) ($item['table_name'] ?? ''));

            if ($variantId <= 0 || !mhnz_inventory_table_name_is_valid($tableName)) {
                throw new RuntimeException(mhnz_inventory_order_item_label($item) . ' is missing inventory mapping.');
            }

            $columns = mhnz_fetch_inventory_table_columns($pdo, $tableName);
            if (!in_array('quantity', $columns, true)) {
                throw new RuntimeException(mhnz_inventory_order_item_label($item) . ' cannot be synced because the inventory table has no quantity column.');
            }

            $deductStmt = $pdo->prepare("
                UPDATE `$tableName`
                SET quantity = quantity - ?
                WHERE id = ?
                  AND quantity >= ?
            ");
            $deductStmt->execute([$qty, $variantId, $qty]);

            if ($deductStmt->rowCount() < 1) {
                $stockStmt = $pdo->prepare("SELECT quantity FROM `$tableName` WHERE id = ? LIMIT 1");
                $stockStmt->execute([$variantId]);
                $availableQty = (float) ($stockStmt->fetchColumn() ?: 0);

                throw new RuntimeException(
                    mhnz_inventory_order_item_label($item) . ' has only ' . rtrim(rtrim(number_format($availableQty, 2, '.', ''), '0'), '.') . ' item(s) left in stock.'
                );
            }

            $markDeductedStmt->execute([(int) $item['id']]);
        }
    }
}

if (!function_exists('mhnz_restore_order_item_inventory')) {
    function mhnz_restore_order_item_inventory(PDO $pdo, int $orderItemId): void
    {
        mhnz_ensure_order_item_inventory_columns($pdo);

        if ($orderItemId <= 0) {
            return;
        }

        $stmt = $pdo->prepare("
            SELECT *
            FROM order_items
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$orderItemId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$item || (int) ($item['inventory_deducted'] ?? 0) !== 1 || (int) ($item['inventory_restored'] ?? 0) === 1) {
            return;
        }

        $variantId = (int) ($item['variant_id'] ?? 0);
        $qty = max(1, (int) ($item['qty'] ?? 0));
        $tableName = trim((string) ($item['table_name'] ?? ''));

        if ($variantId <= 0 || !mhnz_inventory_table_name_is_valid($tableName)) {
            throw new RuntimeException(mhnz_inventory_order_item_label($item) . ' cannot be restored because its inventory mapping is missing.');
        }

        $columns = mhnz_fetch_inventory_table_columns($pdo, $tableName);
        if (!in_array('quantity', $columns, true)) {
            throw new RuntimeException(mhnz_inventory_order_item_label($item) . ' cannot be restored because the inventory table has no quantity column.');
        }

        $restoreStmt = $pdo->prepare("
            UPDATE `$tableName`
            SET quantity = COALESCE(quantity, 0) + ?
            WHERE id = ?
        ");
        $restoreStmt->execute([$qty, $variantId]);

        if ($restoreStmt->rowCount() < 1) {
            throw new RuntimeException(mhnz_inventory_order_item_label($item) . ' could not be restored in inventory.');
        }

        $pdo->prepare("
            UPDATE order_items
            SET inventory_restored = 1
            WHERE id = ?
        ")->execute([$orderItemId]);
    }
}

if (!function_exists('mhnz_restore_order_inventory')) {
    function mhnz_restore_order_inventory(PDO $pdo, int $orderId): void
    {
        mhnz_ensure_order_item_inventory_columns($pdo);

        if ($orderId <= 0) {
            return;
        }

        $stmt = $pdo->prepare("
            SELECT id
            FROM order_items
            WHERE order_id = ?
              AND COALESCE(inventory_deducted, 0) = 1
              AND COALESCE(inventory_restored, 0) = 0
            ORDER BY id ASC
        ");
        $stmt->execute([$orderId]);
        $itemIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($itemIds as $itemId) {
            mhnz_restore_order_item_inventory($pdo, (int) $itemId);
        }
    }
}
