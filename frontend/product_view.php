<?php
require_once __DIR__ . '/includes/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/header.php';

/* ================= VALIDATE PRODUCT ================= */
$pid = (int)($_GET['pid'] ?? 0);
$pmid = (int)($_GET['pmid'] ?? 0);
$useMaster = $pmid > 0;

if ($pid <= 0 && !$useMaster) {
    echo "<p>Invalid product.</p>";
    require_once __DIR__ . '/includes/footer.php';
    exit;
}


/* ================= LOAD PRODUCT ================= */
if ($useMaster) {
    $stmt = $pdo->prepare("
        SELECT 
            id,
            display_name AS name,
            image_path,
            description,
            tamil_name,
            is_prebooking
        FROM product_master
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$pmid]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("
        SELECT 
            p.id,
            p.name,
            p.product_master_id,
            p.sub_category_id,
            c.name AS category_name,
            pm.image_path,
            pm.description,
            pm.tamil_name,
            pm.is_prebooking
        FROM products p
        LEFT JOIN categories c ON c.id = p.sub_category_id
        LEFT JOIN product_master pm ON pm.id = p.product_master_id
        WHERE p.id = ?
        LIMIT 1
    ");
    $stmt->execute([$pid]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$product) {
    echo "<p>Product not found.</p>";
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$productMasterId = $useMaster ? (int)$product['id'] : (int)($product['product_master_id'] ?? 0);

/* ================= FIND PRODUCT CATEGORY/TABLE ================= */
$currentProductTable = null;
$currentSubCategoryName = null;

if ($useMaster) {
    // Find which table this master product belongs to
    $tablesCheck = $pdo->query("SHOW TABLES LIKE '%_products'")->fetchAll(PDO::FETCH_NUM);
    foreach ($tablesCheck as $row) {
        $tableName = $row[0];
        try {
            $stmt = $pdo->prepare("SELECT id, sub_category_name FROM `$tableName` WHERE product_master_id = ? LIMIT 1");
            $stmt->execute([$pmid]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($result) {
                $currentProductTable = $tableName;
                $currentSubCategoryName = $result['sub_category_name'] ?? null;
                break;
            }
        } catch (Exception $e) {
            continue;
        }
    }
} else {
    // For regular products, get sub_category_name from the loaded product
    // We need to reload it from dynamic tables since regular products table doesn't exist
    $tablesCheck = $pdo->query("SHOW TABLES LIKE '%_products'")->fetchAll(PDO::FETCH_NUM);
    foreach ($tablesCheck as $row) {
        $tableName = $row[0];
        try {
            $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('product_master_id', $columns)) continue;
            
            $stmt = $pdo->prepare("SELECT id, sub_category_name FROM `$tableName` WHERE product_master_id = ? LIMIT 1");
            $stmt->execute([$productMasterId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($result) {
                $currentProductTable = $tableName;
                $currentSubCategoryName = $result['sub_category_name'] ?? null;
                break;
            }
        } catch (Exception $e) {
            continue;
        }
    }
}

/* ================= RECENTLY VIEWED ================= */
$_SESSION['recently_viewed'] = $_SESSION['recently_viewed'] ?? [];
$viewedKey = $productMasterId > 0 ? 'pm_' . $productMasterId : ($useMaster ? 'pm_' . $pmid : 'p_' . $pid);
$_SESSION['recently_viewed'] = array_diff($_SESSION['recently_viewed'], [$viewedKey]);
array_unshift($_SESSION['recently_viewed'], $viewedKey);
$_SESSION['recently_viewed'] = array_slice($_SESSION['recently_viewed'], 0, 8);

/* ================= LOAD VARIANTS ================= */
$variants = [];

if ($useMaster) {
    $tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")
        ->fetchAll(PDO::FETCH_NUM);
    $variantsTables = array_map(fn($row) => $row[0], $tablesResult);

    foreach ($variantsTables as $tableName) {
        try {
            $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
            $hasProductMasterId = in_array('product_master_id', $columns, true);
            $hasVariantName = in_array('variant_name', $columns, true);
            $hasFinalPrice = in_array('final_selling_price', $columns, true);
            $hasSellingPrice = in_array('selling_price', $columns, true);
            $hasMrp = in_array('mrp', $columns, true);
            $hasQuantity = in_array('quantity', $columns, true);
            $hasIsDeleted = in_array('is_deleted', $columns, true);

            $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
            $productsTableExists = false;
            $productsColumns = [];
            try {
                $check = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
                if ($check->rowCount() > 0) {
                    $productsTableExists = true;
                    $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
                }
            } catch (Exception $e) {
                $productsTableExists = false;
            }

            $productsHasMasterId = in_array('product_master_id', $productsColumns, true);

            $nameExpr = $hasVariantName ? 'v.variant_name' : 'NULL';
            $priceExpr = $hasFinalPrice ? 'v.final_selling_price' : ($hasSellingPrice ? 'v.selling_price' : 'NULL');
            $mrpExpr = $hasMrp ? 'v.mrp' : 'NULL';

            $whereParts = [];
            if ($hasQuantity) {
                $whereParts[] = 'v.quantity > 0';
            }
            if ($hasIsDeleted) {
                $whereParts[] = '(v.is_deleted = 0 OR v.is_deleted IS NULL)';
            }

            if ($productsTableExists && $productsHasMasterId) {
                $whereParts[] = 'p.product_master_id = :pmid';
            } elseif ($hasProductMasterId) {
                $whereParts[] = 'v.product_master_id = :pmid';
            } else {
                continue;
            }

            $whereSql = 'WHERE ' . implode(' AND ', $whereParts);

            $query = "
                SELECT
                    v.id AS variant_id,
                    {$nameExpr} AS variant_name,
                    {$priceExpr} AS selling_price,
                    {$mrpExpr} AS mrp
                FROM `$tableName` v
                " . ($productsTableExists ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
                {$whereSql}
                ORDER BY {$priceExpr} ASC
            ";

            $stmt = $pdo->prepare($query);
            $stmt->execute([':pmid' => $pmid]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($rows) {
                foreach ($rows as &$row) {
                    $row['table_name'] = $tableName;
                }
                unset($row);
                $variants = array_merge($variants, $rows);
            }
        } catch (Exception $e) {
            continue;
        }
    }
} else {
    $stmt = $pdo->prepare("
        SELECT id, variant_name, selling_price, mrp
        FROM variants
        WHERE product_id = ?
          AND is_deleted = 0
        ORDER BY selling_price ASC
    ");
    $stmt->execute([$pid]);
    $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($variants as &$variant) {
        $variant['table_name'] = 'variants';
    }
    unset($variant);
}

// Remove duplicate variants by variant_name (keep the one with lowest price)
$uniqueVariants = [];
foreach ($variants as $v) {
    $vName = $v['variant_name'] ?? '';
    if (!isset($uniqueVariants[$vName]) || $v['selling_price'] < $uniqueVariants[$vName]['selling_price']) {
        $uniqueVariants[$vName] = $v;
    }
}
$variants = array_values($uniqueVariants);

// Sort variants by size (ascending: 250g, 500g, 1kg)
function getVariantSortValue($variantName) {
    $name = strtolower(trim($variantName));
    
    // Extract numeric value and unit
    if (preg_match('/(\d+(?:\.\d+)?)\s*(kg|g|l|ml|pc|pcs|piece|pieces)?/', $name, $matches)) {
        $number = floatval($matches[1]);
        $unit = isset($matches[2]) ? $matches[2] : '';
        
        // Convert to standard unit (grams for weight, ml for volume)
        if ($unit === 'kg') {
            return $number * 1000; // Convert kg to g
        } elseif ($unit === 'l') {
            return $number * 1000; // Convert l to ml
        } else {
            return $number;
        }
    }
    
    // If no numeric value found, return high number to sort at end
    return 999999;
}

usort($variants, function($a, $b) {
    return getVariantSortValue($a['variant_name'] ?? '') <=> getVariantSortValue($b['variant_name'] ?? '');
});

$default = $variants[0] ?? ['selling_price' => 0, 'variant_id' => 0, 'variant_name' => '', 'mrp' => 0, 'table_name' => ''];

$cartQtyByVariant = [];
foreach ($_SESSION['cart'] ?? [] as $cartItem) {
    if (!empty($cartItem['variant_id'])) {
        $cartItemKey = function_exists('mhnz_cart_item_key')
            ? mhnz_cart_item_key(
                (int)($cartItem['variant_id'] ?? 0),
                (string)($cartItem['table_name'] ?? '')
            )
            : (string)((int)($cartItem['variant_id'] ?? 0));

        if ($cartItemKey !== '') {
            $cartQtyByVariant[$cartItemKey] = (int) ($cartItem['qty'] ?? 0);
        }
    }
}

$defaultVariantId = (int) ($default['id'] ?? $default['variant_id'] ?? 0);
$defaultVariantTable = (string) ($default['table_name'] ?? '');
$defaultCartKey = function_exists('mhnz_cart_item_key')
    ? mhnz_cart_item_key($defaultVariantId, $defaultVariantTable)
    : (string) $defaultVariantId;
$defaultCartQty = $defaultVariantId > 0 ? (int) ($cartQtyByVariant[$defaultCartKey] ?? 0) : 0;

/* ================= IMAGE ================= */
$image = $product['image_path']
    ? image_url($product['image_path'])
    : asset('images/no-image.png');

/* ================= LOAD RECENTLY VIEWED PRODUCTS ================= */
$recentProducts = [];

/* ================= SHARED PRODUCT CARD LOADER (SHOPS STYLE FALLBACK) ================= */
$recommendedProducts = [];
$tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
$allVariantTables = array_map(fn($row) => $row[0], $tablesResult);

$detectedCategory = '';
if (!empty($currentProductTable) && preg_match('/_([^_]+)_products$/', $currentProductTable, $matches)) {
    $detectedCategory = strtolower($matches[1]);
}

$loadProductCards = function(array $targetMasterIds = [], array $excludeMasterIds = [], bool $matchSubCategory = false) use ($pdo, $allVariantTables, $detectedCategory, $currentSubCategoryName): array {
    $productsByMaster = [];
    $targetMasterIds = array_values(array_unique(array_filter(array_map('intval', $targetMasterIds))));
    $excludeMasterIds = array_values(array_unique(array_filter(array_map('intval', $excludeMasterIds))));

    foreach ($allVariantTables as $tableName) {
        try {
            if ($detectedCategory !== '') {
                $tableCategory = '';
                if (preg_match('/_([^_]+)_variants$/', $tableName, $categoryMatches)) {
                    $tableCategory = strtolower($categoryMatches[1]);
                }
                if ($tableCategory !== '' && $tableCategory !== $detectedCategory) {
                    continue;
                }
            }

            $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
            if (!$productsTableName) {
                continue;
            }

            $check = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
            if ($check->rowCount() === 0) {
                continue;
            }

            $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
            $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);

            if (!in_array('product_master_id', $productsColumns, true)) {
                continue;
            }

            $hasQuantity = in_array('quantity', $columns, true);
            $hasIsDeleted = in_array('is_deleted', $columns, true);
            $hasMrp = in_array('mrp', $columns, true);
            $hasFinalPrice = in_array('final_selling_price', $columns, true);
            $hasSellingPrice = in_array('selling_price', $columns, true);
            $hasSubCategoryName = in_array('sub_category_name', $productsColumns, true);
            $hasName = in_array('name', $productsColumns, true);
            $hasProductName = in_array('product_name', $productsColumns, true);

            if (!$hasFinalPrice && !$hasSellingPrice) {
                continue;
            }

            $priceExpr = $hasFinalPrice ? 'COALESCE(v.final_selling_price, v.selling_price)' : 'v.selling_price';
            $mrpExpr = $hasMrp ? 'v.mrp' : $priceExpr;

            $nameParts = ['pm.display_name'];
            if ($hasName) {
                $nameParts[] = "NULLIF(TRIM(p.name), '')";
            }
            if ($hasProductName) {
                $nameParts[] = "NULLIF(TRIM(p.product_name), '')";
            }
            $nameParts[] = "'Product'";
            $nameExpr = 'COALESCE(' . implode(', ', $nameParts) . ')';

            $whereParts = ['p.product_master_id IS NOT NULL'];
            $params = [];

            if (!empty($targetMasterIds)) {
                $placeholders = implode(',', array_fill(0, count($targetMasterIds), '?'));
                $whereParts[] = "p.product_master_id IN ($placeholders)";
                $params = array_merge($params, $targetMasterIds);
            }

            if (!empty($excludeMasterIds)) {
                $placeholders = implode(',', array_fill(0, count($excludeMasterIds), '?'));
                $whereParts[] = "p.product_master_id NOT IN ($placeholders)";
                $params = array_merge($params, $excludeMasterIds);
            }

            if ($hasQuantity) {
                $whereParts[] = 'v.quantity > 0';
            }
            if ($hasIsDeleted) {
                $whereParts[] = '(v.is_deleted = 0 OR v.is_deleted IS NULL)';
            }
            if ($matchSubCategory && !empty($currentSubCategoryName) && $hasSubCategoryName) {
                $whereParts[] = 'p.sub_category_name = ?';
                $params[] = $currentSubCategoryName;
            }

            $whereSql = 'WHERE ' . implode(' AND ', $whereParts);
            $tableNameLiteral = $pdo->quote($tableName);

            $query = "
                SELECT
                    p.product_master_id,
                    MIN(p.id) AS id,
                    MAX({$nameExpr}) AS name,
                    MAX(pm.tamil_name) AS tamil_name,
                    MAX(pm.image_path) AS image_path,
                    MAX(pm.is_prebooking) AS is_prebooking,
                    MIN({$priceExpr}) AS selling_price,
                    MIN({$mrpExpr}) AS mrp,
                    MIN(v.id) AS variant_id,
                    {$tableNameLiteral} AS table_name
                FROM `$tableName` v
                INNER JOIN `$productsTableName` p ON p.id = v.product_id
                LEFT JOIN product_master pm ON pm.id = p.product_master_id
                {$whereSql}
                GROUP BY p.product_master_id
                ORDER BY RAND()
                LIMIT 24
            ";

            $stmt = $pdo->prepare($query);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $recommendedPmid = (int)($row['product_master_id'] ?? 0);
                if ($recommendedPmid <= 0) {
                    continue;
                }

                $row['product_master_id'] = $recommendedPmid;
                $row['selling_price'] = (float)($row['selling_price'] ?? 0);
                $row['mrp'] = (float)($row['mrp'] ?? 0);

                if (
                    !isset($productsByMaster[$recommendedPmid]) ||
                    $row['selling_price'] < (float)$productsByMaster[$recommendedPmid]['selling_price']
                ) {
                    $productsByMaster[$recommendedPmid] = $row;
                }
            }
        } catch (Exception $e) {
            continue;
        }
    }

    $results = array_values($productsByMaster);
    if (!empty($targetMasterIds)) {
        $order = array_flip($targetMasterIds);
        usort($results, function($a, $b) use ($order) {
            $aPos = $order[(int)($a['product_master_id'] ?? 0)] ?? PHP_INT_MAX;
            $bPos = $order[(int)($b['product_master_id'] ?? 0)] ?? PHP_INT_MAX;
            return $aPos <=> $bPos;
        });
    } else {
        shuffle($results);
    }

    return array_slice($results, 0, 12);
};

/* ================= LOAD RECENTLY VIEWED PRODUCTS ================= */
$recentMasterIds = [];
if (!empty($_SESSION['recently_viewed'])) {
    foreach ($_SESSION['recently_viewed'] as $key) {
        if ($key === $viewedKey) {
            continue;
        }

        $masterId = 0;
        if (strpos($key, 'pm_') === 0) {
            $masterId = (int)substr($key, 3);
        } elseif (strpos($key, 'p_') === 0) {
            $legacyPid = (int)substr($key, 2);
            if ($legacyPid > 0) {
                try {
                    $legacyStmt = $pdo->prepare("SELECT product_master_id FROM products WHERE id = ? LIMIT 1");
                    $legacyStmt->execute([$legacyPid]);
                    $masterId = (int)($legacyStmt->fetchColumn() ?: 0);
                } catch (Exception $e) {
                    $masterId = 0;
                }
            }
        }

        if ($masterId > 0 && $masterId !== (int)$productMasterId) {
            $recentMasterIds[] = $masterId;
        }
    }
}
$recentMasterIds = array_values(array_unique($recentMasterIds));
if (!empty($recentMasterIds)) {
    $recentProducts = $loadProductCards($recentMasterIds, [(int)$productMasterId], false);
}

/* ================= LOAD RECOMMENDED PRODUCTS ================= */
if ((int)$productMasterId > 0) {
    if (!empty($currentSubCategoryName)) {
        $recommendedProducts = $loadProductCards([], [(int)$productMasterId], true);
    }
    if (empty($recommendedProducts)) {
        $recommendedProducts = $loadProductCards([], [(int)$productMasterId], false);
    }
}

?>
<?php
// Build breadcrumb
require_once __DIR__ . '/includes/breadcrumb.php';
$breadcrumbItems = [];

if (!empty($currentSubCategoryName)) {
    $breadcrumbItems[] = [
        'label' => $currentSubCategoryName,
        'url' => 'products.php?subcategory=' . rawurlencode($currentSubCategoryName),
    ];
} else {
    $breadcrumbItems[] = ['label' => 'Products', 'url' => 'products.php'];
}

$breadcrumbItems[] = ['label' => $product['name'] ?? 'Product'];
echo renderBreadcrumb($breadcrumbItems);
?>


    <a href="javascript:history.back()" class="back-btn">
    <i class="fa fa-arrow-left"></i> Back
</a>

<!-- Prebooking Modal CSS -->
<link rel="stylesheet" href="<?= asset_version('css/prebooking-modal.css') ?>">

<!-- ================= PRODUCT VIEW ================= -->
<div class="product-view-container">
    

    <div class="product-image-box pv-main-media">
        <?php 
            $defaultDiscount = 0;
            if (!empty($default['mrp']) && $default['mrp'] > 0 && $default['mrp'] > $default['selling_price']) {
                $defaultDiscount = round((($default['mrp'] - $default['selling_price']) / $default['mrp']) * 100);
            }
        ?>
        <?php if ($defaultDiscount > 0): ?>
            <span class="discount-badge" id="discount-badge"><?= $defaultDiscount ?>% OFF</span>
        <?php endif; ?>
        <?= mhnz_render_prebooking_badge($product, 'hero') ?>
       <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$productMasterId ?>, this)" data-pmid="<?= (int)$productMasterId ?>">
            <i class="fa-heart fa-regular"></i>
        </button>
        <img src="<?= htmlspecialchars($image) ?>">
    </div>

    <div class="product-details-box pv-main-details">
        <h1 class="pv-title">
            <?= htmlspecialchars($product['name']) ?>
            <?php if (!empty($product['tamil_name'])): ?>
                <span class="pv-tamil-name"><?= htmlspecialchars($product['tamil_name']) ?></span>
            <?php endif; ?>
        </h1>

        <?php if (!$useMaster && $product['category_name']): ?>
            <div class="pv-category">Category: <?= htmlspecialchars($product['category_name']) ?></div>
        <?php endif; ?>

        <div class="pv-price" id="pv-price">
            ₹<?= number_format($default['selling_price'], 2) ?>
        </div>
        
        <?php if ($defaultDiscount > 0): ?>
            <div class="pv-mrp" id="pv-mrp">
                <span class="mrp">₹<?= number_format($default['mrp'], 2) ?></span>
            </div>
        <?php endif; ?>

        <div class="pv-section">
            <div class="pv-label">Select Variant</div>
            <div class="pv-variants">
                <?php foreach ($variants as $v): ?>
                    <label class="pv-variant">
                        <input type="radio"
                               name="variant_id"
                               value="<?= (int)($v['id'] ?? $v['variant_id']) ?>"
                               data-price="<?= number_format($v['selling_price'], 2, '.', '') ?>"
                               data-mrp="<?= number_format($v['mrp'] ?? 0, 2, '.', '') ?>"
                               data-table-name="<?= htmlspecialchars((string) ($v['table_name'] ?? ''), ENT_QUOTES) ?>"
                               <?= (int)($v['id'] ?? $v['variant_id']) === (int)($default['id'] ?? $default['variant_id']) ? 'checked' : '' ?>>
                        <span><?= htmlspecialchars($v['variant_name'] ?? '') ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="pv-section">
            <div class="pv-label">Quantity</div>
            <?php if (!empty($product['is_prebooking']) && strtolower($product['is_prebooking']) === 'yes'): ?>
                <!-- Prebooking Product - Show Pre-Book Now Button -->
                <?php
                // Prepare variants for prebooking modal
                $prebookVariants = [];
                foreach ($variants as $v) {
                    $prebookVariants[] = [
                        'name' => $v['variant_name'] ?? '',
                        'price' => (float)($v['selling_price'] ?? 0)
                    ];
                }
                ?>
                <button
                    type="button"
                    class="pv-prebook-btn"
                    onclick="openPrebookingModal({id: <?= $productMasterId ?>, name: '<?= addslashes($product['name']) ?>', tamil_name: '<?= addslashes($product['tamil_name'] ?? '') ?>', price: <?= $default['selling_price'] ?>, image: '<?= addslashes(image_url($product['image_path'])) ?>', shop_id: null, shop_name: null, variants: <?= htmlspecialchars(json_encode($prebookVariants), ENT_QUOTES) ?>})">
                    <i class="fa fa-calendar-check"></i> Pre-Book Now
                </button>
            <?php else: ?>
                <!-- Regular Product - Show Add to Cart -->
                <button
                    type="button"
                    class="pv-add-cart"
                    id="pv-add-cart-btn"
                    data-table-name="<?= htmlspecialchars($defaultVariantTable, ENT_QUOTES) ?>"
                    style="<?= $defaultCartQty > 0 ? 'display:none;' : '' ?>"
                    onclick="addCurrentProductToCart()">
                    Add to Cart
                </button>
                <div class="cart-qty-control" id="pv-qty-control" style="<?= $defaultCartQty > 0 ? 'display:inline-flex;' : 'display:none;' ?>">
                    <button type="button" class="cart-qty-btn" id="pv-qty-minus" onclick="changeProductQty(-1)">-</button>
                    <span class="cart-qty-display" id="qty"><?= $defaultCartQty > 0 ? $defaultCartQty : 1 ?></span>
                    <button type="button" class="cart-qty-btn" id="pv-qty-plus" onclick="changeProductQty(1)">+</button>
                </div>
            <?php endif; ?>
        </div>

        
    </div>
</div>

<?php if ($product['description']): ?>
<div class="pv-description">
    <h3>Description</h3>
    <p><?= nl2br(htmlspecialchars($product['description'])) ?></p>
</div>
<?php endif; ?>

<!-- ================= RECENTLY VIEWED ================= -->
<?php if ($recentProducts): ?>
<section class="product-section product-view-related-section recommended-section--aligned">

    <div class="product-section-header">
        <h2>Recently Viewed</h2>
    </div>

    <div class="product-scroll-wrap">

        <button class="product-scroll-btn left">‹</button>

        <div class="product-row">

            <?php foreach ($recentProducts as $p): 
                $discount = 0;
                if (!empty($p['mrp']) && $p['mrp'] > 0 && !empty($p['selling_price']) && $p['mrp'] > $p['selling_price']) {
                    $discount = round((($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100);
                }
            ?>
                <a class="product-card" href="product_view.php?<?= ((int)($p['product_master_id'] ?? 0) > 0) ? 'pmid=' . (int)$p['product_master_id'] : 'pid=' . (int)$p['id'] ?>">
                    <div class="product-image-box">
                        <?php if ($discount > 0): ?>
                            <span class="discount-badge"><?= $discount ?>% OFF</span>
                        <?php endif; ?>
                        <?= mhnz_render_prebooking_badge($p, 'card') ?>
                        <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)" data-pmid="<?= (int)$p['product_master_id'] ?>">
                            <i class="fa-heart fa-regular"></i>
                        </button>
                        <img src="<?= $p['image_path'] ? htmlspecialchars(image_url($p['image_path'])) : asset('images/no-image.png') ?>">
                    </div>
                    <div class="product-name">
                        <?= htmlspecialchars($p['name']) ?>
                        <?php if (!empty($p['tamil_name'])): ?>
                            <div class="product-tamil-name"><?= htmlspecialchars($p['tamil_name']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="price">₹<?= number_format($p['selling_price'],2) ?></div>
                    <?php if ($discount > 0): ?>
                        <div class="price-row">
                            <span class="mrp">₹<?= number_format($p['mrp'], 2) ?></span>
                        </div>
                    <?php endif; ?>
                    <button class="add-to-cart-btn" onclick="event.preventDefault(); quickAdd(<?= (int)$p['variant_id'] ?>, '<?= htmlspecialchars((string) ($p['table_name'] ?? ''), ENT_QUOTES) ?>')">Add to Cart</button>
                </a>
            <?php endforeach; ?>

        </div>

        <button class="product-scroll-btn right">›</button>

    </div>

</section>
<?php endif; ?>

<!-- ================= RECOMMENDED ================= -->
<?php if ($recommendedProducts): ?>
<section class="product-section product-view-related-section recommended-section--aligned">

    <div class="product-section-header">
        <h2>Recommended for You</h2>
    </div>

    <div class="product-scroll-wrap">

        <button class="product-scroll-btn left">‹</button>

        <div class="product-row">

            <?php foreach ($recommendedProducts as $p): 
                $discount = 0;
                if (!empty($p['mrp']) && $p['mrp'] > 0 && !empty($p['selling_price']) && $p['mrp'] > $p['selling_price']) {
                    $discount = round((($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100);
                }
            ?>
                <a class="product-card" href="product_view.php?<?= ((int)($p['product_master_id'] ?? 0) > 0) ? 'pmid=' . (int)$p['product_master_id'] : 'pid=' . (int)$p['id'] ?>">
                    <div class="product-image-box">
                        <?php if ($discount > 0): ?>
                            <span class="discount-badge"><?= $discount ?>% OFF</span>
                        <?php endif; ?>
                        <?= mhnz_render_prebooking_badge($p, 'card') ?>
                        <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)" data-pmid="<?= (int)$p['product_master_id'] ?>">
                            <i class="fa-heart fa-regular"></i>
                        </button>
                        <img src="<?= $p['image_path'] ? htmlspecialchars(image_url($p['image_path'])) : asset('images/no-image.png') ?>">
                    </div>
                    <div class="product-name">
                       <div class="product-name-text"><?= htmlspecialchars($p['name']) ?></div>
                        <?php if (!empty($p['tamil_name'])): ?>
                            <div class="product-tamil-name"><?= htmlspecialchars($p['tamil_name']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="price">₹<?= number_format($p['selling_price'],2) ?></div>
                    <?php if ($discount > 0): ?>
                        <div class="price-row">
                            <span class="mrp">₹<?= number_format($p['mrp'], 2) ?></span>
                        </div>
                    <?php endif; ?>
                    <button class="add-to-cart-btn" onclick="event.preventDefault(); quickAdd(<?= (int)$p['variant_id'] ?>, '<?= htmlspecialchars((string) ($p['table_name'] ?? ''), ENT_QUOTES) ?>')">Add to Cart</button>
                </a>
            <?php endforeach; ?>

        </div>

        <button class="product-scroll-btn right">›</button>

    </div>

</section>
<?php endif; ?>
<script>
const cartQuantities = <?= json_encode($cartQtyByVariant) ?>;

function getCartItemKey(variantId, tableName = '') {
    const normalizedVariantId = parseInt(variantId || '0', 10) || 0;
    if (!normalizedVariantId) {
        return '';
    }

    const normalizedTableName = String(tableName || '').trim().toLowerCase();
    return normalizedTableName !== ''
        ? `${normalizedTableName}:${normalizedVariantId}`
        : String(normalizedVariantId);
}

document.addEventListener('DOMContentLoaded', function() {
    if (typeof loadWishlistStates === 'function') {
        loadWishlistStates();
    }

    const selectedVariant = getSelectedProductVariant();
    if (selectedVariant.variantId > 0) {
        setProductCartUI(selectedVariant.variantId, selectedVariant.tableName);
    }
});
/* =====================================
   CART TOAST – WITH VIEW CART BUTTON
===================================== */
function showCartToast(message, type = 'success') {
    const toast = document.getElementById('cart-toast');
    const msg = document.getElementById('cart-toast-msg');

    if (!toast || !msg) return;

    msg.textContent = message;
    toast.className = 'cart-toast show ' + type;

    setTimeout(() => {
        toast.className = 'cart-toast';
    }, 3500);
}

function getSelectedProductVariant() {
    const variantInput = document.querySelector('input[name="variant_id"]:checked');
    if (!variantInput) {
        return { variantId: 0, tableName: '' };
    }

    return {
        variantId: parseInt(variantInput.value || '0', 10) || 0,
        tableName: (variantInput.dataset.tableName || '').trim()
    };
}

function setProductCartUI(variantId, tableName = '') {
    const addBtn = document.getElementById('pv-add-cart-btn');
    const qtyControl = document.getElementById('pv-qty-control');
    const qtyDisplay = document.getElementById('qty');
    const qty = variantId > 0 ? (cartQuantities[getCartItemKey(variantId, tableName)] || 0) : 0;

    if (addBtn) {
        addBtn.dataset.tableName = tableName;
        addBtn.style.display = qty > 0 ? 'none' : 'inline-flex';
    }

    if (qtyControl) {
        qtyControl.style.display = qty > 0 ? 'inline-flex' : 'none';
    }

    if (qtyDisplay) {
        qtyDisplay.textContent = qty > 0 ? qty : '1';
    }
}

function syncProductCart(variantId, tableName, targetQty, forceReplace = false) {
    if (!variantId) {
        showCartToast('Please select a variant', 'error');
        return;
    }

    if (targetQty > 6) {
        showCartToast('Maximum 6 items allowed', 'error');
        return;
    }

    const itemKey = getCartItemKey(variantId, tableName);
    const currentQty = cartQuantities[itemKey] || 0;
    let body = `variant_id=${variantId}`;

    if (targetQty <= 0) {
        body = `action=remove&${body}&table_name=${encodeURIComponent(tableName || '')}`;
    } else if (currentQty <= 0) {
        body = `action=add&${body}&qty=${targetQty}&table_name=${encodeURIComponent(tableName || '')}${forceReplace ? '&force_replace=1' : ''}`;
    } else {
        body = `action=update&${body}&qty=${targetQty}&table_name=${encodeURIComponent(tableName || '')}`;
    }

    fetch(BASE_CONFIG.ajax('cart_actions.php'), {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body
    })
    .then(r => {
        if (!r.ok) {
            throw new Error(`HTTP ${r.status}`);
        }
        return r.json();
    })
    .then(d => {
        if (window.handleCartReplaceResponse && window.handleCartReplaceResponse(d, function() {
            syncProductCart(variantId, tableName, targetQty, true);
        })) {
            return;
        }

        if (!d.ok) {
            showCartToast(d.error || 'Failed to update cart', 'error');
            return;
        }

        if (d.replaced_cart && window.clearCartStateMap) {
            window.clearCartStateMap(cartQuantities);
        }

        cartQuantities[itemKey] = targetQty > 0 ? targetQty : 0;
        setProductCartUI(variantId, tableName);

        if (typeof window.updateCartCount === 'function' && d.count !== undefined) {
            window.updateCartCount(d.count);
        }

        window.dispatchEvent(new CustomEvent('mahinzo:cart-updated', {
            detail: {
                variantId,
                qty: cartQuantities[itemKey] || 0,
                count: d.count,
                replacedCart: !!d.replaced_cart
            }
        }));

        showCartToast(targetQty > 0 ? 'Item added to cart' : 'Item removed');
    })
    .catch(() => {
        showCartToast('Network error', 'error');
    });
}

/* =====================================
   CHANGE QUANTITY (for +/- buttons)
===================================== */
function changeProductQty(delta) {
    const selectedVariant = getSelectedProductVariant();
    const currentQty = selectedVariant.variantId > 0
        ? (cartQuantities[getCartItemKey(selectedVariant.variantId, selectedVariant.tableName)] || 0)
        : 0;

    if (delta < 0 && currentQty <= 0) {
        return;
    }

    const targetQty = Math.max(0, currentQty + delta);
    syncProductCart(selectedVariant.variantId, selectedVariant.tableName, targetQty);
}

/* =====================================
   ADD TO CART (PRODUCT VIEW)
===================================== */
function addCurrentProductToCart() {
    const selectedVariant = getSelectedProductVariant();
    const currentQty = selectedVariant.variantId > 0
        ? (cartQuantities[getCartItemKey(selectedVariant.variantId, selectedVariant.tableName)] || 0)
        : 0;
    const targetQty = currentQty > 0 ? currentQty + 1 : 1;
    syncProductCart(selectedVariant.variantId, selectedVariant.tableName, targetQty);
}

/* =====================================
   QUICK ADD (RELATED / SLIDER)
===================================== */
function quickAdd(variantId, tableName = '', forceReplace = false) {
    fetch(BASE_CONFIG.ajax('cart_actions.php'), {
        method: 'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: `action=add&variant_id=${variantId}&qty=1&table_name=${encodeURIComponent(tableName || '')}${forceReplace ? '&force_replace=1' : ''}`
    })
    .then(r => {
        if (!r.ok) {
            throw new Error(`HTTP ${r.status}`);
        }
        return r.json();
    })
    .then(d => {
        if (window.handleCartReplaceResponse && window.handleCartReplaceResponse(d, function() {
            quickAdd(variantId, tableName, true);
        })) {
            return;
        }

        if (d.ok) {
            if (d.replaced_cart && window.clearCartStateMap) {
                window.clearCartStateMap(cartQuantities);
            }

            const itemKey = getCartItemKey(variantId, tableName);
            cartQuantities[itemKey] = Number((d.item && d.item.qty) || 0) || ((cartQuantities[itemKey] || 0) + 1);
            const selectedVariant = getSelectedProductVariant();
            if (selectedVariant.variantId === variantId) {
                setProductCartUI(variantId, selectedVariant.tableName || tableName);
            }
            showCartToast('Item added to cart');
            if (typeof window.updateCartCount === 'function' && d.count !== undefined) {
                window.updateCartCount(d.count);
            }
            window.dispatchEvent(new CustomEvent('mahinzo:cart-updated', {
                detail: {
                    variantId,
                    qty: cartQuantities[itemKey],
                    count: d.count,
                    replacedCart: !!d.replaced_cart
                }
            }));
        } else {
            showCartToast(d.error || 'Failed to add item', 'error');
        }
    })
    .catch(() => {
        showCartToast('Network error', 'error');
    });
}

/* =====================================
   UPDATE CART COUNT
===================================== */
function updateCartCount(count) {
    const cartCountEl = document.getElementById('cartCount');
    if (cartCountEl && count !== undefined) {
        cartCountEl.textContent = count;
        
        // Animate cart icon
        const cartLink = document.querySelector('.cart-link');
        if (cartLink) {
            cartLink.style.transform = 'scale(1.2)';
            setTimeout(() => {
                cartLink.style.transform = 'scale(1)';
            }, 200);
        }
    }
}

/* =====================================
   HORIZONTAL SCROLL ARROWS
===================================== */
const scrollBtns = document.querySelectorAll('.product-scroll-btn');
scrollBtns.forEach(btn => {
    btn.addEventListener('click', function() {
        const wrap = this.parentElement;
        const row = wrap.querySelector('.product-row');
        const direction = this.classList.contains('left') ? -1 : 1;
        row.scrollBy({
            left: direction * 320,
            behavior: 'smooth'
        });
    });
});

/* =====================================
   VARIANT PRICE AUTO UPDATE
===================================== */
document.querySelectorAll('input[name="variant_id"]').forEach(radio => {
    radio.addEventListener('change', function () {
        const price = parseFloat(this.dataset.price);
        const mrp = parseFloat(this.dataset.mrp);
        const selectedVariantId = parseInt(this.value || '0', 10) || 0;
        const selectedTableName = (this.dataset.tableName || '').trim();
        const priceEl = document.getElementById('pv-price');
        const mrpEl = document.getElementById('pv-mrp');
        const badgeEl = document.getElementById('discount-badge');
        const wishlistBtn = document.querySelector('.product-view-container .wishlist-heart');
        const addBtn = document.getElementById('pv-add-cart-btn');

        if (wishlistBtn) {
            wishlistBtn.dataset.variantId = this.value;
        }

        if (addBtn) {
            addBtn.dataset.tableName = selectedTableName;
        }
        
        if (priceEl) {
            priceEl.textContent = '₹' + price.toFixed(2);
        }
        
        // Calculate discount
        let discount = 0;
        if (mrp > 0 && mrp > price) {
            discount = Math.round(((mrp - price) / mrp) * 100);
        }
        
        // Update MRP display
        if (mrpEl) {
            if (discount > 0) {
                mrpEl.innerHTML = '<span class="mrp">₹' + mrp.toFixed(2) + '</span>';
                mrpEl.style.display = 'block';
            } else {
                mrpEl.style.display = 'none';
            }
        }
        
        // Update discount badge
        if (badgeEl) {
            if (discount > 0) {
                badgeEl.textContent = discount + '% OFF';
                badgeEl.style.display = 'block';
            } else {
                badgeEl.style.display = 'none';
            }
        }

        setProductCartUI(selectedVariantId, selectedTableName);
    });
});
</script>


<!-- 🔔 CART TOAST -->
<div id="cart-toast" class="cart-toast">
    <div class="cart-toast-content">
        <span id="cart-toast-msg">Added to cart</span>

        <a href="<?= base_url('cart.php') ?>" class="cart-toast-btn">
            View Cart
        </a>
    </div>
</div>

<!-- Prebooking Modal Script -->
<script src="<?= asset_version('js/prebooking-modal.js') ?>"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<style>
    /* ========== BACK BUTTON ========== */
.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #e1c2e4;
    color: #670a6e;
    padding: 9px 6px;
    border-radius: 12px;
    text-decoration: none;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    margin-bottom: 10px;
    margin-left:67px;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(103, 10, 110, 0.3);
}

.back-btn i {
    font-size: 18px;
}

.cart-qty-control {
    display: inline-flex;
    align-items: center;
    overflow: hidden;
    background: #fff;
    border: 1px solid #d8dbe6;
    border-radius: 14px;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
}

.cart-qty-btn {
    width: 42px;
    height: 42px;
    border: none;
    background: #189e49;
    color: #3c1c7f;
    font-size: 22px;
    font-weight: 700;
    cursor: pointer;
}

.cart-qty-display {
    min-width: 52px;
    text-align: center;
    font-size: 18px;
    font-weight: 700;
    color: #1f2937;
}

.pv-add-cart {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-top: 16px;
    min-width: 190px;
    padding: 14px 24px;
    border: none;
    border-radius: 16px;
    background: linear-gradient(135deg, #6d28d9 0%, #8b5cf6 100%);
    color: #fff;
    font-size: 16px;
    font-weight: 700;
    box-shadow: 0 14px 30px rgba(109, 40, 217, 0.2);
    cursor: pointer;
}

.pv-add-cart:hover {
    transform: translateY(-1px);
}

.pv-prebook-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin-top: 16px;
    min-width: 190px;
    padding: 14px 24px;
    border: none;
    border-radius: 16px;
    background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);
    color: #fff;
    font-size: 16px;
    font-weight: 700;
    box-shadow: 0 14px 30px rgba(255, 102, 0, 0.3);
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    z-index: 10;
    pointer-events: auto;
}

.pv-prebook-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 16px 35px rgba(255, 102, 0, 0.4);
}

.pv-prebook-btn:active {
    transform: translateY(0);
}

.product-view-related-section .product-row{
    display:flex;
    flex-wrap:nowrap;
    gap:14px;
    scroll-snap-type:x proximity;
}

.product-view-related-section .product-card{
    display:flex;
    flex-direction:column;
    align-items:stretch;
    min-width:0;
    scroll-snap-align:start;
}

.product-view-related-section .product-image-box{
    display:flex;
    align-items:center;
    justify-content:center;
}

.product-view-related-section .product-image-box img{
    max-width:100%;
    max-height:100%;
    object-fit:contain;
}

.product-view-related-section .product-name{
    display:flex;
    flex-direction:column;
    justify-content:flex-start;
    align-items:center;
    gap:4px;
    min-height:62px;
    text-align:center;
}

.product-view-related-section .product-name-text{
    display:-webkit-box;
    -webkit-line-clamp:2;
    -webkit-box-orient:vertical;
    overflow:hidden;
    text-overflow:ellipsis;
    overflow-wrap:anywhere;
    word-break:break-word;
    width:100%;
}

.product-view-related-section .product-tamil-name{
    display:-webkit-box;
    -webkit-line-clamp:2;
    -webkit-box-orient:vertical;
    overflow:hidden;
    text-overflow:ellipsis;
    overflow-wrap:anywhere;
    word-break:break-word;
    width:100%;
}

.product-view-related-section .price-row{
    min-height:18px;
    display:flex;
    align-items:center;
    justify-content:center;
}

.product-view-related-section .add-to-cart-btn{
    margin-top:auto;
    min-height:38px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    white-space:nowrap;
}

@media (min-width: 601px) and (max-width: 900px) {
    .product-view-related-section .product-scroll-wrap{
        padding:0 28px !important;
    }

    .product-view-related-section .product-row{
        gap:8px !important;
        padding:0 0 8px;
    }

    .product-view-related-section .product-card{
        flex:0 0 calc((100% - 16px) / 3) !important;
        max-width:calc((100% - 16px) / 3) !important;
        min-height:262px;
        height:auto !important;
        padding:8px 8px 12px !important;
        border-radius:12px;
        gap:4px;
        justify-content:flex-start;
    }

    .product-view-related-section .product-image-box{
        height:84px !important;
        margin-bottom:4px;
    }

    .product-view-related-section .product-image-box img{
        max-width:72%;
        max-height:80px !important;
    }

    .product-view-related-section .wishlist-heart{
        top:8px !important;
        left:8px !important;
        width:30px;
        height:30px;
    }

    .product-view-related-section .discount-badge{
        top:8px !important;
        right:8px !important;
        font-size:9px !important;
        padding:3px 6px !important;
    }

    .product-view-related-section .product-name{
        min-height:auto;
        gap:1px;
        font-size:11px !important;
        line-height:1.2;
        margin-bottom:0;
    }

    .product-view-related-section .product-name-text{
        min-height:2.45em;
        line-height:1.22;
    }

    .product-view-related-section .product-tamil-name{
        min-height:2.2em;
        font-size:9.5px !important;
        line-height:1.12;
        margin:0;
    }

    .product-view-related-section .price{
        font-size:13px !important;
        margin:2px 0 0 !important;
        line-height:1.1;
    }

    .product-view-related-section .mrp{
        font-size:12px !important;
        line-height:1.1;
    }

    .product-view-related-section .price-row{
        min-height:14px;
        margin-top:0;
    }

    .product-view-related-section .add-to-cart-btn{
        min-height: 25px;
        font-size: 11px;
        padding:7px 10px;
        border-radius:10px;
    }
}

@media (min-width: 400px) and (max-width: 600px) {
    .product-view-related-section .product-scroll-wrap{
        padding:0 !important;
    }
    .product-view-related-section .discount-badge {
        top: 7px !important;
        right: 7px !important;
        font-size: 10px !important;
        padding: 2px 5px !important;
    }
        .product-view-related-section .wishlist-heart {
        top: 7px !important;
        left: 7px !important;
        width: 22px;
        height: 19px;
    }
        .product-view-related-section .product-tamil-name {
        font-size: 10px !important;
        line-height: 1.2;
    }

    .product-view-related-section .product-scroll-btn{
        display:none !important;
    }

    .product-view-related-section .product-row{
        gap:8px !important;
        padding:0 1px 8px;
        scroll-padding-inline:1px;
    }

    .product-view-related-section .product-card{
        flex:0 0 calc((100% - 16px) / 3) !important;
        max-width:calc((100% - 16px) / 3) !important;
        min-height:248px;
        padding:6px 5px !important;
        border-radius:10px;
        gap:6px;
    }

    .product-view-related-section .product-image-box{
        height:82px !important;
        margin-bottom:0;
    }

    .product-view-related-section .product-image-box img{
        max-width:72%;
        max-height:138%;
    }


    .product-view-related-section .product-name{
        min-height:52px;
        gap:2px;
        font-size:11px !important;
        line-height:1.22;
    }

    .product-view-related-section .product-name-text{
        min-height:2.45em;

    }

    .product-view-related-section .product-tamil-name{
        font-size:10px !important;
        line-height:1.2;
    }

    .product-view-related-section .price{
        font-size:12px !important;
        margin:0 !important;
        line-height:1.1;
    }

    .product-view-related-section .mrp{
        font-size:11px !important;
    }

    .product-view-related-section .price-row{
        min-height:10px;
    }

    .product-view-related-section .add-to-cart-btn{
        min-height: 25px;
        font-size: 11px;
        padding:6px 0;
        border-radius:8px;
    }
}

@media (max-width: 399px) {
    .product-view-related-section .product-scroll-wrap{
        padding:0 !important;
    }

    .product-view-related-section .product-scroll-btn{
        display:none !important;
    }

    .product-view-related-section .product-row{
        gap:10px !important;
        padding:0 1px 8px;
        scroll-padding-inline:1px;
    }

    .product-view-related-section .product-card{
        flex:0 0 calc((100% - 10px) / 2) !important;
        max-width:calc((100% - 10px) / 2) !important;
        min-height:244px;
        padding:6px 5px !important;
        border-radius:10px;
        gap:6px;
    }

    .product-view-related-section .product-image-box{
        height:87px !important;
        margin-bottom:0;
        margin-top:-4px;
    }

    .product-view-related-section .product-image-box img{
        max-width:72%;
        max-height:137%;
    }

    .product-view-related-section .wishlist-heart{
        top:7px !important;
        left:7px !important;
        width:28px;
        height:28px;
    }

    .product-view-related-section .discount-badge{
        top:7px !important;
        right:7px !important;
        font-size:8px !important;
        padding:2px 5px !important;
    }

    .product-view-related-section .product-name{
        min-height:54px;
        gap:2px;
        font-size:12px !important;
        line-height:1.22;
    }

    .product-view-related-section .product-name-text{
        min-height:2.45em;
    }

    .product-view-related-section .product-tamil-name{
        font-size:9px !important;
        line-height:1.2;
    }

    .product-view-related-section .price{
        font-size:12px !important;
        margin:0 !important;
        line-height:1.1;
    }

    .product-view-related-section .mrp{
        font-size:11px !important;
    }

    .product-view-related-section .price-row{
        min-height:8px;
    }

    .product-view-related-section .add-to-cart-btn{
       min-height: 25px;
        font-size: 11px;
        padding:6px 0;
        border-radius:8px;
    }
    .product-section {
    max-width: 1400px;
    margin: 21px auto;
    padding: 0 20px;
}
}
@media (max-width: 399px) {
    .product-view-related-section .discount-badge {
        top: 7px !important;
        right: 7px !important;
        font-size: 10px !important;
        padding: 2px 5px !important;
    }
        .product-view-related-section .wishlist-heart {
        top: 7px !important;
        left: 7px !important;
        width: 22px;
        height: 19px;
    }
        .product-view-related-section .product-tamil-name {
        font-size: 10px !important;
        line-height: 1.2;
    }

}
@media (min-width: 300px) and (max-width: 600px) {
    .back-btn {
        margin-left: 12px;
        margin-right: 12px;
        padding: 7px 8px;
    }

    .product-view-container {
        grid-template-columns: 1fr;
        gap: 16px;
        width: calc(100% - 24px);
        margin: 16px auto 20px;
    }

    .product-view-container .pv-main-media {
        order: 1;
        width: 100%;
        min-height: 150px;
        height: clamp(150px, 38vw, 190px);
        max-height: 190px;
        padding: 34px 12px 8px;
        border-radius: 22px;
        align-items: center;
        justify-content: center;
    }

    .product-view-container .pv-main-media img {
        width: auto;
        height: auto;
        max-width: min(56vw, 170px);
        max-height: calc(100% - 6px);
        object-fit: contain;
    }

    .product-view-container .pv-main-media .wishlist-heart {
        top: 12px;
        left: 12px;
        width: 38px;
        height: 38px;
        border-radius: 12px;
    }

    .product-view-container .pv-main-media .discount-badge {
        top: 12px;
        right: 12px;
        padding: 5px 10px;
        border-radius: 999px;
        font-size: 10px;
    }

    .product-view-container .pv-main-details {
        order: 2;
        width: 100%;
        padding: 16px 14px;
        border-radius: 22px;
    }

    .pv-title {
        font-size: 30px;
        line-height: 1.25;
        margin-bottom: 10px;
    }

    .pv-tamil-name {
        font-size: 18px;
        line-height: 1.35;
    }

    .pv-price {
        font-size: 34px;
        margin: 14px 0 8px;
    }

    .pv-mrp .mrp {
        font-size: 18px;
    }

    .pv-section {
        margin-top: 16px;
    }

    .pv-variants {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }

    .pv-variant {
        width: 100%;
        min-height: 46px;
        justify-content: center;
        padding: 8px 6px;
        border-radius: 12px;
        gap: 6px;
    }

    .pv-variant span {
        font-size: 13px;
        white-space: nowrap;
    }

    .pv-variant input[type="radio"] {
        width: 16px;
        height: 16px;
        flex-shrink: 0;
    }

    .pv-variant input[type="radio"]:checked::before {
        width: 6px;
        height: 6px;
    }

    .cart-qty-control {
        width: 100%;
        max-width: 170px;
        border-radius: 12px;
    }

    .cart-qty-btn {
        flex: 0 0 36px;
        width: 36px;
        height: 36px;
        font-size: 18px;
    }

    .cart-qty-display {
        flex: 1;
        min-width: 0;
        padding: 0 8px;
        font-size: 16px;
    }

    .pv-add-cart {
        max-width: none;
        margin-top: 3px;
        padding: 15px 20px;
        border-radius: 16px;
    }

    .pv-description {
        width: calc(100% - 24px);
        margin: 0 auto 20px;
        padding: 20px 16px;
        border-radius: 20px;
    }
}

@media (max-width: 420px) {
    .product-view-container .pv-main-media {
        min-height: 135px;
        height: clamp(135px, 36vw, 165px);
        max-height: 165px;
        padding: 32px 10px 8px;
        border-radius: 18px;
    }

    .product-view-container .pv-main-media img {
        max-width: min(52vw, 145px);
        max-height: calc(100% - 4px);
    }

    .product-view-container .pv-main-details {
        padding: 14px 12px;
        border-radius: 18px;
    }

    .pv-title {
        font-size: 24px;
    }

    .pv-price {
        font-size: 24px;
    }
    .pv-tamil-name {
        font-size: 16px;
        line-height: 1.35;
    }
    .pv-title {
        font-size: 22px;
    }

    .pv-variants {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
    }

    .pv-variant {
        min-height: 42px;
        padding: 7px 4px;
    }

    .pv-variant span {
        font-size: 12px;
    }

    .cart-qty-control {
        max-width: 156px;
    }

    .cart-qty-btn {
        flex-basis: 34px;
        width: 34px;
        height: 34px;
    }

    .cart-qty-display {
        font-size: 15px;
    }
    .pv-title {
        font-size: 19px;
    }
        .pv-tamil-name {
        font-size: 13px;
        line-height: 1.35;
    }
    .pv-price {
        font-size: 21px;
        margin-top:-3px;
    }
}
</style>
