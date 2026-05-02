<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cart_totals.php';

/* -------------------------------
   SESSION (MANDATORY)
-------------------------------- */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

/* -------------------------------
   INIT CART
-------------------------------- */
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

/* -------------------------------
   INPUTS
-------------------------------- */
$action     = $_POST['action'] ?? '';
$variant_id = (int)($_POST['variant_id'] ?? 0);
$qty        = (int)($_POST['qty'] ?? 1);
$table_name = trim($_POST['table_name'] ?? '');
$item_key   = trim((string)($_POST['item_key'] ?? ''));
$force_replace = (int)($_POST['force_replace'] ?? 0) === 1;

if ($table_name !== '' && function_exists('mhnz_inventory_table_name_is_valid') && !mhnz_inventory_table_name_is_valid($table_name)) {
    $table_name = '';
}

if (!defined('MHNZ_CART_SHOP_LIMIT')) {
    define('MHNZ_CART_SHOP_LIMIT', 3);
}

/* -------------------------------
   CART COUNT HELPER
-------------------------------- */
function cartCount(): int {
    if (empty($_SESSION['cart'])) return 0;
    return count($_SESSION['cart']);
}

function cartResponsePayload(int $variantId = 0, string $tableName = '', string $itemKey = ''): array {
    $cart = $_SESSION['cart'] ?? [];
    $totals = mhnz_calculate_cart_totals($cart);

    $payload = [
        'count' => cartCount(),
        'summary' => [
            'item_count' => (int) ($totals['item_count'] ?? 0),
            'subtotal' => (float) ($totals['subtotal'] ?? 0),
            'total_mrp' => (float) ($totals['total_mrp'] ?? 0),
            'handling_fee_original' => (float) ($totals['handling_fee_original'] ?? 0),
            'handling_fee_payable' => (float) ($totals['handling_fee_payable'] ?? 0),
            'delivery_fee' => (float) ($totals['delivery_fee'] ?? 0),
            'grand_total' => (float) ($totals['grand_total'] ?? 0),
            'grand_mrp_total' => (float) ($totals['grand_mrp_total'] ?? 0),
        ],
    ];

    $resolvedItemKey = function_exists('mhnz_resolve_cart_item_key')
        ? mhnz_resolve_cart_item_key($cart, $variantId, $tableName, $itemKey)
        : null;

    if ($resolvedItemKey !== null && isset($cart[$resolvedItemKey])) {
        $item = $cart[$resolvedItemKey];
        $qty = max(1, (int) ($item['qty'] ?? 0));
        $price = (float) ($item['price'] ?? 0);
        $mrp = max((float) ($item['mrp'] ?? 0), $price);

        $payload['item'] = [
            'item_key' => $resolvedItemKey,
            'variant_id' => (int) ($item['variant_id'] ?? $variantId),
            'table_name' => (string) ($item['table_name'] ?? $tableName),
            'qty' => $qty,
            'price' => $price,
            'mrp' => $mrp,
            'line_total' => $price * $qty,
            'line_mrp_total' => $mrp * $qty,
        ];
    }

    return $payload;
}

function persistCartForLoggedInUser(PDO $pdo): void {
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0 || !function_exists('mhnz_save_user_cart')) {
        return;
    }

    mhnz_save_user_cart($pdo, $userId, $_SESSION['cart'] ?? []);
}

function cartNormalizeShopName(string $shopName): string {
    return strtolower(trim((string) preg_replace('/\s+/', ' ', $shopName)));
}

function cartFetchShopNameById(PDO $pdo, int $shopId): string {
    static $shopNameCache = [];

    if ($shopId <= 0) {
        return '';
    }

    if (array_key_exists($shopId, $shopNameCache)) {
        return $shopNameCache[$shopId];
    }

    $shopName = '';

    try {
        $stmt = $pdo->prepare("SELECT shop_name FROM shops WHERE id = ? LIMIT 1");
        $stmt->execute([$shopId]);
        $shopName = trim((string) ($stmt->fetchColumn() ?: ''));
    } catch (Throwable $e) {
        $shopName = '';
    }

    $shopNameCache[$shopId] = $shopName;
    return $shopName;
}

function cartResolveShopMeta(PDO $pdo, array $item, int $fallbackVariantId = 0, string $fallbackTableName = ''): array {
    $variantId = (int) ($item['variant_id'] ?? $fallbackVariantId);
    $tableName = trim((string) ($item['table_name'] ?? $fallbackTableName));
    $shopId = (int) ($item['shop_id'] ?? 0);
    $shopName = trim((string) ($item['shop_name'] ?? ''));

    if ($shopId > 0 && $shopName === '') {
        $shopName = cartFetchShopNameById($pdo, $shopId);
    }

    if (($shopId <= 0 || $shopName === '') && $variantId > 0 && $tableName !== '' && function_exists('mhnz_fetch_variant_inventory_snapshot')) {
        $snapshot = mhnz_fetch_variant_inventory_snapshot($pdo, $variantId, $tableName);
        if ($snapshot) {
            if ($shopId <= 0) {
                $shopId = (int) ($snapshot['shop_id'] ?? 0);
            }

            if ($shopName === '') {
                $shopName = trim((string) ($snapshot['shop_name'] ?? ''));
            }
        }
    }

    if ($shopId > 0 && $shopName === '') {
        $shopName = cartFetchShopNameById($pdo, $shopId);
    }

    $shopName = trim((string) preg_replace('/\s+/', ' ', $shopName));
    $normalizedShopName = cartNormalizeShopName($shopName);
    $shopKey = $normalizedShopName !== ''
        ? 'shop_name:' . $normalizedShopName
        : ($shopId > 0
            ? 'shop_id:' . $shopId
            : ($tableName !== '' ? 'table_name:' . strtolower($tableName) : ''));

    return [
        'id' => $shopId,
        'name' => $shopName !== '' ? $shopName : ($shopId > 0 ? ('Shop #' . $shopId) : ($tableName !== '' ? 'Selected Shop' : 'Shop')),
        'normalized_name' => $normalizedShopName,
        'key' => $shopKey,
    ];
}

function cartShopKey(PDO $pdo, array $item): string {
    return (string) (cartResolveShopMeta($pdo, $item)['key'] ?? '');
}

function cartDistinctShopsMap(PDO $pdo, array $cart): array {
    $shops = [];

    foreach ($cart as $key => $item) {
        if (!is_array($item)) {
            continue;
        }

        $variantId = (int) ($item['variant_id'] ?? $key);
        $tableName = trim((string) ($item['table_name'] ?? ''));
        $shopMeta = cartResolveShopMeta($pdo, $item, $variantId, $tableName);
        $shopKey = (string) ($shopMeta['key'] ?? '');
        if ($shopKey === '' || isset($shops[$shopKey])) {
            continue;
        }

        $shops[$shopKey] = [
            'id' => (int) ($shopMeta['id'] ?? 0),
            'name' => (string) ($shopMeta['name'] ?? 'Shop'),
        ];
    }

    return $shops;
}

function hydrateCartShopMeta(PDO $pdo): void {
    $cart = $_SESSION['cart'] ?? [];
    if ($cart === [] || !function_exists('mhnz_fetch_variant_inventory_snapshot')) {
        return;
    }

    $hasChanges = false;

    foreach ($cart as $key => $item) {
        if (!is_array($item)) {
            continue;
        }

        $variantId = (int) ($item['variant_id'] ?? $key);
        $itemTableName = trim((string) ($item['table_name'] ?? ''));

        if ($variantId <= 0 || $itemTableName === '') {
            continue;
        }

        $existingShopId = (int) ($item['shop_id'] ?? 0);
        $existingShopName = trim((string) ($item['shop_name'] ?? ''));
        $resolvedShopMeta = cartResolveShopMeta($pdo, $item, $variantId, $itemTableName);

        if ($existingShopId <= 0 && (int) ($resolvedShopMeta['id'] ?? 0) > 0) {
            $_SESSION['cart'][$key]['shop_id'] = (int) $resolvedShopMeta['id'];
            $hasChanges = true;
        }

        $resolvedShopName = trim((string) ($resolvedShopMeta['name'] ?? ''));
        if (
            $resolvedShopName !== ''
            && cartNormalizeShopName($existingShopName) !== cartNormalizeShopName($resolvedShopName)
        ) {
            $_SESSION['cart'][$key]['shop_name'] = $resolvedShopName;
            $hasChanges = true;
        }
    }

    if ($hasChanges) {
        persistCartForLoggedInUser($pdo);
    }
}

/* =========================================================
   ADD TO CART
========================================================= */
if ($action === 'add') {

    if ($variant_id <= 0 || $qty <= 0) {
        echo json_encode(['ok' => false, 'error' => 'Invalid request']);
        exit;
    }

    /* ---------------------------------------
       LOAD VARIANT FROM ANY TABLE
    --------------------------------------- */
    $variant = null;
    
    // If table_name is provided, query that table directly
    if (!empty($table_name)) {
        try {
            $columns = $pdo->query("SHOW COLUMNS FROM `$table_name`")->fetchAll(PDO::FETCH_COLUMN);
            $hasVariantName = in_array('variant_name', $columns, true);
            $hasProductName = in_array('product_name', $columns, true);
            $hasFinalPrice = in_array('final_selling_price', $columns, true);
            $hasSellingPrice = in_array('selling_price', $columns, true);
            $hasMrp = in_array('mrp', $columns, true);
            $hasQuantity = in_array('quantity', $columns, true);
            $hasIsSystem = in_array('is_system', $columns, true);
            $hasProductId = in_array('product_id', $columns, true);
            $hasProductMasterId = in_array('product_master_id', $columns, true);
            
            // Build query
            $nameExpr = $hasVariantName ? 'v.variant_name' : ($hasProductName ? 'v.product_name' : "'Unknown'");
            $priceExpr = $hasFinalPrice ? 'COALESCE(v.final_selling_price, ' . ($hasSellingPrice ? 'v.selling_price' : '0') . ')' : ($hasSellingPrice ? 'v.selling_price' : '0');
            $mrpExpr = $hasMrp ? 'COALESCE(v.mrp, ' . $priceExpr . ')' : $priceExpr;
            $qtyExpr = $hasQuantity ? 'v.quantity' : '9999';
            $sysExpr = $hasIsSystem ? 'v.is_system' : '0';
            
            // Check if products table exists for this variants table
            $productsTableName = preg_replace('/_variants$/', '_products', $table_name);
            $productsColumns = [];
            $productsTableExists = false;
            try {
                $check = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
                if ($check->rowCount() > 0) {
                    $productsTableExists = true;
                    $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
                }
            } catch (Exception $e) {
                $productsTableExists = false;
            }
            
            $productsHasName = in_array('name', $productsColumns, true) ? 'p.name' : 
                              (in_array('product_name', $productsColumns, true) ? 'p.product_name' : null);
            $productsHasMasterId = in_array('product_master_id', $productsColumns, true);
            $productsHasShopId = in_array('shop_id', $productsColumns, true);
            
            $productNameExpr = $productsHasName ? "COALESCE($productsHasName, $nameExpr)" : 
                              ($hasProductName ? "COALESCE(v.product_name, $nameExpr)" : $nameExpr);
            $shopIdExpr = ($productsTableExists && $productsHasShopId) ? 'p.shop_id' : '0';
            $shopNameExpr = ($productsTableExists && $productsHasShopId) ? "COALESCE(s.shop_name, '')" : "''";
            
            // Determine product_master join key
            $pmJoinKey = 'NULL';
            if ($productsTableExists && $productsHasMasterId) {
                $pmJoinKey = 'p.product_master_id';
            } elseif ($hasProductMasterId) {
                $pmJoinKey = 'v.product_master_id';
            }
            
            // Query the specific table
         $query = "
SELECT
    v.id AS variant_id,
    {$nameExpr} AS variant_name,
    {$priceExpr} AS selling_price,
    {$mrpExpr} AS mrp,
    {$qtyExpr} AS stock_qty,
    {$sysExpr} AS is_system,
    {$productNameExpr} AS product_name,
    pm.image_path,
    {$shopIdExpr} AS shop_id,
    {$shopNameExpr} AS shop_name,
    {$pmJoinKey} AS product_master_id
FROM `$table_name` v
" . ($productsTableExists && $hasProductId ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
" . ($productsTableExists && $productsHasShopId && $hasProductId ? "LEFT JOIN shops s ON s.id = p.shop_id" : "") . "
WHERE v.id = ?
LIMIT 1
";
            
            $stmt = $pdo->prepare($query);
            $stmt->execute([$variant_id]);
            $variant = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($variant) {
                $variant['table_name'] = $table_name;
            }
        } catch (Exception $e) {
            // If specific table query fails, fall back to searching all tables
            $variant = null;
        }
    }
    
    // If table_name not provided or query failed, search all tables (fallback)
    if (!$variant) {
        // Get all variants tables
        $tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
        $variantsTables = array_map(fn($row) => $row[0], $tablesResult);
        
        foreach ($variantsTables as $tableName) {
            try {
                $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
                $hasVariantName = in_array('variant_name', $columns, true);
                $hasProductName = in_array('product_name', $columns, true);
                $hasFinalPrice = in_array('final_selling_price', $columns, true);
                $hasSellingPrice = in_array('selling_price', $columns, true);
                $hasMrp = in_array('mrp', $columns, true);
                $hasQuantity = in_array('quantity', $columns, true);
                $hasIsSystem = in_array('is_system', $columns, true);
                $hasProductId = in_array('product_id', $columns, true);
                $hasProductMasterId = in_array('product_master_id', $columns, true);
                
                // Build query
                $nameExpr = $hasVariantName ? 'v.variant_name' : ($hasProductName ? 'v.product_name' : "'Unknown'");
                $priceExpr = $hasFinalPrice ? 'COALESCE(v.final_selling_price, ' . ($hasSellingPrice ? 'v.selling_price' : '0') . ')' : ($hasSellingPrice ? 'v.selling_price' : '0');
                $mrpExpr = $hasMrp ? 'COALESCE(v.mrp, ' . $priceExpr . ')' : $priceExpr;
                $qtyExpr = $hasQuantity ? 'v.quantity' : '9999';
                $sysExpr = $hasIsSystem ? 'v.is_system' : '0';
                
                // Check if products table exists for this variants table
                $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
                $productsColumns = [];
                $productsTableExists = false;
                try {
                    $check = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
                    if ($check->rowCount() > 0) {
                        $productsTableExists = true;
                        $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
                    }
                } catch (Exception $e) {
                    $productsTableExists = false;
                }
                
                $productsHasName = in_array('name', $productsColumns, true) ? 'p.name' : 
                                  (in_array('product_name', $productsColumns, true) ? 'p.product_name' : null);
                $productsHasMasterId = in_array('product_master_id', $productsColumns, true);
                $productsHasShopId = in_array('shop_id', $productsColumns, true);
                
                $productNameExpr = $productsHasName ? "COALESCE($productsHasName, $nameExpr)" : 
                                  ($hasProductName ? "COALESCE(v.product_name, $nameExpr)" : $nameExpr);
                $shopIdExpr = ($productsTableExists && $productsHasShopId) ? 'p.shop_id' : '0';
                $shopNameExpr = ($productsTableExists && $productsHasShopId) ? "COALESCE(s.shop_name, '')" : "''";
                
                // Determine product_master join key
                $pmJoinKey = 'NULL';
                if ($productsTableExists && $productsHasMasterId) {
                    $pmJoinKey = 'p.product_master_id';
                } elseif ($hasProductMasterId) {
                    $pmJoinKey = 'v.product_master_id';
                }
                
                // Try to find variant
                $query = "
                    SELECT
                        v.id AS variant_id,
                        {$nameExpr} AS variant_name,
                        {$priceExpr} AS selling_price,
                        {$mrpExpr} AS mrp,
                        {$qtyExpr} AS stock_qty,
                        {$sysExpr} AS is_system,
                        {$productNameExpr} AS product_name,
                        pm.image_path,
                        {$shopIdExpr} AS shop_id,
                        {$shopNameExpr} AS shop_name,
                        {$pmJoinKey} AS product_master_id
                    FROM `$tableName` v
                    " . ($productsTableExists && $hasProductId ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
                    LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
                    " . ($productsTableExists && $productsHasShopId && $hasProductId ? "LEFT JOIN shops s ON s.id = p.shop_id" : "") . "
                    WHERE v.id = ?
                    LIMIT 1
                ";
                
                $stmt = $pdo->prepare($query);
                $stmt->execute([$variant_id]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($result) {
                    $result['table_name'] = $tableName;
                    $variant = $result;
                    break; // Found it, stop searching
                }
            } catch (Exception $e) {
                continue; // Skip this table
            }
        }
    }

    if (!$variant) {
        echo json_encode(['ok' => false, 'error' => 'Variant not found']);
        exit;
    }

    $resolvedVariantShop = cartResolveShopMeta(
        $pdo,
        $variant,
        (int) ($variant['variant_id'] ?? $variant_id),
        trim((string) ($variant['table_name'] ?? $table_name))
    );
    $variant['shop_id'] = (int) ($resolvedVariantShop['id'] ?? 0);
    $variant['shop_name'] = trim((string) ($resolvedVariantShop['name'] ?? ''));

    hydrateCartShopMeta($pdo);

    $cartShopMap = cartDistinctShopsMap($pdo, $_SESSION['cart'] ?? []);
    $incomingShopKey = (string) ($resolvedVariantShop['key'] ?? '');
    $shopAlreadyInCart = $incomingShopKey !== '' && isset($cartShopMap[$incomingShopKey]);
    $cartWasReplaced = false;

    if (!$shopAlreadyInCart && $incomingShopKey !== '' && count($cartShopMap) >= MHNZ_CART_SHOP_LIMIT) {
        if (!$force_replace) {
            $cartShopNames = array_values(array_filter(array_map(static function (array $shop): string {
                return trim((string) ($shop['name'] ?? ''));
            }, array_values($cartShopMap))));

            $incomingShopName = $variant['shop_name'] !== '' ? $variant['shop_name'] : 'the selected shop';
            $message = 'You can add products from only ' . MHNZ_CART_SHOP_LIMIT . ' shops at a time. '
                . 'Replace your current cart with items from ' . $incomingShopName . '?';

            echo json_encode(array_merge([
                'ok' => false,
                'requires_replace' => true,
                'replace_reason' => 'shop_limit',
                'shop_limit' => MHNZ_CART_SHOP_LIMIT,
                'message' => $message,
                'incoming_shop' => [
                    'id' => $variant['shop_id'],
                    'name' => $incomingShopName,
                ],
                'cart_shops' => $cartShopNames,
            ], cartResponsePayload()));
            exit;
        }

        $_SESSION['cart'] = [];
        $cartWasReplaced = true;
    }

    /* ---------------------------------------
       STOCK CHECK
       (SYSTEM VARIANTS = unlimited)
    --------------------------------------- */
    $resolvedTableName = trim((string)($variant['table_name'] ?? $table_name));
    $cartItemKey = function_exists('mhnz_cart_item_key')
        ? mhnz_cart_item_key($variant_id, $resolvedTableName)
        : (string)$variant_id;
    $existingQty = $_SESSION['cart'][$cartItemKey]['qty'] ?? 0;
    $newQty = $existingQty + $qty;

  $maxLimit = 6;

if ($newQty > $maxLimit) {
    echo json_encode([
        'ok' => false,
        'error' => 'Maximum 6 items allowed for this product'
    ]);
    exit;
}

    /* ---------------------------------------
       ADD / UPDATE CART
    --------------------------------------- */
    $_SESSION['cart'][$cartItemKey] = [
        'variant_id'    => (int)$variant_id,
        'product_name'  => $variant['product_name'],
        'variant_name'  => $variant['variant_name'],
        'price'         => (float)$variant['selling_price'],
        'mrp'           => max((float)($variant['mrp'] ?? 0), (float)$variant['selling_price']),
        'qty'           => (int)$newQty,
        'shop_id'       => (int)($variant['shop_id'] ?? 0),
        'shop_name'     => $variant['shop_name'] ?? '',
        'is_system'     => (int)$variant['is_system'],
        'image_path'    => $variant['image_path'] ?? '',
        'product_master_id' => (int)$variant['product_master_id'],
        'table_name'    => $resolvedTableName
    ];

    persistCartForLoggedInUser($pdo);

    echo json_encode(array_merge([
        'ok' => true,
        'replaced_cart' => $cartWasReplaced,
    ], cartResponsePayload($variant_id, $resolvedTableName, $cartItemKey)));
    exit;
}

/* =========================================================
   UPDATE QUANTITY
========================================================= */
if ($action === 'update') {

    $resolvedItemKey = function_exists('mhnz_resolve_cart_item_key')
        ? mhnz_resolve_cart_item_key($_SESSION['cart'] ?? [], $variant_id, $table_name, $item_key)
        : null;

    if ($variant_id <= 0 || $resolvedItemKey === null || !isset($_SESSION['cart'][$resolvedItemKey])) {
        echo json_encode(['ok' => false, 'error' => 'Item not found']);
        exit;
    }
    $maxLimit = 6;

if ($qty > $maxLimit) {
    echo json_encode([
        'ok' => false,
        'error' => 'Maximum 6 items allowed'
    ]);
    exit;
}

    if ($qty <= 0) {
        unset($_SESSION['cart'][$resolvedItemKey]);
    } else {
        $_SESSION['cart'][$resolvedItemKey]['qty'] = (int)$qty;
    }

    persistCartForLoggedInUser($pdo);

    echo json_encode(array_merge([
        'ok' => true,
    ], cartResponsePayload($variant_id, $table_name, $resolvedItemKey)));
    exit;
}

/* =========================================================
   REMOVE ITEM
========================================================= */
if ($action === 'remove') {

    $resolvedItemKey = function_exists('mhnz_resolve_cart_item_key')
        ? mhnz_resolve_cart_item_key($_SESSION['cart'] ?? [], $variant_id, $table_name, $item_key)
        : null;

    if ($variant_id > 0 && $resolvedItemKey !== null && isset($_SESSION['cart'][$resolvedItemKey])) {
        unset($_SESSION['cart'][$resolvedItemKey]);
    }

    persistCartForLoggedInUser($pdo);

    echo json_encode(array_merge([
        'ok' => true,
        'removed' => true,
        'variant_id' => $variant_id,
        'item_key' => $resolvedItemKey,
    ], cartResponsePayload()));
    exit;
}

/* =========================================================
   INVALID ACTION
========================================================= */
echo json_encode([
    'ok'    => false,
    'error' => 'Invalid action'
]);
