<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/header.php';

/* -------------------------------------------------
   DEBUG MODE (Temporary)
------------------------------------------------- */
$debugMode = false; // Set to true only when debugging

/* -------------------------------------------------
   GET FILTER PARAMETERS
------------------------------------------------- */
$shop_type   = strtolower(trim($_GET['shop_type'] ?? ''));
$subcategory = trim($_GET['subcategory'] ?? '');
$subcategoryNormalized = strtolower($subcategory);
$searchQuery = trim($_GET['q'] ?? '');
$maxPriceParam = trim($_GET['max_price'] ?? '');
$maxPrice = is_numeric($maxPriceParam) ? (float) $maxPriceParam : 0;
$shopSlug = strtolower(trim($_GET['shop_slug'] ?? ''));
$minDiscountParam = trim($_GET['min_discount'] ?? '');
$minDiscount = is_numeric($minDiscountParam) ? (float) $minDiscountParam : 0;
$specialFilter = strtolower(trim($_GET['special'] ?? ''));

$categoryTitle = '';
$products = [];
$subcategories = [];
$groupedByShop = [];

$categoryParam = $_GET['category'] ?? '';
$categories = [];

if (!empty($categoryParam)) {
    $categories = array_map('trim', explode(',', strtolower($categoryParam)));
}

/* -------------------------------------------------
   FIND ALL VARIANTS TABLES
------------------------------------------------- */
$tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")
    ->fetchAll(PDO::FETCH_NUM);

$variantsTables = array_map(fn($row) => $row[0], $tablesResult);

/* -------------------------------------------------
   FILTER TABLES BY USER'S SELECTED LOCATION
------------------------------------------------- */
$selectedLocation = $_SESSION['user_location'] ?? '';

if (!empty($selectedLocation)) {
    // Normalize location for comparison
    $locationPrefix = strtolower(str_replace(' ', '_', $selectedLocation)) . '_';
    
    // Filter tables that start with the location
    $variantsTables = array_filter($variantsTables, function($table) use ($locationPrefix) {
        return stripos($table, $locationPrefix) === 0;
    });
    
    if ($debugMode) {
        echo '<div style="background:#d1ecf1; padding:15px; margin:20px; border:2px solid #0c5460;">';
        echo '<h3>📍 Location Filter</h3>';
        echo '<p><strong>Selected Location:</strong> ' . htmlspecialchars($selectedLocation) . '</p>';
        echo '<p><strong>Tables after location filter:</strong> ' . count($variantsTables) . '</p>';
        echo '</div>';
    }
}

/* -------------------------------------------------
   FILTER BY SHOP TYPE AND/OR SUBCATEGORY OR SEARCH
------------------------------------------------- */
$isCustomCutMeatMode = ($specialFilter === 'custom_cut_meats');
$isPantryEssentialsMode = ($specialFilter === 'pantry_essentials');
if ($isCustomCutMeatMode) {
    $shop_type = 'meats';
} elseif ($isPantryEssentialsMode) {
    $shop_type = 'grocery';
}

$customCutMeatKeywords = [
    'boneless',
    'curry cut',
    'biryani cut',
    'clean',
    'cleaned',
    'skinless',
    'cut pieces'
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
    'semiya',
    'vermicelli',
    'tea',
    'coffee',
    'grain',
    'millet',
    'pickle'
];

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

$matchingMasterIds = [];
$isSearchMode = $searchQuery !== '';
$isFeaturedMode = ($shop_type === 'featured');
$isPopularMode = ($shop_type === 'popular');
$isBudgetMode = ($maxPrice > 0);
$isDiscountOfferMode = ($minDiscount > 0);
$isSingleShopDiscountMode = ($isDiscountOfferMode && $shopSlug !== '');

if ($shopSlug !== '') {
    $variantsTables = array_filter($variantsTables, function($table) use ($shopSlug) {
        return stripos($table, '_' . $shopSlug . '_') !== false;
    });
}

if ($isDiscountOfferMode) {
    $formattedMinDiscount = rtrim(rtrim(number_format($minDiscount, 2, '.', ''), '0'), '.');

    if ($isSingleShopDiscountMode) {
        $shopLabel = ucwords(str_replace('_', ' ', $shopSlug));
        $categoryTitle = !empty($selectedLocation)
            ? $shopLabel . ' ' . $formattedMinDiscount . '%+ Offers in ' . $selectedLocation
            : $shopLabel . ' ' . $formattedMinDiscount . '%+ Offers';
    } else {
        $categoryTitle = !empty($selectedLocation)
            ? $formattedMinDiscount . '%+ Offers in ' . $selectedLocation
            : $formattedMinDiscount . '%+ Offers Near You';
    }

    $filteredTables = $variantsTables;
} elseif ($isBudgetMode) {
    $formattedBudgetPrice = rtrim(rtrim(number_format($maxPrice, 2, '.', ''), '0'), '.');
    $categoryTitle = !empty($selectedLocation)
        ? 'Products Under ₹' . $formattedBudgetPrice . ' in ' . $selectedLocation
        : 'Products Under ₹' . $formattedBudgetPrice;
    $filteredTables = $variantsTables;
} elseif ($isSearchMode) {
    // SEARCH MODE - Use the shared fuzzy search helper across Tamil/English/Tanglish.
    $categoryTitle = 'Search Results for "' . htmlspecialchars($searchQuery) . '"';
    
    // For search, use ALL variant tables (ignore location filter to get better results)
    $allTablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
    $filteredTables = array_map(fn($row) => $row[0], $allTablesResult);
    
    try {
        $matchedProducts = search_find_products($pdo, $searchQuery, [
            'active_only' => true,
            'limit' => 150,
        ]);
        $matchingMasterIds = array_map('intval', array_column($matchedProducts, 'id'));

        if (empty($matchingMasterIds)) {
            $categoryTitle = 'No close results for "' . htmlspecialchars($searchQuery) . '". Here are some products you might like:';
        }
    } catch (Throwable $e) {
        $matchingMasterIds = [];
    }
} elseif ($isFeaturedMode) {
    // FEATURED MODE - Show all products randomly
    $categoryTitle = 'Featured Products';
    $filteredTables = $variantsTables; // Use all tables from user's location
} elseif ($isPopularMode) {
    // POPULAR MODE - Show products based on order frequency (last 7 days)
    $categoryTitle = 'Popular Products';
    
    try {
        $stmt = $pdo->prepare("
            SELECT bi.product_id
            FROM bills b
            JOIN bill_items bi ON bi.bill_id = b.id
            WHERE b.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY bi.product_id
            ORDER BY SUM(bi.qty) DESC
        ");
        $stmt->execute();
        $matchingMasterIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($matchingMasterIds)) {
            // If no orders, show all products like featured
            $matchingMasterIds = [];
        }
    } catch (Exception $e) {
        $matchingMasterIds = [];
    }
    
    $filteredTables = $variantsTables; // Use all tables from user's location
} elseif ($shop_type !== '') {
    $categoryTitle = ucfirst($shop_type);
    if ($isCustomCutMeatMode) {
        $categoryTitle = 'Custom Cut & Cleaned Meats';
    } elseif ($isPantryEssentialsMode) {
        $categoryTitle = 'Pantry Essentials';
    }
    
    // Filter tables by shop type
    $filteredTables = array_filter($variantsTables, function($table) use ($shop_type) {
        return stripos($table, '_' . $shop_type . '_') !== false || 
               stripos($table, $shop_type . '_') !== false;
    });
    
    if ($subcategory !== '') {
        $categoryTitle = ucfirst($subcategory);
    }

    // Get subcategories - try multiple matching strategies
    try {
        // Debug: Show what we're searching for
        if ($debugMode) {
            echo "<div style='background:#fff3cd; padding:15px; margin:20px; border:2px solid #856404;'>";
            echo "<h3>🔍 DEBUG: Subcategory Search</h3>";
            echo "<p><strong>shop_type from URL:</strong> '$shop_type'</p>";
        }
        
        // Normalize the shop_type for better matching
        // Replace multiple underscores with space, handle special chars
        $normalizedShopType = preg_replace('/_+/', ' ', $shop_type); // Multiple underscores to single space
        $normalizedShopType = trim($normalizedShopType);
        
        if ($debugMode) {
            echo "<p><strong>Normalized to:</strong> '$normalizedShopType'</p>";
        }
        
        // First, try exact match
        $stmt = $pdo->prepare("
            SELECT DISTINCT category_name
            FROM default_shop_categories
            WHERE shop_type = ? AND status = 'active'
            ORDER BY sort_order ASC
        ");
        $stmt->execute([$shop_type]);
        $subcategories = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if ($debugMode && !empty($subcategories)) {
            echo "<p>✅ <strong>Found with exact match:</strong> " . count($subcategories) . " subcategories</p>";
        }
        
        // If no results, try case-insensitive match
        if (empty($subcategories)) {
            if ($debugMode) echo "<p>⚠️ Trying case-insensitive match...</p>";
            $stmt = $pdo->prepare("
                SELECT DISTINCT category_name
                FROM default_shop_categories
                WHERE LOWER(shop_type) = LOWER(?) AND status = 'active'
                ORDER BY sort_order ASC
            ");
            $stmt->execute([$shop_type]);
            $subcategories = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if ($debugMode && !empty($subcategories)) {
                echo "<p>✅ <strong>Found with case-insensitive match:</strong> " . count($subcategories) . " subcategories</p>";
            }
        }
        
        // Try normalized match (underscores to spaces, ampersands, etc)
        if (empty($subcategories)) {
            if ($debugMode) echo "<p>⚠️ Trying normalized match...</p>";
            $stmt = $pdo->prepare("
                SELECT DISTINCT category_name
                FROM default_shop_categories
                WHERE REPLACE(REPLACE(REPLACE(LOWER(shop_type), '_', ' '), '&', ' '), ',', ' ') 
                    = REPLACE(REPLACE(REPLACE(LOWER(?), '_', ' '), '&', ' '), ',', ' ')
                    AND status = 'active'
                ORDER BY sort_order ASC
            ");
            $stmt->execute([$normalizedShopType]);
            $subcategories = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if ($debugMode && !empty($subcategories)) {
                echo "<p>✅ <strong>Found with normalized match:</strong> " . count($subcategories) . " subcategories</p>";
            }
        }
        
        // Try fuzzy partial match
        if (empty($subcategories)) {
            if ($debugMode) echo "<p>⚠️ Trying fuzzy partial match...</p>";
            $searchPattern = '%' . str_replace(' ', '%', $normalizedShopType) . '%';
            $stmt = $pdo->prepare("
                SELECT DISTINCT category_name
                FROM default_shop_categories
                WHERE LOWER(shop_type) LIKE LOWER(?) AND status = 'active'
                ORDER BY sort_order ASC
                LIMIT 50
            ");
            $stmt->execute([$searchPattern]);
            $subcategories = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            if ($debugMode && !empty($subcategories)) {
                echo "<p>✅ <strong>Found with fuzzy match:</strong> " . count($subcategories) . " subcategories</p>";
            }
        }
        
        if ($debugMode) {
            if (!empty($subcategories)) {
                echo "<pre style='background:white; padding:10px;'>" . print_r($subcategories, true) . "</pre>";
            } else {
                echo "<p>❌ <strong>No subcategories found in database</strong></p>";
                echo "<p>💡 Will extract from products...</p>";
            }
            echo "</div>";
        }
    } catch (Exception $e) {
        $subcategories = [];
        if ($debugMode) {
            echo "<p style='color:red;'>❌ Database Error: " . $e->getMessage() . "</p></div>";
        }
    }
} else {
    // ✅ CATEGORY FILTER ADD HERE
    if (!empty($categories)) {
        $filteredTables = array_filter($variantsTables, function($table) use ($categories) {
            foreach ($categories as $cat) {
                if (stripos($table, $cat) !== false) {
                    return true;
                }
            }
            return false;
        });

        $categoryTitle = 'Fresh Fruits & Vegetables'; // optional title
    } else {
        $filteredTables = $variantsTables;
        $categoryTitle = 'All Products';
}
}

/* -------------------------------------------------
   LOAD PRODUCTS FROM MATCHED TABLES
------------------------------------------------- */
foreach ($filteredTables as $tableName) {
    try {
        $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
        $hasFinalPrice = in_array('final_selling_price', $columns, true);
        $hasSellingPrice = in_array('selling_price', $columns, true);
        $hasMrp = in_array('mrp', $columns, true);
        $hasQuantity = in_array('quantity', $columns, true);
        $hasIsDeleted = in_array('is_deleted', $columns, true);
        $hasVariantName = in_array('variant_name', $columns, true);
        $hasVariantProductName = in_array('product_name', $columns, true);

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

        if (!$productsTableExists) {
            continue;
        }

        $productsHasMasterId = in_array('product_master_id', $productsColumns, true);
        $productsHasSubcategory = in_array('sub_category_name', $productsColumns, true);
        $productsHasShopId = in_array('shop_id', $productsColumns, true);
        $productsHasShopName = in_array('shop_name', $productsColumns, true);
        $productsHasName = in_array('name', $productsColumns, true)
            ? 'p.name'
            : (in_array('product_name', $productsColumns, true) ? 'p.product_name' : null);

        $productIdCol = $productsHasMasterId ? 'p.product_master_id' : 'NULL';
        $pmJoinKey = $productIdCol;

        $nameParts = [];
        if ($productsHasName) {
            $nameParts[] = $productsHasName;
        }
        $nameParts[] = 'pm.display_name';
        $nameExpr = 'COALESCE(' . implode(', ', $nameParts) . ')';

        $customCutSearchParts = [];
        if ($hasVariantName) {
            $customCutSearchParts[] = 'v.variant_name';
        }
        if ($hasVariantProductName) {
            $customCutSearchParts[] = 'v.product_name';
        }
        if ($productsHasName) {
            $customCutSearchParts[] = $productsHasName;
        }
        $customCutSearchParts[] = 'pm.display_name';
        $customCutSearchExpr = 'LOWER(CONCAT_WS(" ", ' . implode(', ', $customCutSearchParts) . '))';
        $pantrySubcategoryExpr = $productsHasSubcategory
            ? 'LOWER(p.sub_category_name)'
            : "''";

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

        if ($subcategory !== '' && !$productsHasSubcategory) {
            continue;
        }

        $whereParts = [];
        $whereParams = [];
        
        // IMPORTANT: Only show products with stock
        if ($hasQuantity) {
            $whereParts[] = 'v.quantity > 0';
        }
        
        // IMPORTANT: Only show products with valid pricing
        if ($priceExpr !== 'NULL') {
            $whereParts[] = $priceExpr . ' > 0';
        }
        
        if ($hasIsDeleted) {
            $whereParts[] = '(v.is_deleted = 0 OR v.is_deleted IS NULL)';
        }
        if ($isBudgetMode) {
            $whereParts[] = $priceExpr . ' <= ?';
            $whereParams[] = $maxPrice;
        }
        if ($subcategory !== '' && $productsHasSubcategory) {
            $whereParts[] = 'LOWER(p.sub_category_name) = ?';
            $whereParams[] = $subcategoryNormalized;
        }
        // Add search filter if searching - ONLY show products that exist in shop inventory
        if ($isSearchMode) {
            if ($productsHasMasterId && !empty($matchingMasterIds)) {
                $placeholders = implode(',', array_fill(0, count($matchingMasterIds), '?'));
                $whereParts[] = "p.product_master_id IN ($placeholders)";
                $whereParams = array_merge($whereParams, $matchingMasterIds);
            } elseif ($productsHasName) {
                // Fallback for legacy shop tables without product_master links.
                $whereParts[] = "{$productsHasName} LIKE ?";
                $whereParams[] = '%' . $searchQuery . '%';
            } else {
                continue;
            }
        }
        // Add popular filter if in popular mode
        if ($isPopularMode && !empty($matchingMasterIds) && $productsHasMasterId) {
            $placeholders = implode(',', array_fill(0, count($matchingMasterIds), '?'));
            $whereParts[] = "p.product_master_id IN ($placeholders)";
            $whereParams = array_merge($whereParams, $matchingMasterIds);
        }
        if ($isCustomCutMeatMode) {
            $customCutKeywordParts = [];
            foreach ($customCutMeatKeywords as $keyword) {
                $customCutKeywordParts[] = $customCutSearchExpr . ' LIKE ?';
                $whereParams[] = '%' . $keyword . '%';
            }
            if (!empty($customCutKeywordParts)) {
                $whereParts[] = '(' . implode(' OR ', $customCutKeywordParts) . ')';
            }
        }
        if ($isPantryEssentialsMode) {
            $pantryParts = [];

            if ($productsHasSubcategory) {
                foreach ($pantryEssentialsSubcategories as $subcategoryName) {
                    $pantryParts[] = $pantrySubcategoryExpr . ' = ?';
                    $whereParams[] = $subcategoryName;
                }
            }

            foreach ($pantryEssentialsKeywords as $keyword) {
                $pantryParts[] = $customCutSearchExpr . ' LIKE ?';
                $whereParams[] = '%' . $keyword . '%';
            }

            if (!empty($pantryParts)) {
                $whereParts[] = '(' . implode(' OR ', $pantryParts) . ')';
            }
        }
        $whereParts[] = 'p.id IS NOT NULL';
        
        $whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

        // Build SELECT with subcategory - try products table first, fallback to product_master
        if ($productsHasSubcategory) {
            $subcategorySelect = 'p.sub_category_name,';
        } else {
            // Try to get from product_master
            $subcategorySelect = "COALESCE(pm.sub_category, '') AS sub_category_name,";
        }

        $shopIdExpr = $productsHasShopId ? 'p.shop_id' : 'NULL';
        $shopNameExpr = $productsHasShopId && $productsHasShopName
            ? "COALESCE(s.shop_name, p.shop_name, '')"
            : ($productsHasShopId
                ? "COALESCE(s.shop_name, '')"
                : ($productsHasShopName ? "COALESCE(p.shop_name, '')" : "''"));
        $shopSlugExpr = $productsHasShopId ? "COALESCE(s.shop_slug, '')" : "''";
        $shopJoinSql = $productsHasShopId ? 'LEFT JOIN shops s ON s.id = p.shop_id' : '';
        
        $query = "
            SELECT 
                p.id AS product_id,
                {$productIdCol} AS product_master_id,
                {$nameExpr} AS product_name,
                MIN({$priceExpr}) AS selling_price,
                MIN({$mrpExpr}) AS mrp,
                pm.image_path,
                pm.tamil_name,
                pm.is_prebooking,
                {$subcategorySelect}
                {$shopIdExpr} AS shop_id,
                {$shopNameExpr} AS shop_name,
                {$shopSlugExpr} AS shop_slug,
                (SELECT v2.id FROM `$tableName` v2 
                 WHERE v2.product_id = p.id
                 ORDER BY {$priceExpr} ASC LIMIT 1) AS variant_id
            FROM `$tableName` v
            LEFT JOIN `$productsTableName` p ON p.id = v.product_id
            LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
            {$shopJoinSql}
            {$whereSql}
            GROUP BY p.id, {$productIdCol}, {$nameExpr}, pm.image_path" 
            . ($productsHasSubcategory ? ", p.sub_category_name" : ", pm.sub_category")
            . ($productsHasShopId ? ", p.shop_id, s.shop_name, s.shop_slug" : ($productsHasShopName ? ", p.shop_name" : "")) . "
            ORDER BY MAX(v.id) DESC
        ";
        if (!empty($whereParams)) {
            $stmt = $pdo->prepare($query);
            $stmt->execute($whereParams);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $items = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
        }
        
        foreach ($items as $item) {
            $products[] = [
                'product_id' => $item['product_id'],
                'product_master_id' => $item['product_master_id'],
                'product_name' => $item['product_name'],
                'selling_price' => $item['selling_price'],
                'mrp' => $item['mrp'] ?? $item['selling_price'],
                'image_path' => $item['image_path'],
                'tamil_name' => $item['tamil_name'] ?? '',
                'is_prebooking' => $item['is_prebooking'] ?? 'No',
                'variant_id' => $item['variant_id'],
                'sub_category_name' => $item['sub_category_name'] ?? '',
                'shop_id' => isset($item['shop_id']) ? (int) $item['shop_id'] : 0,
                'shop_name' => $item['shop_name'] ?? '',
                'shop_slug' => $item['shop_slug'] ?? '',
            ];
        }
    } catch (Exception $e) {
        continue;
    }
}

// Remove duplicates by product_master_id or product_name
// Priority: 1. Image exists, 2. Lower price, 3. Most recent
$uniqueProducts = [];
foreach ($products as $p) {
    // Use product_master_id as primary key, fallback to normalized product_name
    $masterKey = $p['product_master_id'];
    $nameKey = strtolower(trim($p['product_name']));
    $shopKeyPrefix = '';

    if ($isDiscountOfferMode) {
        $shopKeyPrefix = !empty($p['shop_id'])
            ? 'shop_' . (int) $p['shop_id'] . '_'
            : 'shop_' . strtolower(trim((string) ($p['shop_name'] ?? 'unknown'))) . '_';
    }
    
    // Determine the unique key - prioritize product_master_id if available
    if ($masterKey && $masterKey > 0) {
        $key = $shopKeyPrefix . 'mid_' . $masterKey;
    } else {
        $key = $shopKeyPrefix . 'name_' . $nameKey;
    }
    
    // If this key doesn't exist yet, add it
    if (!isset($uniqueProducts[$key])) {
        $uniqueProducts[$key] = $p;
    } else {
        // Key exists - decide which one to keep based on priority
        $existing = $uniqueProducts[$key];
        $replaceExisting = false;
        
        // Priority 1: Product with image is better
        $existingHasImage = !empty($existing['image_path']);
        $newHasImage = !empty($p['image_path']);
        
        if (!$existingHasImage && $newHasImage) {
            $replaceExisting = true;
        } elseif ($existingHasImage && !$newHasImage) {
            $replaceExisting = false;
        } else {
            // Priority 2: Lower selling price is better
            if ($p['selling_price'] < $existing['selling_price']) {
                $replaceExisting = true;
            }
        }
        
        if ($replaceExisting) {
            $uniqueProducts[$key] = $p;
        }
    }
}
$products = array_values($uniqueProducts);

// Keep helper-ranked search results and popular results in their match order.
if (($isPopularMode || $isSearchMode) && !empty($matchingMasterIds)) {
    usort($products, function($a, $b) use ($matchingMasterIds) {
        $posA = array_search($a['product_master_id'], $matchingMasterIds);
        $posB = array_search($b['product_master_id'], $matchingMasterIds);
        
        // If not found in matchingMasterIds, put at end
        if ($posA === false) $posA = 999999;
        if ($posB === false) $posB = 999999;
        
        return $posA - $posB;
    });
}

if ($isBudgetMode) {
    usort($products, function($a, $b) {
        $priceCompare = (float)$a['selling_price'] <=> (float)$b['selling_price'];
        if ($priceCompare !== 0) {
            return $priceCompare;
        }

        return strcasecmp($a['product_name'], $b['product_name']);
    });
}

if ($isDiscountOfferMode) {
    $products = array_values(array_filter($products, function($p) use ($minDiscount) {
        $mrp = (float)($p['mrp'] ?? 0);
        $sellingPrice = (float)($p['selling_price'] ?? 0);

        if ($mrp <= 0 || $mrp <= $sellingPrice) {
            return false;
        }

        $discount = round((($mrp - $sellingPrice) / $mrp) * 100);
        return $discount >= $minDiscount;
    }));

    usort($products, function($a, $b) {
        $discountA = (!empty($a['mrp']) && $a['mrp'] > $a['selling_price'])
            ? round((($a['mrp'] - $a['selling_price']) / $a['mrp']) * 100)
            : 0;
        $discountB = (!empty($b['mrp']) && $b['mrp'] > $b['selling_price'])
            ? round((($b['mrp'] - $b['selling_price']) / $b['mrp']) * 100)
            : 0;

        return $discountB <=> $discountA;
    });
}
// For featured mode, shuffle products for variety
if ($isFeaturedMode) {
    shuffle($products);
}


// Final fallback for search mode: if still no products, get ANY products (ignore location filter)
if ($isSearchMode && empty($products)) {
    $categoryTitle = 'No results found for "' . htmlspecialchars($searchQuery) . '". Showing popular products:';
    
    // Get all variant tables (no location filter)
    $allTablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
    $allVariantsTables = array_map(fn($row) => $row[0], $allTablesResult);
    
    foreach ($allVariantsTables as $tableName) {
        if (count($products) >= 20) break; // Limit to 20 products
        
        try {
            $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
            $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
            
            $check = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
            if ($check->rowCount() == 0) continue;
            
            $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
            
            $hasQuantity = in_array('quantity', $columns, true);
            $hasIsDeleted = in_array('is_deleted', $columns, true);
            $hasMrp = in_array('mrp', $columns, true);
            $hasFinalPrice = in_array('final_selling_price', $columns, true);
            $productsHasMasterId = in_array('product_master_id', $productsColumns, true);
            
            if (!$productsHasMasterId) continue;
            
            $priceExpr = $hasFinalPrice ? 'v.final_selling_price' : 'v.selling_price';
            $mrpExpr = $hasMrp ? 'v.mrp' : $priceExpr;
            
            $whereParts = [];
            if ($hasQuantity) $whereParts[] = 'v.quantity > 0';
            if ($hasIsDeleted) $whereParts[] = '(v.is_deleted = 0 OR v.is_deleted IS NULL)';
            $whereSql = !empty($whereParts) ? 'WHERE ' . implode(' AND ', $whereParts) : '';
            
            $query = "
                SELECT 
                    p.id AS product_id,
                    p.product_master_id,
                    COALESCE(pm.display_name, p.name, p.product_name) AS product_name,
                    MIN({$priceExpr}) AS selling_price,
                    MIN({$mrpExpr}) AS mrp,
                    pm.image_path,
                    pm.tamil_name,
                    pm.is_prebooking,
                    (SELECT v2.id FROM `$tableName` v2 WHERE v2.product_id = p.id ORDER BY {$priceExpr} ASC LIMIT 1) AS variant_id
                FROM `$tableName` v
                LEFT JOIN `$productsTableName` p ON p.id = v.product_id
                LEFT JOIN product_master pm ON pm.id = p.product_master_id
                {$whereSql}
                GROUP BY p.id
                ORDER BY RAND()
                LIMIT 20
            ";
            
            $items = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($items as $item) {
                $products[] = [
                    'product_id' => $item['product_id'],
                    'product_master_id' => $item['product_master_id'],
                    'product_name' => $item['product_name'],
                    'selling_price' => $item['selling_price'],
                    'mrp' => $item['mrp'] ?? $item['selling_price'],
                    'image_path' => $item['image_path'],
                    'tamil_name' => $item['tamil_name'] ?? '',
                    'is_prebooking' => $item['is_prebooking'] ?? 'No',
                    'variant_id' => $item['variant_id'],
                    'sub_category_name' => ''
                ];
            }
        } catch (Exception $e) {
            continue;
        }
    }
}

if ($debugMode) {
    echo "<div style='background:#fff3cd; padding:20px; margin:20px; border:2px solid #856404;'>";
    echo "<h3>🔍 DEBUG: Products Found</h3>";
    echo "<p>Total products: " . count($products) . "</p>";
    if (count($products) > 0) {
        echo "<p>First 3 products:</p><pre>";
        print_r(array_slice($products, 0, 3));
        echo "</pre>";
    }
    echo "</div>";
}

// Group products by subcategory when shop_type is set but no specific subcategory selected
$groupedBySubcategory = [];
$showGrouped = ($shop_type !== '' && $subcategory === '' && !$isSearchMode && !$isBudgetMode && !$isDiscountOfferMode && !$isCustomCutMeatMode && !$isPantryEssentialsMode);
$showOffersByShop = ($isDiscountOfferMode && !$isSingleShopDiscountMode);

if ($showGrouped) {
    // First, if we have subcategories from database, use them to create empty groups
    if (!empty($subcategories)) {
        foreach ($subcategories as $subcat) {
            $groupedBySubcategory[$subcat] = [];
        }
    }
    
    // Then add products to their subcategories
    foreach ($products as $p) {
        $subcat = $p['sub_category_name'] ?: 'Other';
        if (!isset($groupedBySubcategory[$subcat])) {
            $groupedBySubcategory[$subcat] = [];
        }
        $groupedBySubcategory[$subcat][] = $p;
    }
    
    // Extract subcategories from products that actually have items
    $productSubcategories = [];
    foreach ($groupedBySubcategory as $subcat => $items) {
        if (!empty($items) && $subcat !== 'Other') {
            $productSubcategories[] = $subcat;
        }
    }
    sort($productSubcategories);
    
    if ($debugMode) {
        echo "<div style='background:#d4edda; padding:15px; margin:20px; border:2px solid #28a745;'>";
        echo "<h3>✅ DEBUG: Product Subcategories Extracted</h3>";
        echo "<p><strong>Found in products:</strong> " . count($productSubcategories) . " subcategories</p>";
        if (!empty($productSubcategories)) {
            echo "<pre style='background:white; padding:10px;'>" . print_r($productSubcategories, true) . "</pre>";
        } else {
            echo "<p>⚠️ No subcategories in products (all products have empty sub_category_name)</p>";
        }
        echo "<p><strong>Database subcategories:</strong> " . count($subcategories) . "</p>";
        if (!empty($subcategories)) {
            echo "<pre style='background:white; padding:10px;'>" . print_r($subcategories, true) . "</pre>";
        }
        echo "</div>";
    }
    
    // Merge: Keep all database subcategories, add product subcategories if not already there
    if (!empty($subcategories)) {
        // Database subcategories exist - add any product subcategories not in database
        foreach ($productSubcategories as $psc) {
            if (!in_array($psc, $subcategories, true)) {
                $subcategories[] = $psc;
            }
        }
    } else {
        // No database subcategories - use product subcategories only
        $subcategories = $productSubcategories;
    }
    
    // Add 'Other' at the end only if it has products
    if (isset($groupedBySubcategory['Other']) && count($groupedBySubcategory['Other']) > 0) {
        if (!in_array('Other', $subcategories, true)) {
            $subcategories[] = 'Other';
        }
    }
    
    // Remove empty groups (subcategories with no products)
    $groupedBySubcategory = array_filter($groupedBySubcategory, fn($items) => !empty($items));
    
    if ($debugMode) {
        echo "<div style='background:#cce5ff; padding:15px; margin:20px; border:2px solid #004085;'>";
        echo "<h3>📊 DEBUG: Final Subcategories Array</h3>";
        echo "<p><strong>Total subcategories to display:</strong> " . count($subcategories) . "</p>";
        if (!empty($subcategories)) {
            echo "<pre style='background:white; padding:10px;'>" . print_r($subcategories, true) . "</pre>";
        } else {
            echo "<p style='color:red;'>❌ Empty! Subcategory filter will NOT show.</p>";
        }
        echo "<p><strong>Grouped subcategories with products:</strong> " . count($groupedBySubcategory) . "</p>";
        if (!empty($groupedBySubcategory)) {
            foreach ($groupedBySubcategory as $sg => $sitems) {
                echo "<p>• $sg: " . count($sitems) . " products</p>";
            }
        }
        echo "</div>";
    }
}

if ($showOffersByShop) {
    foreach ($products as $p) {
        $shopName = trim((string) ($p['shop_name'] ?? ''));
        if ($shopName === '') {
            $shopName = 'Nearby Shop';
        }

        if (!isset($groupedByShop[$shopName])) {
            $groupedByShop[$shopName] = [];
        }

        $groupedByShop[$shopName][] = $p;
    }

    foreach ($groupedByShop as &$shopProducts) {
        usort($shopProducts, function($a, $b) {
            $discountA = (!empty($a['mrp']) && $a['mrp'] > $a['selling_price'])
                ? round((($a['mrp'] - $a['selling_price']) / $a['mrp']) * 100)
                : 0;
            $discountB = (!empty($b['mrp']) && $b['mrp'] > $b['selling_price'])
                ? round((($b['mrp'] - $b['selling_price']) / $b['mrp']) * 100)
                : 0;

            if ($discountA !== $discountB) {
                return $discountB <=> $discountA;
            }

            $priceCompare = (float) ($a['selling_price'] ?? 0) <=> (float) ($b['selling_price'] ?? 0);
            if ($priceCompare !== 0) {
                return $priceCompare;
            }

            return strcasecmp((string) ($a['product_name'] ?? ''), (string) ($b['product_name'] ?? ''));
        });
    }
    unset($shopProducts);

    uasort($groupedByShop, function($itemsA, $itemsB) {
        $topDiscountA = 0;
        foreach ($itemsA as $item) {
            if (!empty($item['mrp']) && $item['mrp'] > $item['selling_price']) {
                $topDiscountA = max($topDiscountA, (int) round((($item['mrp'] - $item['selling_price']) / $item['mrp']) * 100));
            }
        }

        $topDiscountB = 0;
        foreach ($itemsB as $item) {
            if (!empty($item['mrp']) && $item['mrp'] > $item['selling_price']) {
                $topDiscountB = max($topDiscountB, (int) round((($item['mrp'] - $item['selling_price']) / $item['mrp']) * 100));
            }
        }

        if ($topDiscountA !== $topDiscountB) {
            return $topDiscountB <=> $topDiscountA;
        }

        $shopNameA = (string) ($itemsA[0]['shop_name'] ?? '');
        $shopNameB = (string) ($itemsB[0]['shop_name'] ?? '');
        return strcasecmp($shopNameA, $shopNameB);
    });
}

?>

<?php
// Build breadcrumb
require_once __DIR__ . '/includes/breadcrumb.php';
$breadcrumbItems = [];

if ($isPantryEssentialsMode) {
    $breadcrumbItems[] = ['label' => 'Pantry Essentials'];
} elseif ($isCustomCutMeatMode) {
    $breadcrumbItems[] = ['label' => 'Custom Cut & Cleaned Meats'];
} elseif ($isDiscountOfferMode) {
    $discountBreadcrumb = rtrim(rtrim(number_format($minDiscount, 2, '.', ''), '0'), '.');
    if ($isSingleShopDiscountMode) {
        $breadcrumbItems[] = ['label' => ucwords(str_replace('_', ' ', $shopSlug)) . ' ' . $discountBreadcrumb . '%+ Offers'];
    } else {
        $breadcrumbItems[] = ['label' => $discountBreadcrumb . '%+ Offers'];
    }
} elseif ($isBudgetMode) {
    $budgetBreadcrumb = rtrim(rtrim(number_format($maxPrice, 2, '.', ''), '0'), '.');
    $breadcrumbItems[] = ['label' => 'Products Under ₹' . $budgetBreadcrumb];
} elseif ($shop_type !== '') {
    $shopTypeLabel = ucwords(str_replace('_', ' ', $shop_type));
    if ($subcategory === '') {
        $breadcrumbItems[] = ['label' => $shopTypeLabel];
    } else {
        $breadcrumbItems[] = ['label' => $shopTypeLabel, 'url' => 'products.php?shop_type=' . urlencode($shop_type)];
        $breadcrumbItems[] = ['label' => $subcategory];
    }
} elseif ($isSearchMode && $searchQuery !== '') {
    $breadcrumbItems[] = ['label' => 'Search: ' . $searchQuery];
}

echo renderBreadcrumb($breadcrumbItems);
?>
<!-- ✅ BACK BUTTON ADD HERE -->

<div class="page-container">
<div class="products-page-layout">

    <!-- LEFT SIDEBAR -->
    <?php if (!empty($subcategories) && $shop_type !== '' && !$isCustomCutMeatMode && !$isPantryEssentialsMode): ?>
    <aside class="products-sidebar">
        
        <a class="sidebar-item <?= $subcategory === '' ? 'active' : '' ?>"
           href="products.php?shop_type=<?= urlencode($shop_type) ?>">
           All
        </a>

        <?php foreach ($subcategories as $subName): ?>
            <a class="sidebar-item <?= strcasecmp($subcategory, $subName) === 0 ? 'active' : '' ?>"
               href="products.php?shop_type=<?= urlencode($shop_type) ?>&subcategory=<?= urlencode($subName) ?>">
                <?= htmlspecialchars($subName) ?>
            </a>
        <?php endforeach; ?>

    </aside>
    <?php endif; ?>

    <!-- RIGHT CONTENT -->
    <div class="products-main">

<!-- ================= CATEGORY TITLE ================= -->
<div class="products-main-header">
    <a href="index.php" class="back-btn js-preserve-home-back">
        ← Back
    </a>
    <?php if (!($showOffersByShop && !empty($groupedByShop))): ?>
    <h2 class="section-title">
        <?= htmlspecialchars($categoryTitle) ?>
    </h2>
    <?php endif; ?>
</div>

<!-- ================= PRODUCTS GROUPED BY SUBCATEGORY OR REGULAR ================= -->
<?php if ($showGrouped && !empty($groupedBySubcategory)): ?>
    
    <?php foreach ($groupedBySubcategory as $subcatName => $subcatProducts): ?>
        
        <section class="subcategory-products-section" style="margin-bottom: 40px;">
            <h3 style="font-size: 22px; margin: 5px 0 15px 0; color: #333; border-bottom: 2px solid #4CAF50; padding-bottom: 8px;">
                <?= htmlspecialchars($subcatName) ?>
                <span style="font-size: 14px; color: #666; font-weight: normal;">(<?= count($subcatProducts) ?> products)</span>
            </h3>
            
            <div class="product-grid" style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 20px; margin-bottom: 30px;">
                
                <?php foreach ($subcatProducts as $p):
                    // Skip products without valid product_master_id
                    if (empty($p['product_master_id']) || $p['product_master_id'] <= 0) {
                        continue;
                    }
                    
                    $discount = 0;
                    if ($p['mrp'] > 0 && $p['mrp'] > $p['selling_price']) {
                        $discount = round((($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100);
                    }
                    $image = $p['image_path'] ? image_url($p['image_path']) : asset('images/no-image.png');
                ?>
                
                <a class="product-card" href="product_shops.php?pmid=<?= (int)$p['product_master_id'] ?>&shop_type=<?= urlencode($shop_type) ?>&subcategory=<?= urlencode($subcategory) ?>">
                    <div class="product-image-box">
                        <?php if ($discount > 0): ?>
                            <span class="discount-badge"><?= $discount ?>% OFF</span>
                        <?php endif; ?>
                        <?= mhnz_render_prebooking_badge($p, 'card') ?>
                        <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)" data-pmid="<?= (int)$p['product_master_id'] ?>">
                            <i class="fa-heart fa-regular"></i>
                        </button>
                        <img src="<?= htmlspecialchars($image) ?>" alt="<?= htmlspecialchars($p['product_name']) ?>">
                    </div>
                    <div class="product-name">
                        <div class="product-name-text"><?= htmlspecialchars($p['product_name']) ?></div>
                        <?php if (!empty($p['tamil_name'])): ?>
                            <div class="product-tamil-name"><?= htmlspecialchars($p['tamil_name']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="price">₹<?= number_format($p['selling_price'], 2) ?></div>
                    <?php if ($discount > 0): ?>
                        <div class="price-row" style="text-align:center;">
                            <span class="mrp">₹<?= number_format($p['mrp'], 2) ?></span>
                        </div>
                    <?php endif; ?>
            <div class="view-shops-btn">
                View Shops →
            </div>
        </a>
                
                <?php endforeach; ?>
                
            </div>
        </section>
        
    <?php endforeach; ?>

<?php elseif ($showOffersByShop && !empty($groupedByShop)): ?>

    <?php foreach ($groupedByShop as $shopName => $shopProducts): ?>
        <?php
        $shopSlugValue = trim((string) ($shopProducts[0]['shop_slug'] ?? ''));
        if ($shopSlugValue === '' && !empty($shopProducts[0]['shop_name'])) {
            $shopSlugValue = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $shopProducts[0]['shop_name']), '_'));
        }
        $shopOfferTitle = $shopName . ' ' . rtrim(rtrim(number_format($minDiscount, 2, '.', ''), '0'), '.') . '%+ Offers';
        if (!empty($selectedLocation)) {
            $shopOfferTitle .= ' in ' . $selectedLocation;
        }
        ?>
        <section class="shop-offers-section" style="margin-bottom: 40px;">
            <h3 style="font-size:18px; margin:5px 0 15px 0; color:#5a3d99; border-bottom:2px solid #4CAF50; padding-bottom:10px;">
                <?= htmlspecialchars($shopOfferTitle) ?>
            </h3>

            <div class="product-grid" style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 20px; margin-bottom: 30px;">
                <?php foreach ($shopProducts as $p):
                    if (empty($p['product_master_id']) || $p['product_master_id'] <= 0) {
                        continue;
                    }

                    $discount = 0;
                    if ($p['mrp'] > 0 && $p['mrp'] > $p['selling_price']) {
                        $discount = round((($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100);
                    }
                    $image = $p['image_path'] ? image_url($p['image_path']) : asset('images/no-image.png');
                ?>
                <a class="product-card" href="product_shops.php?pmid=<?= (int)$p['product_master_id'] ?>">
                    <div class="product-image-box">
                        <?php if ($discount > 0): ?>
                            <span class="discount-badge"><?= $discount ?>% OFF</span>
                        <?php endif; ?>
                        <?= mhnz_render_prebooking_badge($p, 'card') ?>
                        <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)" data-pmid="<?= (int)$p['product_master_id'] ?>">
                            <i class="fa-heart fa-regular"></i>
                        </button>
                        <img src="<?= htmlspecialchars($image) ?>" alt="<?= htmlspecialchars($p['product_name']) ?>">
                    </div>
                    <div class="product-name">
                        <div class="product-name-text"><?= htmlspecialchars($p['product_name']) ?></div>
                        <?php if (!empty($p['tamil_name'])): ?>
                            <div class="product-tamil-name"><?= htmlspecialchars($p['tamil_name']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="price">₹<?= number_format($p['selling_price'], 2) ?></div>
                    <?php if ($discount > 0): ?>
                        <div class="price-row" style="text-align:center;">
                            <span class="mrp">₹<?= number_format($p['mrp'], 2) ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="view-shops-btn">
                        View Shops &rarr;
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>

<?php else: ?>

    <!-- Regular display mode for specific subcategory or search -->
    <div class="subcategory-products-section">
    
    <?php if (empty($products)): ?>
        <p style="text-align:center;">
            <?= $isDiscountOfferMode
                ? ($isSingleShopDiscountMode
                    ? 'No ' . htmlspecialchars(ucwords(str_replace('_', ' ', $shopSlug))) . ' products with ' . htmlspecialchars(rtrim(rtrim(number_format($minDiscount, 2, '.', ''), '0'), '.')) . '%+ discount are available' . (!empty($selectedLocation) ? ' in ' . htmlspecialchars($selectedLocation) : '') . ' right now.'
                    : 'No products with ' . htmlspecialchars(rtrim(rtrim(number_format($minDiscount, 2, '.', ''), '0'), '.')) . '%+ discount are available' . (!empty($selectedLocation) ? ' in ' . htmlspecialchars($selectedLocation) : '') . ' right now.')
                : ($isBudgetMode
                ? 'No products are available below ₹' . htmlspecialchars(rtrim(rtrim(number_format($maxPrice, 2, '.', ''), '0'), '.')) . (!empty($selectedLocation) ? ' in ' . htmlspecialchars($selectedLocation) : '') . ' right now.'
                    : 'No products available in this category.') ?>
        </p>
    <?php else: ?>
    
        <div class="product-grid" style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 20px; overflow-x: visible;">
            <?php foreach ($products as $p):
                // Skip products without valid product_master_id
                if (empty($p['product_master_id']) || $p['product_master_id'] <= 0) {
                    continue;
                }
                
                $discount = 0;
                if ($p['mrp'] > 0 && $p['mrp'] > $p['selling_price']) {
                    $discount = round((($p['mrp'] - $p['selling_price']) / $p['mrp']) * 100);
                }
                $image = $p['image_path'] ? image_url($p['image_path']) : asset('images/no-image.png');
            ?>
            
            <a class="product-card" href="product_shops.php?pmid=<?= (int)$p['product_master_id'] ?>&shop_type=<?= urlencode($shop_type) ?>&subcategory=<?= urlencode($subcategory) ?>">
                <div class="product-image-box">
                    <?php if ($discount > 0): ?>
                        <span class="discount-badge"><?= $discount ?>% OFF</span>
                    <?php endif; ?>
                    <?= mhnz_render_prebooking_badge($p, 'card') ?>
                    <button class="wishlist-heart" onclick="event.preventDefault(); toggleWishlist(<?= (int)$p['product_master_id'] ?>, this)" data-pmid="<?= (int)$p['product_master_id'] ?>">
                        <i class="fa-heart fa-regular"></i>
                    </button>
                    <img src="<?= htmlspecialchars($image) ?>" alt="<?= htmlspecialchars($p['product_name']) ?>">
                </div>
                <div class="product-name">
                    <div class="product-name-text"><?= htmlspecialchars($p['product_name']) ?></div>
                    <?php if (!empty($p['tamil_name'])): ?>
                        <div class="product-tamil-name"><?= htmlspecialchars($p['tamil_name']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="price">₹<?= number_format($p['selling_price'], 2) ?></div>
                <?php if ($discount > 0): ?>
                    <div class="price-row" style="text-align:center;">
                        <span class="mrp">₹<?= number_format($p['mrp'], 2) ?></span>
                    </div>
                <?php endif; ?>
                <div class="view-shops-btn">
                    View Shops →
                </div>
            </a>
            
            <?php endforeach; ?>
        </div>
        
    <?php endif; ?>
    </div>

<?php endif; ?>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof loadWishlistStates === 'function') {
            loadWishlistStates();
        }

        const backLink = document.querySelector('.js-preserve-home-back');
        if (!backLink) {
            return;
        }

        const parseSessionJson = function(key) {
            const rawValue = sessionStorage.getItem(key);
            if (!rawValue) {
                return null;
            }

            try {
                return JSON.parse(rawValue);
            } catch (error) {
                return null;
            }
        };

        backLink.addEventListener('click', function(event) {
            event.preventDefault();
            const restoreState = parseSessionJson('mahinzo:index-scroll-state');
            const returnContext = parseSessionJson('mahinzo:index-scroll-return-context');
            const now = Date.now();
            const restoreAge = restoreState ? (now - (Number(restoreState.savedAt) || 0)) : Number.POSITIVE_INFINITY;
            const contextAge = returnContext ? (now - (Number(returnContext.savedAt) || 0)) : Number.POSITIVE_INFINITY;
            const hasRecentHomeState = restoreState &&
                typeof restoreState.pageKey === 'string' &&
                restoreState.pageKey.indexOf('index.php') !== -1 &&
                restoreAge <= (1000 * 60 * 30);
            const restorePageKey = restoreState && typeof restoreState.pageKey === 'string'
                ? restoreState.pageKey
                : '';
            const hasRecentReturnContext = returnContext &&
                returnContext.pageKey === restorePageKey &&
                contextAge <= (1000 * 60 * 30);

            if (hasRecentHomeState && hasRecentReturnContext) {
                sessionStorage.setItem('mahinzo:index-scroll-restore', '1');
                window.location.href = restorePageKey;
                return;
            }

            if (window.history.length > 1) {
                window.history.back();
                return;
            }

            window.location.href = backLink.href;
        });
    });
</script>
    </div> <!-- products-main -->
</div> <!-- products-page-layout -->
</div> <!-- page-container -->
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<style>
/* =====================================================
   PREBOOKING BADGE FIX FOR PRODUCTS PAGE
===================================================== */
.product-card {
    position: relative;
    overflow: visible;
}

.product-image-box {
    position: relative;
    overflow: visible;
}

/* Ensure prebooking badge displays correctly on product cards */
.product-card .prebooking-only-ribbon {
    z-index: 20;
}

/* =====================================================
   TABLET COMPACT VIEW (768px – 1024px)
===================================================== */

@media (max-width:1024px){

/* product grid */
.product-grid{
    grid-template-columns:repeat(3,1fr) !important;
    gap:12px !important;
}

/* card size */
.product-card{
    max-height:auto;
    padding:6px !important;
    
}

/* image box */
.product-image-box{
    height:95px !important;
    margin-bottom:4px;
}

/* image */
.product-image-box img{
    max-height:90px !important;
}

/* product name */
.product-name{
    font-size:11px !important;
    line-height:1.2;
    margin-top: 30px;
}

/* tamil name */
.product-tamil-name{
    font-size:10px !important;
}

/* price */
.price{
    font-size:14px !important;
    margin-bottom:5px;
}

/* mrp */
.mrp{
    font-size:10px !important;
}

/* button */
.view-shops-btn{
   margin-top:auto;
    
}

/* wishlist */
.wishlist-heart{
    width:24px !important;
    height:24px !important;
}

.wishlist-heart i{
    font-size:12px !important;
}

/* discount badge */
.discount-badge{
    font-size:9px !important;
    padding:3px 6px !important;
}

}

/* =====================================================
   SIDEBAR RESPONSIVE (TABLET + MOBILE)
===================================================== */

/* ===== TABLET ===== */

@media (max-width:1024px){

.products-sidebar{
    width:180px;
    min-width:180px;
    padding:10px;
   height:auto !important;
    max-height:none !important;
    overflow-y:auto;
}

/* sidebar items */
.sidebar-item{
    font-size:12px;
    padding:8px 10px;
}


}
/* ===== MOBILE ===== */
@media (max-width:768px){

.products-sidebar{
    width:140px;          /* smaller sidebar */
    min-width:140px;
    padding:6px;

    height:auto !important;
    max-height:none !important;
    overflow-y:auto;
}

/* sidebar items smaller */
.sidebar-item{
    font-size:11px;
    padding:6px 8px;
}

}

@media (min-width:400px) and (max-width:600px){
    html,
    body{
scrollbar-width:none;
-ms-overflow-style:none;
}

html::-webkit-scrollbar,
body::-webkit-scrollbar,
.page-container::-webkit-scrollbar,
.products-page-layout::-webkit-scrollbar,
.products-main::-webkit-scrollbar,
.products-sidebar::-webkit-scrollbar{
width:0;
height:0;
display:none;
background:transparent;
}

    .page-container{
padding-left:6px !important;
padding-right:6px !important;
margin-left:0 !important;
margin-right:0 !important;
overflow-x:hidden;
scrollbar-width:none;
-ms-overflow-style:none;
}
.page-content {
    flex: 1;
    padding: 6px;
}
.products-page-layout{
display:flex;
flex-wrap:nowrap;
overflow-x:hidden; 
gap:8px;
width:100%;
align-items:flex-start;
scrollbar-width:none;
-ms-overflow-style:none;
}

/* sidebar */

.products-sidebar{
    width:100px;          /* smaller sidebar */
    min-width:100px;
    padding:6px;

    height:auto !important;
    max-height:none !important;
    overflow-y:auto;
    margin-right:0;
    scrollbar-width:none;
    -ms-overflow-style:none;
}

/* sidebar items smaller */
.sidebar-item{
    font-size:11px;
    padding:6px 8px;
}

/* main */

.products-main{
flex:1;
min-width:0;
width:calc(100% - 104px);
overflow-x: hidden;
scrollbar-width:none;
-ms-overflow-style:none;
}

/* ⭐ 2 cards per row */

.product-grid{
display: grid;
grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
gap: 8px !important;
width: 100% !important;
box-sizing: border-box;
}
   
/* card */

.product-card{
padding:6px 5px;
border-radius:10px;
display:flex;
flex-direction:column;
height: auto !important;
max-height:auto;
min-width:0;
width:100%;
box-sizing:border-box;
gap:6px;
justify-content:flex-start;
}

/* image */

.product-image-box{
height:85px;
display:flex;
align-items:center;
justify-content:center;
margin-bottom:0;
}

.product-image-box img{
max-width:65%;
max-height:100%;
object-fit:contain;
}

/* badge */

.discount-badge{
font-size:8px;
padding:2px 5px;
}

/* wishlist */

.wishlist-heart{
width:24px;
height:24px;
}

.wishlist-heart i{
font-size:11px;
}

/* name */

.product-name{
font-size:10px;
line-height:1.25;
text-align:center;
margin-top:0;
display:flex;
flex-direction:column;
gap:2px;
min-height:52px;
justify-content:flex-start;
overflow:visible;
}

.product-name-text{
margin-top: 11px !important;
display:block;
overflow:visible;
text-overflow:clip;
white-space:normal;
overflow-wrap:anywhere;
word-break:break-word;
}

.product-tamil-name{
font-size:9px;
line-height:1.2;
display:block;
overflow:visible;
text-overflow:clip;
white-space:normal;
overflow-wrap:anywhere;
word-break:break-word;
}

/* price */

.price{
font-size:12px;
font-weight:600;
text-align:center;
margin-top:0;
}

.mrp{
font-size:12px;

}

.price-row{
min-height:16px;
display:flex;
align-items:center;
justify-content:center;
margin-top:0;
}

/* button */

.view-shops-btn{
font-size:9px;
padding:3px 0;
margin-top:4px;
text-align:center;
}

}

/* ===== EXTRA SMALL MOBILE (≤400px) ===== */

@media (max-width:399px){

html,
body{
scrollbar-width:none;
-ms-overflow-style:none;
}

html::-webkit-scrollbar,
body::-webkit-scrollbar,
.page-container::-webkit-scrollbar,
.products-page-layout::-webkit-scrollbar,
.products-main::-webkit-scrollbar,
.products-sidebar::-webkit-scrollbar{
width:0;
height:0;
display:none;
background:transparent;
}

.breadcrumb {
    margin-top:-27px;
    margin-left:-20px;
}
.breadcrumb-nav {
    background: none;
    border-bottom: 1px solid #e5e7eb;
    padding: 1px 0;
    margin-bottom: 11px;
}

.back-btn {
    
    margin-top: 6px;
        }
        .breadcrumb-item {
            font-size:13px;
        }
.page-container{
padding-left:4px !important;
padding-right:4px !important;
margin-left:0 !important;
margin-right:0 !important;
overflow-x:hidden;
scrollbar-width:none;
-ms-overflow-style:none;
}
.products-page-layout {
    display:flex;
gap:6px;
flex-wrap:nowrap;
overflow-x:hidden; 
width:100%;
align-items:flex-start;
scrollbar-width:none;
-ms-overflow-style:none;
padding: 2px 0;
}

.products-sidebar{
width:88px;
min-width:88px;
padding:5px;
scrollbar-width:none;
-ms-overflow-style:none;
}

.products-main{
flex:1;
min-width:0;
width:100%;
overflow-x:hidden;
scrollbar-width:none;
-ms-overflow-style:none;
}

.sidebar-item{
font-size:10px;
padding:5px 6px;
}

/* still 2 cards */

.product-grid{
display:grid;
grid-template-columns:repeat(2,minmax(0,1fr)) !important;
gap:6px !important;
margin-right:0 !important;
width:100% !important;
box-sizing:border-box;
overflow:hidden;
}

.product-card{
min-height:auto;
height:auto;
max-height:auto;
min-width:0;
width:100%;
box-sizing:border-box;
gap:4px;
justify-content:flex-start;
}

/* image smaller */

.product-image-box{
height:75px;
}

.product-image-box img{
max-width:65%;
}

/* name */

.product-name{
font-size:8px;
line-height:1.15;
margin-top:0;
display:flex;
flex-direction:column;
gap:3px;
min-height:56px;
justify-content:flex-start;
overflow:visible;
}

.product-name-text{
display:-webkit-box;
-webkit-line-clamp:2;
-webkit-box-orient:vertical;
overflow:hidden;
text-overflow:ellipsis;
overflow-wrap:anywhere;
word-break:break-word;
min-height:2.3em;
margin-top:12px;
}

    

/* price */

.price{
font-size:11px;
margin-top:-3px;
flex-shrink:0;
}

.mrp{
font-size:11px;

}
.price-row {
   min-height:14px;
   margin-top:-1px;
   display:flex;
   align-items:center;
   justify-content:center;
   flex-shrink:0;
}
/* badge */

.discount-badge{
font-size:7px;
padding:2px 3px;
margin-right:-2px;
}

/* wishlist */

.wishlist-heart{
width:24px;
height:24px;
}

.wishlist-heart i{
font-size:11px;
}

/* button */

.view-shops-btn{
font-size:8px;
padding:3px 0;
margin-top:6px;
flex-shrink:0;
}
.products-main .subcategory-products-section
 {
   
    margin-right:0 !important;
overflow-x:visible;
padding-right: 0px;
}
.subcategory-products-section h3{
    font-size:17px;
    margin: 5px 0 15px 0;
}


}
.section-title {
    font-size: 20px;
    font-weight: 700;
    color: var(--brand-purple);
    max-width: var(--container-max);
    margin: 11px auto 16px;
    padding: 0 var(--spacing-md);
}


.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
}

@media (max-width:700px){
    .products-main-header{
        display:flex;
        align-items:center;
        gap:10px;
        flex-wrap:nowrap;
        margin-bottom:12px;
        min-width:0;
    }

    .products-main-header .back-btn{
        flex:0 0 auto;
        margin:0 !important;
        padding:8px 12px !important;
        font-size:13px !important;
        white-space:nowrap;
    }

    .products-main-header .section-title{
        flex:1 1 auto;
        min-width:0;
        margin:0 !important;
        padding:0 !important;
        font-size:clamp(14px, 3.2vw, 20px) !important;
        line-height:1.2;
        white-space:nowrap;
        overflow:hidden;
        text-overflow:ellipsis;
    }
}
</style>
<style>
    .back-btn {
       
        max-width:fit-content; 
        margin-left:15px;
        margin-right:15px;
        margin-top:25px;
    display: inline-block;
    padding: 10px 18px;
    background: #e6d4f4;
    color: #670a6e;
    text-decoration: none;
    font-weight: 600;

    border-radius: 8px;
    border: 1px solid #ddd;
    transition: 0.3s;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
}
</style>

<style>
   @media (min-width:1025px){

/* 🔥 CARD STRUCTURE FIX */
.products-main .product-card{
    display:flex;
    flex-direction:column;
    justify-content:flex-start;
    height:100%;
}

/* 🔥 NAME BLOCK FIX */
.products-main .product-name{
    min-height:90px; /* ✅ reserve space */
    display:flex;
    flex-direction:column;
    justify-content:flex-start;
}

/* 🔥 ENGLISH NAME */
.products-main .product-name-text{
    display:-webkit-box;
    -webkit-line-clamp:3;
    -webkit-box-orient:vertical;
    overflow:hidden;
    min-height:2.6em;
}

/* 🔥 TAMIL NAME */
.products-main .product-tamil-name{
    display:-webkit-box;
    -webkit-line-clamp:4;   /* 🔥 2 → 3 change */
    -webkit-box-orient:vertical;
    overflow:hidden;
    font-size:13px;
    min-height:3.9em; /* 🔥 3 lines height reserve */
}

/* 🔥 PRICE FIX */
.products-main .price{
    margin-top:6px;
    flex-shrink:0;
}

/* 🔥 MRP FIX */
.products-main .price-row{
    margin-top:2px;
    flex-shrink:0;
}

/* 🔥 BUTTON ALWAYS BOTTOM */
.products-main .view-shops-btn{
    margin-top:auto;
}

}
@media (max-width: 1024px) {
    .view-shops-btn {
        font-size: 11px !important;
        padding: 6px 0 !important;
        margin-bottom: 9px !important;
    }
}
@media (min-width:600px) and (max-width:1000px){
    .page-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 0 0px !important;
}
.view-shops-btn{
    margin-top:auto;
}
}
    @media (min-width:398px) and (max-width:600px){

/* ✅ GRID FIX */
.products-main .product-grid{
    display: grid;
    grid-template-columns: repeat(2, 1fr) !important;
    gap: 10px !important;
}

/* ✅ CARD FIX */
.products-main .product-card{
    padding:10px 8px !important;
    border-radius:12px !important;
    display:flex;
    flex-direction:column;
    justify-content:space-between;
    align-items:center;
}

/* ✅ IMAGE FIX (more space) */
.products-main .product-image-box{
    height:95px !important;
    display:flex;
    align-items:center;
    justify-content:center;
}

.products-main .product-image-box img{
    max-height:85px !important;
    width:auto;
}

/* ✅ NAME FIX */
.products-main .product-name{
    font-size:12px !important;
    text-align:center;
    line-height:1.3;
    margin-top:4px !important;
}

/* ✅ ENGLISH NAME */
.products-main .product-name-text{
    display:-webkit-box;
    -webkit-line-clamp:2;
    -webkit-box-orient:vertical;
    overflow:hidden;
}

/* ✅ TAMIL NAME */
.products-main .product-tamil-name{
    font-size:10px !important;
    text-align:center;
    margin-top:2px;
}

/* ✅ PRICE */
.products-main .price{
    font-size:14px !important;
    margin-top:4px;
}

/* ✅ BUTTON */
.products-main .view-shops-btn{
    font-size:11px !important;
    padding:6px 0 !important;
    margin-top:3px !important;
    width:100%;
    text-align:center;
}

}
    
@media (max-width:600px){
    .page-content{
        padding:6px !important;
    }

    .page-container{
        max-width:none;
        padding-left:0 !important;
        padding-right:0 !important;
    }

    .breadcrumb{
        margin:0 !important;
        padding:0 !important;
    }

    .breadcrumb-nav{
        background:none;
        border-bottom:1px solid #e5e7eb;
        padding:10px 0 12px !important;
        margin-bottom:12px !important;
    }

    .products-page-layout{
        gap:0 !important;
        padding:0 !important;
        height:calc(100dvh - 182px) !important;
        min-height:calc(100dvh - 182px) !important;
        align-items:stretch !important;
        overflow:hidden !important;
        background:#fff;
        border-top:1px solid #ece7f5;
        border-bottom:1px solid #ece7f5;
    }

    .products-sidebar{
        position:relative !important;
        top:auto !important;
        align-self:stretch !important;
        width:88px !important;
        min-width:90px !important;
        height:100% !important;
        max-height:none !important;
        padding:10px 5px !important;
        margin-left:0 !important;
        margin-right:0 !important;
       overflow-y:auto !important;
        overscroll-behavior:contain;
        border-radius:0 !important;
        box-shadow:none !important;
        border:none !important;
        border-right:1px solid #ece7f5 !important;
        background:#fff;
    }

    .sidebar-item{
        font-size:13px !important;
        line-height:1.18;
        padding:8px 5px !important;
        margin-bottom:5px;
    }

    .products-main{
        flex:1 1 auto;
        width:auto !important;
        min-width:0;
        height:100% !important;
        overflow-y:auto !important;
        overflow-x:hidden !important;
        padding:10px 6px 14px 14px !important;
        background:#fff;
    }

    .products-main .subcategory-products-section{
        margin:0 !important;
        padding-right:0 !important;
    }

    .back-btn{
        margin:0 0 12px !important;
        padding:8px 14px !important;
    }

    .section-title{
        font-size:17px !important;
        line-height:1.2;
        margin:0 0 12px !important;
        padding:0 !important;
    }

    .subcategory-products-section h3,
    .shop-offers-section h3{
        font-size:17px !important;
        line-height:1.2;
        margin:0 0 12px !important;
        padding-bottom:6px !important;
    }

    .product-grid{
        display:grid;
        grid-template-columns:repeat(2, minmax(0, 1fr)) !important;
        gap:6px !important;
        width:100% !important;
    }

    .product-card{
        padding:8px 7px !important;
        border-radius:12px !important;
        gap:6px !important;
        min-height:auto !important;
        height:auto !important;
        justify-content:flex-start !important;
        align-items:stretch !important;
    }

    .product-image-box{
        height:76px !important;
        margin-bottom:2px !important;
    }

    .product-image-box img{
        max-height:72px !important;
        max-width:100% !important;
    }

    .discount-badge{
        font-size:10px !important;
        padding:2px 5px !important;
    }

    .wishlist-heart{
        width:27px !important;
        height:27px !important;
    }

    .wishlist-heart i{
        font-size:13px !important;
    }

    .product-name{
        font-size:11px !important;
        line-height:1.24 !important;
        min-height:62px !important;
        margin-top:0 !important;
        gap:4px !important;
        display:flex !important;
        flex-direction:column !important;
        justify-content:flex-start !important;
        overflow:hidden !important;
    }

    .product-name-text{
        margin-top:0 !important;
        min-height:1.5em !important;
        display:-webkit-box !important;
        -webkit-line-clamp:2;
        -webkit-box-orient:vertical;
        overflow:hidden !important;
        text-overflow:ellipsis;
        overflow-wrap:anywhere;
        word-break:break-word;
        line-height:1.22 !important;
    }

    .product-tamil-name{
        font-size:9.5px !important;
        
        margin-top:0 !important;
        display:-webkit-box !important;
        -webkit-line-clamp:2;
        -webkit-box-orient:vertical;
        overflow:hidden !important;
        text-overflow:ellipsis;
        overflow-wrap:anywhere;
        word-break:break-word;
    }

    .price{
        font-size:15px !important;
        line-height:1.1 !important;
        margin-top:-18px !important;
        margin-bottom:0 !important;
    }

    .mrp{
        font-size:11.5px !important;
    }

    .price-row{
        min-height:16px !important;
        margin-top:1px !important;
    }

    .view-shops-btn{
        font-size:10px !important;
        line-height:1.15 !important;
        margin-top:8px !important;
        padding:6px 0 !important;
    }
}


@media (max-width:399px){
    .page-container{
        padding-left:0 !important;
        padding-right:0 !important;
    }

    .products-page-layout{
        gap:0 !important;
        height:calc(100dvh - 174px) !important;
        min-height:calc(100dvh - 174px) !important;
    }
        .discount-badge {
        font-size: 9px !important;
        padding: 2px 8px !important;
    }

    .products-sidebar{
        width:76px !important;
        min-width:81px !important;
        padding:8px 4px !important;
        margin-left:0 !important;
    }

    .sidebar-item{
        font-size:11px !important;
        padding:7px 4px !important;
    }

    .products-main{
        padding:8px 5px 12px 5px !important;
    }

    .section-title{
        font-size:16px !important;
    }

    .product-grid{
        gap:5px !important;
    }

    .product-card{
        padding:6px 5px !important;
        gap:4px !important;
        border-radius:10px !important;
        height:auto !important;
    }

    .product-image-box{
        height:62px !important;
        margin-bottom:0 !important;
    }


    .product-image-box img{
        max-height:76px !important;
        margin-top:25px !important;
        max-width:100% !important;
        object-fit:contain !important;
    }

    .product-name{
        font-size:11px !important;
        line-height:1.24 !important;
        min-height:68px !important;
        margin-top:8px !important;
        gap:3px !important;
        overflow:visible !important;
    }

    .product-name-text{
        min-height:2.4em !important;
        line-height:1.22 !important;
        margin-top:31px !important;
    }

    .product-tamil-name{
        font-size:9.5px !important;
        min-height:3.35em !important;
        line-height:1.22 !important;
        margin-top:0px !important;
        display:-webkit-box !important;
        -webkit-line-clamp:4;
        -webkit-box-orient:vertical;
        overflow:hidden !important;
        text-overflow:ellipsis;
    }

    .price{
        font-size:14px !important;
        line-height:1.1 !important;
        margin-top:0px !important;
    }

    .mrp{
        font-size:11px !important;
    }

    .price-row{
        min-height:15px !important;
        margin-top:0 !important;
    }

    .view-shops-btn{
        margin-top:auto !important;
    }

    .product-card .wishlist-heart {
    position: absolute !important;
    top: 5px;
    left: 12px;
    z-index: 50;
}
}

/* Final products-page ribbon alignment for compact grids */
.products-main .product-card .prebooking-only-ribbon--card{
    --prebooking-ribbon-scale: 0.84;
    --prebooking-ribbon-top: 69%;
    --prebooking-ribbon-title-size: clamp(9px, calc(5.5px + 0.55vw), 15px);
    max-width: calc(100% - 10px);
}

.products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__plate{
    padding: 0 clamp(9px, 0.9vw, 14px) clamp(5px, 0.75vw, 8px) 0;
}

.products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__tag{
    right: clamp(6px, 0.8vw, 11px);
    bottom: 0;
    font-size: clamp(7px, calc(5.8px + 0.35vw), 10px);
}

@media (max-width:600px){
    .products-main .product-card .prebooking-only-ribbon--card{
        --prebooking-ribbon-scale: 0.6;
        --prebooking-ribbon-top: 71%;
        --prebooking-ribbon-title-size: 26px;
        --prebooking-only-ribbon__tag-size:20px;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__plate{
        padding: 0 9px 5px 0;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__tag{
        right: 6px;
        font-size: 17px;
        margin-top:5px;
    }
}

@media (max-width:399px){
    .products-main .product-card .prebooking-only-ribbon--card{
        --prebooking-ribbon-scale: 0.64;
        --prebooking-ribbon-top: 74%;
        --prebooking-ribbon-title-size: 25px;
        margin-top:14px;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__plate{
        padding: 0 10px 6px 0;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__tag{
        right: 7px;
        font-size: 18px;
    }
}
@media (min-width:1024px) and (max-width:1300px){
    .products-main .product-grid{
        display:grid;
        grid-template-columns:repeat(4, minmax(0, 1fr)) !important;
        gap:14px !important;
    }
}
@media (min-width:1025px) and (max-width:1500px){
    .products-main .product-card .prebooking-only-ribbon--card{
        --prebooking-ribbon-scale: 0.96;
        --prebooking-ribbon-top: 69%;
        --prebooking-ribbon-title-size: 18px;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__plate{
        padding: 0 14px 8px 0;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__tag{
        right: 9px;
        font-size: 12px;
    }
}
@media (min-width:600px) and (max-width:1024px){
    .products-main .product-card .prebooking-only-ribbon--card{
        --prebooking-ribbon-scale: 0.96;
        --prebooking-ribbon-top: 69%;
        --prebooking-ribbon-title-size: 21px;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__plate{
        padding: 0 14px 8px 0;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__tag{
        right: 9px;
        font-size: 17px;
    }
}

@media (min-width:1501px){
    .products-main .product-card .prebooking-only-ribbon--card{
        --prebooking-ribbon-scale: 1.04;
        --prebooking-ribbon-top: 68%;
        --prebooking-ribbon-title-size: 23px;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__plate{
        padding: 0 16px 9px 0;
    }

    .products-main .product-card .prebooking-only-ribbon--card .prebooking-only-ribbon__tag{
        right: 10px;
        font-size: 17px;
    }
}
</style>
