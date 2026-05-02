<?php
require_once __DIR__ . '/includes/config.php';

/* -------------------------------------------------
   DEBUG MODE
------------------------------------------------- */
$debug = false;

/* -------------------------------------------------
   GET PRODUCT MASTER ID
------------------------------------------------- */
$pmid = (int)($_GET['pmid'] ?? 0);

if ($pmid <= 0) {
    header('Location: products.php');
    exit;
}

/* -------------------------------------------------
   GET PRODUCT MASTER DETAILS
------------------------------------------------- */
try {
    $stmt = $pdo->prepare("
        SELECT id, display_name, tamil_name, image_path, description, is_prebooking
        FROM product_master
        WHERE id = ?
    ");
    $stmt->execute([$pmid]);
    $productMaster = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$productMaster) {
        header('Location: products.php');
        exit;
    }
} catch (Exception $e) {
    header('Location: products.php');
    exit;
}

/* -------------------------------------------------
   GET USER'S SELECTED LOCATION (from session or default)
------------------------------------------------- */
$selectedLocation = $_SESSION['user_location'] ?? '';
$currentSubCategoryName = '';
$shopOutOfStockThreshold = 2;

/* -------------------------------------------------
   FIND ALL SHOPS WITH THIS PRODUCT AND ALL VARIANTS
------------------------------------------------- */
$shopsWithProduct = [];
$allVariantsByShop = []; // Store all variants for each shop
$uniqueVariants = []; // Store unique variant names

// Find all variant tables
$tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
$variantsTables = array_map(fn($row) => $row[0], $tablesResult);

/* -------------------------------------------------
   FILTER TABLES BY USER'S SELECTED LOCATION
------------------------------------------------- */
if (!empty($selectedLocation)) {
    // Normalize location for comparison
    $locationPrefix = strtolower(str_replace(' ', '_', $selectedLocation)) . '_';
    
    // Filter tables that start with the location
    $variantsTables = array_filter($variantsTables, function($table) use ($locationPrefix) {
        return stripos($table, $locationPrefix) === 0;
    });
}
$detectedCategory = '';
foreach ($variantsTables as $tableName) {
    try {
        
        // Extract shop info from table name
        // Pattern: {location}_{shop_name}_{category}_variants
        // Example: aruppukottai_mahin_retails_fruits_variants
        
        // Remove _variants suffix
        $baseTableName = preg_replace('/_variants$/', '', $tableName);
        
        // Split by underscore and try to extract shop name
        // Find the products table name
        $productsTableName = $baseTableName . '_products';
        
        // Check if products table exists
        $check = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
        if ($check->rowCount() === 0) {
            continue;
        }
        
        // Get columns from both tables
        $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
        $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
        
        $hasQuantity = in_array('quantity', $columns, true);
        $hasIsDeleted = in_array('is_deleted', $columns, true);
        $hasFinalPrice = in_array('final_selling_price', $columns, true);
        $hasSellingPrice = in_array('selling_price', $columns, true);
        $hasMrp = in_array('mrp', $columns, true);
        $hasVariantName = in_array('variant_name', $columns, true);
        $productsHasMasterId = in_array('product_master_id', $productsColumns, true);
        $productsHasShopId = in_array('shop_id', $productsColumns, true);
        $productsHasSubCategoryName = in_array('sub_category_name', $productsColumns, true);
        
        if (!$productsHasMasterId) {
            continue;
        }
        
        // Try to find shop_id
        $shopId = null;
        
        if ($productsHasShopId) {
            // Get shop_id directly from products table
            $shopIdQuery = "SELECT DISTINCT shop_id FROM `$productsTableName` LIMIT 1";
            $shopIdResult = $pdo->query($shopIdQuery)->fetch(PDO::FETCH_COLUMN);
            $shopId = (int)$shopIdResult;
        } else {
            // Try to extract shop name from table name and find in add_shops
            // Pattern: location_shopname_category_variants
            // Try multiple patterns to extract shop identifier
            if (preg_match('/^[^_]+_([^_]+(?:_[^_]+)?)_[^_]+_(?:variants|products)$/', $tableName, $matches)) {
                $shopIdentifier = $matches[1];
                
                // Search for shop in shops table
                $shopQuery = $pdo->prepare("
                    SELECT id FROM shops 
                    WHERE LOWER(REPLACE(shop_name, ' ', '_')) LIKE LOWER(?)
                    LIMIT 1
                ");
                $shopQuery->execute(['%' . $shopIdentifier . '%']);
                $shopIdResult = $shopQuery->fetch(PDO::FETCH_COLUMN);
                if ($shopIdResult) {
                    $shopId = (int)$shopIdResult;
                }
            }
        }
        
        if (!$shopId) {
            continue;
        }

        if ($currentSubCategoryName === '' && $productsHasSubCategoryName) {
            try {
                $subCategoryStmt = $pdo->prepare("
                    SELECT sub_category_name
                    FROM `$productsTableName`
                    WHERE product_master_id = ?
                      AND sub_category_name IS NOT NULL
                      AND TRIM(sub_category_name) != ''
                    LIMIT 1
                ");
                $subCategoryStmt->execute([$pmid]);
                $subCategoryValue = $subCategoryStmt->fetchColumn();
                if (is_string($subCategoryValue) && trim($subCategoryValue) !== '') {
                    $currentSubCategoryName = trim($subCategoryValue);
                }
            } catch (Exception $e) {
                // Ignore subcategory lookup errors and continue with category-level recommendations.
            }
        }
        
        // Build query to find product
        $priceExpr = $hasFinalPrice ? 'v.final_selling_price' : ($hasSellingPrice ? 'v.selling_price' : 'NULL');
        $mrpExpr = $hasMrp ? 'v.mrp' : $priceExpr;
        $variantExpr = $hasVariantName ? 'v.variant_name' : "''";
        $qtyExpr = $hasQuantity ? 'v.quantity' : '9999';
        
        $whereParts = ['p.product_master_id = ?'];
        $whereParams = [$pmid];
        
        if ($hasIsDeleted) {
            $whereParts[] = '(v.is_deleted = 0 OR v.is_deleted IS NULL)';
        }
        
        $whereSql = 'WHERE ' . implode(' AND ', $whereParts);
        
        // Get ALL variants for this shop/product
        $queryAll = "
            SELECT 
                v.id AS variant_id,
                {$priceExpr} AS selling_price,
                {$mrpExpr} AS mrp,
                {$variantExpr} AS variant_name,
                {$qtyExpr} AS quantity
            FROM `$tableName` v
            INNER JOIN `$productsTableName` p ON p.id = v.product_id
            {$whereSql}
            ORDER BY {$priceExpr} ASC
        ";
        
        $stmt = $pdo->prepare($queryAll);
        $stmt->execute($whereParams);
        $allVariants = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $inStockVariants = array_values(array_filter($allVariants, static function ($row) use ($shopOutOfStockThreshold) {
            return (float)($row['quantity'] ?? 0) > $shopOutOfStockThreshold;
        }));
        $hasStock = !empty($inStockVariants);

        // Prefer the cheapest in-stock variant; fall back to the cheapest variant overall.
        $variant = $inStockVariants[0] ?? ($allVariants[0] ?? null);
        
        if ($variant) {
            // AUTO DETECT CATEGORY FROM TABLE NAME
if ($detectedCategory === '') {

    // Remove "_variants"
    $base = preg_replace('/_variants$/', '', $tableName);

    // Get last part = category
    $parts = explode('_', $base);
    $detectedCategory = strtolower(end($parts));

}
            // Get shop details - check what columns exist first
            try {
                $shopColumns = $pdo->query("SHOW COLUMNS FROM shops")->fetchAll(PDO::FETCH_COLUMN);
                $hasLocation = in_array('location', $shopColumns, true);
                $hasAddress = in_array('address', $shopColumns, true);
                $hasPhone = in_array('phone', $shopColumns, true);
                
                $selectCols = ['id', 'shop_name'];
                if ($hasLocation) $selectCols[] = 'location';
                if ($hasAddress) $selectCols[] = 'address';
                if ($hasPhone) $selectCols[] = 'phone';
                
                $shopQuery = "SELECT " . implode(', ', $selectCols) . " FROM shops WHERE id = ?";
                $shopStmt = $pdo->prepare($shopQuery);
                $shopStmt->execute([$shopId]);
                $shop = $shopStmt->fetch(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                $shop = null;
            }
            
            if ($shop) {
                // Extract location from table name if not in database
                $locationFromTable = '';
                if (preg_match('/^([^_]+)_/', $tableName, $matches)) {
                    $locationFromTable = ucfirst(strtolower($matches[1]));
                }
                
                $finalLocation = !empty($shop['location'] ?? '') ? $shop['location'] : $locationFromTable;
                
                // Store ALL variants for this shop
                foreach ($allVariants as $v) {
                    $allVariantsByShop[$shopId][] = [
                        'variant_id' => $v['variant_id'],
                        'selling_price' => $v['selling_price'],
                        'mrp' => $v['mrp'],
                        'variant_name' => $v['variant_name'],
                        'quantity' => $v['quantity'],
                        'table_name' => $tableName
                    ];
                    
                    // Build unique variants list
                    if (!empty($v['variant_name'])) {
                        $uniqueVariants[$v['variant_name']] = true;
                    }
                }
                
                // Add default (cheapest) variant to shop list
                $shopsWithProduct[] = [
                    'shop_id' => $shopId,
                    'shop_name' => $shop['shop_name'],
                    'location' => $finalLocation,
                    'address' => $shop['address'] ?? '',
                    'phone' => $shop['phone'] ?? '',
                    'variant_id' => $variant['variant_id'],
                    'selling_price' => $variant['selling_price'],
                    'mrp' => $variant['mrp'],
                    'variant_name' => $variant['variant_name'],
                    'quantity' => $variant['quantity'],
                    'table_name' => $tableName,
                    'has_stock' => $hasStock
                ];
            }
        }
        
    } catch (Exception $e) {
        continue;
    }
}

// Sort shops by availability first, then by price.
usort($shopsWithProduct, function($a, $b) {
    $aStockRank = !empty($a['has_stock']) ? 0 : 1;
    $bStockRank = !empty($b['has_stock']) ? 0 : 1;
    if ($aStockRank !== $bStockRank) {
        return $aStockRank <=> $bStockRank;
    }

    return $a['selling_price'] <=> $b['selling_price'];
});

// Sort variants properly (250g, 500g, 1kg order)
function getVariantSortValue($variantName) {
    $variantName = strtolower(trim($variantName));
    if (empty($variantName)) return 999999;
    
    // Extract number and unit
    if (preg_match('/^(\d+(?:\.\d+)?)\s*(kg|g|l|ml|litre|ltr)?$/i', $variantName, $matches)) {
        $number = floatval($matches[1]);
        $unit = strtolower($matches[2] ?? '');
        
        // Convert to standard units (grams for weight, ml for volume)
        if ($unit === 'kg') {
            return $number * 1000;
        } elseif ($unit === 'l' || $unit === 'litre' || $unit === 'ltr') {
            return $number * 1000;
        } elseif ($unit === 'g' || $unit === 'ml' || $unit === '') {
            return $number;
        }
    }
    
    return 999999;
}

// Sort unique variants
if (!empty($uniqueVariants)) {
    uksort($uniqueVariants, function($a, $b) {
        $valA = getVariantSortValue($a);
        $valB = getVariantSortValue($b);
        return $valA <=> $valB;
    });
}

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
            $cartQtyByVariant[$cartItemKey] = (int)($cartItem['qty'] ?? 0);
        }
    }
}

$productImage = $productMaster['image_path'] 
    ? image_url($productMaster['image_path']) 
    : asset('images/no-image.png');
$productDescription = trim((string)($productMaster['description'] ?? ''));
$recommendedProducts = [];

$loadRecommendedProducts = function(bool $matchSubCategory) use ($pdo, $variantsTables, $detectedCategory, $pmid, $currentSubCategoryName): array {
    $recommendedByMaster = [];

    foreach ($variantsTables as $tableName) {
        try {
            if ($detectedCategory !== '') {
                $tableCategory = '';
                if (preg_match('/_([^_]+)_variants$/', $tableName, $categoryMatches)) {
                    $tableCategory = strtolower($categoryMatches[1]);
                }

                if ($tableCategory !== $detectedCategory) {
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

            $whereParts = ['p.product_master_id IS NOT NULL', 'p.product_master_id != ?'];
            $params = [$pmid];

            if ($hasQuantity) {
                $whereParts[] = 'v.quantity > 0';
            }
            if ($hasIsDeleted) {
                $whereParts[] = '(v.is_deleted = 0 OR v.is_deleted IS NULL)';
            }
            if ($matchSubCategory && $currentSubCategoryName !== '' && $hasSubCategoryName) {
                $whereParts[] = 'p.sub_category_name = ?';
                $params[] = $currentSubCategoryName;
            }

            $whereSql = 'WHERE ' . implode(' AND ', $whereParts);

            $query = "
                SELECT
                    p.product_master_id,
                    MIN(p.id) AS product_id,
                    MAX({$nameExpr}) AS name,
                    MAX(pm.tamil_name) AS tamil_name,
                    MAX(pm.image_path) AS image_path,
                    MAX(pm.is_prebooking) AS is_prebooking,
                    MIN({$priceExpr}) AS selling_price,
                    MIN({$mrpExpr}) AS mrp
                FROM `$tableName` v
                INNER JOIN `$productsTableName` p ON p.id = v.product_id
                LEFT JOIN product_master pm ON pm.id = p.product_master_id
                {$whereSql}
                GROUP BY p.product_master_id
                ORDER BY RAND()
                LIMIT 18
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
                    !isset($recommendedByMaster[$recommendedPmid]) ||
                    $row['selling_price'] < (float)$recommendedByMaster[$recommendedPmid]['selling_price']
                ) {
                    $recommendedByMaster[$recommendedPmid] = $row;
                }
            }
        } catch (Exception $e) {
            continue;
        }
    }

    $results = array_values($recommendedByMaster);
    if (!empty($results)) {
        shuffle($results);
        $results = array_slice($results, 0, 12);
    }

    return $results;
};

$recommendedProducts = [];
if ($currentSubCategoryName !== '') {
    $recommendedProducts = $loadRecommendedProducts(true);
}
if (empty($recommendedProducts)) {
    $recommendedProducts = $loadRecommendedProducts(false);
}

// Include header after all data processing
require_once __DIR__ . '/includes/header.php';
?>

<!-- Prebooking Modal CSS -->
<link rel="stylesheet" href="<?= asset_version('css/prebooking-modal.css') ?>">

<style>
/* ============================================
   MODERN E-COMMERCE PRODUCT SHOPS PAGE
============================================ */

body {
    background: linear-gradient(135deg, #f5f7fa 0%, #f0f2f5 100%);
}

.product-shops-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px 30px 60px;
    min-height: 100vh;
}
/* ===== SHOP GRID (PRO LAYOUT) ===== */
/* ===== SHOP GRID - 3 PER ROW ===== */
.shops-grid{
    display:grid;
    grid-template-columns: repeat(4, 1fr); /* 3 fixed columns */
    gap: 24px;
}
@media (max-width: 1024px) {
    .shops-grid {
        grid-template-columns: repeat(2, 1fr); /* Tablet = 2 */
        gap:16px;
    }
    /* shop card */


}

@media (max-width: 600px) {
    .shops-grid {
        grid-template-columns: 1fr; /* Mobile = 1 */
    }
}
/* ========== BACK BUTTON ========== */
.back-btn {
    display: block;
    margin: 0 auto 24px;
    padding: 10px 20px;
    background: white;
    color: #670a6e;
    text-decoration: none;
    font-size: 15px;
    font-weight: 600;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    width: fit-content;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
    box-shadow: 0 4px 16px rgba(103, 10, 110, 0.25);
}

/* ========== PRODUCT HEADER ========== */
.product-header {
    display: grid;
    grid-template-columns: 1fr;
    gap: 40px;
    margin-bottom: 40px;
    align-items: stretch;
    justify-content: center;
    animation: fadeInUp 0.6s ease;
}

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.product-image-card {
    position: relative;
    background: #ffffff;
    padding: 30px;
    border-radius: 16px;
    border: 1px solid rgba(247,148,29,0.35);
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 320px;
    box-shadow: 0 6px 24px rgba(0,0,0,0.06);
    transition: all 0.3s ease;
}

.product-image-card:hover {
    box-shadow: 0 10px 35px rgba(0,0,0,0.1);
    border-color: rgba(247,148,29,0.5);
}

.product-image-card img {
    max-width: 100%;
    max-height: 280px;
    width: auto;
    height: auto;
    object-fit: contain;
    display: block;
    transition: transform 0.3s ease;
}

.product-image-card:hover img {
    transform: scale(1.05);
}
.product-image{
    width:100px;
    height:100px;
    margin-top:-11px;
}

.product-info-card {
   display:flex;
flex-direction:column;
align-items:center;
justify-content:center;
text-align:center;
gap:10px;
border-radius:16px;
padding:20px;
    box-shadow: 0 6px 24px rgba(0,0,0,0.06);
    transition: all 0.3s ease;
}

.product-info-card:hover {
    box-shadow: 0 10px 35px rgba(0,0,0,0.1);
}

.product-info-card h1 {
    font-size: 36px;
    font-weight: 800;
    margin: 0 0 12px 0;
    color: #670a6e;
    line-height: 1.2;
    letter-spacing: -0.5px;
}

.product-info-card .tamil-name {
    font-size: 20px;
    color: #777;
    margin-bottom: 25px;
    font-weight: 500;
    font-style: italic;
}

.product-info-card .instruction-text {
    color: #888;
    font-size: 16px;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 15px 20px;
    background: #fef3e7;
    border-left: 4px solid #F7941D;
    border-radius: 8px;
}

.product-info-card .instruction-text::before {
    content: '👇';
    font-size: 22px;
}

/* ========== GLOBAL VARIANT SELECTOR ========== */


.variant-label {
    font-size: 18px;
    font-weight: 700;
    color: #2d3748;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 10px;
}

.variant-label i {
    color: #670a6e;
    font-size: 20px;
}

.variant-buttons-global {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.variant-btn-global {
    padding: 12px 24px;
    background: white;
    border: 2px solid #e2e8f0;
    border-radius: 10px;
    font-size: 16px;
    font-weight: 600;
    color: #4a5568;
    cursor: pointer;
    transition: all 0.3s ease;
    user-select: none;
}

.variant-btn-global:hover {
    border-color: #670a6e;
    background: #f9f4fa;
    transform: translateY(-2px);
    box-shadow: 0 4px 10px rgba(103, 10, 110, 0.15);
}

.variant-btn-global.active {
    background: #670a6e;
    border-color: #670a6e;
    color: white;
    box-shadow: 0 4px 12px rgba(103, 10, 110, 0.3);
}

/* ========== SHOPS LIST TITLE ========== */
.shops-list-title {
    font-size: 24px;
    font-weight: 700;
    margin-bottom: 25px;
    color: #2d3748;
    display: flex;
    align-items: center;
    gap: 12px;
    animation: fadeIn 0.6s ease;
}

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.shops-list-title::before {
    content: '🏪';
    font-size: 28px;
}

.shops-list-title span {
    color: #670a6e;
    font-weight: 800;
}

/* ========== SHOP CARDS ========== */
.shop-card {
    position: relative;
    background: white;
    border: 2px solid #8e24aa;
    border-radius: 18px;
    padding-left: 25px;
    padding-right: 25px;
    padding-bottom: 25px;
    padding-top: 39px;
    margin-bottom: 20px;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    display: block;
    text-decoration: none;
    cursor: pointer;
    color: inherit;
    box-shadow: 
        0 4px 14px rgba(0,0,0,0.08),
        0 1px 3px rgba(0,0,0,0.05);
    overflow: hidden;
    animation: slideInUp 0.5s ease backwards;
    min-height: 120px;
}

.shop-card.is-unavailable {
    background: #f3f4f6;
    border-color: #d1d5db;
    box-shadow:
        0 4px 12px rgba(148, 163, 184, 0.16),
        0 1px 3px rgba(148, 163, 184, 0.12);
}

.shop-card:nth-child(1) { animation-delay: 0.1s; }
.shop-card:nth-child(2) { animation-delay: 0.2s; }
.shop-card:nth-child(3) { animation-delay: 0.3s; }
.shop-card:nth-child(4) { animation-delay: 0.4s; }

@keyframes slideInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.shop-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: linear-gradient(135deg, #670a6e 0%, #F7941D 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
}

.shop-card:hover {
    border-color: #670a6e;
    box-shadow: 
        0 12px 40px rgba(103, 10, 110, 0.2),
        0 4px 12px rgba(103, 10, 110, 0.15);
    transform: translateY(-4px) scale(1.01);
}

.shop-card:hover::before {
    opacity: 1;
}

.shop-card.is-unavailable:hover {
    border-color: #d1d5db;
    box-shadow:
        0 4px 12px rgba(148, 163, 184, 0.16),
        0 1px 3px rgba(148, 163, 184, 0.12);
    transform: none;
}

.shop-card.is-unavailable::before,
.shop-card.is-unavailable:hover::before {
    opacity: 0;
}

.shop-card.is-unavailable .shop-card-header,
.shop-card.is-unavailable .shop-card-actions {
    opacity: 0.62;
}

.shop-card.is-unavailable .discount-badge-top {
    display: none !important;
}

.shop-card.is-unavailable.best-price::after {
    content: none !important;
}

.shop-stock-overlay {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(243, 244, 246, 0.72);
    backdrop-filter: blur(1.5px);
    color: #4b5563;
    font-size: clamp(18px, 2vw, 24px);
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    z-index: 2;
    pointer-events: none;
}

.shop-stock-overlay[hidden] {
    display: none;
}

.shop-card-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
}

/* ========== SHOP INFO ========== */
.shop-info {
    flex: 1;
    
}

.shop-name {
    font-size: 18px;
    font-weight: 700;
    color: #1a202c;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top:10px;
    line-height: 1.3;
}

.shop-name i {
    font-size: 18px;
    background: linear-gradient(135deg, #670a6e 0%, #F7941D 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.shop-location {
    font-size: 15px;
    color: #718096;
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    font-weight: 500;
}

.shop-location i {
    color: #670a6e;
    font-size: 14px;
}

.shop-variant {
    display: inline-flex;
    align-items: center;
    background: linear-gradient(135deg, #f7fafc 0%, #edf2f7 100%);
    padding: 7px 9px;
    border-radius: 10px;
    font-size: 14px;
    color: #4a5568;
    font-weight: 600;
    margin-top: 9px;
    border: 1px solid #e2e8f0;
}

.shop-variant::before {
    content: '📦';
    margin-right: 6px;
}

.shop-address {
    font-size: 13px;
    color: #a0aec0;
    margin-top: 10px;
    line-height: 1.5;
    display: flex;
    align-items: flex-start;
    gap: 6px;
}

.shop-address::before {
    content: '📍';
    font-size: 14px;
}

/* ========== SHOP PRICE ========== */
.shop-price {
    text-align: right;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 6px;
}

.shop-selling-price {
    font-size: 20px;
    font-weight: 900;
    color: #670a6e;
    line-height: 1;
    display: flex;
    align-items: center;
    margin-right:90px;
    margin-top:15px;
    text-shadow: 0 2px 4px rgba(103, 10, 110, 0.1);
}

.shop-mrp {
    font-size: 16px;
    color: #3d103c;
    text-decoration: line-through;
    font-weight: 600;
    margin-right:90px;
    
}

/* ================= BEST PRICE BADGE ================= */

.best-price{
border:2px solid #00c853;
position:relative;
}

/* badge */
.best-price::after{
content:"BEST PRICE";
position:absolute;
top:clamp(8px,1vw,12px);
left:clamp(8px,1vw,12px);

background:#00c853;
color:#fff;

font-size:clamp(9px,1vw,12px);
font-weight:700;

padding:clamp(3px,0.6vw,5px) clamp(10px,1.4vw,14px);
border-radius:6px;

white-space:nowrap;
line-height:1;
}


/* ================= DISCOUNT BADGE ================= */

.discount-badge-inline{
display:inline-flex;
align-items:center;


background:linear-gradient(135deg,#ef4444 0%,#dc2626 100%);
color:#fff;

padding:clamp(2px,0.5vw,4px) clamp(6px,1vw,10px);
border-radius:6px;

font-size:clamp(9px,1vw,11px);
font-weight:700;

box-shadow:0 3px 10px rgba(239,68,68,.25);

animation:pulse 2s ease-in-out infinite;
}

/* fire icon */
.discount-badge-inline::before{
content:"🔥";
font-size:clamp(9px,1vw,11px);

}


/* ================= ANIMATION ================= */

@keyframes pulse{
0%,100%{transform:scale(1);}
50%{transform:scale(1.05);}
}

/* ========== NO SHOPS ========== */
.no-shops {
    text-align: center;
    padding: 60px 30px;
    background: white;
    border-radius: 20px;
    color: #718096;
    box-shadow: 0 4px 14px rgba(0,0,0,0.08);
}

.no-shops i {
    font-size: 64px;
    color: #e2e8f0;
    margin-bottom: 20px;
    display: block;
}

.no-shops p {
    font-size: 18px;
    font-weight: 600;
    margin: 0;
}


/* ========== RESPONSIVE ========== */
@media (max-width: 968px) {
    .product-header {
        grid-template-columns: 1fr;
        gap: 25px;
    }
    
    .product-image-card {
        min-height: 280px;
    }
    
    .product-image-card img {
        max-height: 240px;
    }
}

@media (max-width: 768px) {
    .product-shops-container {
        padding: 20px 20px 40px;
    }
    
    .product-header {
        grid-template-columns: 1fr;
        gap: 20px;
    }
    
    .product-image-card {
        min-height: 250px;
        padding: 20px;
    }
    
    .product-image-card img {
        max-height: 200px;
    }
    
    .product-info-card {
        padding: 5px;
        text-align: center;
    }
    
    .product-info-card h1 {
        font-size: 28px;
    }
    
    .product-info-card .tamil-name {
        font-size: 18px;
    }
    
    .product-info-card .instruction-text {
        font-size: 15px;
    }
    
    .shop-card {
        padding: 20px;
    }
    
    .shop-card-header{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:20px;
    width:100%;
}
    
    .shop-price {
        display:flex;
    flex-direction:column;
    align-items:flex-end;
    text-align:right;
    gap:8px;
    min-width:130px;
    }
    
    .shop-selling-price {
        font-size:32px;
    font-weight:900;
    color:#670a6e;
    display:flex;
    align-items:center;
   
    line-height:1;
    }
    
    .shop-name {
        font-size: 17px;
    }
}

@media (max-width: 480px) {
    .product-info-card h1 {
        font-size: 24px;
    }
    
    .product-info-card .tamil-name {
        font-size: 13px;
    }
    
    .product-info-card .instruction-text {
        font-size: 14px;
        padding: 12px 15px;
    }
    
    .shops-list-title {
        font-size: 20px;
    }
    
    .shop-selling-price {
        font-size: 24px;
    }
    
    .variant-selector-section {
        padding: 18px 28px;
    }
    
    .variant-label {
        font-size: 16px;
    }
    
    .variant-btn-global {
        padding: 10px 18px;
        font-size: 14px;
    }
}
/* ===== ACTION BUTTONS ===== */

.shop-card-actions{
    display:flex;
    gap:10px;
    margin-top:16px;
    align-items:center;
    flex-wrap:nowrap;
}

.qty-control {
    display: inline-flex;   /* ✅ important change */
    align-items: center;
    background: #f0f1f5;
    border-radius: 12px;
    padding: 4px 6px;
    gap: 6px;
    margin-top:0;
    width: fit-content;
    flex:0 0 auto;
    border: 2px solid #e5e5e5;
}

.qty-btn {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 8px;
    background: #16a34a; /* green */
    color: #fff;
    font-size: 18px;
    font-weight: 700;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
}

.qty-btn:hover {
    background: #15803d;
}

.qty-display {
    min-width: 28px;
    text-align: center;
    font-weight: 700;
    font-size: 15px;
    color: #111827;
}

/* ADD TO CART */
.btn-add-cart{
    background:#670a6e;
    color:#fff;
    border:none;
    padding:8px 14px;
    border-radius:8px;
    font-family:inherit;
    font-style:normal;
    font-size:13px;
    font-weight:700;
    cursor:pointer;
    transition:all .2s ease;
}

.btn-add-cart:hover{
    background:#520857;
    transform:translateY(-1px);
}

.btn-add-cart.is-disabled,
.btn-add-cart:disabled {
    background: #cbd5e1;
    color: #475569;
    cursor: not-allowed;
    box-shadow: none;
    transform: none;
}

.btn-add-cart.is-disabled:hover,
.btn-add-cart:disabled:hover {
    background: #cbd5e1;
    transform: none;
}

/* PREBOOKING ACTION BUTTON */
.prebooking-action-btn {
    background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    white-space: nowrap;
    box-shadow: 0 2px 8px rgba(255, 102, 0, 0.3);
}

.prebooking-action-btn:hover {
    background: linear-gradient(135deg, #ff5500 0%, #ff7722 100%);
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(255, 102, 0, 0.4);
}

/* VIEW SHOP */
.btn-view-shop{
    background:#fff;
    color:#670a6e;
    border:1px solid #670a6e;
    padding:8px 14px;
    border-radius:8px;
    font-family:inherit;
    font-style:normal;
    font-size:13px;
    font-weight:700;
    text-decoration:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    white-space:nowrap;
    flex:0 0 auto;
    transition:all .2s ease;
}

.btn-view-shop:hover{
    background:#670a6e;
    color:#fff;
}
/* DISCOUNT BADGE TOP RIGHT */

.discount-badge-top{
position:absolute;
top:10px;
right:10px;

background:linear-gradient(135deg,#ef4444,#dc2626);
color:#fff;

font-size:12px;
font-weight:700;

padding:4px 10px;
border-radius:6px;

box-shadow:0 3px 10px rgba(239,68,68,.25);

display:flex;
align-items:center;
gap:3px;
z-index:5;
animation:pulse 2s ease-in-out infinite;
}

@keyframes pulse{
0%,100%{transform:scale(1);}
50%{transform:scale(1.05);}
}

/* BEST PRICE BADGE */

.best-price{
border:2px solid #00c853;
position:relative;
}

.best-price::after{
content:"BEST PRICE";

position:absolute;
top:10px;
left:10px;

background:#00c853;
color:#fff;

font-size:10px;
font-weight:700;

padding:4px 10px;
border-radius:6px;

white-space:nowrap;
}
/* fire icon */

.discount-badge-top::before{
content:"🔥";
font-size:clamp(9px,1vw,11px);

}
</style>

<?php
$shop_type   = strtolower(trim($_GET['shop_type'] ?? ''));
$subcategory = trim($_GET['subcategory'] ?? '');

// AUTO FALLBACK — USE DETECTED CATEGORY
if ($shop_type === '' && !empty($detectedCategory)) {
    $shop_type = $detectedCategory;
}

$subcategories = [];

if ($shop_type !== '' && !in_array($shop_type, ['featured','popular'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT category_name
            FROM default_shop_categories
            WHERE shop_type = ? AND status = 'active'
            ORDER BY sort_order ASC
        ");
        $stmt->execute([$shop_type]);
        $subcategories = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        $subcategories = [];
    }
}

// Build breadcrumb (show category + subcategory before product)
require_once __DIR__ . '/includes/breadcrumb.php';
$breadcrumbItems = [];

if (!empty($shop_type)) {
    $categoryLabel = ucwords(str_replace(['-', '_'], ' ', $shop_type));
    $breadcrumbItems[] = [
        'label' => $categoryLabel,
        'url' => "products.php?shop_type=" . urlencode($shop_type)
    ];
}

if (!empty($subcategory)) {
    $subcategoryLabel = ucwords(str_replace(['-', '_'], ' ', $subcategory));
    $breadcrumbItems[] = [
        'label' => $subcategoryLabel,
        'url' => "products.php?shop_type=" . urlencode($shop_type) . "&subcategory=" . urlencode($subcategory)
    ];
}

$breadcrumbItems[] = [
    'label' => $productMaster['display_name']
];

echo renderBreadcrumb($breadcrumbItems);
?>
<div class="page-container">
<div class="products-page-layout">

<div class="products-main">
<div class="product-shops-container">
    <a href="javascript:history.back()" class="back-btn">
        <i class="fa fa-arrow-left"></i> Back 
    </a>
    
    <div class="product-header">
        
        <div class="product-info-card">
            <div class="product-hero-media">
                <?= mhnz_render_prebooking_badge($productMaster, 'hero') ?>
                <img class="product-image" src="<?= htmlspecialchars($productImage) ?>" alt="<?= htmlspecialchars($productMaster['display_name']) ?>">
            </div>

            <div class="product-meta-column">
                <h1><?= htmlspecialchars($productMaster['display_name']) ?></h1>
                <?php if (!empty($productMaster['tamil_name'])): ?>
                    <div class="tamil-name"><?= htmlspecialchars($productMaster['tamil_name']) ?></div>
                <?php endif; ?>

                <?php if ($productDescription !== ''): ?>
                    <div class="product-description-card">
                        <div class="product-description-title">Description</div>
                        <p><?= nl2br(htmlspecialchars($productDescription)) ?></p>
                    </div>
                <?php endif; ?>

                <?php if (!empty($uniqueVariants)): ?>
                <div class="variant-selector-section">
                    <div class="variant-label">
                        <i class="fa fa-box"></i> Select Variant:
                    </div>
                    <div class="variant-buttons-global">
                        <?php 
                        $isFirst = true;
                        foreach (array_keys($uniqueVariants) as $vname): 
                        ?>
                            <button 
                                class="variant-btn-global <?= $isFirst ? 'active' : '' ?>" 
                                data-variant="<?= htmlspecialchars($vname) ?>"
                                onclick="selectGlobalVariant('<?= htmlspecialchars($vname, ENT_QUOTES) ?>')">
                                <?= htmlspecialchars($vname) ?>
                            </button>
                        <?php 
                            $isFirst = false;
                        endforeach; 
                        ?>
                    </div>
                </div>
                <?php endif; ?>

                
            </div>
        </div>
    </div>
    
    
    
    <h2 class="shops-list-title">
        Available in <span><?= count($shopsWithProduct) ?></span> 
        <?= count($shopsWithProduct) === 1 ? 'shop' : 'shops' ?>
    </h2>
    
    <?php if (empty($shopsWithProduct)): ?>
        <div class="no-shops">
            <i class="fa fa-store-slash"></i>
            <p>This product is currently not available in any shops.</p>
        </div>
    <?php else: ?>
        <div class="shops-grid">
       <?php foreach ($shopsWithProduct as $i => $shop): 
    $isBest = ($i === 0 && !empty($shop['has_stock'])); // first in-stock shop = best price
            $discount = 0;
            if ($shop['mrp'] > 0 && $shop['mrp'] > $shop['selling_price']) {
                $discount = round((($shop['mrp'] - $shop['selling_price']) / $shop['mrp']) * 100);
            }
            $shopCartKey = function_exists('mhnz_cart_item_key')
                ? mhnz_cart_item_key((int)$shop['variant_id'], (string)($shop['table_name'] ?? ''))
                : (string)((int)$shop['variant_id']);
            $initialQty = $cartQtyByVariant[$shopCartKey] ?? 0;
            $isShopOutOfStock = empty($shop['has_stock']) || (float)($shop['quantity'] ?? 0) <= $shopOutOfStockThreshold;
        ?>
            <div class="shop-card <?= $isBest ? 'best-price' : '' ?> <?= $isShopOutOfStock ? 'is-unavailable' : '' ?>"
            
            data-shop-id="<?= $shop['shop_id'] ?>"
            data-current-variant-id="<?= $shop['variant_id'] ?>"
            data-current-table-name="<?= htmlspecialchars($shop['table_name']) ?>"
            data-stock-state="<?= $isShopOutOfStock ? 'out' : 'in' ?>"
            onclick="handleShopCardClick(event, <?= $shop['shop_id'] ?>)">
            <div class="shop-stock-overlay" id="shop-<?= $shop['shop_id'] ?>-stock-overlay" <?= $isShopOutOfStock ? '' : 'hidden' ?>>Out of Stock</div>
            <?php if ($discount > 0): ?>
<div class="discount-badge-top" id="shop-<?= $shop['shop_id'] ?>-discount">
 <?= $discount ?>% OFF
</div>
<?php endif; ?>
                
                <div class="shop-card-header" style="display:flex;align-items:flex-start;justify-content:space-between;width:100%;">
                    <div class="shop-info">
                        <div class="shop-name">
                            <i class="fa fa-store"></i>
                            <?= htmlspecialchars($shop['shop_name']) ?>
                        </div>
                        <?php if (!empty($shop['location'])): ?>
                            <div class="shop-location">
                                <i class="fa fa-map-marker-alt"></i>
                                <?= htmlspecialchars($shop['location']) ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($shop['variant_name'])): ?>
                            <span class="shop-variant" id="shop-<?= $shop['shop_id'] ?>-variant"><?= htmlspecialchars($shop['variant_name']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($shop['address'])): ?>
                            <div class="shop-address"><?= htmlspecialchars($shop['address']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div style="display:flex;flex-direction:row;align-items:center;">
                        <div class="shop-price">
                            <div class="shop-selling-price" id="shop-<?= $shop['shop_id'] ?>-price">
                                ₹<span class="price-value"><?= number_format($shop['selling_price'], 2) ?></span>
                                
                            </div>
                            <?php if ($discount > 0): ?>
                                <div class="shop-mrp" id="shop-<?= $shop['shop_id'] ?>-mrp">₹<?= number_format($shop['mrp'], 2) ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="shop-card-actions">
    <?php if (!empty($productMaster['is_prebooking']) && strtolower($productMaster['is_prebooking']) === 'yes'): ?>
        <!-- Prebooking Product - Show Prebooking Button -->
        <?php
        // Prepare variants for this shop
        $shopVariants = $allVariantsByShop[$shop['shop_id']] ?? [];
        $variantsJson = [];
        foreach ($shopVariants as $v) {
            $variantsJson[] = [
                'name' => $v['variant_name'],
                'price' => (float)$v['selling_price']
            ];
        }
        ?>
        <button
            type="button"
            class="prebooking-action-btn"
            style="flex: 1;"
            onclick="openPrebookingModal({id: <?= $pmid ?>, name: '<?= addslashes($productMaster['display_name']) ?>', tamil_name: '<?= addslashes($productMaster['tamil_name'] ?? '') ?>', price: <?= $shop['selling_price'] ?>, image: '<?= addslashes(image_url($productMaster['image_path'])) ?>', shop_id: <?= $shop['shop_id'] ?>, shop_name: '<?= addslashes($shop['shop_name']) ?>', variants: <?= htmlspecialchars(json_encode($variantsJson), ENT_QUOTES) ?>})">
            <i class="fa fa-calendar-check"></i> Pre-Book Now
        </button>
    <?php else: ?>
        <!-- Regular Product - Show Add to Cart -->
        <button
            class="btn-add-cart shop-add-btn <?= $isShopOutOfStock ? 'is-disabled' : '' ?>"
            id="shop-<?= $shop['shop_id'] ?>-add-btn"
            style="<?= $isShopOutOfStock ? 'display:inline-flex;' : ($initialQty > 0 ? 'display:none;' : '') ?>"
            <?= $isShopOutOfStock ? 'disabled' : '' ?>
            onclick="event.stopPropagation(); addToCart(<?= $pmid ?>, <?= $shop['shop_id'] ?>, <?= $shop['variant_id'] ?>, '<?= htmlspecialchars($shop['table_name'], ENT_QUOTES) ?>')">
            <?= $isShopOutOfStock ? 'Out of Stock' : 'Add' ?>
        </button>

        <div class="qty-control" id="shop-<?= $shop['shop_id'] ?>-qty-control" style="display: <?= (!$isShopOutOfStock && $initialQty > 0) ? 'inline-flex' : 'none' ?>;">
            <button class="qty-btn" id="shop-<?= $shop['shop_id'] ?>-qty-minus" onclick="event.stopPropagation(); changeShopQty(<?= $shop['shop_id'] ?>, <?= $shop['variant_id'] ?>, '<?= htmlspecialchars($shop['table_name'], ENT_QUOTES) ?>', -1)">-</button>
            <span class="qty-display" id="shop-<?= $shop['shop_id'] ?>-qty"><?= $initialQty > 0 ? $initialQty : 1 ?></span>
            <button class="qty-btn" id="shop-<?= $shop['shop_id'] ?>-qty-plus" onclick="event.stopPropagation(); changeShopQty(<?= $shop['shop_id'] ?>, <?= $shop['variant_id'] ?>, '<?= htmlspecialchars($shop['table_name'], ENT_QUOTES) ?>', 1)">+</button>
        </div>
    <?php endif; ?>

    <a href="product-shop-view.php?shop_id=<?= $shop['shop_id'] ?>"
       class="btn-view-shop">
        View All
    </a>
    </div>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($recommendedProducts)): ?>
        <?php
        $recommendedCaption = 'More products you may like';
        if ($currentSubCategoryName !== '') {
            $recommendedCaption = 'More picks from ' . $currentSubCategoryName;
        } elseif ($detectedCategory !== '') {
            $recommendedCaption = 'More ' . ucwords(str_replace('_', ' ', $detectedCategory)) . ' you may like';
        }
        ?>
        <section class="product-section recommended-section recommended-section--aligned">
            <div class="product-section-header">
                <div>
                    <h2>Recommended for You</h2>
                    <p class="recommended-caption"><?= htmlspecialchars($recommendedCaption) ?></p>
                </div>
            </div>

            <div class="product-scroll-wrap">
                <button class="product-scroll-btn left" type="button">‹</button>

                <div class="product-row">
                    <?php foreach ($recommendedProducts as $recommended): ?>
                        <?php
                        $recommendedDiscount = 0;
                        if (
                            !empty($recommended['mrp']) &&
                            (float)$recommended['mrp'] > 0 &&
                            (float)$recommended['mrp'] > (float)$recommended['selling_price']
                        ) {
                            $recommendedDiscount = round((((float)$recommended['mrp'] - (float)$recommended['selling_price']) / (float)$recommended['mrp']) * 100);
                        }

                        $recommendedImage = !empty($recommended['image_path'])
                            ? image_url($recommended['image_path'])
                            : asset('images/no-image.png');
                        ?>
                        <a class="product-card" href="product_shops.php?pmid=<?= (int)$recommended['product_master_id'] ?>">
                            <div class="product-image-box">
                                <?php if ($recommendedDiscount > 0): ?>
                                    <span class="discount-badge"><?= $recommendedDiscount ?>% OFF</span>
                                <?php endif; ?>
                                <?= mhnz_render_prebooking_badge($recommended, 'card') ?>
                                <img src="<?= htmlspecialchars($recommendedImage) ?>" alt="<?= htmlspecialchars($recommended['name']) ?>">
                            </div>

                            <div class="product-name">
                                <div class="product-name-text"><?= htmlspecialchars($recommended['name']) ?></div>
                                <?php if (!empty($recommended['tamil_name'])): ?>
                                    <div class="product-tamil-name"><?= htmlspecialchars($recommended['tamil_name']) ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="price">₹<?= number_format((float)$recommended['selling_price'], 2) ?></div>

                            <?php if ($recommendedDiscount > 0): ?>
                                <div class="price-row">
                                    <span class="mrp">₹<?= number_format((float)$recommended['mrp'], 2) ?></span>
                                </div>
                            <?php endif; ?>

                            <span class="recommended-shop-cta">View Shops</span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <button class="product-scroll-btn right" type="button">›</button>
            </div>
        </section>
    <?php endif; ?>
</div> <!-- product-shops-container -->
</div> <!-- products-main -->
</div> <!-- products-page-layout -->
</div> <!-- page-container -->
<script>
// Pass PHP data to JavaScript
const shopVariants = <?= json_encode($allVariantsByShop) ?>;
const cartQuantities = <?= json_encode($cartQtyByVariant) ?>;
const pmid = <?= $pmid ?>;
const shopOutOfStockThreshold = <?= json_encode($shopOutOfStockThreshold) ?>;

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

document.querySelectorAll('.product-scroll-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const wrap = this.parentElement;
        const row = wrap.querySelector('.product-row');
        if (!row) {
            return;
        }

        const direction = this.classList.contains('left') ? -1 : 1;
        row.scrollBy({
            left: direction * 320,
            behavior: 'smooth'
        });
    });
});

function updateShopUI(shopId, variantId, tableName, qty) {
    const card = document.querySelector(`.shop-card[data-shop-id="${shopId}"]`);
    const addBtn = document.getElementById(`shop-${shopId}-add-btn`);
    const qtyControl = document.getElementById(`shop-${shopId}-qty-control`);
    const qtyDisplay = document.getElementById(`shop-${shopId}-qty`);
    const minusBtn = document.getElementById(`shop-${shopId}-qty-minus`);
    const plusBtn = document.getElementById(`shop-${shopId}-qty-plus`);
    const overlay = document.getElementById(`shop-${shopId}-stock-overlay`);

    if (card) {
        card.classList.remove('is-unavailable');
        card.dataset.stockState = 'in';
    }
    if (overlay) {
        overlay.hidden = true;
        overlay.textContent = 'Out of Stock';
    }

    if (qty > 0) {
        if (addBtn) {
            addBtn.style.display = 'none';
            addBtn.disabled = false;
            addBtn.classList.remove('is-disabled');
            addBtn.textContent = 'Add';
        }
        if (qtyControl) qtyControl.style.display = 'inline-flex';
        if (qtyDisplay) qtyDisplay.textContent = qty;
        if (minusBtn) minusBtn.onclick = function(event) { event.stopPropagation(); changeShopQty(shopId, variantId, tableName, -1); };
        if (plusBtn) plusBtn.onclick = function(event) { event.stopPropagation(); changeShopQty(shopId, variantId, tableName, 1); };
    } else {
        if (addBtn) {
            addBtn.style.display = 'inline-flex';
            addBtn.disabled = false;
            addBtn.classList.remove('is-disabled');
            addBtn.textContent = 'Add';
            addBtn.onclick = function(event) { event.stopPropagation(); addToCart(pmid, shopId, variantId, tableName); };
        }
        if (qtyControl) qtyControl.style.display = 'none';
        if (qtyDisplay) qtyDisplay.textContent = '0';
    }
}

function setShopUnavailableState(shopId, status = 'out') {
    const card = document.querySelector(`.shop-card[data-shop-id="${shopId}"]`);
    const addBtn = document.getElementById(`shop-${shopId}-add-btn`);
    const qtyControl = document.getElementById(`shop-${shopId}-qty-control`);
    const overlay = document.getElementById(`shop-${shopId}-stock-overlay`);
    const overlayText = 'Out of Stock';
    const buttonText = 'Out of Stock';

    if (card) {
        card.classList.add('is-unavailable');
        card.dataset.stockState = status;
    }
    if (overlay) {
        overlay.hidden = false;
        overlay.textContent = overlayText;
    }
    if (qtyControl) {
        qtyControl.style.display = 'none';
    }
    if (addBtn) {
        addBtn.style.display = 'inline-flex';
        addBtn.disabled = true;
        addBtn.classList.add('is-disabled');
        addBtn.textContent = buttonText;
        addBtn.onclick = function(event) {
            event.stopPropagation();
            return false;
        };
    }
}

// Global variant selector function
function selectGlobalVariant(variantName) {
    // Update button states
    document.querySelectorAll('.variant-btn-global').forEach(btn => {
        if (btn.dataset.variant === variantName) {
            btn.classList.add('active');
        } else {
            btn.classList.remove('active');
        }
    });
    
    // Update all shop cards
    document.querySelectorAll('.shop-card').forEach(card => {
        const shopId = parseInt(card.dataset.shopId);
        const variants = shopVariants[shopId];
        
        if (!variants || variants.length === 0) return;
        
        const matchingVariant = variants.find(v => v.variant_name === variantName);
        
        if (matchingVariant) {
            const priceElem = card.querySelector('.price-value');
            if (priceElem) {
                priceElem.textContent = parseFloat(matchingVariant.selling_price).toFixed(2);
            }
            
            const mrpElem = document.getElementById(`shop-${shopId}-mrp`);
            const sellingPrice = parseFloat(matchingVariant.selling_price);
            const mrp = parseFloat(matchingVariant.mrp);
            
            if (mrpElem && mrp > sellingPrice) {
                mrpElem.textContent = '₹' + mrp.toFixed(2);
                mrpElem.style.display = 'block';
            } else if (mrpElem) {
                mrpElem.style.display = 'none';
            }
            
            const discountElem = document.getElementById(`shop-${shopId}-discount`);
            if (mrp > sellingPrice) {
                const discount = Math.round(((mrp - sellingPrice) / mrp) * 100);
                if (discountElem) {
                    discountElem.textContent = discount + '% OFF';
                    discountElem.style.display = 'inline-block';
                } else {
                    const priceContainer = document.getElementById(`shop-${shopId}-price`);
                    if (priceContainer) {
                        const newDiscountBadge = document.createElement('span');
                        newDiscountBadge.className = 'discount-badge-top';
                        newDiscountBadge.id = `shop-${shopId}-discount`;
                        newDiscountBadge.textContent = discount + '% OFF';
                        priceContainer.appendChild(newDiscountBadge);
                    }
                }
            } else if (discountElem) {
                discountElem.style.display = 'none';
            }
            
            const variantElem = document.getElementById(`shop-${shopId}-variant`);
            if (variantElem) {
                variantElem.textContent = matchingVariant.variant_name;
            }
            card.dataset.currentVariantId = matchingVariant.variant_id;
            card.dataset.currentTableName = matchingVariant.table_name;
            
            const quantity = parseFloat(matchingVariant.quantity || 0);
            if (quantity > shopOutOfStockThreshold) {
                const currentQty = cartQuantities[getCartItemKey(matchingVariant.variant_id, matchingVariant.table_name)] || 0;
                updateShopUI(shopId, matchingVariant.variant_id, matchingVariant.table_name, currentQty);
            } else {
                setShopUnavailableState(shopId, 'out');
            }
        } else {
            setShopUnavailableState(shopId, 'missing');
        }
    });
}
    
function handleShopCardClick(event, shopId) {
    // Don't navigate if clicking on buttons or interactive elements
    const target = event.target;
    const isButton = target.tagName === 'BUTTON' || target.closest('button');
    const isInteractive = target.closest('.shop-add-btn, .qty-control, .prebooking-action-btn');
    
    if (isButton || isInteractive) {
        // Let the button handle its own click
        return;
    }
    
    // Otherwise, navigate to shop view
    goToShop(shopId);
}

function goToShop(shopId) {
    window.location.href = "product-shop-view.php?shop_id=" + shopId;
}

function changeShopQty(shopId, variantId, tableName, delta) {
    const qtyDisplay = document.getElementById(`shop-${shopId}-qty`);
    const currentQty = parseInt(qtyDisplay?.innerText) || 1;
    const newQty = Math.max(0, currentQty + delta);

    if (newQty > 6) {
        showCartToast('Maximum 6 items allowed', 'error');
        return;
    }

    updateShopQuantity(shopId, variantId, tableName, newQty);
}

function updateShopQuantity(shopId, variantId, tableName, qty) {
    fetch(BASE_CONFIG.ajax('cart_actions.php'), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: `action=update&variant_id=${variantId}&table_name=${encodeURIComponent(tableName || '')}&qty=${qty}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.ok) {
            const itemKey = getCartItemKey(variantId, tableName);
            cartQuantities[itemKey] = qty > 0 ? qty : 0;
            updateShopUI(shopId, variantId, tableName, qty);
            if (typeof window.updateCartCount === 'function' && data.count !== undefined) {
                window.updateCartCount(data.count);
            }
            showCartToast(qty > 0 ? 'Product added to cart' : 'Item removed');
        } else {
            showCartToast(data.error || 'Update failed', 'error');
        }
    })
    .catch(err => {
        console.error(err);
        showCartToast('❌ Error updating cart', 'error');
    });
}

/* =====================================
   CART TOAST NOTIFICATION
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

function addToCart(pmid, shopId, variantId, tableName, forceReplace = false) {
    fetch(BASE_CONFIG.ajax('cart_actions.php'), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: `action=add&pmid=${pmid}&shop_id=${shopId}&variant_id=${variantId}&table_name=${encodeURIComponent(tableName)}&qty=1${forceReplace ? '&force_replace=1' : ''}`
    })
    .then(res => res.json())
    .then(data => {
        if (window.handleCartReplaceResponse && window.handleCartReplaceResponse(data, function() {
            addToCart(pmid, shopId, variantId, tableName, true);
        })) {
            return;
        }

        if (data.ok) {
            if (data.replaced_cart && window.clearCartStateMap) {
                window.clearCartStateMap(cartQuantities);
            }

            const itemKey = getCartItemKey(variantId, tableName);
            const nextQty = Number((data.item && data.item.qty) || 0) || ((cartQuantities[itemKey] || 0) + 1);
            cartQuantities[itemKey] = nextQty;
            const activeVariantButton = document.querySelector('.variant-btn-global.active');
            if (activeVariantButton) {
                selectGlobalVariant(activeVariantButton.dataset.variant);
            } else {
                updateShopUI(shopId, variantId, tableName, nextQty);
            }
            showCartToast('✅ Product added to cart');
            if (typeof window.updateCartCount === 'function' && data.count !== undefined) {
                window.updateCartCount(data.count);
            }
        } else {
            showCartToast('❌ ' + (data.error || 'Error adding to cart'), 'error');
        }
    })
    .catch(err => {
        console.error(err);
        showCartToast('❌ Error adding to cart', 'error');
    });
}
const initialVariantButton = document.querySelector('.variant-btn-global.active');
if (initialVariantButton) {
    selectGlobalVariant(initialVariantButton.dataset.variant);
}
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
    /* SHOP CARD HEADER LAYOUT */
    @media (max-width: 1024px) {
    .shops-grid {
        grid-template-columns: repeat(2, 1fr); /* Tablet = 2 */
        gap:16px;
    }
}
.shop-card-header{
display:flex;
justify-content:space-between;
align-items:flex-start;
gap:10px;
flex-wrap:nowrap;
}

/* LEFT INFO */
.shop-info{
flex:1;
}

/* RIGHT PRICE BLOCK */
.shop-price{
display:flex;
flex-direction:column;
align-items:flex-end;
gap:2px;
}

/* PRICE ROW */
.shop-selling-price{
display:flex;
align-items:center;
gap:6px;
font-weight:700;
font-size:16px;
}

/* DISCOUNT BADGE */
.discount-badge-top{
display:inline-flex;
align-items:center;


background:linear-gradient(135deg,#ef4444,#dc2626);
color:#fff;

font-size:12px;
padding:2px 12px;
border-radius:5px;

box-shadow:0 2px 8px rgba(239,68,68,.25);
animation:pulse 2s ease-in-out infinite;
}

.discount-badge-inline::before{
content:"🔥";
margin-right:3px;
}
.best-price{
    border:2px solid #00c853;
    position:relative;
    
}

.best-price::after{
content:"BEST PRICE";
position:absolute;
top:10px;
left:10px;
background:#00c853;
color:#fff;

font-size:10px;
font-weight:700;

padding:4px 8px;
border-radius:5px;
marigin-bottom:10px;

/* IMPORTANT FIX */
white-space:nowrap;   /* break ஆகாது */
line-height:1;
}



.products-page-layout{
display:flex;
align-items:flex-start;
gap:20px;
flex-wrap:nowrap;   /* sidebar drop ஆகாமல் prevent */
width:100%;
}
@media (max-width:1024px){

}
/* ================= PRODUCT HEADER ================= */
.product-header{
display:flex;
align-items:stretch;   /* முக்கியம் */
gap:16px;
}

/* IMAGE CARD */

.product-image-card{
flex:0 0 clamp(110px,16vw,140px);
max-width:clamp(110px,16vw,140px);

display:flex;
align-items:center;
justify-content:center;

height:100%;          /* auto adjust */
}

/* IMAGE */

.product-image-card img{
width:100%;
height:auto;
object-fit:contain;
border-radius:8px;
}


/* PRODUCT INFO */

.product-info-card{
flex:1;
min-width:0;
}

/* PRODUCT TITLE */

.product-info-card h1{
font-size:clamp(16px,2.2vw,20px);
margin-bottom:4px;
}

/* TAMIL NAME */

.tamil-name{
font-size:clamp(12px,1.6vw,14px);
margin-bottom:6px;
}


/* ================= VARIANT SELECTOR ================= */

.variant-selector-section{
margin-top:6px;
}

.variant-label{
font-size:clamp(11px,1.5vw,13px);
margin-bottom:5px;
}

/* BUTTON CONTAINER */

.variant-buttons-global{
display:flex;
flex-wrap:wrap;
gap:clamp(4px,1vw,6px);
}

/* BUTTON */

.variant-btn-global{
font-size:clamp(11px,1.4vw,12px);
padding:clamp(4px,1vw,6px) clamp(8px,1.5vw,10px);
border-radius:6px;
}

@media (min-width:600px) and (max-width:900px){
        .breadcrumb-nav {
    background: none;
    border-bottom: 1px solid #e5e7eb;
    padding: 12px 0;
    margin-bottom: 20px;
    margin-top:-51px;
}
    .product-shops-container {
        padding: 0px 20px 40px;
    }
}
@media (min-width:400px) and (max-width:500px){
.qty-display {
    min-width: 15px !important;
    text-align: center;
}
.qty-btn {
    width: 29px !important;
    height: 28px !important;
}
.qty-control {
    display: inline-flex;
    align-items: center;
    background: #f0f1f5;
    border-radius: 12px;
    padding: 4px 1px !important;
    gap: 4px !important;
}
    .btn-view-shop {
        font-size: 12px;
        padding: 6px 7px !important;
    }
}
@media (min-width:800px) and (max-width:900px){
    .qty-control {
    display: inline-flex;
    align-items: center;
    background: #f0f1f5;
    border-radius: 12px;
    padding: 2px 4px !important;
    gap: 4px !important;
}
.qty-display {
    min-width: 23px !important;
}

}

@media (min-width:400px) and (max-width:600px){

/* main */

.products-main{
flex:1;
min-width:0;
}

/* product header */

.product-header{
display:flex;
flex-direction:row;
align-items:center;
gap:10px;
}

/* image */
   


/* info */

.product-info-card{
flex:1;
min-width:100%;
margin-right:0px;
}

/* title */

.product-info-card h1{
font-size:16px;
margin-bottom:4px;
}
.product-image{
    width:60px;
    height:60px;
    
display:block;
margin:10px auto; 
}

.tamil-name{
font-size:12px;
margin-bottom:4px;
}

/* variant buttons */

.variant-selector-section{
margin-top:4px;
}

.variant-label{
font-size:11px;
margin-bottom:4px;
}

.variant-buttons-global{
display:flex;
 
flex-wrap: nowrap;
gap:7px;
}

.variant-btn-global{
font-size:11px;
padding:4px 8px;
border-radius:5px;
}

/* shops grid */

.shops-grid{
display:grid;
grid-template-columns:repeat(2,1fr) !important;
gap:10px;
}
.shops-list-title{
font-size:16px;
display:flex;
align-items:center;
gap:1px;
min-width:100%;
white-space:nowrap;     /* line break ஆகாது */
overflow:hidden;
text-overflow:ellipsis;

}

.shops-list-title span{
font-weight:700;
}

/* shop card */

.shop-card{
padding:8px;
border-radius:8px;
}

.shop-name{
font-size:13px;
margin-top:25px;
}

.shop-location{
font-size:11px;
}

.shop-selling-price{
font-size:14px;
margin-top:25px;
}

.shop-mrp{
font-size:13px;
}

.shop-card-actions{
display:flex;
gap:8px;
margin-top:6px;
}

.btn-add-cart{
font-size:12px;
padding:6px 10px;
}

.btn-view-shop{
font-size:12px;
padding:6px 10px;
}
/* DISCOUNT BADGE MOBILE FIX */

.discount-badge-top{
padding:1px 5px;
font-size:9px;
top:9px;
right:8px;
}

}
/* ===== EXTRA SMALL MOBILE (≤400px) ===== */

@media (max-width:399px){

.page-container{
padding-left:4px !important;
padding-right:4px !important;
margin-left:0 !important;
margin-right:0 !important;
}
.products-page-layout {
    display:flex;
gap:3px;
flex-wrap:nowrap;
overflow-x:hidden; 
   
}
.products-main {
    flex: 1;
    height: 100%;
    overflow-y: auto;
    scrollbar-width: none;
    -ms-overflow-style: none;
}
    .products-page-layout
 {
        display: flex;
        gap: 3px;
        flex-wrap: nowrap;
        overflow-x: hidden;
        margin-right:-2px;
    }
.product-shops-container {
        padding: 20px 6px 40px;
    }
  

/* product header */

.product-header{
display:flex;
flex-direction:row;
align-items:center;
gap:10px;
}

/* image */



/* info */

.product-info-card{
flex:1;
min-width:100%;
margin-right:11px;
}

/* title */

.product-info-card h1{
font-size:16px;
margin-bottom:4px;
}
.product-image{
    width:60px;
    height:60px;
   
    margin-top:-20px;
}

.tamil-name{
font-size:12px;
margin-bottom:4px;
}

/* variant buttons */

.variant-selector-section{
margin-top:4px;
}

.variant-label{
font-size:11px;
margin-bottom:4px;
}


.variant-buttons-global {
    display: flex;
    flex-wrap: nowrap;
    gap: clamp(-2px, 11vw, -1px);
}
/* shops grid */

.shops-grid{
display:grid;
grid-template-columns:1fr;
gap:10px;
}
.shops-list-title{
font-size:16px;
display:flex;
align-items:center;
gap:1px;
min-width:100%;
white-space:nowrap;     /* line break ஆகாது */
overflow:hidden;
text-overflow:ellipsis;

}

.shops-list-title span{
font-weight:700;
}

/* shop card */

.shop-card{
padding:8px;
border-radius:8px;
}

.shop-name{
font-size:15px;
margin-top:25px;
}

.shop-location{
font-size:11px;
}

.shop-selling-price{
font-size:14px;
margin-top:25px;
}

.shop-mrp{
font-size:13px;
}

.shop-card-actions{
display:flex;
gap:8px;
margin-top:6px;
}

.btn-add-cart{
font-size:12px;
padding:6px 10px;
}

.btn-view-shop{
font-size:12px;
padding:6px 10px;
}
/* DISCOUNT BADGE MOBILE FIX */

.discount-badge-top{
padding:1px 5px;
font-size:9px;
top:9px;
right:8px;
}

}


</style>
<style>
.product-shops-container .product-header{
    margin-bottom: 32px;
}

.product-shops-container .product-info-card{
    display: grid;
    grid-template-columns: minmax(280px, 34%) minmax(0, 1fr);
    align-items: stretch;
    gap: clamp(24px, 3vw, 40px);
    padding: clamp(28px, 4vw, 42px);
    background: linear-gradient(135deg, #ffffff 0%, #fffdfc 100%);
    border: 1px solid rgba(247, 148, 29, 0.18);
    border-radius: 28px;
}

.product-shops-container .product-hero-media{
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 340px;
    padding: 0px;
    border-radius: 24px;
    background: linear-gradient(135deg, #fff8f2 0%, #ffffff 48%, #f8f4fb 100%);
    box-shadow: inset 0 0 0 1px rgba(103, 10, 110, 0.06);
}

.product-shops-container .prebooking-only-ribbon--hero{
    --prebooking-ribbon-scale: 1.08;
    --prebooking-ribbon-width: 264px;
    --prebooking-ribbon-height: 96px;
    --prebooking-ribbon-top: 74%;
    --prebooking-ribbon-title-size: 32px;
    --prebooking-ribbon-tag-size: 20px;
    max-width: calc(100% - 14px);
}

.product-shops-container .prebooking-only-ribbon--hero .prebooking-only-ribbon__plate{
    padding: 0 clamp(20px, 2.1vw, 26px) clamp(14px, 1.4vw, 18px) 0;
}

.product-shops-container .prebooking-only-ribbon--hero .prebooking-only-ribbon__tag{
    right: clamp(14px, 1.2vw, 18px);
    bottom: 1px;
    font-size: clamp(14px, 1.15vw, 18px);
}

.product-shops-container .product-image{
    width: min(100%, 320px);
    max-height: 320px;
    height: auto;
    margin: 0;
    object-fit: contain;
    display: block;
   filter: drop-shadow(0 16px 30px rgba(103, 10, 110, 0.10));
}

.product-shops-container .product-meta-column{
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    justify-content: center;
    gap: 9px;
    min-width: 0;
}

.product-shops-container .product-info-card h1{
    margin: 0;
    text-align: left;
    font-size: clamp(30px, 3vw, 40px);
}

.product-shops-container .product-info-card .tamil-name{
    margin: 0;
    text-align: left;
    font-size: clamp(22px, 2.1vw, 30px);
    color: #8a6d51;
}

.product-shops-container .variant-selector-section{
    width: 100%;
    margin-top: 8px;
    padding: 20px 22px;
    border-radius: 18px;
    background: #faf7fc;
    border: 1px solid rgba(103, 10, 110, 0.08);
}

.product-shops-container .variant-label{
    margin-bottom: 12px;
}

.product-shops-container .variant-buttons-global{
    justify-content: flex-start;
}

.product-shops-container .product-description-card{
    width: 100%;
    padding: 18px 20px;
    border-radius: 18px;
    background: linear-gradient(180deg, #fff7ed 0%, #ffffff 100%);
    border: 1px solid rgba(247, 148, 29, 0.18);
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
}

.product-shops-container .product-description-title{
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #a16207;
}

.product-shops-container .product-description-card p{
    margin: 0;
    font-size: 15px;
    line-height: 1.7;
    color: #475569;
    text-align: justify;
}

.product-shops-container .product-section{
    max-width: none;
    margin: 40px 0 0;
    padding: 0;
}

.product-shops-container .recommended-section{
    padding: clamp(20px, 3vw, 28px);
    border-radius: 28px;
    background: linear-gradient(135deg, #fffdf8 0%, #fff8ef 48%, #ffffff 100%);
    border: 1px solid rgba(247, 148, 29, 0.18);
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.06);
}

.product-shops-container .recommended-section .product-section-header{
    margin-bottom: 18px;
}

.product-shops-container .recommended-section .product-section-header h2{
    margin-bottom: 6px;
}

.product-shops-container .recommended-caption{
    margin: 0;
    font-size: 14px;
    color: #64748b;
}

.product-shops-container .recommended-section .product-scroll-wrap{
    padding: 0 50px;
}

.product-shops-container .recommended-section .product-row{
    padding: 8px 0 10px;
}

.product-shops-container .recommended-section .product-card{
    min-height: 320px;
    color: inherit;
}

.product-shops-container .recommended-section .product-name{
    min-height: 62px;
}

.product-shops-container .recommended-shop-cta{
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    margin-top: 12px;
    padding: 10px 14px;
    border-radius: 12px;
    background: linear-gradient(135deg, #670a6e 0%, #8e24aa 100%);
    color: #ffffff;
    font-size: 14px;
    font-weight: 700;
    letter-spacing: 0.01em;
}

.variant-label{
    font-size: clamp(11px, 2.5vw, 16px);
}

.variant-buttons-global{
    display:flex;
    flex-wrap:wrap;
    gap: clamp(4px, 1vw, 10px);
}

.variant-btn-global{
    font-size: clamp(10px, 2.5vw, 14px);
    padding: clamp(4px, 1vw, 10px) clamp(6px, 1.5vw, 14px);
    border-radius: 6px;
}

@media (max-width: 900px){
    .product-shops-container .prebooking-only-ribbon--hero{
        --prebooking-ribbon-scale: 0.9;
        --prebooking-ribbon-top: 73%;
        --prebooking-ribbon-title-size: 24px;
        --prebooking-ribbon-tag-size: 16px;
    }

    .product-shops-container .prebooking-only-ribbon--hero .prebooking-only-ribbon__plate{
        padding: 0 16px 10px 0;
    }

    .product-shops-container .prebooking-only-ribbon--hero .prebooking-only-ribbon__tag{
        right: 11px;
        font-size: 14px;
    }

    .product-shops-container .product-info-card{
    display:grid;
    
    grid-template-columns: 
        minmax(90px, 28%)   /* image small in mobile */
        minmax(0, 1fr);     /* content */

    align-items:center;
    gap: clamp(10px, 2vw, 30px);
}

    .product-shops-container .product-hero-media{
        min-height: 260px;
        overflow: visible;
    }

    .product-shops-container .product-meta-column{
        align-items: center;
        text-align: center;
    }

    .product-shops-container .product-info-card h1,
    .product-shops-container .product-info-card .tamil-name{
        text-align: center;
    }

    .product-shops-container .variant-selector-section,
    .product-shops-container .product-description-card{
        text-align: left;
    }

    .product-shops-container .recommended-section .product-scroll-wrap{
        padding: 0 42px;
    }
}


/* ================= MOBILE ONLY (NEW LAYOUT) ================= */

@media (max-width: 600px){
    .product-shops-container .prebooking-only-ribbon--hero{
        --prebooking-ribbon-scale: 0.82;
        --prebooking-ribbon-top: 74%;
        --prebooking-ribbon-title-size: 21px;
        --prebooking-ribbon-tag-size: 14px;
    }

    .product-shops-container .prebooking-only-ribbon--hero .prebooking-only-ribbon__plate{
        padding: 0 14px 8px 0;
    }

    .product-shops-container .prebooking-only-ribbon--hero .prebooking-only-ribbon__tag{
        right: 10px;
        bottom: -2px;
        font-size: 13px;
    }

/* FORCE 2 COLUMN */
.product-shops-container .product-info-card{
    display:grid !important;

    grid-template-columns:
        minmax(80px, 30%)
        minmax(0, 1fr);

    align-items:center;
    gap: 10px;

    padding: 12px;
    border-radius: 14px;
}

/* IMAGE FIX */
.product-shops-container .product-hero-media{
    display:flex;
    align-items:center;
    justify-content:center;

    min-height: 132px;
    padding: 8px 4px 20px;
    overflow: visible;
}

.product-shops-container .product-image{
    width:min(100%, 112px);
    max-height: 112px;
    object-fit:contain;
}

/* RIGHT CONTENT */
.product-shops-container .product-meta-column{
    display:flex;
    flex-direction:column;
    align-items:flex-start;
    justify-content:center;
    gap:6px;
}

/* TITLE */
.product-shops-container .product-info-card h1{
    font-size: 14px;
    line-height:1.2;
    text-align:left;
}

/* TAMIL */
.product-shops-container .product-info-card .tamil-name{
    font-size: 12px;
    text-align:left;
}
    

/* VARIANT */
.variant-selector-section{
    padding: 8px;
}

.variant-btn-global{
    font-size: 11px;
    padding: 4px 8px;
}

.product-shops-container .recommended-section{
    margin-top: 28px;
    padding: 16px;
    border-radius: 18px;
}

.product-shops-container .recommended-section .product-scroll-wrap{
    padding: 0 34px;
}

.product-shops-container .recommended-caption{
    font-size: 12px;
}

.product-shops-container .recommended-shop-cta{
    padding: 9px 12px;
    font-size: 12px;
}

/* HIDE DESCRIPTION */
.product-description-card{
    display:none;
}

}
@media (max-width:600px){

/* REMOVE IMAGE BOX */
.product-shops-container .product-hero-media{
    background: transparent !important;
    box-shadow: none !important;
    border: none !important;
}

/* REMOVE VARIANT BOX */
.product-shops-container .variant-selector-section{
    background: transparent !important;
    border: none !important;
    box-shadow: none !important;
    padding: 0 !important;
}
.page-content {
    flex: 1;
    padding: 5px;
}
    .product-shops-container {
        padding: 0px 6px 40px;
    }
.products-page-layout {
    display: flex;
    gap: 28px;
    padding: 0px 0;
}
}
.products-page-layout {
    display: flex;
    gap: 28px;
    height: calc(100vh - 40px);
}

@media (min-width: 1200px) {
    .products-page-layout {
        height: auto;
        min-height: 0;
        align-items: flex-start;
        overflow: visible;
    }

    .products-main {
        height: auto !important;
        max-height: none;
        overflow: visible !important;
    }
}

@media (min-width: 800px) and (max-width: 1024px){
    .product-shops-container{
        padding-inline: clamp(18px, 2.5vw, 28px);
    }

    .shops-grid{
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: clamp(12px, 1.8vw, 18px) !important;
        align-items: stretch;
    }

    .shop-card{
        height: 100%;
        min-width: 0;
        padding: 18px 16px 20px;
    }

    .shop-card-header{
        gap: 12px;
    }

    .shop-name{
        font-size: 16px;
    }

    .shop-location,
    .shop-address,
    .shop-variant{
        font-size: 12px;
    }

    .shop-selling-price{
        font-size: 18px;
        margin-right: 0;
    }

    .shop-mrp{
        font-size: 14px;
        margin-right: 0;
    }

    .shop-card-actions{
        gap: 8px;
        flex-wrap: wrap;
    }

    .btn-add-cart,
    .btn-view-shop{
        padding: 7px 12px;
        font-size: 12px;
    }
}


@media (max-width: 900px){
    .product-description-card{
        display: none;
    }
}
@media (min-width: 601px){

.product-shops-container .product-image{
    width: min(100%, 35vw);   /* screen base */
    max-height: 450px;
}

}
@media (max-width: 600px) {
    .product-shops-container .recommended-section .product-scroll-wrap {
        padding: 0 0px;
    }
    .discount-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    background: #ef4444;
    color: #ffffff;
    padding: 5px 8px;
    border-radius: 8px;
    font-size: 9px;
    font-weight: 700;
    z-index: 20;
    box-shadow: 0 3px 8px rgba(0, 0, 0, 0.18);
}
.product-tamil-name {
    font-size: 10px;
    color: #7a7a7a;
}
    .product-name {
        font-size: 13px;
}
    .recommended-section .product-card {
        min-height: 311px;
        color: inherit;
    }
}

/* ================= PRODUCT SHOPS RECOMMENDED ALIGNMENT ================= */

.product-shops-container .recommended-section--aligned .product-row{
    display:flex;
    flex-wrap:nowrap;
    gap:14px;
}

.product-shops-container .recommended-section--aligned .product-card{
    display:flex;
    flex-direction:column;
    align-items:stretch;
    min-width:0;
}

.product-shops-container .recommended-section--aligned .product-image-box{
    display:flex;
    align-items:center;
    justify-content:center;
}

.product-shops-container .recommended-section--aligned .product-image-box img{
    max-width:100%;
    max-height:100%;
    object-fit:contain;
}

.product-shops-container .recommended-section--aligned .product-name{
    display:flex;
    flex-direction:column;
    justify-content:flex-start;
    gap:4px;
    min-height:62px;
    text-align:center;
}

.product-shops-container .recommended-section--aligned .product-name-text{
    display:-webkit-box;
    -webkit-line-clamp:2;
    -webkit-box-orient:vertical;
    overflow:visible;
    text-overflow:ellipsis;
    overflow-wrap:anywhere;
    word-break:break-word;
}

.product-shops-container .recommended-section--aligned .product-tamil-name{
    display:-webkit-box;
    -webkit-line-clamp:2;
    -webkit-box-orient:vertical;
    overflow:hidden;
    text-overflow:ellipsis;
    overflow-wrap:anywhere;
    word-break:break-word;
}

.product-shops-container .recommended-section--aligned .price-row{
    min-height:18px;
    display:flex;
    align-items:center;
    justify-content:center;
}

.product-shops-container .recommended-section--aligned .recommended-shop-cta{
    margin-top:auto;
}

@media (min-width: 601px) and (max-width: 900px) {
    .product-shops-container .recommended-section--aligned{
        padding:18px;
    }

    .product-shops-container .recommended-section--aligned .product-scroll-wrap{
        padding:0 28px !important;
    }

    .product-shops-container .recommended-section--aligned .product-row{
        gap:8px !important;
        padding:0 0 8px;
    }

    .product-shops-container .recommended-section--aligned .product-card{
        flex:0 0 calc((100% - 16px) / 3) !important;
        max-width:calc((100% - 16px) / 3) !important;
        min-height:248px;
        height:auto !important;
        padding:8px 8px 12px !important;
        border-radius:12px;
        gap:4px;
        justify-content:flex-start;
    }

    .product-shops-container .recommended-section--aligned .product-image-box{
        height:84px !important;
        margin-bottom:4px;
    }

    .product-shops-container .recommended-section--aligned .product-image-box img{
        max-width:72%;
        max-height:80px !important;
    }

    .product-shops-container .recommended-section--aligned .discount-badge{
        font-size:9px !important;
        padding:3px 6px !important;
    }

    .product-shops-container .recommended-section--aligned .product-name{
        min-height:auto;
        gap:1px;
        font-size:11px !important;
        line-height:1.2;
        margin-bottom:0;
    }

    .product-shops-container .recommended-section--aligned .product-name-text{
        min-height:2.45em;
        line-height:1.22;
    }

    .product-shops-container .recommended-section--aligned .product-tamil-name{
        min-height:2.2em;
        font-size:9.5px !important;
        line-height:1.12;
        margin:0;
    }

    .product-shops-container .recommended-section--aligned .price{
        font-size:13px !important;
        margin:2px 0 0 !important;
        line-height:1.1;
    }

    .product-shops-container .recommended-section--aligned .mrp{
        font-size:12px !important;
        line-height:1.1;
    }

    .product-shops-container .recommended-section--aligned .price-row{
        min-height:14px;
        margin-top:0;
    }

    .product-shops-container .recommended-section--aligned .recommended-shop-cta{
        font-size:10px;
        padding:7px 10px;
        border-radius:10px;
    }
}

@media (min-width: 400px) and (max-width: 600px) {
    .product-shops-container .recommended-section--aligned{
        padding:16px 10px;
    }

    .product-shops-container .recommended-section--aligned .product-scroll-wrap{
        padding:0 !important;
    }

    .product-shops-container .recommended-section--aligned .product-scroll-btn{
        display:none !important;
    }

    .product-shops-container .recommended-section--aligned .product-row{
        gap:8px !important;
        padding:0 1px 8px;
        scroll-padding-inline:1px;
    }

    .product-shops-container .recommended-section--aligned .product-card{
        flex:0 0 calc((100% - 16px) / 3) !important;
        max-width:calc((100% - 16px) / 3) !important;
        min-height:232px;
        padding:6px 5px !important;
        border-radius:10px;
        gap:6px;
    }

    .product-shops-container .recommended-section--aligned .product-image-box{
        height:82px !important;
        margin-bottom:0;
    }

    .product-shops-container .recommended-section--aligned .product-image-box img{
        max-width:72%;
        max-height:138%;
    }

    .product-shops-container .recommended-section--aligned .discount-badge{
        font-size:8px !important;
        padding:2px 5px !important;
    }

    .product-shops-container .recommended-section--aligned .product-name{
        min-height:52px;
        gap:2px;
        font-size:10px !important;
        line-height:1.22;
    }

    .product-shops-container .recommended-section--aligned .product-tamil-name{
        font-size:9px !important;
        line-height:1.2;
    }

    .product-shops-container .recommended-section--aligned .price{
        font-size:12px !important;
        margin:0 !important;
        line-height:1.1;
    }

    .product-shops-container .recommended-section--aligned .mrp{
        font-size:11px !important;
    }

    .product-shops-container .recommended-section--aligned .price-row{
        min-height:10px;
    }

    .product-shops-container .recommended-section--aligned .recommended-shop-cta{
        font-size:9px;
        padding:6px 0;
        border-radius:8px;
    }
}

@media (max-width: 399px) {
    .product-shops-container .prebooking-only-ribbon--hero{
        --prebooking-ribbon-scale: 0.74;
        --prebooking-ribbon-top: 75%;
        --prebooking-ribbon-title-size: 18px;
        --prebooking-ribbon-tag-size: 12px;
    }

    .product-shops-container .prebooking-only-ribbon--hero .prebooking-only-ribbon__plate{
        padding: 0 11px 6px 0;
    }

    .product-shops-container .prebooking-only-ribbon--hero .prebooking-only-ribbon__tag{
        right: 8px;
        bottom: -1px;
        font-size: 11px;
    }

    .product-shops-container .recommended-section--aligned{
        padding:16px 10px;
    }

    .product-shops-container .recommended-section--aligned .product-scroll-wrap{
        padding:0 !important;
    }

    .product-shops-container .recommended-section--aligned .product-scroll-btn{
        display:none !important;
    }

    .product-shops-container .recommended-section--aligned .product-row{
        gap:10px !important;
        padding:0 1px 8px;
        scroll-padding-inline:1px;
    }

    .product-shops-container .recommended-section--aligned .product-card{
        flex:0 0 calc((100% - 10px) / 2) !important;
        max-width:calc((100% - 10px) / 2) !important;
        min-height:228px;
        padding:6px 5px !important;
        border-radius:10px;
        gap:6px;
    }

    .product-shops-container .recommended-section--aligned .product-image-box{
        height:87px !important;
        margin-bottom:0;
        margin-top:-4px;
    }

    .product-shops-container .recommended-section--aligned .product-image-box img{
        max-width:72%;
        max-height:137%;
    }

    .product-shops-container .recommended-section--aligned .discount-badge{
        font-size:8px !important;
        padding:2px 5px !important;
    }

    .product-shops-container .recommended-section--aligned .product-name{
        min-height:54px;
        gap:2px;
        font-size:10px !important;
        line-height:1.22;
    }

    .product-shops-container .recommended-section--aligned .product-tamil-name{
        font-size:9px !important;
        line-height:1.2;
    }

    .product-shops-container .recommended-section--aligned .price{
        font-size:12px !important;
        margin-top:-15px !important;
        line-height:1.1;
    }

    .product-shops-container .recommended-section--aligned .mrp{
        font-size:11px !important;
        margin-top:-8px;
    }

    .product-shops-container .recommended-section--aligned .price-row{
        min-height:8px;
    }

    .product-shops-container .recommended-section--aligned .recommended-shop-cta{
        font-size:9px;
        padding:6px 0;
        border-radius:8px;
    }
}
@media (min-width: 400px) and (max-width: 489px){
    .prebooking-action-btn {
    background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);
    color: white;
    border: none;
    padding: 6px 5px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 10px;
    }
    .shop-card-actions {
        display: flex;
        gap: 5px;
        margin-top: 6px;
    }
}
@media (min-width: 800px) and (max-width: 881px){
    .prebooking-action-btn {
    background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);
    color: white;
    border: none;
    padding: 7px 1px;
}

}
@media (min-width: 1024px) and (max-width: 1200px){
    .prebooking-action-btn {
    background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);
    color: white;
    border: none;
    padding: 6px 5px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 10px;
    }
    .shop-card-actions {
        display: flex;
        gap: 5px;
        margin-top: 6px;
    }
}

</style>
