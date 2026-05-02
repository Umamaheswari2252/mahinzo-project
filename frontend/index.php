<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/header.php';

function index_product_unique_key(array $item): string
{
    $productMasterId = (int) ($item['product_master_id'] ?? 0);
    if ($productMasterId > 0) {
        return 'pm_' . $productMasterId;
    }

    $name = strtolower(trim((string) ($item['product_name'] ?? '')));
    return 'name_' . $name;
}

function index_pick_better_product(array $existing, array $candidate): array
{
    $existingHasImage = !empty($existing['image_path']);
    $candidateHasImage = !empty($candidate['image_path']);

    if ($candidateHasImage && !$existingHasImage) {
        return $candidate;
    }

    if ($existingHasImage && !$candidateHasImage) {
        return $existing;
    }

    $existingPrice = isset($existing['selling_price']) ? (float) $existing['selling_price'] : 0.0;
    $candidatePrice = isset($candidate['selling_price']) ? (float) $candidate['selling_price'] : 0.0;

    if ($candidatePrice > 0 && ($existingPrice <= 0 || $candidatePrice < $existingPrice)) {
        return $candidate;
    }

    $existingMrp = isset($existing['mrp']) ? (float) $existing['mrp'] : 0.0;
    $candidateMrp = isset($candidate['mrp']) ? (float) $candidate['mrp'] : 0.0;

    if ($candidateMrp > $existingMrp) {
        return $candidate;
    }

    return $existing;
}

function index_unique_products(array $products): array
{
    $uniqueProducts = [];

    foreach ($products as $item) {
        if (!is_array($item)) {
            continue;
        }

        $productName = trim((string) ($item['product_name'] ?? ''));
        $productMasterId = (int) ($item['product_master_id'] ?? 0);

        if ($productMasterId <= 0 && $productName === '') {
            continue;
        }

        $uniqueKey = index_product_unique_key($item);

        if (!isset($uniqueProducts[$uniqueKey])) {
            $uniqueProducts[$uniqueKey] = $item;
            continue;
        }

        $uniqueProducts[$uniqueKey] = index_pick_better_product($uniqueProducts[$uniqueKey], $item);
    }

    return array_values($uniqueProducts);
}

/* =================================================
   DEBUG MODE (Remove after fixing)
================================================= */
$debug = isset($_GET['debug']) && $_GET['debug'] === '1';

if ($debug) {
    echo '<div style="background:#f0f0f0;padding:20px;margin:20px;border:2px solid #333;">';
    echo '<h3>🔍 Debug Information</h3>';
}

/* =================================================
   FIND ALL VARIANTS TABLES (ONCE)
================================================= */
$tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")
    ->fetchAll(PDO::FETCH_NUM);

$variantsTables = array_map(fn($row) => $row[0], $tablesResult);

/* =================================================
   FILTER TABLES BY USER'S SELECTED LOCATION
================================================= */
$selectedLocation = $_SESSION['user_location'] ?? '';

if (!empty($selectedLocation)) {
    // Normalize location for comparison
    $locationPrefix = strtolower(str_replace(' ', '_', $selectedLocation)) . '_';
    
    // Filter tables that start with the location
    $variantsTables = array_filter($variantsTables, function($table) use ($locationPrefix) {
        return stripos($table, $locationPrefix) === 0;
    });
    
    if ($debug) {
        echo '<p><strong>Selected Location:</strong> ' . htmlspecialchars($selectedLocation) . '</p>';
        echo '<p><strong>Filtered Tables by Location:</strong> ' . count($variantsTables) . '</p>';
    }
}

if ($debug) {
    echo '<p><strong>Variant Tables Found:</strong> ' . count($variantsTables) . '</p>';
    echo '<pre>' . print_r($variantsTables, true) . '</pre>';
    
    // Check product_master table
    try {
        $pmCount = $pdo->query("SELECT COUNT(*) FROM product_master")->fetchColumn();
        echo '<p><strong>Product Master Records:</strong> ' . $pmCount . '</p>';
        
        // Show columns in product_master
        $pmColumns = $pdo->query("SHOW COLUMNS FROM product_master")->fetchAll(PDO::FETCH_COLUMN);
        echo '<p><strong>Product Master Columns:</strong></p>';
        echo '<pre>' . print_r($pmColumns, true) . '</pre>';
        
        if ($pmCount > 0) {
            $pmSample = $pdo->query("SELECT * FROM product_master LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
            echo '<p><strong>Sample from product_master:</strong></p>';
            echo '<pre>' . print_r($pmSample, true) . '</pre>';
        }
    } catch (Exception $e) {
        echo '<p style="color:red;">Error checking product_master: ' . $e->getMessage() . '</p>';
    }
    
    // Check first table for sample data AND its columns
    if (!empty($variantsTables)) {
        $firstTable = $variantsTables[0];
        try {
            // Show columns
            $varCols = $pdo->query("SHOW COLUMNS FROM `$firstTable`")->fetchAll(PDO::FETCH_COLUMN);
            echo '<p><strong>Columns in ' . $firstTable . ':</strong></p>';
            echo '<pre>' . print_r($varCols, true) . '</pre>';
            
            $sampleQuery = "SELECT * FROM `$firstTable` LIMIT 3";
            $sample = $pdo->query($sampleQuery)->fetchAll(PDO::FETCH_ASSOC);
            echo '<p><strong>Sample data from ' . $firstTable . ' (all rows, not just qty>0):</strong></p>';
            echo '<pre>' . print_r($sample, true) . '</pre>';
        } catch (Exception $e) {
            echo '<p style="color:red;">Error: ' . $e->getMessage() . '</p>';
        }
    }
}

/* =================================================
   FEATURED PRODUCTS (AUTO FROM ALL VARIANTS)
================================================= */
$featuredProducts = [];

foreach ($variantsTables as $tableName) {
    try {
        $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
        $hasProductId = in_array('product_id', $columns, true);
        $hasProductMasterId = in_array('product_master_id', $columns, true);
        $hasVariantName = in_array('variant_name', $columns, true);
        $hasProductName = in_array('product_name', $columns, true);
        $hasFinalPrice = in_array('final_selling_price', $columns, true);
        $hasSellingPrice = in_array('selling_price', $columns, true);
        $hasMrp = in_array('mrp', $columns, true);
        $hasIsDeleted = in_array('is_deleted', $columns, true);
        $hasQuantity = in_array('quantity', $columns, true);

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
        $productsHasSubcategory = in_array('sub_category_name', $productsColumns, true);
        $productsHasName = in_array('name', $productsColumns, true)
            ? 'p.name'
            : (in_array('product_name', $productsColumns, true) ? 'p.product_name' : null);

        if ($productsHasMasterId) {
            $productIdCol = 'p.product_master_id';
        } elseif ($hasProductMasterId) {
            $productIdCol = 'v.product_master_id';
        } elseif (!$productsTableExists && $hasProductId) {
            $productIdCol = 'v.product_id';
        } else {
            $productIdCol = 'NULL';
        }

        if ($productsHasMasterId) {
            $pmJoinKey = 'p.product_master_id';
        } elseif ($hasProductMasterId) {
            $pmJoinKey = 'v.product_master_id';
        } elseif (!$productsTableExists && $hasProductId) {
            $pmJoinKey = 'v.product_id';
        } else {
            $pmJoinKey = 'NULL';
        }

        $nameParts = [];
        $nameParts[] = 'pm.display_name';
        if ($productsHasName) {
            $nameParts[] = $productsHasName;
        }
        if ($hasProductName) {
            $nameParts[] = 'v.product_name';
        }
        if ($hasVariantName) {
            $nameParts[] = 'v.variant_name';
        }
        $nameExpr = 'COALESCE(' . implode(', ', $nameParts) . ')';

        if ($hasFinalPrice && $hasSellingPrice) {
            $priceExpr = 'COALESCE(v.final_selling_price, v.selling_price)';
        } elseif ($hasFinalPrice) {
            $priceExpr = 'v.final_selling_price';
        } elseif ($hasSellingPrice) {
            $priceExpr = 'v.selling_price';
        } else {
            $priceExpr = 'NULL';
        }

        $mrpExpr = $hasMrp ? 'v.mrp' : $priceExpr;

        $whereParts = [];
        if ($hasIsDeleted) {
            $whereParts[] = "(v.is_deleted = 0 OR v.is_deleted = '0' OR v.is_deleted IS NULL)";
        }
        if ($hasQuantity) {
            $whereParts[] = 'v.quantity > 0';
        }
        if ($productIdCol !== 'NULL') {
            $whereParts[] = $productIdCol . ' IS NOT NULL';
        }
        $whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

        $query = "
            SELECT 
                {$productIdCol} AS product_master_id,
                {$nameExpr} AS product_name,
                MIN({$priceExpr}) AS selling_price,

                MIN({$mrpExpr}) AS mrp,
                pm.image_path,
                pm.tamil_name,
                pm.is_prebooking,
                (SELECT v2.id FROM `$tableName` v2 
                 " . ($productsTableExists ? "LEFT JOIN `$productsTableName` p2 ON p2.id = v2.product_id" : "") . "
                 WHERE " . ($productsTableExists && $productsHasMasterId ? "p2.product_master_id = {$productIdCol}" : ($hasProductMasterId ? "v2.product_master_id = {$productIdCol}" : "1=1")) . "
                 ORDER BY {$priceExpr} ASC LIMIT 1) AS variant_id
            FROM `$tableName` v
            " . ($productsTableExists ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
            LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
            {$whereSql}
            GROUP BY {$productIdCol}, pm.image_path, pm.tamil_name
            ORDER BY MAX(v.id) DESC
            LIMIT 4
        ";
        $items = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($items as $item) {
            if (!empty($item['product_name'])) {
                $featuredProducts[] = $item;
            }
        }
    } catch (Exception $e) {
        error_log("Error loading from $tableName: " . $e->getMessage());
        continue;
    }
}

// If no products found, show a debug message
if (empty($featuredProducts)) {
    error_log("No featured products found. Tables checked: " . count($variantsTables));
    error_log("Available tables: " . implode(", ", $variantsTables));
}

$featuredProducts = index_unique_products($featuredProducts);
shuffle($featuredProducts);
$featuredProducts = array_slice($featuredProducts, 0, 12);

if ($debug) {
    echo '<p><strong>Featured Products Loaded:</strong> ' . count($featuredProducts) . '</p>';
    if (!empty($featuredProducts)) {
        echo '<pre>' . print_r(array_slice($featuredProducts, 0, 2), true) . '</pre>';
    }
}

/* =================================================
   POPULAR PRODUCTS (LAST 7 DAYS)
================================================= */
$popularStmt = $pdo->prepare("
    SELECT 
        bi.product_name,
        bi.product_id AS product_master_id,
        SUM(bi.qty) AS total_sold,
        MIN(bi.price) AS selling_price,
        pm.image_path,
        pm.tamil_name,
        pm.is_prebooking
    FROM bills b
    JOIN bill_items bi ON bi.bill_id = b.id
    LEFT JOIN product_master pm ON pm.id = bi.product_id
    WHERE b.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY bi.product_id
    ORDER BY total_sold DESC
    LIMIT 8
");
$popularStmt->execute();
$popularProducts = $popularStmt->fetchAll(PDO::FETCH_ASSOC);
$popularProducts = index_unique_products($popularProducts);

if (empty($popularProducts)) {
    $popularProducts = array_slice($featuredProducts, 0, 8);
}

/* =================================================
   CATEGORY-WISE PRODUCTS (FULL AUTO)
================================================= */
$categorizedProducts = [];

foreach ($variantsTables as $tableName) {
    try {
        // SAFE category extraction
        $base = str_replace('_variants', '', $tableName);
        $parts = explode('_', $base);
        $category = strtolower(end($parts));

        $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
        $hasProductId = in_array('product_id', $columns, true);
        $hasProductMasterId = in_array('product_master_id', $columns, true);
        $hasVariantName = in_array('variant_name', $columns, true);
        $hasProductName = in_array('product_name', $columns, true);
        $hasFinalPrice = in_array('final_selling_price', $columns, true);
        $hasSellingPrice = in_array('selling_price', $columns, true);
        $hasMrp = in_array('mrp', $columns, true);
        $hasIsDeleted = in_array('is_deleted', $columns, true);
        $hasQuantity = in_array('quantity', $columns, true);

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
        $productsHasName = in_array('name', $productsColumns, true)
            ? 'p.name'
            : (in_array('product_name', $productsColumns, true) ? 'p.product_name' : null);

        if ($productsHasMasterId) {
            $productIdCol = 'p.product_master_id';
        } elseif ($hasProductMasterId) {
            $productIdCol = 'v.product_master_id';
        } elseif (!$productsTableExists && $hasProductId) {
            $productIdCol = 'v.product_id';
        } else {
            $productIdCol = 'NULL';
        }

        if ($productsHasMasterId) {
            $pmJoinKey = 'p.product_master_id';
        } elseif ($hasProductMasterId) {
            $pmJoinKey = 'v.product_master_id';
        } elseif (!$productsTableExists && $hasProductId) {
            $pmJoinKey = 'v.product_id';
        } else {
            $pmJoinKey = 'NULL';
        }

        $nameParts = [];
        $nameParts[] = 'pm.display_name';
        if ($productsHasName) {
            $nameParts[] = $productsHasName;
        }
        if ($hasProductName) {
            $nameParts[] = 'v.product_name';
        }
        if ($hasVariantName) {
            $nameParts[] = 'v.variant_name';
        }
        $nameExpr = 'COALESCE(' . implode(', ', $nameParts) . ')';

        if ($hasFinalPrice && $hasSellingPrice) {
            $priceExpr = 'COALESCE(v.final_selling_price, v.selling_price)';
        } elseif ($hasFinalPrice) {
            $priceExpr = 'v.final_selling_price';
        } elseif ($hasSellingPrice) {
            $priceExpr = 'v.selling_price';
        } else {
            $priceExpr = 'NULL';
        }

        $mrpExpr = $hasMrp ? 'v.mrp' : $priceExpr;

        $whereParts = [];
        if ($hasIsDeleted) {
            $whereParts[] = "(v.is_deleted = 0 OR v.is_deleted = '0' OR v.is_deleted IS NULL)";
        }
        if ($hasQuantity) {
            $whereParts[] = 'v.quantity > 0';
        }
        if ($productIdCol !== 'NULL') {
            $whereParts[] = $productIdCol . ' IS NOT NULL';
        }
        $whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

        $subcategorySelect = $productsHasSubcategory
            ? "COALESCE(p.sub_category_name, '') AS sub_category_name,"
            : "COALESCE(pm.sub_category, '') AS sub_category_name,";

        $subcategoryGroupBy = $productsHasSubcategory
            ? ", p.sub_category_name"
            : ", pm.sub_category";

        $query = "
            SELECT 
                {$productIdCol} AS product_master_id,
                {$nameExpr} AS product_name,
                MIN({$priceExpr}) AS selling_price,
                MIN({$mrpExpr}) AS mrp,
                pm.image_path,
                pm.tamil_name,
                pm.is_prebooking,
                {$subcategorySelect}
                (SELECT v2.id FROM `$tableName` v2 
                 " . ($productsTableExists ? "LEFT JOIN `$productsTableName` p2 ON p2.id = v2.product_id" : "") . "
                 WHERE " . ($productsTableExists && $productsHasMasterId ? "p2.product_master_id = {$productIdCol}" : ($hasProductMasterId ? "v2.product_master_id = {$productIdCol}" : "1=1")) . "
                 ORDER BY {$priceExpr} ASC LIMIT 1) AS variant_id
            FROM `$tableName` v
            " . ($productsTableExists ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
            LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
            {$whereSql}
            GROUP BY {$productIdCol}, pm.image_path, pm.tamil_name{$subcategoryGroupBy}
            ORDER BY MAX(v.id) DESC
            LIMIT 12
        ";

        $items = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($items)) {
            if (!isset($categorizedProducts[$category])) {
                $categorizedProducts[$category] = [];
            }
            
            foreach ($items as $item) {
                $item['sub_category_name'] = $item['sub_category_name'] ?? '';
                $categorizedProducts[$category][] = $item;
            }
        }
    } catch (Exception $e) {
        error_log("Error loading category products from $tableName: " . $e->getMessage());
        continue;
    }
}

foreach ($categorizedProducts as $categoryKey => $items) {
    $categorizedProducts[$categoryKey] = index_unique_products($items);
}

if ($debug) {
    echo '<p><strong>Categorized Products:</strong> ' . count($categorizedProducts) . ' categories</p>';
    echo '<pre>' . print_r(array_keys($categorizedProducts), true) . '</pre>';
    echo '</div>';
}

/* =================================================
   PRODUCTS UNDER 70 FROM NEARBY SHOPS
================================================= */
$budgetPriceLimit = 70;
$budgetListingUrl = 'products.php?max_price=' . (int)$budgetPriceLimit;
$budgetProductsMap = [];

foreach ($variantsTables as $tableName) {
    try {
        $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
        $hasProductId = in_array('product_id', $columns, true);
        $hasProductMasterId = in_array('product_master_id', $columns, true);
        $hasVariantName = in_array('variant_name', $columns, true);
        $hasProductName = in_array('product_name', $columns, true);
        $hasFinalPrice = in_array('final_selling_price', $columns, true);
        $hasSellingPrice = in_array('selling_price', $columns, true);
        $hasIsDeleted = in_array('is_deleted', $columns, true);
        $hasQuantity = in_array('quantity', $columns, true);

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
        $productsHasName = in_array('name', $productsColumns, true)
            ? 'p.name'
            : (in_array('product_name', $productsColumns, true) ? 'p.product_name' : null);

        if ($productsHasMasterId) {
            $productIdCol = 'p.product_master_id';
        } elseif ($hasProductMasterId) {
            $productIdCol = 'v.product_master_id';
        } elseif (!$productsTableExists && $hasProductId) {
            $productIdCol = 'v.product_id';
        } else {
            $productIdCol = 'NULL';
        }

        if ($productsHasMasterId) {
            $pmJoinKey = 'p.product_master_id';
        } elseif ($hasProductMasterId) {
            $pmJoinKey = 'v.product_master_id';
        } elseif (!$productsTableExists && $hasProductId) {
            $pmJoinKey = 'v.product_id';
        } else {
            $pmJoinKey = 'NULL';
        }

        $nameParts = ['pm.display_name'];
        if ($productsHasName) {
            $nameParts[] = $productsHasName;
        }
        if ($hasProductName) {
            $nameParts[] = 'v.product_name';
        }
        if ($hasVariantName) {
            $nameParts[] = 'v.variant_name';
        }
        $nameExpr = 'COALESCE(' . implode(', ', $nameParts) . ')';

        if ($hasFinalPrice && $hasSellingPrice) {
            $priceExpr = 'COALESCE(v.final_selling_price, v.selling_price)';
        } elseif ($hasFinalPrice) {
            $priceExpr = 'v.final_selling_price';
        } elseif ($hasSellingPrice) {
            $priceExpr = 'v.selling_price';
        } else {
            $priceExpr = 'NULL';
        }

        if ($productIdCol === 'NULL' || $priceExpr === 'NULL') {
            continue;
        }

        $whereParts = [
            $productIdCol . ' IS NOT NULL',
            $priceExpr . ' > 0',
            $priceExpr . ' <= ' . (float)$budgetPriceLimit,
        ];

        if ($hasIsDeleted) {
            $whereParts[] = "(v.is_deleted = 0 OR v.is_deleted = '0' OR v.is_deleted IS NULL)";
        }
        if ($hasQuantity) {
            $whereParts[] = 'v.quantity > 0';
        }

        $whereSql = 'WHERE ' . implode(' AND ', $whereParts);

        $query = "
            SELECT
                {$productIdCol} AS product_master_id,
                MIN({$nameExpr}) AS product_name,
                MIN({$priceExpr}) AS selling_price
            FROM `$tableName` v
            " . ($productsTableExists ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
            LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
            {$whereSql}
            GROUP BY {$productIdCol}
        ";

        $items = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as $item) {
            if (empty($item['product_name'])) {
                continue;
            }

            $budgetKey = !empty($item['product_master_id'])
                ? 'pm_' . (int)$item['product_master_id']
                : 'name_' . strtolower(trim($item['product_name']));

            if (
                !isset($budgetProductsMap[$budgetKey]) ||
                (float)$item['selling_price'] < (float)$budgetProductsMap[$budgetKey]['selling_price']
            ) {
                $budgetProductsMap[$budgetKey] = $item;
            }
        }
    } catch (Exception $e) {
        error_log("Error loading under-70 products from $tableName: " . $e->getMessage());
        continue;
    }
}

$budgetProducts = array_values($budgetProductsMap);

usort($budgetProducts, function ($a, $b) {
    $priceCompare = (float)$a['selling_price'] <=> (float)$b['selling_price'];
    if ($priceCompare !== 0) {
        return $priceCompare;
    }

    return strcasecmp($a['product_name'], $b['product_name']);
});

$budgetCardProducts = array_slice($budgetProducts, 0, 6);

$pantryEssentialsSubcategories = [
    'spices & masalas',
    'pulses & dals',
    'rice & grains',
    'cooking oils & ghee',
    'sugar, salt & jaggery',
    'atta & flours',
    'tea, coffee & beverages',
    'ready items & condiments',
    'noodles, pasta & vermicelli'
];

$pantryEssentialsKeywords = [
    'rice',
    'dal',
    'dhal',
    'atta',
    'flour',
    'oil',
    'ghee',
    'salt',
    'sugar',
    'jaggery',
    'masala',
    'powder',
    'rava',
    
    
    'tea',
    
    'grain',
    'millet',
    'pickle'
];

$pantryEssentialsProducts = [];
if (!empty($categorizedProducts['grocery'])) {
    foreach ($categorizedProducts['grocery'] as $item) {
        $subCategoryName = strtolower(trim((string) ($item['sub_category_name'] ?? '')));
        $productSearchText = strtolower(trim(implode(' ', array_filter([
            (string) ($item['product_name'] ?? ''),
            (string) ($item['tamil_name'] ?? '')
        ]))));

        $matchesPantrySubcategory = $subCategoryName !== '' && in_array($subCategoryName, $pantryEssentialsSubcategories, true);
        $matchesPantryKeyword = false;

        foreach ($pantryEssentialsKeywords as $keyword) {
            if (strpos($productSearchText, $keyword) !== false) {
                $matchesPantryKeyword = true;
                break;
            }
        }

        if ($matchesPantrySubcategory || $matchesPantryKeyword) {
            $pantryEssentialsProducts[] = $item;
        }
    }

    if (count($pantryEssentialsProducts) < 12) {
        foreach ($categorizedProducts['grocery'] as $item) {
            $pantryEssentialsProducts[] = $item;
        }
    }
}

$uniquePantryEssentials = [];
foreach ($pantryEssentialsProducts as $item) {
    $pantryKey = !empty($item['product_master_id'])
        ? 'mid_' . (int) $item['product_master_id']
        : 'name_' . strtolower(trim((string) ($item['product_name'] ?? '')));

    if (!isset($uniquePantryEssentials[$pantryKey])) {
        $uniquePantryEssentials[$pantryKey] = $item;
    }
}
$pantryEssentialsProducts = array_slice(array_values($uniquePantryEssentials), 0, 12);
$pantryEssentialsListingUrl = 'products.php?shop_type=grocery&special=pantry_essentials';

/* =================================================
   ACTIVE BANNERS
================================================= */
$bannersStmt = $pdo->prepare("
    SELECT banner_title, banner_image_path
    FROM banners
    WHERE is_active = 1
      AND CURDATE() BETWEEN start_date AND end_date
    ORDER BY display_order ASC, created_at DESC
");
$bannersStmt->execute();
$activeBanners = $bannersStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!-- ================= HERO BANNER ================= -->
<section class="hero-banner">
    <div class="swiper hero-swiper">
        <div class="swiper-wrapper">
            <?php if ($activeBanners): ?>
                <?php foreach ($activeBanners as $banner): ?>
                    <div class="swiper-slide hero-slide hero-slide--one">
                        <div class="hero-media">
                            <img src="<?= htmlspecialchars(image_url($banner['banner_image_path'])) ?>" class="hero-image">
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="swiper-slide hero-slide hero-slide--one">
                    <div class="hero-media">
                        <img src="<?= image_url('mahinzo.jpg') ?>" class="hero-image">
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="hero-controls">
            <div class="swiper-button-prev hero-arrow"></div>
            <div class="swiper-button-next hero-arrow"></div>
            <div class="swiper-pagination"></div>
        </div>
    </div>
</section>
<?php
$topCategories = [
    'vegetable',
    'fruits',
    'meats',
    'grocery',
    'flowers',
    'hotel',
    'snacks',
    'bakery',
];
?>

<?php foreach ($topCategories as $shopType): ?>

<section class="home-category-section <?= $shopType ?>-section">

    <div class="home-category-header">
        <h2><?= ucfirst($shopType) ?></h2>
        <a href="products.php?shop_type=<?= $shopType ?>" class="see-all">
            See All →
        </a>
    </div>

    <div class="subcategory-scroll-wrap infinite-carousel">

        <button class="sub-scroll-btn left">‹</button>

        <div class="subcategory-row">

            <?php
            $stmt = $pdo->prepare("
                SELECT category_name, image_path
                FROM default_shop_categories
                WHERE shop_type = ? AND status = 'active'
                ORDER BY sort_order ASC
            ");
            $stmt->execute([$shopType]);
            $subs = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $displaySubs = $subs;
            $minimumLoopCards = 14;

            if (!empty($subs) && count($subs) < $minimumLoopCards) {
                while (count($displaySubs) < $minimumLoopCards) {
                    foreach ($subs as $subItem) {
                        $displaySubs[] = $subItem;

                        if (count($displaySubs) >= $minimumLoopCards) {
                            break;
                        }
                    }
                }
            }
            ?>

            <?php foreach ($displaySubs as $sub): ?>
                <a
                  class="subcategory-card"
                  href="products.php?shop_type=<?= $shopType ?>&subcategory=<?= urlencode($sub['category_name']) ?>">

                    <div class="subcategory-img">
                        <img src="<?= image_url($sub['image_path']) ?>" alt="">
                    </div>

                    <div class="subcategory-name">
                        <?= htmlspecialchars($sub['category_name']) ?>
                    </div>

                </a>
            <?php endforeach; ?>

        </div>

        <button class="sub-scroll-btn right">›</button>

    </div>

</section>

<?php endforeach; ?>


<!-- ================= FEATURED PRODUCTS ================== -->
<section class="product-section product-section--featured">

    <div class="product-section-header">
        <h2>Hot Deals</h2>
       <a href="products.php?shop_type=featured" class="see-all">See All →</a>
    </div>

    <div class="product-scroll-wrap infinite-carousel">

        <button class="product-scroll-btn left">‹</button>

        <div class="product-row">

            <?php foreach ($featuredProducts as $p): 
                $discount = 0;
                if (!empty($p['mrp']) && $p['mrp'] > 0 && $p['mrp'] > $p['selling_price']) {
                    $discount = round((($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100);
                }
            ?>
                <a class="product-card" href="product_shops.php?pmid=<?= (int)$p['product_master_id'] ?>">
                    <div class="product-image-box">
                        <?php if ($discount > 0): ?>
                            <span class="discount-badge"><?= $discount ?>% OFF</span>
                        <?php endif; ?>
                        <?= mhnz_render_prebooking_badge($p, 'card') ?>
                        <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)" data-pmid="<?= (int)$p['product_master_id'] ?>">
                            <i class="fa-heart <?= isset($_SESSION['user_id']) ? 'fa-regular' : 'fa-regular' ?>"></i>
                        </button>
                        <img src="<?= $p['image_path'] ? htmlspecialchars(image_url($p['image_path'])) : asset('images/no-image.png') ?>">
                    </div>
                    <div class="product-name">
                        <span class="product-name-text"><?= htmlspecialchars($p['product_name']) ?></span>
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
                    <div class="view-shops-btn">
                        View Shops →
                    </div>
                </a>
            <?php endforeach; ?>

        </div>

        <button class="product-scroll-btn right">›</button>

    </div>

</section>



<!-- ================= FRUITS & VEGETABLES ================== -->
<?php
// Get Fruits & Vegetables products
$fruitsVegPriceLimit = 150;
$fruitsVegListingUrl = 'products.php?category=fruits,vegetable&max_price=' . (int)$fruitsVegPriceLimit;
$fruitsVegProducts = [];

if (!empty($categorizedProducts['fruits'])) {
    $fruitsVegProducts = array_merge($fruitsVegProducts, $categorizedProducts['fruits']);
}
if (!empty($categorizedProducts['vegetable'])) {
    $fruitsVegProducts = array_merge($fruitsVegProducts, $categorizedProducts['vegetable']);
}

// Keep only lower-priced fruits & vegetables and show the cheapest first.
$fruitsVegProducts = array_values(array_filter($fruitsVegProducts, static function ($item) use ($fruitsVegPriceLimit) {
    $price = isset($item['selling_price']) ? (float) $item['selling_price'] : 0;
    return $price > 0 && $price <= $fruitsVegPriceLimit;
}));
$fruitsVegProducts = index_unique_products($fruitsVegProducts);

usort($fruitsVegProducts, static function ($left, $right) {
    return ((float) $left['selling_price']) <=> ((float) $right['selling_price']);
});

// Limit to 12 products
$fruitsVegProducts = array_slice($fruitsVegProducts, 0, 12);
?>

<?php if (!empty($fruitsVegProducts)): ?>
<section class="product-section">

    <div class="product-section-header">
        <h2>🥬 Fresh Fruits & Vegetables </h2>
        <a href="<?= htmlspecialchars($fruitsVegListingUrl, ENT_QUOTES) ?>" class="see-all">See All →</a>
    </div>

    <div class="product-scroll-wrap infinite-carousel">

        <button class="product-scroll-btn left">‹</button>

        <div class="product-row">

            <?php foreach ($fruitsVegProducts as $p): 
                $discount = 0;
                if (!empty($p['mrp']) && $p['mrp'] > 0 && $p['mrp'] > $p['selling_price']) {
                    $discount = round((($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100);
                }
            ?>
                <a class="product-card" href="product_shops.php?pmid=<?= (int)$p['product_master_id'] ?>">
                    <div class="product-image-box">
                        <?php if ($discount > 0): ?>
                            <span class="discount-badge"><?= $discount ?>% OFF</span>
                        <?php endif; ?>
                        <?= mhnz_render_prebooking_badge($p, 'card') ?>
                        <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)" data-pmid="<?= (int)$p['product_master_id'] ?>">
                            <i class="fa-heart <?= isset($_SESSION['user_id']) ? 'fa-regular' : 'fa-regular' ?>"></i>
                        </button>
                        <img src="<?= $p['image_path'] ? htmlspecialchars(image_url($p['image_path'])) : asset('images/no-image.png') ?>">
                    </div>
                    <div class="product-name">
                        <span class="product-name-text"><?= htmlspecialchars($p['product_name']) ?></span>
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
                    <div class="view-shops-btn">
                        View Shops →
                    </div>
                </a>
            <?php endforeach; ?>

        </div>

        <button class="product-scroll-btn right">›</button>

    </div>

</section>
<?php endif; ?>




<!-- ================= PREMIUM BENEFITS SECTION ================= -->
<section class="premium-benefits">

  <div class="premium-benefits-header">
    <h2>Why Shop on Mahinzo?</h2>
    <p>Everything you need, delivered fresh & fast from nearby stores</p>
  </div>

  <div class="premium-benefits-grid">

    <div class="premium-card premium-card--custom-cut"
        onclick="window.location.href='products.php?shop_type=meats&special=custom_cut_meats'">
      <div class="premium-icon">🍗</div>
      
      <h3>Custom Cut Choices</h3>
      <p>Choose fresh curry cut, boneless or biryani cut just the way you need</p>
      
    </div>

    <div class="premium-card"
         onclick="window.location.href='products.php?category=fruits,vegetable'">
      <div class="premium-icon">🥬</div>
      <h3>Get Fresh Products</h3>
      <p>Handpicked vegetables & fruits from trusted vendors</p>
    </div>

    <div class="premium-card"
     onclick="window.location.href='<?= htmlspecialchars($budgetListingUrl, ENT_QUOTES) ?>'">

  <div class="premium-icon">💰</div>
  <h3>Products Under &#8377;<?= (int)$budgetPriceLimit ?></h3> 
  <p>Compare prices across multiple nearby shops</p>

</div>

    <div class="premium-card"
         onclick="window.location.href='products.php?min_discount=30'">
      <div class="premium-icon">🏪</div>
      <h3>30%+ Nearby Offers</h3>
      <p>See the best discount products from all nearby shops</p>
    </div>

  </div>

</section>
<?php
/* ================================================
   CATEGORY PRODUCT ROWS — GROCERY ONLY
   (Fruits & Veg has its own section above)
================================================ */

// Map display title → category keys from DB
$homeSections = [
    [
        'title' => 'Pantry Essentials',
        'keys' => ['grocery'],
        'products' => $pantryEssentialsProducts,
        'see_all_url' => $pantryEssentialsListingUrl,
    ],
];
?>

<script>
(function () {
    const HOME_SCROLL_STATE_KEY = 'mahinzo:index-scroll-state';
    const HOME_SCROLL_RESTORE_KEY = 'mahinzo:index-scroll-restore';
    const HOME_SCROLL_RETURN_CONTEXT_KEY = 'mahinzo:index-scroll-return-context';
    const pageKey = window.location.pathname + window.location.search;
    const RESTORE_TTL_MS = 1000 * 60 * 30;

    const getScrollPosition = () => {
        const scrollingElement = document.scrollingElement || document.documentElement || document.body;

        return {
            x: window.scrollX || window.pageXOffset || scrollingElement.scrollLeft || 0,
            y: window.scrollY || window.pageYOffset || scrollingElement.scrollTop || 0
        };
    };

    const saveScrollState = () => {
        const position = getScrollPosition();

        sessionStorage.setItem(HOME_SCROLL_STATE_KEY, JSON.stringify({
            pageKey: pageKey,
            x: position.x,
            y: position.y,
            savedAt: Date.now()
        }));
    };

    const markReturnContext = () => {
        sessionStorage.setItem(HOME_SCROLL_RETURN_CONTEXT_KEY, JSON.stringify({
            pageKey: pageKey,
            savedAt: Date.now()
        }));
    };

    const isRecentState = (state) => {
        if (!state || state.pageKey !== pageKey) {
            return false;
        }

        const savedAt = Number(state.savedAt) || 0;
        return savedAt > 0 && (Date.now() - savedAt) <= RESTORE_TTL_MS;
    };

    const shouldCaptureHomeNavigation = (target) => {
        let node = target;

        while (node && node !== document.body) {
            if (node.matches && node.matches('a[href]')) {
                const href = node.getAttribute('href') || '';
                if (href.indexOf('products.php') !== -1) {
                    return true;
                }
            }

            if (node.getAttribute) {
                const inlineHandler = node.getAttribute('onclick') || '';
                if (inlineHandler.indexOf('products.php') !== -1) {
                    return true;
                }
            }

            node = node.parentElement;
        }

        return false;
    };

    const restoreScrollState = () => {
        if (sessionStorage.getItem(HOME_SCROLL_RESTORE_KEY) !== '1') {
            return;
        }

        const rawState = sessionStorage.getItem(HOME_SCROLL_STATE_KEY);
        if (!rawState) {
            sessionStorage.removeItem(HOME_SCROLL_RESTORE_KEY);
            return;
        }

        let state = null;

        try {
            state = JSON.parse(rawState);
        } catch (error) {
            sessionStorage.removeItem(HOME_SCROLL_RESTORE_KEY);
            return;
        }

        if (!isRecentState(state)) {
            sessionStorage.removeItem(HOME_SCROLL_RESTORE_KEY);
            sessionStorage.removeItem(HOME_SCROLL_RETURN_CONTEXT_KEY);
            return;
        }

        const targetX = Number(state.x) || 0;
        const targetY = Number(state.y) || 0;
        let attempts = 0;
        const maxAttempts = 40;

        sessionStorage.removeItem(HOME_SCROLL_RESTORE_KEY);
        sessionStorage.removeItem(HOME_SCROLL_RETURN_CONTEXT_KEY);

        const applyScroll = () => {
            const scrollingElement = document.scrollingElement || document.documentElement || document.body;
            window.scrollTo(targetX, targetY);
            if (scrollingElement) {
                scrollingElement.scrollLeft = targetX;
                scrollingElement.scrollTop = targetY;
            }

            const currentY = getScrollPosition().y;
            const documentReady = (scrollingElement ? scrollingElement.scrollHeight : document.body.scrollHeight) >= (targetY + window.innerHeight);

            if ((Math.abs(currentY - targetY) <= 2 && documentReady) || attempts >= maxAttempts) {
                return;
            }

            attempts += 1;
            window.setTimeout(applyScroll, 100);
        };

        window.requestAnimationFrame(function () {
            window.requestAnimationFrame(applyScroll);
        });
    };

    if ('scrollRestoration' in window.history) {
        window.history.scrollRestoration = 'manual';
    }

    document.addEventListener('click', function (event) {
        if (!shouldCaptureHomeNavigation(event.target)) {
            return;
        }

        saveScrollState();
        markReturnContext();
    }, true);

    window.addEventListener('pagehide', saveScrollState);
    window.addEventListener('beforeunload', saveScrollState);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            saveScrollState();
        }
    });
    window.addEventListener('pageshow', restoreScrollState);
    window.addEventListener('load', restoreScrollState);
})();
</script>

<?php foreach ($homeSections as $sectionConfig): ?>

<?php
// Merge products from required categories
$sectionTitle = (string) ($sectionConfig['title'] ?? 'Products');
$sectionKeys = $sectionConfig['keys'] ?? [];
$sectionSeeAllUrl = (string) ($sectionConfig['see_all_url'] ?? 'products.php');
$sectionProducts = $sectionConfig['products'] ?? [];

if (empty($sectionProducts)) {
    foreach ($sectionKeys as $k) {
        if (!empty($categorizedProducts[$k])) {
            $sectionProducts = array_merge(
                $sectionProducts,
                $categorizedProducts[$k]
            );
        }
    }
}

// Limit items
$sectionProducts = index_unique_products($sectionProducts);
$sectionProducts = array_slice($sectionProducts, 0, 12);

if (empty($sectionProducts)) continue;
?>

<section class="product-section product-section--grocery">

    <div class="product-section-header">
        <h2><?= htmlspecialchars($sectionTitle) ?></h2>
       <a href="<?= htmlspecialchars($sectionSeeAllUrl) ?>" class="see-all see-all--pantry">See All &rarr;</a>
       <a href="products.php?shop_type=grocery" class="see-all" style="display:none">See All →</a>
    </div>

    <div class="product-scroll-wrap infinite-carousel">

        <button class="product-scroll-btn left">‹</button>

        <div class="product-row">

            <?php foreach ($sectionProducts as $p): 
                $discount = 0;
                if (!empty($p['mrp']) && $p['mrp'] > $p['selling_price']) {
                    $discount = round(
                        (($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100
                    );
                }
            ?>

            <a class="product-card"
               href="product_shops.php?pmid=<?= (int)$p['product_master_id'] ?>">

                <div class="product-image-box">

                    <?php if ($discount > 0): ?>
                        <span class="discount-badge">
                            <?= $discount ?>% OFF
                        </span>
                    <?php endif; ?>

                    <?= mhnz_render_prebooking_badge($p, 'card') ?>
                    <button class="wishlist-heart"
                        onclick="event.preventDefault();
                        toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)">
                        <i class="fa-heart fa-regular"></i>
                    </button>

                    <img src="<?= $p['image_path']
                        ? htmlspecialchars(image_url($p['image_path']))
                        : asset('images/no-image.png') ?>">
                </div>

                <div class="product-name">
                    <span class="product-name-text"><?= htmlspecialchars($p['product_name']) ?></span>

                    <?php if (!empty($p['tamil_name'])): ?>
                        <div class="product-tamil-name">
                            <?= htmlspecialchars($p['tamil_name']) ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="price">
                    ₹<?= number_format($p['selling_price'], 2) ?>
                </div>

                <?php if ($discount > 0): ?>
                    <div class="price-row">
                        <span class="mrp">
                            ₹<?= number_format($p['mrp'], 2) ?>
                        </span>
                    </div>
                <?php endif; ?>

                <?php if (mhnz_is_prebooking_only_product($p)): ?>
                    <button class="prebook-now-btn" onclick="event.preventDefault(); event.stopPropagation(); openPrebookingModal({id: <?= (int)$p['product_master_id'] ?>, name: '<?= htmlspecialchars($p['product_name'], ENT_QUOTES) ?>', tamil_name: '<?= htmlspecialchars($p['tamil_name'] ?? '', ENT_QUOTES) ?>', price: <?= $p['selling_price'] ?>, image: '<?= htmlspecialchars(image_url($p['image_path']), ENT_QUOTES) ?>', shop_id: null, shop_name: null, variants: []});" type="button">
                        <i class="fa fa-calendar-check"></i> Pre-Book Now
                    </button>
                <?php else: ?>
                    <div class="view-shops-btn">
                        View Shops →
                    </div>
                <?php endif; ?>

            </a>

            <?php endforeach; ?>

        </div>

        <button class="product-scroll-btn right">›</button>

    </div>

</section>

<?php endforeach; ?>

<!-- ================= POPULAR PRODUCTS ================= -->
<section class="product-section product-section--popular">

    <div class="product-section-header">
        <h2>Popular Products</h2>
        <a href="products.php?shop_type=popular" class="see-all">See All →</a>
    </div>

    <div class="product-scroll-wrap infinite-carousel">

        <button class="product-scroll-btn left">‹</button>

        <div class="product-row">

            <?php foreach ($popularProducts as $p): 
                $discount = 0;
                if (!empty($p['mrp']) && $p['mrp'] > 0 && $p['mrp'] > $p['selling_price']) {
                    $discount = round((($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100);
                }
            ?>
                <a class="product-card" href="product_shops.php?pmid=<?= (int)$p['product_master_id'] ?>">
                    <div class="product-image-box">
                        <?php if ($discount > 0): ?>
                            <span class="discount-badge"><?= $discount ?>% OFF</span>
                        <?php endif; ?>
                        <?= mhnz_render_prebooking_badge($p, 'card') ?>
                        <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)" data-pmid="<?= (int)$p['product_master_id'] ?>">
                            <i class="fa-heart <?= isset($_SESSION['user_id']) ? 'fa-regular' : 'fa-regular' ?>"></i>
                        </button>
                        <img src="<?= $p['image_path'] ? htmlspecialchars(image_url($p['image_path'])) : asset('images/no-image.png') ?>">
                    </div>
                    <div class="product-name">
                        <span class="product-name-text"><?= htmlspecialchars($p['product_name']) ?></span>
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
                    <div class="view-shops-btn">
                        View Shops →
                    </div>
                </a>
            <?php endforeach; ?>

        </div>

        <button class="product-scroll-btn right">›</button>

    </div>

</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<style>
@media (max-width:350px) {

    /* ONLY Fruits & Vegetables heading */
    .product-section-header h2:has(> span),
    .product-section-header h2 {
        font-size: 14px;
    }

}
    @media (max-width:600px) {
    .hero-banner {
        height: 145px;
        margin-top:-8px
    }
    .swiper-button-next.hero-arrow {
    right: 19px;
    margin-top:15px;
}
.swiper-button-prev.hero-arrow {
    left: 18px;
    margin-top:15px;
}
}
   @media (max-width:850px){

.subcategory-scroll-wrap{
padding:0 40px;
}

.subcategory-row{
    display:flex;
flex-wrap:nowrap;
overflow-x:auto;
gap:14px;
}

/* 3 cards visible */
/* 2 gaps × 14px = 28px */

.subcategory-card{
flex:0 0 calc((100% - 28px) / 3);
max-width:calc((100% - 28px) / 3);
}

/* image smaller */

.subcategory-img{
height:105px;
}

.subcategory-name{
font-size:13px;
margin-top:23px;
}
   
}
/* ================== MOBILE main subcategory card (≤600px) ================== */

.premium-card--budget{
text-align:left;
cursor:pointer;
}

.premium-card--budget .premium-icon,
.premium-card--budget h3,
.premium-budget-copy{
text-align:center;
}

.premium-budget-copy{
margin-bottom:10px;
}

.premium-budget-meta{
display:flex;
align-items:center;
justify-content:center;
margin:0 auto 12px;
padding:6px 12px;
border-radius:999px;
background:rgba(90, 61, 153, 0.12);
color:#5a3d99;
font-size:12px;
font-weight:700;
}

.premium-budget-list{
display:flex;
flex-wrap:wrap;
gap:10px;
max-height:220px;
overflow-y:auto;
padding-right:4px;
align-content:flex-start;
}

.premium-budget-pill{
display:flex;
align-items:center;
justify-content:space-between;
gap:10px;
width:100%;
padding:10px 12px;
border-radius:14px;
border:1px solid rgba(90, 61, 153, 0.16);
background:rgba(255, 255, 255, 0.9);
}

.premium-budget-name{
font-size:13px;
font-weight:700;
line-height:1.35;
color:#1f2937;
}

.premium-budget-price{
flex-shrink:0;
font-size:13px;
font-weight:800;
color:#5a3d99;
}

.premium-budget-cta{
margin-top:12px;
text-align:center;
font-size:12px;
font-weight:800;
color:#5a3d99;
}

@media (max-width:600px){

.subcategory-scroll-wrap{
padding:0 15px;
}

.subcategory-row{
display:flex;
flex-wrap:nowrap;
overflow-x:auto;
gap:10px;
}

/* 3 cards visible */

.subcategory-card{
flex:0 0 calc((100% - 20px) / 3);
max-width:calc((100% - 20px) / 3);

padding:6px 6px;

min-width:94px;
min-height:115px;
}

.subcategory-img{
height:70px;
display:flex;
align-items:center;
justify-content:center;
}

.subcategory-img img{
max-width:100%;
max-height:100%;
object-fit:contain;
}

.subcategory-name{
font-size:11px;
margin-top:-7px;
text-align:center;
}


/* ===== ADD THIS BELOW THE ABOVE CODE ===== */

@media (max-width:400px){

.subcategory-card{
flex:0 0 calc((100% - 10px) / 2);
max-width:calc((100% - 10px) / 2);
}

}

.sub-scroll-btn.left {
    margin-left: -11px;     /* 🔥 inside frame */
}

.sub-scroll-btn.right {
    margin-right: -8px;    /* 🔥 inside frame */
}
                    }
                    

/* ================== MOBILE featured and popular(≤600px) ================== */
@media (max-width:600px){

.product-scroll-wrap{
padding:0 5px;
}

product-row{
    display:flex;          /* ⭐ important */
flex-wrap:nowrap;      /* wrap ஆகாது */
overflow-x:auto;       /* scroll enable */


}
.product-section{
padding-left:5px !important;
padding-right:6px !important;
}
/* 3 cards visible */

.product-card{
flex:0 0 calc((100% - 20px) / 3);
max-width:calc((100% - 20px) / 3);

padding:6px 5px;
border-radius:10px;
min-height:auto; /* remove extra height */
}
    .product-image-box {
        height:85px;
width:100%;              /* fix */

display:flex;
align-items:center;
justify-content:center;  /* center image */

margin-bottom:2px;
margin-top:-10px;
    }

/* image size reduce */

    .mrp {
        font-size: 9px;
        margin-top:-10px;
    }

/* image fit */

.product-image-box img{
max-width:100%;
max-height:113%;
object-fit:contain;
align-item:center;
margin-top:-6px;
}

/* discount badge smaller */

.discount-badge{
font-size:9px;
padding:2px 5px;
}


/* wishlist icon */
.product-card .wishlist-heart {
    position: absolute !important;
    top: 5px;
    left: 2px;
    z-index: 50;
}
.product-card .discount-badge {
    position: absolute !important;
    top: 12px;
    right: 6px;
    z-index: 50;
}

.wishlist-heart{
width:24px;
height:24px;
}

.wishlist-heart i{
font-size:14px;
}

/* product name */

.product-name{
font-size:10px;
margin-top:2px;
line-height:1.2;
text-align:center;
}

/* tamil name */

.product-tamil-name{
font-size:9px;
margin-top:1px;
}

/* price */

.price{
font-size:12px;
margin: 0;
font-weight:600;
}

/* mrp */

.mrp{
font-size:12px;
margin-bottom:2px;
}

/* button */

.view-shops-btn{
font-size:9px;
padding:3px 0;
margin-top:auto;
}

}

@media (max-width: 900px) {
    .product-row {
        gap: 7px;
    }
        .product-row .product-card {
        flex: 0 0 calc((100% - 20px) / 3);
        max-width: calc((100% - 20px) / 3);
    }
                    }
/* ================== MOBILE premium benefits card(≤600px) ================== */
@media (max-width:600px){

.premium-benefits{
padding:20px 12px;
}

/* header */

.premium-benefits-header h2{
font-size:18px;
margin-bottom:4px;
}

.premium-benefits-header p{
font-size:12px;
}

/* grid */

.premium-benefits-grid{
display:grid;
grid-template-columns:repeat(2,1fr); /* 2 cards per row */
gap:12px;
margin-top:16px;
}

/* card */

.premium-card{
padding:12px 10px;
border-radius:10px;
text-align:center;
}

/* icon */

.premium-icon{
font-size:22px;
margin-bottom:6px;
}

/* title */

.premium-card h3{
font-size:13px;
margin-bottom:4px;
}

/* description */

.premium-card p{
font-size:11px;
line-height:1.3;
}

.premium-card--custom-cut .premium-icon + .premium-icon,
.premium-card--custom-cut p + p{
display:none;
}

.premium-card--budget{
grid-column:1 / -1;
text-align:left;
}

.premium-budget-copy{
font-size:11px;
margin-bottom:8px;
}

.premium-budget-meta{
font-size:10px;
margin-bottom:10px;
padding:5px 8px;
}

.premium-budget-list{
gap:8px;
max-height:180px;
}

.premium-budget-pill{
padding:8px 10px;
border-radius:10px;
}

.premium-budget-name,
.premium-budget-price{
font-size:11px;
}

.premium-budget-cta{
font-size:10px;
margin-top:10px;
}

}

/* ================== FEATURED / POPULAR / GROCERY MOBILE CARD COUNT ================== */
@media (min-width:250px) and (max-width:349px){
    .product-section--featured,
    .product-section--popular,
    .product-section--grocery{
        padding-left:10px !important;
        padding-right:10px !important;
    }

    .product-section--featured .product-scroll-wrap,
    .product-section--popular .product-scroll-wrap,
    .product-section--grocery .product-scroll-wrap{
        padding:0 !important;
    }

    .product-section--featured .product-scroll-btn,
    .product-section--popular .product-scroll-btn,
    .product-section--grocery .product-scroll-btn{
        display:none !important;
    }

    .product-section--featured .product-row,
    .product-section--popular .product-row,
    .product-section--grocery .product-row{
        gap:10px !important;
        padding:0 1px 8px;
        scroll-padding-inline:1px;
    }

    .product-section--featured .product-row .product-card,
    .product-section--popular .product-row .product-card,
    .product-section--grocery .product-row .product-card{
        flex:0 0 calc((100% - 10px) / 2) !important;
        max-width:calc((100% - 10px) / 2) !important;
        min-width:0;
    }
    
}

@media (min-width:350px) and (max-width:600px){
    .product-section--featured,
    .product-section--popular,
    .product-section--grocery{
        padding-left:0px !important;
        padding-right:0px !important;
    }

    .product-section--featured .product-scroll-wrap,
    .product-section--popular .product-scroll-wrap,
    .product-section--grocery .product-scroll-wrap{
        padding:0 !important;
    }

    .product-section--featured .product-scroll-btn,
    .product-section--popular .product-scroll-btn,
    .product-section--grocery .product-scroll-btn{
        display:none !important;
    }

    .product-section--featured .product-row,
    .product-section--popular .product-row,
    .product-section--grocery .product-row{
        gap:8px !important;
        padding:0 1px 8px;
        scroll-padding-inline:1px;
    }

    .product-section--featured .product-row .product-card,
    .product-section--popular .product-row .product-card,
    .product-section--grocery .product-row .product-card{
        flex:0 0 calc((100% - 16px) / 3) !important;
        max-width:calc((100% - 16px) / 3) !important;
        min-width:0;
    }
}
@media (min-width:1024px) and (max-width:1500px){
    .product-card .discount-badge {
    position: absolute !important;
    top: 1px;
    right: 1px;
    z-index: 50;
}
.product-card .wishlist-heart {
    position: absolute !important;
    top: 0px;
    left: 3px;
    z-index: 50;
}
}

/* ================== SUBCATEGORY TABLET FIX (600px - 780px) ================== */

/* ================== SUBCATEGORY TABLET FIX (781px - 900px) ================== */
@media (min-width:781px) and (max-width:900px){
    .subcategory-scroll-wrap{
        padding:0 52px;
    }

    .subcategory-row{
        display:flex;
        flex-wrap:nowrap;
        overflow-x:auto;
        gap:12px;
        padding:8px 0;
    }

    .subcategory-card{
        flex:0 0 calc((100% - 36px) / 4);
        max-width:calc((100% - 36px) / 4);
        min-width:0;
    }

    .subcategory-img{
        height:96px;
    }

    .subcategory-name{
        font-size:12px;
        margin-top:10px;
    }

    .sub-scroll-btn{
        width:34px;
        height:34px;
        font-size:24px;
    }

    .sub-scroll-btn.left{
        left:10px;
        margin-left:0;
    }

    .sub-scroll-btn.right{
        right:10px;
        margin-right:0;
    }
}

/* ================== INDEX PRODUCT CARD TABLET ALIGNMENT ================== */
@media (min-width:600px) and (max-width:1024px){
    .product-section{
        padding-left:14px !important;
        padding-right:14px !important;
    }

    .product-section .product-scroll-wrap{
        padding:0 44px;
    }

    .product-section .product-row{
        gap:12px !important;
        padding:16px 0 18px;
        align-items:stretch;
    }
    .product-card .discount-badge {
    position: absolute !important;
    top: 1px;
    right: 1px;
    z-index: 50;
}
.product-card .wishlist-heart {
    position: absolute !important;
    top: 0px;
    left: 3px;
    z-index: 50;
}

    .product-section .product-card{
        min-width:0;
        height:347px !important;
        min-height:347px;
        padding:14px 10px 14px;
        display:flex;
        flex-direction:column;
        justify-content:flex-start;
    }

    .product-section .product-image-box{
        height:122px;
        margin-bottom:8px;
        padding-top:28px;
        display:flex;
        align-items:center;
        justify-content:center;
    }

    .product-section .product-image-box img{
        width:100%;
        max-width:100%;
        max-height:94px;
        object-fit:contain;
    }

    .product-section .wishlist-heart{
        width:34px;
        height:34px;
        
    }

    .product-section .wishlist-heart i{
        font-size:16px;
    }

    .product-section .discount-badge{
        
        padding:5px 9px;
        border-radius:999px;
        font-size:11px;
        line-height:1;
    }

    .product-section .product-name{
        min-height:72px;
        margin:4px 0 8px;
        display:flex;
        flex-direction:column;
        gap:4px;
        justify-content:flex-start;
    }

    .product-section .product-name-text{
        display:-webkit-box;
        -webkit-box-orient:vertical;
        -webkit-line-clamp:2;
        overflow:hidden;
        font-size:15px;
        font-weight:700;
        line-height:1.3;
        color:#2c2c2c;
        word-break:break-word;
    }

    .product-section .product-tamil-name{
        display:-webkit-box;
        -webkit-box-orient:vertical;
        -webkit-line-clamp:2;
        overflow:hidden;
        min-height:30px;
        font-size:12px;
        font-weight:600;
        line-height:1.25;
        color:#6b7280;
        margin-top:0;
    }

    .product-section .price{
        margin:0 0 4px;
        font-size:18px;
        line-height:1.1;
    }

    .product-section .price-row{
        min-height:18px;
        display:flex;
        align-items:center;
        justify-content:center;
        margin-bottom:8px;
    }

    .product-section .mrp{
        font-size:13px;
        line-height:1;
    }

    .product-section .view-shops-btn,
    .product-section .prebook-now-btn{
        width:100%;
        min-height:40px;
        margin-top:auto;
        padding:0 10px;
        display:flex;
        align-items:center;
        justify-content:center;
        border-radius:8px;
        font-size:13px;
        font-weight:700;
        line-height:1;
        white-space:nowrap;
        box-sizing:border-box;
    }

    .product-section .prebook-now-btn{
        border:none;
        background:#670a6e;
        color:#ffffff;
        cursor:pointer;
    }

    .product-section .product-scroll-btn{
        width:34px;
        height:34px;
        font-size:22px;
    }
}

@media (min-width:600px) and (max-width:699px){
    .product-section .product-row .product-card{
        flex:0 0 calc((100% - 24px) / 3) !important;
        max-width:calc((100% - 24px) / 3) !important;
    }
    .product-section .product-scroll-wrap {
        padding: 0 13px;
    }
}

@media (min-width:700px) and (max-width:1024px){
    .product-section .product-row .product-card{
        flex:0 0 calc((100% - 36px) / 4) !important;
        max-width:calc((100% - 36px) / 4) !important;
    }
    .product-section .product-card {
        min-width: 0;
        height: 329px !important;
        min-height: 308px;
        padding: 14px 9px 14px;
        display: flex;
        flex-direction: column;
        justify-content: flex-start;
    }
    .product-section .product-scroll-wrap {
        padding: 0 13px;
    }
}
</style>
