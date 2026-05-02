<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

function shop_table_slug($str) {
    return preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($str))));
}

function inventory_search_text(array $parts) {
    $values = [];
    foreach ($parts as $part) {
        $part = trim((string)$part);
        if ($part !== '') {
            $values[] = strtolower($part);
        }
    }

    return implode(' ', $values);
}

// Get parameters
$locationId = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
$shop_id = isset($_GET['shop_id']) ? (int)$_GET['shop_id'] : 0;
$category = isset($_GET['category']) ? strtolower(trim($_GET['category'])) : '';

// Fetch location and shop details
$locationName = '';
$statusCondition = defaultShopCategoryStatusCondition($pdo);
$shop_name = '';
$location_name = '';
$shop_type = '';

if ($locationId) {
    $ls = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
    $ls->execute([$locationId]);
    $locationName = $ls->fetchColumn() ?: '';
    $location_name = $locationName;
}

// Get all shops in this location
$shopsInLocation = [];
if ($locationId) {
    $stmt = $pdo->prepare("SELECT id, shop_name, shop_type FROM shops WHERE location_id = ? ORDER BY shop_name");
    $stmt->execute([$locationId]);
    $shopsInLocation = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if ($shop_id > 0) {
    $stmt = $pdo->prepare("SELECT shop_name, location_id, shop_type FROM shops WHERE id = ?");
    $stmt->execute([$shop_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $shop_name = $row['shop_name'];
        $shop_type = $row['shop_type'];
        if (!$locationId) $locationId = $row['location_id'];
        if (!$location_name) {
            $ls = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ?");
            $ls->execute([$row['location_id']]);
            $location_name = $ls->fetchColumn() ?: '';
        }
    }
}

// Auto-detect table names based on category - No manual mapping!

// Get categories for selected shop
$shopCategories = [];
if ($shop_id > 0) {
    // Fetch categories directly from categories table using shop_id
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT shop_type 
            FROM categories 
            WHERE shop_id = ? AND status = 1 
            ORDER BY shop_type
        ");
        $stmt->execute([$shop_id]);
        $results = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Clean and format category names
        foreach ($results as $cat) {
            $cleaned = strtolower(trim($cat));
            // Remove spaces, commas, ampersands for URL
            $urlSafe = str_replace([' ', ',', '&', '--'], ['_', '', '', '_'], $cleaned);
            $urlSafe = preg_replace('/_+/', '_', $urlSafe); // Remove multiple underscores
            $urlSafe = trim($urlSafe, '_'); // Remove leading/trailing underscores
            $shopCategories[] = $urlSafe;
        }
    } catch (Exception $e) {
        // Fallback: auto-detection from tables
        if ($shop_name && $location_name) {
            $shop_slug = shop_table_slug($shop_name);
            $location_slug = shop_table_slug($location_name);
            $prefix = trim(($location_slug ? $location_slug . '_' : '') . $shop_slug, '_');
            
            $allTables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($allTables as $table) {
                if (strpos($table, $prefix . '_') === 0) {
                    $baseTableName = substr($table, strlen($prefix) + 1);
                    
                    foreach ($BASE_TABLE_MAP as $categoryKey => $tableInfo) {
                        $productsTable = is_array($tableInfo) ? $tableInfo['products'] : $tableInfo;
                        
                        if ($baseTableName === $productsTable) {
                            if (!in_array($categoryKey, $shopCategories)) {
                                $shopCategories[] = $categoryKey;
                            }
                            break;
                        }
                    }
                }
            }
        }
    }
    
    // Remove duplicates and sort
    $shopCategories = array_unique($shopCategories);
    sort($shopCategories);
}

// Auto-detect table names based on category - No manual mapping!
if ($shop_id > 0 && $shop_name && $location_name && $category) {
    $shop_slug = shop_table_slug($shop_name);
    $location_slug = shop_table_slug($location_name);
    $category_slug = shop_table_slug($category);
    $prefix = trim(($location_slug ? $location_slug . '_' : '') . $shop_slug, '_');
    
    // Generate table names from category
    $baseProductsTable = $category_slug . '_products';
    $baseVariantsTable = $category_slug . '_variants';
    
    $productsTable = $prefix . '_' . $baseProductsTable;
    if (!preg_match('/^[a-z]/', $productsTable)) $productsTable = 's_' . $productsTable;
    
    // Check if variants table exists
    $variantsTable = null;
    try {
        $check = $pdo->query("SHOW TABLES LIKE '" . $prefix . "_" . $baseVariantsTable . "'");
        if ($check->rowCount() > 0) {
            $variantsTable = $prefix . '_' . $baseVariantsTable;
            if (!preg_match('/^[a-z]/', $variantsTable)) $variantsTable = 's_' . $variantsTable;
        }
    } catch (Exception $e) {}
} else {
    $productsTable = null;
    $variantsTable = null;
}
// Get all categories for all shops (not used anymore, but kept for compatibility)
$categories = $pdo->query("
    SELECT DISTINCT LOWER(shop_type) as shop_type
    FROM default_shop_categories
    WHERE $statusCondition
    ORDER BY shop_type
")->fetchAll(PDO::FETCH_COLUMN);

// Handle POST actions (inline edit/delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'delete' && isset($_POST['id'])) {
            $pdo->prepare("DELETE FROM `$productsTable` WHERE id = ?")->execute([(int)$_POST['id']]);
            header("Location: unified_inventory.php?location_id=$locationId&shop_id=$shop_id&category=$category&msg=Deleted");
            exit;
        }
        
        if ($_POST['action'] === 'delete_variant' && isset($_POST['variant_id']) && $variantsTable) {
            $pdo->prepare("DELETE FROM `$variantsTable` WHERE id = ?")->execute([(int)$_POST['variant_id']]);
            header("Location: unified_inventory.php?location_id=$locationId&shop_id=$shop_id&category=$category&msg=Variant Deleted");
            exit;
        }
    }
}

// Fetch products with variants
$products = [];
$lowStockCount = 0;
$soonExpiryCount = 0;
$outOfStockCount = 0;
$lowStockThreshold = 10;
$outOfStockThreshold = 2;
$isOutOfStockQty = static function (float $qty) use ($outOfStockThreshold): bool {
    return $qty <= $outOfStockThreshold;
};
$isLowStockQty = static function (float $qty) use ($lowStockThreshold, $outOfStockThreshold): bool {
    return $qty > $outOfStockThreshold && $qty <= $lowStockThreshold;
};

if ($productsTable && $category) {
    try {
        // Foreign key is always 'product_id' for all variant tables
        $foreignKey = 'product_id';
        
        try {
            // ✅ Join with shop_products to get shop-customized names
            $stmt = $pdo->prepare("
                SELECT 
                    p.*,
                    pm.image_path AS master_image,
                    pm.display_name AS master_name,
                    sp.shop_display_name,
                    COALESCE(sp.shop_display_name, pm.display_name) AS final_product_name
                FROM `$productsTable` p
                LEFT JOIN product_master pm ON pm.id = p.product_master_id
                LEFT JOIN shop_products sp ON sp.product_id = p.product_master_id AND sp.shop_id = ?
                ORDER BY p.id DESC
            ");
            $stmt->execute([$shop_id]);
        } catch (Exception $e) {
            $stmt = $pdo->query("SELECT * FROM `$productsTable` ORDER BY id DESC");
        }
        $allProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get variants for each product
        foreach ($allProducts as $product) {
            if ($variantsTable) {
                try {
                    $vstmt = $pdo->prepare("SELECT * FROM `$variantsTable` WHERE `$foreignKey` = ? ORDER BY id");
                    $vstmt->execute([$product['id']]);
                    $variants = $vstmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // Calculate alerts for each variant
                    foreach ($variants as &$variant) {
                        $qty = floatval($variant['quantity'] ?? 0);

                        if ($isOutOfStockQty($qty)) {
                            $variant['out_of_stock'] = true;
                            $outOfStockCount++;
                        } elseif ($isLowStockQty($qty)) {
                            $variant['low_stock'] = true;
                            $lowStockCount++;
                        }
                        
                        // Expiry alert (expires within 45 days)
                        if (!empty($variant['exp'])) {
                            $expDate = strtotime($variant['exp']);
                            $today = strtotime('today');
                            $daysUntilExpiry = ceil(($expDate - $today) / 86400);
                            
                            if ($daysUntilExpiry <= 45 && $daysUntilExpiry > 0) {
                                $variant['soon_expiry'] = true;
                                $variant['days_until_expiry'] = $daysUntilExpiry;
                                $soonExpiryCount++;
                            }
                        }
                    }
                    unset($variant);
                    
                    $product['variants'] = $variants;
                } catch (Exception $e) {
                    $product['variants'] = [];
                }
            } else {
                $product['variants'] = [];
            }

            if (empty($product['variants'])) {
                $productQty = floatval($product['quantity'] ?? $product['stock'] ?? 0);

                if ($isOutOfStockQty($productQty)) {
                    $outOfStockCount++;
                } elseif ($isLowStockQty($productQty)) {
                    $lowStockCount++;
                }

                if (!empty($product['exp'])) {
                    $productExpDate = strtotime($product['exp']);
                    $today = strtotime('today');
                    $productDaysUntilExpiry = ceil(($productExpDate - $today) / 86400);

                    if ($productDaysUntilExpiry <= 45 && $productDaysUntilExpiry > 0) {
                        $soonExpiryCount++;
                    }
                }
            }

            $products[] = $product;
        }
    } catch (Exception $e) {
        // Table may not exist
    }
}

$page_title = $category ? ucfirst(str_replace('_', ' ', $category)) . ' Inventory' : 'Unified Inventory';
include __DIR__ . '/../includes/header.php';
?>

<style>
body { font-family: 'Times New Roman', serif; background: #f4f6f9; margin: 0; }
.container { max-width: 95%; margin: 20px auto; padding: 20px; background: #fff; border-radius: 8px; }
h2 { color: #5b2bb4; margin-bottom: 20px; }
.info-bar { background: linear-gradient(135deg, #5b2bb4, #F39200); color: #fff; padding: 15px 20px; border-radius: 6px; margin-bottom: 20px; display: flex; gap: 30px; align-items: center; flex-wrap: wrap; }
.info-bar strong { font-size: 14px; }
.alerts { display: flex; gap: 15px; margin-bottom: 20px; }
.alert-box { 
    border: none;
    flex: 0 0 auto;
    max-width: 180px;
    padding: 8px 16px;
    border-radius: 5px; 
    text-align: center;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 38px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.15);
    cursor: pointer;
    transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
}
.alert-box:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.18);
}
.alert-box:focus-visible {
    outline: 3px solid rgba(91, 43, 180, 0.28);
    outline-offset: 2px;
}
.alert-box.is-active {
    box-shadow: 0 0 0 3px rgba(255,255,255,0.75), 0 6px 14px rgba(0,0,0,0.24);
    transform: translateY(-1px);
}
.alert-low-stock { 
    background: linear-gradient(135deg, #ff9800, #fb8c00);
    color: white;
}
.alert-expiry { 
    background: linear-gradient(135deg, #ef4444, #db2777);
    color: white;
}
.alert-out-of-stock {
    background: linear-gradient(135deg, #dc2626, #991b1b);
    color: white;
}
.alert-box h3 { 
    margin: 0; 
    font-size: 18px; 
    font-weight: 700;
}
.alert-box p { 
    margin: 0; 
    font-size: 13px; 
    font-weight: 600;
}
.filters { display: flex; gap: 15px; margin-bottom: 20px; flex-wrap: wrap; align-items: center; }
.filters label { font-weight: bold; color: #333; }
.filters select { padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; min-width: 200px; }
.filters .search-input {
    padding: 8px 12px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 14px;
    min-width: 260px;
}
.filters .search-input:focus {
    outline: none;
    border-color: #5b2bb4;
    box-shadow: 0 0 0 3px rgba(91, 43, 180, 0.12);
}
.filters .btn-add { 
    padding: 8px 16px; 
    background: linear-gradient(135deg, #5b2bb4, #7c3aed);
    color: #fff; 
    text-decoration: none; 
    border-radius: 5px; 
    font-size: 13px;
    font-weight: 600;
    box-shadow: 0 2px 6px rgba(91, 43, 180, 0.3);
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.filters .btn-add:hover { 
    background: linear-gradient(135deg, #4a2090, #6b2fd6);
    box-shadow: 0 4px 10px rgba(91, 43, 180, 0.4);
    transform: translateY(-1px);
}
table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 12px; }
th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
th { background: #5b2bb4; color: #fff; white-space: nowrap; }
tr:hover { background: #f9f9f9; }
tr.out-of-stock-row { background: #ffe3e3; }
tr.low-stock-row { background: #fff9e6; }
tr.expiry-row { background: #ffe6e6; }
.badge-out-stock { background: #d32f2f; color: white; padding: 2px 6px; border-radius: 3px; font-size: 10px; font-weight: bold; }
.badge-low { background: #ff9800; color: white; padding: 2px 6px; border-radius: 3px; font-size: 10px; font-weight: bold; }
.badge-expiry { background: #dc3545; color: white; padding: 2px 6px; border-radius: 3px; font-size: 10px; font-weight: bold; }
.btn-delete { background: #d32f2f; color: #fff; border: none; padding: 5px 10px; cursor: pointer; border-radius: 4px; font-size: 11px; margin-right: 5px; }
.btn-delete:hover { background: #b71c1c; }
.btn-edit { background: #2196F3; color: #fff; border: none; padding: 5px 10px; cursor: pointer; border-radius: 4px; font-size: 11px; text-decoration: none; display: inline-block; }
.btn-edit:hover { background: #1976D2; }
.success { background: #e8ffe8; border-left: 4px solid green; padding: 10px; margin-bottom: 20px; }
.no-selection { text-align: center; color: #999; padding: 60px 20px; font-size: 16px; }
.search-empty-state {
    display: none;
    margin-top: 18px;
    padding: 14px 16px;
    border-radius: 6px;
    background: #f7f2ff;
    color: #5b2bb4;
    font-weight: 600;
    text-align: center;
}
.inventory-filter-status {
    display: none;
    margin-top: 12px;
    padding: 12px 14px;
    border-radius: 6px;
    background: #fff7ed;
    color: #9a3412;
    font-weight: 600;
    text-align: left;
}
.inventory-filter-status.is-visible {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}
.inventory-filter-reset {
    border: none;
    border-radius: 999px;
    padding: 7px 12px;
    background: #5b2bb4;
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}
.inventory-filter-reset:hover {
    background: #4a2090;
}
</style>

<div class="container">
    <h2><?= htmlspecialchars($page_title) ?></h2>
    
    <?php if (isset($_GET['msg'])): ?>
        <div class="success">✅ <?= htmlspecialchars($_GET['msg']) ?></div>
    <?php endif; ?>
    
    <?php if ($locationId && $location_name): ?>
        <div class="info-bar">
            <div><strong>📍 Location:</strong> <?= htmlspecialchars($location_name) ?></div>
            <?php if ($shop_id && $shop_name): ?>
                <div><strong>🏪 Shop:</strong> <?= htmlspecialchars($shop_name) ?></div>
            <?php endif; ?>
            <?php if ($category): ?>
                <div><strong>📦 Category:</strong> <?= htmlspecialchars(ucfirst($category)) ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    
   
    
    <div class="filters">
        <label>Select Shop:</label>
        <select onchange="window.location.href='unified_inventory.php?location_id=<?= $locationId ?>&shop_id=' + this.value">
            <option value="">-- Select Shop --</option>
            <?php foreach ($shopsInLocation as $shop): ?>
                <option value="<?= $shop['id'] ?>" <?= $shop['id'] == $shop_id ? 'selected' : '' ?>>
                    <?= htmlspecialchars($shop['shop_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        
        <?php if ($shop_id): ?>
            <label>Select Category:</label>
            <select onchange="window.location.href='unified_inventory.php?location_id=<?= $locationId ?>&shop_id=<?= $shop_id ?>&category=' + this.value">
                <option value="">-- Select Category --</option>
                <?php foreach ($shopCategories as $cat): ?>
                    <option value="<?= htmlspecialchars($cat) ?>" <?= $cat === $category ? 'selected' : '' ?>>
                        <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $cat))) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        
        <?php if ($shop_id && $category): ?>
            <a href="add_product.php?location_id=<?= $locationId ?>&shop_id=<?= $shop_id ?>&category=<?= $category ?>" class="btn-add">
                <span>➕</span> Add Product
            </a>
        <?php endif; ?>
        <?php if ($shop_id && $category && !empty($products)): ?>
            <label for="inventorySearch">Search:</label>
            <input type="search" id="inventorySearch" class="search-input" placeholder="Search product, variant, brand, barcode, batch..." autocomplete="off">
        <?php endif; ?>
         <?php if ($shop_id && $category && !empty($products)): ?>
        <div class="alerts">
            <button type="button" class="alert-box alert-low-stock" data-alert-filter="low-stock" aria-pressed="false">
                <h3><?= $lowStockCount ?></h3>
                <p>⚠️ Low Stock</p>
            </button>
            <button type="button" class="alert-box alert-out-of-stock" data-alert-filter="out-of-stock" aria-pressed="false">
                <h3><?= $outOfStockCount ?></h3>
                <p>Out of Stock</p>
            </button>
            <button type="button" class="alert-box alert-expiry" data-alert-filter="expiring" aria-pressed="false">
                <h3><?= $soonExpiryCount ?></h3>
                <p>⏰ Expiring Soon</p>
            </button>
        </div>
    <?php endif; ?>
    </div>
    
    <?php if (!$shop_id): ?>
        <div class="no-selection">
            <p>👆 Please select a shop to view inventory</p>
        </div>
    <?php elseif (!$category): ?>
        <div class="no-selection">
            <p>👆 Please select a category to view products</p>
        </div>
    <?php elseif (empty($products)): ?>
        <p style="text-align:center; color:#999; padding: 40px;">No products found for this category</p>
    <?php else: ?>
        <div id="inventoryFilterStatus" class="inventory-filter-status" aria-live="polite">
            <span id="inventoryFilterStatusText"></span>
            <button type="button" id="inventoryFilterReset" class="inventory-filter-reset">Show All Items</button>
        </div>
        <div id="inventorySearchEmpty" class="search-empty-state">No matching inventory items found.</div>
        <table>
            <thead>
                <tr>
                    <th>S.No</th>
                    <th>Product Master ID</th>
                    <th>Image</th>
                    <th>Shop</th>
                    <th>Category</th>
                    <th>Product</th>
                    <th>Brand</th>
                    <th>Variant</th>
                    <th>Qty</th>
                    <th>Purchase</th>
                    <th>Selling</th>
                    <th>Final Selling</th>
                    <th>Total Sell</th>
                    <th>Cost</th>
                    <th>Profit</th>
                    <th>MFD</th>
                    <th>EXP</th>
                    <th>Batch</th>
                    <th>Barcode</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $sno = 1;
                foreach ($products as $product): ?>
                    <?php if (empty($product['variants'])): ?>
                        <!-- Product without variants -->
                        <?php
                        $productQty = floatval($product['quantity'] ?? $product['stock'] ?? 0);
                        $productOutOfStock = $isOutOfStockQty($productQty);
                        $productLowStock = $isLowStockQty($productQty);
                        $productSoonExpiry = false;
                        $productDaysUntilExpiry = null;
                        if (!empty($product['exp'])) {
                            $productExpDate = strtotime($product['exp']);
                            $today = strtotime('today');
                            $productDaysUntilExpiry = ceil(($productExpDate - $today) / 86400);
                            $productSoonExpiry = $productDaysUntilExpiry <= 45 && $productDaysUntilExpiry > 0;
                        }
                        $rowClass = '';
                        if ($productOutOfStock) {
                            $rowClass = 'out-of-stock-row';
                        } elseif ($productLowStock) {
                            $rowClass = 'low-stock-row';
                        } elseif ($productSoonExpiry) {
                            $rowClass = 'expiry-row';
                        }
                        $rowSearchText = inventory_search_text([
                            $product['product_master_id'] ?? '',
                            $product['shop_name'] ?? $shop_name,
                            $product['category_name'] ?? $product['category'] ?? '',
                            $product['final_product_name'] ?? $product['name'] ?? $product['product_name'] ?? '',
                            $product['brand'] ?? '',
                            $product['barcode'] ?? '',
                            $product['batch_no'] ?? '',
                            $product['mfd'] ?? '',
                            $product['exp'] ?? ''
                        ]);
                        ?>
                        <tr
                            class="<?= $rowClass ?>"
                            data-inventory-row="1"
                            data-search="<?= htmlspecialchars($rowSearchText, ENT_QUOTES) ?>"
                            data-out-of-stock="<?= $productOutOfStock ? '1' : '0' ?>"
                            data-low-stock="<?= $productLowStock ? '1' : '0' ?>"
                            data-expiring="<?= $productSoonExpiry ? '1' : '0' ?>">
                            <td><?= $sno++ ?></td>
                            <td><?= htmlspecialchars($product['product_master_id'] ?? '-') ?></td>
                            <td>
                                <?php
                                $img = $product['master_image'] ?? $product['image'] ?? '';
                                $imgUrl = image_url($img);
                                if (!empty($imgUrl)):
                                ?>
                                    <img src="<?= htmlspecialchars($imgUrl) ?>" style="width:40px;height:40px;object-fit:cover;" alt="">
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($product['shop_name'] ?? $shop_name) ?></td>
                            <td><?= htmlspecialchars($product['category_name'] ?? $product['category'] ?? '') ?></td>
                            <td><?= htmlspecialchars($product['final_product_name'] ?? $product['name'] ?? $product['product_name'] ?? '') ?></td>
                            <td><?= htmlspecialchars($product['brand'] ?? '-') ?></td>
                            <td>-</td>
                            <td>
                                <?= htmlspecialchars($product['quantity'] ?? $product['stock'] ?? '0') ?>
                                <?php if ($productOutOfStock): ?>
                                    <span class="badge-out-stock">OUT</span>
                                <?php elseif ($productLowStock): ?>
                                    <span class="badge-low">LOW</span>
                                <?php endif; ?>
                            </td>
                            <td>₹<?= htmlspecialchars($product['purchase_price'] ?? '0.00') ?></td>
                            <td>₹<?= htmlspecialchars($product['selling_price'] ?? '0.00') ?></td>
                            <td>₹<?= htmlspecialchars($product['final_selling_price'] ?? $product['price'] ?? '0.00') ?></td>
                            <td>
                                <?php 
                                $qty = floatval($product['quantity'] ?? $product['stock'] ?? 0);
                                $final = floatval($product['final_selling_price'] ?? $product['price'] ?? 0);
                                echo '₹' . number_format($qty * $final, 2);
                                ?>
                            </td>
                            <td>
                                <?php 
                                $purchase = floatval($product['purchase_price'] ?? 0);
                                echo '₹' . number_format($qty * $purchase, 2);
                                ?>
                            </td>
                            <td>
                                <?php 
                                $profit = ($qty * $final) - ($qty * $purchase);
                                echo '₹' . number_format($profit, 2);
                                ?>
                            </td>
                            <td><?= htmlspecialchars($product['mfd'] ?? '-') ?></td>
                            <td>
                                <?= htmlspecialchars($product['exp'] ?? '-') ?>
                                <?php if ($productSoonExpiry && $productDaysUntilExpiry !== null): ?>
                                    <br><span class="badge-expiry"><?= $productDaysUntilExpiry ?> days</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($product['batch_no'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($product['barcode'] ?? '-') ?></td>
                            <td>
                                <a href="add_product.php?location_id=<?= $locationId ?>&shop_id=<?= $shop_id ?>&category=<?= $category ?>&edit_id=<?= $product['id'] ?>" class="btn-edit">Edit</a>
                                <form method="post" style="display:inline;" onsubmit="return confirm('Delete this product?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= $product['id'] ?>">
                                    <button type="submit" class="btn-delete">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php else: ?>
                        <!-- Product with variants -->
                        <?php foreach ($product['variants'] as $variant): 
                            // Determine row class based on alerts
                            $rowClass = '';
                            if (!empty($variant['out_of_stock'])) {
                                $rowClass = 'out-of-stock-row';
                            } elseif (!empty($variant['low_stock'])) {
                                $rowClass = 'low-stock-row';
                            } elseif (!empty($variant['soon_expiry'])) {
                                $rowClass = 'expiry-row';
                            }
                            $rowSearchText = inventory_search_text([
                                $product['product_master_id'] ?? '',
                                $product['shop_name'] ?? $shop_name,
                                $product['category_name'] ?? $product['category'] ?? '',
                                $product['final_product_name'] ?? $product['name'] ?? $product['product_name'] ?? '',
                                $product['brand'] ?? '',
                                $variant['variant_name'] ?? '',
                                $variant['barcode'] ?? '',
                                $variant['batch_no'] ?? '',
                                $variant['mfd'] ?? '',
                                $variant['exp'] ?? ''
                            ]);
                        ?>
                            <tr
                                class="<?= $rowClass ?>"
                                data-inventory-row="1"
                                data-search="<?= htmlspecialchars($rowSearchText, ENT_QUOTES) ?>"
                                data-out-of-stock="<?= !empty($variant['out_of_stock']) ? '1' : '0' ?>"
                                data-low-stock="<?= !empty($variant['low_stock']) ? '1' : '0' ?>"
                                data-expiring="<?= !empty($variant['soon_expiry']) ? '1' : '0' ?>">
                                <td><?= $sno++ ?></td>
                                <td><?= htmlspecialchars($product['product_master_id'] ?? '-') ?></td>
                                <td>
                                    <?php
                                    $img = $product['master_image'] ?? $product['image'] ?? '';
                                    $imgUrl = image_url($img);
                                    if (!empty($imgUrl)):
                                    ?>
                                        <img src="<?= htmlspecialchars($imgUrl) ?>" style="width:40px;height:40px;object-fit:cover;" alt="">
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($product['shop_name'] ?? $shop_name) ?></td>
                                <td><?= htmlspecialchars($product['category_name'] ?? $product['category'] ?? '') ?></td>
                                <td><?= htmlspecialchars($product['final_product_name'] ?? $product['name'] ?? $product['product_name'] ?? '') ?></td>
                                <td><?= htmlspecialchars($product['brand'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($variant['variant_name'] ?? '-') ?></td>
                                <td>
                                    <?= htmlspecialchars($variant['quantity'] ?? '0') ?>
                                    <?php if (!empty($variant['out_of_stock'])): ?>
                                        <span class="badge-out-stock">OUT</span>
                                    <?php elseif (!empty($variant['low_stock'])): ?>
                                        <span class="badge-low">LOW</span>
                                    <?php endif; ?>
                                </td>
                                <td>₹<?= htmlspecialchars($variant['purchase_price'] ?? '0.00') ?></td>
                                <td>₹<?= htmlspecialchars($variant['selling_price'] ?? '0.00') ?></td>
                                <td>₹<?= htmlspecialchars($variant['final_selling_price'] ?? '0.00') ?></td>
                                <td>
                                    <?php 
                                    $qty = floatval($variant['quantity'] ?? 0);
                                    $final = floatval($variant['final_selling_price'] ?? 0);
                                    echo '₹' . number_format($qty * $final, 2);
                                    ?>
                                </td>
                                <td>
                                    <?php 
                                    $purchase = floatval($variant['purchase_price'] ?? 0);
                                    echo '₹' . number_format($qty * $purchase, 2);
                                    ?>
                                </td>
                                <td>
                                    <?php 
                                    $profit = ($qty * $final) - ($qty * $purchase);
                                    echo '₹' . number_format($profit, 2);
                                    ?>
                                </td>
                                <td><?= htmlspecialchars($variant['mfd'] ?? '-') ?></td>
                                <td>
                                    <?= htmlspecialchars($variant['exp'] ?? '-') ?>
                                    <?php if (!empty($variant['soon_expiry'])): ?>
                                        <br><span class="badge-expiry"><?= $variant['days_until_expiry'] ?> days</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($variant['batch_no'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($variant['barcode'] ?? '-') ?></td>
                                <td>
                                    <a href="add_product.php?location_id=<?= $locationId ?>&shop_id=<?= $shop_id ?>&category=<?= $category ?>&edit_id=<?= $product['id'] ?>&variant_id=<?= $variant['id'] ?>" class="btn-edit">Edit</a>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete this variant?')">
                                        <input type="hidden" name="action" value="delete_variant">
                                        <input type="hidden" name="variant_id" value="<?= $variant['id'] ?>">
                                        <button type="submit" class="btn-delete">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var searchInput = document.getElementById('inventorySearch');
    var rows = Array.prototype.slice.call(document.querySelectorAll('tr[data-inventory-row="1"]'));
    var emptyState = document.getElementById('inventorySearchEmpty');
    var filterButtons = Array.prototype.slice.call(document.querySelectorAll('[data-alert-filter]'));
    var filterStatus = document.getElementById('inventoryFilterStatus');
    var filterStatusText = document.getElementById('inventoryFilterStatusText');
    var filterResetButton = document.getElementById('inventoryFilterReset');

    if (!searchInput || rows.length === 0) {
        return;
    }

    var activeAlertFilter = '';

    function getFilterLabel(filter) {
        if (filter === 'low-stock') {
            return 'Low Stock';
        }

        if (filter === 'out-of-stock') {
            return 'Out of Stock';
        }

        if (filter === 'expiring') {
            return 'Expiring Soon';
        }

        return 'All Items';
    }

    function matchesAlertFilter(row) {
        if (activeAlertFilter === 'out-of-stock') {
            return row.getAttribute('data-out-of-stock') === '1';
        }

        if (activeAlertFilter === 'low-stock') {
            return row.getAttribute('data-low-stock') === '1';
        }

        if (activeAlertFilter === 'expiring') {
            return row.getAttribute('data-expiring') === '1';
        }

        return true;
    }

    function syncFilterButtons() {
        filterButtons.forEach(function (button) {
            var isActive = button.getAttribute('data-alert-filter') === activeAlertFilter;
            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });
    }

    function syncFilterStatus(visibleCount) {
        if (!filterStatus || !filterStatusText) {
            return;
        }

        if (!activeAlertFilter) {
            filterStatus.classList.remove('is-visible');
            filterStatusText.textContent = '';
            return;
        }

        filterStatus.classList.add('is-visible');
        filterStatusText.textContent = 'Showing ' + visibleCount + ' ' + getFilterLabel(activeAlertFilter) + ' item(s).';
    }

    function applyInventorySearch() {
        var term = searchInput.value.trim().toLowerCase();
        var visibleCount = 0;

        rows.forEach(function (row) {
            var haystack = (row.getAttribute('data-search') || '').toLowerCase();
            var matchesSearch = term === '' || haystack.indexOf(term) !== -1;
            var matchesAlert = matchesAlertFilter(row);
            var matches = matchesSearch && matchesAlert;
            row.style.display = matches ? '' : 'none';
            if (matches) {
                visibleCount++;
            }
        });

        if (emptyState) {
            emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
        }

        syncFilterButtons();
        syncFilterStatus(visibleCount);
    }

    searchInput.addEventListener('input', applyInventorySearch);

    filterButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            var nextFilter = button.getAttribute('data-alert-filter') || '';
            activeAlertFilter = activeAlertFilter === nextFilter ? '' : nextFilter;
            applyInventorySearch();
        });
    });

    if (filterResetButton) {
        filterResetButton.addEventListener('click', function () {
            activeAlertFilter = '';
            applyInventorySearch();
        });
    }

    applyInventorySearch();
});
</script>

