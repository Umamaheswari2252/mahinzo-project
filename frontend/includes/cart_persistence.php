<?php

if (!defined('MHNZ_CART_ITEM_LIMIT')) {
    define('MHNZ_CART_ITEM_LIMIT', 6);
}

if (!function_exists('mhnz_user_cart_table_name')) {
    function mhnz_user_cart_table_name(): string
    {
        return 'user_cart_items';
    }

    function mhnz_normalize_cart_table_name(string $tableName): string
    {
        $normalized = strtolower(trim($tableName));

        if (
            $normalized !== ''
            && function_exists('mhnz_inventory_table_name_is_valid')
            && !mhnz_inventory_table_name_is_valid($normalized)
        ) {
            return '';
        }

        return $normalized;
    }

    function mhnz_cart_item_key(int $variantId, string $tableName = ''): string
    {
        $variantId = (int) $variantId;
        if ($variantId <= 0) {
            return '';
        }

        $normalizedTableName = mhnz_normalize_cart_table_name($tableName);
        return $normalizedTableName !== ''
            ? $normalizedTableName . ':' . $variantId
            : (string) $variantId;
    }

    function mhnz_resolve_cart_item_key(array $cart, int $variantId = 0, string $tableName = '', string $itemKey = ''): ?string
    {
        $itemKey = trim($itemKey);
        if ($itemKey !== '' && isset($cart[$itemKey])) {
            return $itemKey;
        }

        $exactKey = mhnz_cart_item_key($variantId, $tableName);
        if ($exactKey !== '' && isset($cart[$exactKey])) {
            return $exactKey;
        }

        if ($variantId <= 0) {
            return null;
        }

        $normalizedTableName = mhnz_normalize_cart_table_name($tableName);
        $matchedKey = null;

        foreach ($cart as $candidateKey => $item) {
            if (!is_array($item)) {
                continue;
            }

            if ((int) ($item['variant_id'] ?? 0) !== $variantId) {
                continue;
            }

            $candidateTableName = mhnz_normalize_cart_table_name((string) ($item['table_name'] ?? ''));
            if ($normalizedTableName !== '' && $candidateTableName !== $normalizedTableName) {
                continue;
            }

            if ($matchedKey !== null && $matchedKey !== (string) $candidateKey) {
                return null;
            }

            $matchedKey = (string) $candidateKey;
        }

        return $matchedKey;
    }

    function mhnz_cart_item_dom_id(string $itemKey): string
    {
        $domId = strtolower(trim($itemKey));
        $domId = preg_replace('/[^a-z0-9_-]+/', '-', $domId);
        $domId = trim((string) $domId, '-');

        return $domId !== '' ? $domId : 'cart-item';
    }

    function mhnz_mark_cart_synced_for_user(int $userId): void
    {
        if ($userId > 0) {
            $_SESSION['cart_synced_user_id'] = $userId;
            return;
        }

        unset($_SESSION['cart_synced_user_id']);
    }

    function mhnz_normalize_cart_item(array $item, int $fallbackVariantId = 0): ?array
    {
        $variantId = (int)($item['variant_id'] ?? $fallbackVariantId);
        $qty = (int)($item['qty'] ?? 0);
        $tableName = mhnz_normalize_cart_table_name((string)($item['table_name'] ?? ''));

        if ($variantId <= 0 || $qty <= 0) {
            return null;
        }

        return [
            'variant_id' => $variantId,
            'product_name' => trim((string)($item['product_name'] ?? '')),
            'variant_name' => trim((string)($item['variant_name'] ?? '')),
            'price' => (float)($item['price'] ?? 0),
            'mrp' => max((float)($item['mrp'] ?? 0), (float)($item['price'] ?? 0)),
            'qty' => min(MHNZ_CART_ITEM_LIMIT, max(1, $qty)),
            'shop_id' => (int)($item['shop_id'] ?? 0),
            'shop_name' => trim((string)($item['shop_name'] ?? '')),
            'is_system' => (int)($item['is_system'] ?? 0),
            'image_path' => trim((string)($item['image_path'] ?? '')),
            'product_master_id' => (int)($item['product_master_id'] ?? 0),
            'table_name' => $tableName,
        ];
    }

    function mhnz_merge_cart_items(array $existingItem, array $incomingItem): array
    {
        $mergedItem = $existingItem;

        foreach (['product_name', 'variant_name', 'shop_name', 'image_path', 'table_name'] as $field) {
            if (!empty($incomingItem[$field])) {
                $mergedItem[$field] = $incomingItem[$field];
            }
        }

        if (
            array_key_exists('price', $incomingItem)
            && (
                (float)($incomingItem['price'] ?? 0) > 0
                || (float)($mergedItem['price'] ?? 0) <= 0
            )
        ) {
            $mergedItem['price'] = (float)$incomingItem['price'];
        }

        $mergedItem['mrp'] = max(
            (float)($mergedItem['mrp'] ?? 0),
            (float)($incomingItem['mrp'] ?? 0),
            (float)($mergedItem['price'] ?? 0)
        );

        if (array_key_exists('is_system', $incomingItem)) {
            $mergedItem['is_system'] = (int)$incomingItem['is_system'];
        }

        if ((int)($incomingItem['shop_id'] ?? 0) > 0) {
            $mergedItem['shop_id'] = (int)$incomingItem['shop_id'];
        }

        if ((int)($incomingItem['product_master_id'] ?? 0) > 0) {
            $mergedItem['product_master_id'] = (int)$incomingItem['product_master_id'];
        }

        $mergedItem['qty'] = min(
            MHNZ_CART_ITEM_LIMIT,
            max(1, (int)($existingItem['qty'] ?? 0)) + max(1, (int)($incomingItem['qty'] ?? 0))
        );

        return $mergedItem;
    }

    function mhnz_normalize_cart(array $cart): array
    {
        $normalized = [];

        foreach ($cart as $key => $item) {
            if (!is_array($item)) {
                continue;
            }

            $normalizedItem = mhnz_normalize_cart_item($item, (int)$key);
            if ($normalizedItem === null) {
                continue;
            }

            $itemKey = mhnz_cart_item_key(
                (int)$normalizedItem['variant_id'],
                (string)($normalizedItem['table_name'] ?? '')
            );

            if ($itemKey === '') {
                continue;
            }

            if (isset($normalized[$itemKey])) {
                $normalized[$itemKey] = mhnz_normalize_cart_item(
                    mhnz_merge_cart_items($normalized[$itemKey], $normalizedItem),
                    (int)$normalizedItem['variant_id']
                ) ?? $normalized[$itemKey];
                continue;
            }

            $normalized[$itemKey] = $normalizedItem;
        }

        return $normalized;
    }

    function mhnz_ensure_user_cart_table(PDO $pdo): void
    {
        static $tableEnsured = false;

        if ($tableEnsured) {
            return;
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `" . mhnz_user_cart_table_name() . "` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_id` int(11) NOT NULL,
                `item_key` varchar(255) NOT NULL DEFAULT '',
                `variant_id` int(11) NOT NULL,
                `qty` int(11) NOT NULL DEFAULT 1,
                `item_payload` longtext DEFAULT NULL,
                `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
                `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `unique_user_item_key` (`user_id`, `item_key`),
                KEY `idx_user_id` (`user_id`),
                KEY `idx_variant_id` (`variant_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        $columns = $pdo->query("SHOW COLUMNS FROM `" . mhnz_user_cart_table_name() . "`")
            ->fetchAll(PDO::FETCH_ASSOC);
        $columnNames = array_map(static fn($column) => (string)($column['Field'] ?? ''), $columns);

        if (!in_array('item_key', $columnNames, true)) {
            $pdo->exec("
                ALTER TABLE `" . mhnz_user_cart_table_name() . "`
                ADD COLUMN `item_key` VARCHAR(255) NOT NULL DEFAULT '' AFTER `user_id`
            ");
        }

        $rows = $pdo->query("
            SELECT id, variant_id, item_key, qty, item_payload
            FROM `" . mhnz_user_cart_table_name() . "`
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        if ($rows !== []) {
            $updateItemKeyStmt = $pdo->prepare("
                UPDATE `" . mhnz_user_cart_table_name() . "`
                SET item_key = ?
                WHERE id = ?
            ");

            foreach ($rows as $row) {
                $payload = [];

                if (!empty($row['item_payload'])) {
                    $decoded = json_decode((string)$row['item_payload'], true);
                    if (is_array($decoded)) {
                        $payload = $decoded;
                    }
                }

                $payload['variant_id'] = (int)($row['variant_id'] ?? 0);
                $payload['qty'] = (int)($row['qty'] ?? 0);

                $normalizedItem = mhnz_normalize_cart_item($payload, (int)($row['variant_id'] ?? 0));
                if ($normalizedItem === null) {
                    continue;
                }

                $expectedItemKey = mhnz_cart_item_key(
                    (int)$normalizedItem['variant_id'],
                    (string)($normalizedItem['table_name'] ?? '')
                );

                if ($expectedItemKey === '') {
                    continue;
                }

                if ((string)($row['item_key'] ?? '') !== $expectedItemKey) {
                    $updateItemKeyStmt->execute([$expectedItemKey, (int)$row['id']]);
                }
            }
        }

        $indexes = $pdo->query("SHOW INDEX FROM `" . mhnz_user_cart_table_name() . "`")
            ->fetchAll(PDO::FETCH_ASSOC);
        $indexNames = array_values(array_unique(array_map(
            static fn($index) => (string)($index['Key_name'] ?? ''),
            $indexes
        )));

        if (in_array('unique_user_variant', $indexNames, true)) {
            $pdo->exec("
                ALTER TABLE `" . mhnz_user_cart_table_name() . "`
                DROP INDEX `unique_user_variant`
            ");
        }

        $indexes = $pdo->query("SHOW INDEX FROM `" . mhnz_user_cart_table_name() . "`")
            ->fetchAll(PDO::FETCH_ASSOC);
        $indexNames = array_values(array_unique(array_map(
            static fn($index) => (string)($index['Key_name'] ?? ''),
            $indexes
        )));

        if (!in_array('unique_user_item_key', $indexNames, true)) {
            $pdo->exec("
                ALTER TABLE `" . mhnz_user_cart_table_name() . "`
                ADD UNIQUE INDEX `unique_user_item_key` (`user_id`, `item_key`)
            ");
        }

        if (!in_array('idx_variant_id', $indexNames, true)) {
            $pdo->exec("
                ALTER TABLE `" . mhnz_user_cart_table_name() . "`
                ADD INDEX `idx_variant_id` (`variant_id`)
            ");
        }

        $tableEnsured = true;
    }

    function mhnz_load_user_cart(PDO $pdo, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        mhnz_ensure_user_cart_table($pdo);

        $stmt = $pdo->prepare("
            SELECT item_key, variant_id, qty, item_payload
            FROM `" . mhnz_user_cart_table_name() . "`
            WHERE user_id = ?
            ORDER BY updated_at DESC, id DESC
        ");
        $stmt->execute([$userId]);

        $cart = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $payload = [];

            if (!empty($row['item_payload'])) {
                $decoded = json_decode((string)$row['item_payload'], true);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }

            $payload['variant_id'] = (int)$row['variant_id'];
            $payload['qty'] = (int)$row['qty'];

            $normalizedItem = mhnz_normalize_cart_item($payload, (int)$row['variant_id']);
            if ($normalizedItem === null) {
                continue;
            }

            $cartKey = trim((string)($row['item_key'] ?? ''));
            if ($cartKey === '') {
                $cartKey = mhnz_cart_item_key(
                    (int)$normalizedItem['variant_id'],
                    (string)($normalizedItem['table_name'] ?? '')
                );
            }

            if ($cartKey === '') {
                continue;
            }

            $cart[$cartKey] = $normalizedItem;
        }

        return $cart;
    }

    function mhnz_merge_carts(array $persistedCart, array $sessionCart): array
    {
        $merged = mhnz_normalize_cart($persistedCart);

        foreach (mhnz_normalize_cart($sessionCart) as $key => $sessionItem) {
            if (!isset($merged[$key])) {
                $merged[$key] = $sessionItem;
                continue;
            }

            $existingItem = $merged[$key];
            $normalizedMergedItem = mhnz_normalize_cart_item(
                mhnz_merge_cart_items($existingItem, $sessionItem),
                (int)($existingItem['variant_id'] ?? 0)
            );
            if ($normalizedMergedItem !== null) {
                $merged[$key] = $normalizedMergedItem;
            }
        }

        return $merged;
    }

    function mhnz_save_user_cart(PDO $pdo, int $userId, array $cart): void
    {
        if ($userId <= 0) {
            return;
        }

        mhnz_ensure_user_cart_table($pdo);

        $normalizedCart = mhnz_normalize_cart($cart);
        $deleteStmt = $pdo->prepare("DELETE FROM `" . mhnz_user_cart_table_name() . "` WHERE user_id = ?");
        $deleteStmt->execute([$userId]);

        if ($normalizedCart !== []) {
            $insertStmt = $pdo->prepare("
                INSERT INTO `" . mhnz_user_cart_table_name() . "` (user_id, item_key, variant_id, qty, item_payload)
                VALUES (?, ?, ?, ?, ?)
            ");

            foreach ($normalizedCart as $itemKey => $item) {
                $payload = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($payload === false) {
                    $payload = '{}';
                }

                $insertStmt->execute([
                    $userId,
                    (string)$itemKey,
                    (int)$item['variant_id'],
                    (int)$item['qty'],
                    $payload,
                ]);
            }
        }

        $_SESSION['cart'] = $normalizedCart;
        mhnz_mark_cart_synced_for_user($userId);
    }

    function mhnz_clear_user_cart(PDO $pdo, int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        mhnz_ensure_user_cart_table($pdo);

        $stmt = $pdo->prepare("DELETE FROM `" . mhnz_user_cart_table_name() . "` WHERE user_id = ?");
        $stmt->execute([$userId]);

        if ((int)($_SESSION['user_id'] ?? 0) === $userId) {
            $_SESSION['cart'] = [];
            mhnz_mark_cart_synced_for_user($userId);
        }
    }

    function mhnz_sync_session_cart_for_user(PDO $pdo, int $userId): array
    {
        if ($userId <= 0) {
            $_SESSION['cart'] = mhnz_normalize_cart($_SESSION['cart'] ?? []);
            mhnz_mark_cart_synced_for_user(0);
            return $_SESSION['cart'];
        }

        $persistedCart = mhnz_load_user_cart($pdo, $userId);
        $sessionCart = mhnz_normalize_cart($_SESSION['cart'] ?? []);

        if ($persistedCart === []) {
            $mergedCart = $sessionCart;
        } elseif ($sessionCart === []) {
            $mergedCart = $persistedCart;
        } else {
            $mergedCart = mhnz_merge_carts($persistedCart, $sessionCart);
        }

        mhnz_save_user_cart($pdo, $userId, $mergedCart);
        return $_SESSION['cart'];
    }

    function mhnz_bootstrap_logged_in_cart(PDO $pdo): void
    {
        $userId = (int)($_SESSION['user_id'] ?? 0);

        if ($userId <= 0) {
            $_SESSION['cart'] = mhnz_normalize_cart($_SESSION['cart'] ?? []);
            mhnz_mark_cart_synced_for_user(0);
            return;
        }

        $syncedUserId = (int)($_SESSION['cart_synced_user_id'] ?? 0);
        if ($syncedUserId === $userId) {
            $_SESSION['cart'] = mhnz_normalize_cart($_SESSION['cart'] ?? []);
            return;
        }

        mhnz_sync_session_cart_for_user($pdo, $userId);
    }
}
