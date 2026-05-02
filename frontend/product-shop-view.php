<?php
require_once __DIR__ . '/includes/config.php';

/* -----------------------------
   GET URL PARAMETERS
----------------------------- */
$shopId = (int)($_GET['shop_id'] ?? 0);

if ($shopId <= 0) {
    header("Location: products.php");
    exit;
}

/* -----------------------------
   GET SHOP DETAILS
----------------------------- */
$shopStmt = $pdo->prepare("SELECT * FROM shops WHERE id = ?");
$shopStmt->execute([$shopId]);
$shop = $shopStmt->fetch(PDO::FETCH_ASSOC);

if (!$shop) {
    header("Location: products.php");
    exit;
}

/* -----------------------------
   FIND ALL TABLES FOR THIS SHOP
----------------------------- */
$allShopProducts = [];
$tables = $pdo->query("SHOW TABLES LIKE '%_variants'")
              ->fetchAll(PDO::FETCH_COLUMN);

foreach ($tables as $table) {
    $base = preg_replace('/_variants$/', '', $table);
    $productsTableName = $base . '_products';

    $check = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
    if ($check->rowCount() === 0) continue;

    // Check if this shop has products in this table
    try {
        $checkStmt = $pdo->prepare("
            SELECT COUNT(*) FROM `$productsTableName`
            WHERE shop_id = ?
        ");
        $checkStmt->execute([$shopId]);
        if ($checkStmt->fetchColumn() == 0) continue;

        // Get columns info
        $columns = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        $hasVariantName = in_array('variant_name', $columns, true);
        $hasFinalPrice = in_array('final_selling_price', $columns, true);
        $hasSellingPrice = in_array('selling_price', $columns, true);
        $hasQuantity = in_array('quantity', $columns, true);
        $hasMrp = in_array('mrp', $columns, true);

        $priceExpr = $hasFinalPrice ? 'v.final_selling_price' : ($hasSellingPrice ? 'v.selling_price' : '0');
        $mrpExpr = $hasMrp ? 'v.mrp' : $priceExpr;
        $variantExpr = $hasVariantName ? 'v.variant_name' : "''";
        $qtyExpr = $hasQuantity ? 'v.quantity' : '9999';

        // Get all products from this table for this shop
        $stmt = $pdo->prepare("
            SELECT 
                v.id AS variant_id,
                $priceExpr AS selling_price,
                $mrpExpr AS mrp,
                $variantExpr AS variant_name,
                $qtyExpr AS quantity,
                p.product_master_id,
                pm.display_name,
                pm.tamil_name,
                pm.image_path,
                pm.category,
                pm.is_prebooking
            FROM `$table` v
            INNER JOIN `$productsTableName` p ON p.id = v.product_id
            INNER JOIN product_master pm ON pm.id = p.product_master_id
            WHERE p.shop_id = ?
            " . ($hasQuantity ? "AND v.quantity > 0" : "") . "
            ORDER BY pm.display_name ASC
        ");
        $stmt->execute([$shopId]);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($products as $product) {
            $product['table_name'] = $table;
            $allShopProducts[] = $product;
        }
    } catch (Exception $e) {
        continue;
    }
}

/* -----------------------------
   GROUP PRODUCTS BY product_master_id (merge variants)
   THEN GROUP BY CATEGORY
----------------------------- */
$productsByMasterId = [];
foreach ($allShopProducts as $product) {
    $pmid = $product['product_master_id'];
    
    if (!isset($productsByMasterId[$pmid])) {
        $productsByMasterId[$pmid] = [
            'product_master_id' => $pmid,
            'display_name' => $product['display_name'],
            'tamil_name' => $product['tamil_name'],
            'image_path' => $product['image_path'],
            'category' => $product['category'],
            'is_prebooking' => $product['is_prebooking'] ?? 'No',
            'variants' => []
        ];
    }
    
    // Add this variant to the product
    $productsByMasterId[$pmid]['variants'][] = [
        'variant_id' => $product['variant_id'],
        'variant_name' => $product['variant_name'],
        'selling_price' => $product['selling_price'],
        'mrp' => $product['mrp'],
        'quantity' => $product['quantity'],
        'table_name' => $product['table_name']
    ];
}

/* -----------------------------
   SORT VARIANTS BY SIZE (ascending order: 250g, 500g, 1kg)
----------------------------- */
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

// Sort variants for each product
foreach ($productsByMasterId as $pmid => $productData) {
    if (count($productData['variants']) > 1) {
        usort($productsByMasterId[$pmid]['variants'], function($a, $b) {
            return getVariantSortValue($a['variant_name']) <=> getVariantSortValue($b['variant_name']);
        });
    }
}

// Now group by category
$productsByCategory = [];
foreach ($productsByMasterId as $product) {
    $category = $product['category'] ?? 'Other';
    if (empty($category)) $category = 'Other';
    
    if (!isset($productsByCategory[$category])) {
        $productsByCategory[$category] = [];
    }
    $productsByCategory[$category][] = $product;
}

// Sort categories alphabetically
ksort($productsByCategory);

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

require_once __DIR__ . '/includes/header.php';
?>

<!-- Prebooking Modal CSS -->
<link rel="stylesheet" href="<?= asset_version('css/prebooking-modal.css') ?>">

<style>
* {
    font-family: 'Times New Roman', Times, serif;
}

.page-container,
.page-container *,
.page-container *::before,
.page-container *::after {
    box-sizing: border-box;
}

.page-container {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

/* ========== SHOP HEADER ========== */
.shop-header {
    background: linear-gradient(135deg, #670a6e 0%, #8e24aa 100%);
    color: white;
    padding: 40px;
    border-radius: 16px;
    margin-bottom: 30px;
    box-shadow: 0 8px 24px rgba(103, 10, 110, 0.2);
    position: relative;
    overflow: hidden;
}

.shop-header::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
    animation: rotate 20s linear infinite;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.shop-header-content {
    position: relative;
    z-index: 1;
}

.shop-header h1 {
    font-size: 36px;
    margin: 0 0 15px 0;
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 15px;
}

.shop-header h1 i {
    font-size: 40px;
}

.shop-info-row {
    display: flex;
    gap: 30px;
    flex-wrap: wrap;
    margin-top: 15px;
    font-size: 16px;
}

.shop-info-item {
    display: flex;
    align-items: center;
    gap: 8px;
}

.shop-info-item i {
    font-size: 18px;
    opacity: 0.9;
}

.total-products-badge {
    display: inline-block;
    background: rgba(255,255,255,0.2);
    padding: 8px 20px;
    border-radius: 50px;
    font-size: 15px;
    font-weight: 600;
    margin-top: 15px;
    backdrop-filter: blur(10px);
}

/* ========== BACK BUTTON ========== */
.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: white;
    color: #670a6e;
    padding: 12px 24px;
    border-radius: 12px;
    text-decoration: none;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    margin-bottom: 20px;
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

/* ========== CATEGORY SECTION ========== */
.category-section {
    margin-bottom: 50px;
    animation: fadeInUp 0.6s ease backwards;
}

.category-section:nth-child(odd) { animation-delay: 0.1s; }
.category-section:nth-child(even) { animation-delay: 0.2s; }

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.category-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
    padding-bottom: 15px;
    border-bottom: 3px solid #670a6e;
}

.category-header h2 {
    font-size: 28px;
    font-weight: 700;
    color: #670a6e;
    margin: 0;
    text-transform: capitalize;
}

.category-count {
    background: #670a6e;
    color: white;
    padding: 4px 14px;
    border-radius: 50px;
    font-size: 14px;
    font-weight: 600;
}

/* ========== PRODUCTS GRID ========== */
.products-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 25px;
}

.product-card {
    background: white;
    border: 2px solid #e0e0e0;
    border-radius: 16px;
    padding: 20px;
    text-align: center;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    text-decoration: none;
    color: inherit;
    display: flex;
    flex-direction: column;
    box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    position: relative;
    overflow: visible;
    min-height: 409px;
}

.product-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(90deg, #670a6e 0%, #F7941D 100%);
    transform: scaleX(0);
    transition: transform 0.3s ease;
    border-radius: 16px 16px 0 0;
    z-index: 1;
}

.product-card:hover {
    border-color: #670a6e;
    transform: translateY(-8px);
    box-shadow: 0 12px 30px rgba(103, 10, 110, 0.2);
}

.product-card:hover::before {
    transform: scaleX(1);
}

.product-image {
    width: 100%;
    height: 180px;
    object-fit: contain;
    margin-bottom: 15px;
    transition: transform 0.3s ease;
    cursor: pointer;
}

.product-card:hover .product-image {
    transform: scale(1.08);
}

.product-name {
    font-size: 17px;
    font-weight: 700;
    color: #1a202c;
    margin: 10px 0 6px;
    min-height: 42px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    margin-bottom: -12px;
}

.product-tamil-name {
    font-size: 14px;
    color: #718096;
    margin-bottom: 10px;
    font-style: italic;
}

.product-variant {
    font-size: 13px;
    color: #670a6e;
    background: rgba(103, 10, 110, 0.1);
    padding: 4px 10px;
    border-radius: 6px;
    display: inline-block;
    margin-bottom: 10px;
    font-weight: 600;
}

.product-price-row {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    margin-top: 12px;
    
}

.product-price {
    font-size: 22px;
    font-weight: 700;
    color: #670a6e;
    margin-top:-20px;
}

.product-mrp {
    font-size: 16px;
    color: #999;
    text-decoration: line-through;
    margin-top:-20px;
    
}

.discount-badge {
    background: #dc3545;
    color: white;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
}

.product-stock {
    font-size: 13px;
    color: #28a745;
    margin-top: 8px;
    font-weight: 600;
}

.product-stock.low {
    color: #ffc107;
}

.product-stock.out {
    color: #dc3545;
}

.add-to-cart-btn {
    width: 100%;
    background: #670a6e;
    color: white;
    border: none;
    padding: 12px;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    margin-top: auto;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.add-to-cart-btn:hover {
    background: #520857;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(103, 10, 110, 0.3);
}

.add-to-cart-btn i {
    font-size: 16px;
}

.prebook-action-btn {
    width: 100%;
    background: linear-gradient(135deg, #ff6600, #ff8833);
    color: white;
    border: none;
    padding: 12px;
    border-radius: 10px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    margin-top: auto;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    position: relative;
    z-index: 10;
    pointer-events: auto;
}

.prebook-action-btn:hover {
    background: linear-gradient(135deg, #ff7711, #ff9944);
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(255, 102, 0, 0.3);
}

.prebook-action-btn i {
    font-size: 16px;
}

.product-cart-action {
    margin-top: auto;
    min-height: 28px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.product-cart-action .add-to-cart-btn {
    margin-top: 0;
}

.qty-control {
    display: inline-flex;
    align-items: center;
    background: #f0f1f5;
    border-radius: 12px;
    padding: 4px 6px;
    gap: 6px;
    width: fit-content;
    border: 2px solid #e5e5e5;
}

.qty-btn {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 8px;
    background: #16a34a;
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

/* ========== VARIANT SELECTOR ========== */
.variants-container {
    margin: 15px 0;
    position: relative;
    z-index: 10;
}

.variants-label {
    font-size: 13px;
    font-weight: 600;
    color: #666;
    margin-bottom: 8px;
    text-align: left;
    margin-top: -20px;
}

.variant-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    justify-content: center;
    position: relative;
    z-index: 10;
    margin-top: -14px;
}

.variant-btn {
    background: white;
    border: 2px solid #e0e0e0;
    color: #333;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    white-space: nowrap;
    position: relative;
    z-index: 10;
    pointer-events: auto;
    user-select: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
}

.variant-btn:hover:not(.out-of-stock) {
    border-color: #670a6e;
    background: rgba(103, 10, 110, 0.05);
    transform: translateY(-2px);
}

.variant-btn:active:not(.out-of-stock) {
    transform: translateY(0);
    box-shadow: inset 0 2px 4px rgba(0,0,0,0.1);
}

.variant-btn.active {
    background: #670a6e;
    color: white;
    border-color: #670a6e;
}

.variant-btn.out-of-stock {
    opacity: 0.4;
    cursor: not-allowed;
    text-decoration: line-through;
    pointer-events: none;
}

/* ========== NO PRODUCTS ========== */
.no-products {
    text-align: center;
    padding: 60px 20px;
    background: #f8f9fa;
    border-radius: 16px;
    margin: 40px 0;
}

.no-products i {
    font-size: 80px;
    color: #ccc;
    margin-bottom: 20px;
}

.no-products h3 {
    font-size: 24px;
    color: #666;
    margin: 0;
}

/* ========== RESPONSIVE ========== */
@media (max-width: 768px) {
    .shop-header h1 {
        font-size: 26px;
    }
    
    .shop-info-row {
        flex-direction: column;
        gap: 10px;
    }
    
    .products-grid {
        grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
        gap: 15px;
    }
    
    .product-card {
        min-height: 400px;
        padding: 15px;
    }
    
    .product-image {
        height: 140px;
    }
    
    .product-name {
        font-size: 15px;
        min-height: 38px;
        margin-top:-50px;
    }
    
    .variant-btn {
        font-size: 11px;
        padding: 6px 10px;
    }
    
    .category-header h2 {
        font-size: 22px;
    }
}
</style>

<div class="page-container">

<a href="javascript:history.back()" class="back-btn">
    <i class="fa fa-arrow-left"></i> Back
</a>

<?php if ($shop): ?>
<div class="shop-header">
    <div class="shop-header-content">
        <h1>
            <i class="fa fa-store"></i>
            <?= htmlspecialchars($shop['shop_name']) ?>
        </h1>
        <div class="shop-info-row">
            <?php if (!empty($shop['location'])): ?>
            <div class="shop-info-item">
                <i class="fa fa-map-marker-alt"></i>
                <?= htmlspecialchars($shop['location']) ?>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($shop['address'])): ?>
            <div class="shop-info-item">
                <i class="fa fa-home"></i>
                <?= htmlspecialchars($shop['address']) ?>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($shop['phone'])): ?>
            <div class="shop-info-item">
                <i class="fa fa-phone"></i>
                <?= htmlspecialchars($shop['phone']) ?>
            </div>
            <?php endif; ?>
        </div>
        <div class="total-products-badge">
            <i class="fa fa-box"></i> <?= count($productsByMasterId) ?> Products Available
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (empty($productsByCategory)): ?>
    <div class="no-products">
        <i class="fa fa-box-open"></i>
        <h3>No products available in this shop</h3>
    </div>
<?php else: ?>
    <?php foreach ($productsByCategory as $category => $products): ?>
    <div class="category-section">
        <div class="category-header">
            <h2><?= htmlspecialchars($category) ?></h2>
            <span class="category-count"><?= count($products) ?> items</span>
        </div>
        
        <div class="products-grid">
            <?php foreach ($products as $product): 
                // Get first variant as default
                $firstVariant = $product['variants'][0];
                $defaultPrice = $firstVariant['selling_price'];
                $defaultMrp = $firstVariant['mrp'];
                $defaultQuantity = $firstVariant['quantity'];
                $defaultVariantId = $firstVariant['variant_id'];
                $defaultTableName = $firstVariant['table_name'];
                $initialCartKey = function_exists('mhnz_cart_item_key')
                    ? mhnz_cart_item_key((int)$defaultVariantId, (string)$defaultTableName)
                    : (string)((int)$defaultVariantId);
                $initialQty = $cartQtyByVariant[$initialCartKey] ?? 0;
                
                $discount = 0;
                if ($defaultMrp > 0 && $defaultMrp > $defaultPrice) {
                    $discount = round((($defaultMrp - $defaultPrice) / $defaultMrp) * 100);
                }
                
                $stockClass = '';
                $stockText = 'In Stock';
                if ($defaultQuantity <= 0) {
                    $stockClass = 'out';
                    $stockText = 'Out of Stock';
                } elseif ($defaultQuantity < 10) {
                    $stockClass = 'low';
                    $stockText = 'Only ' . $defaultQuantity . ' left';
                } else {
                    $stockText = $defaultQuantity . ' available';
                }
                
                $productImage = !empty($product['image_path']) 
                    ? image_url($product['image_path']) 
                    : asset('images/no-image.png');
                    
                // Create unique card ID
                $cardId = 'product-' . $product['product_master_id'];
            ?>
                        <div class="product-card" id="<?= $cardId ?>" data-pmid="<?= $product['product_master_id'] ?>">
                
                <div class="product-image-box">
                   <?= mhnz_render_prebooking_badge($product, 'card') ?>
                   <button class="wishlist-heart" onclick="event.preventDefault(); event.stopPropagation(); toggleWishlist(<?= (int)$product['product_master_id'] ?>, this)" data-pmid="<?= (int)$product['product_master_id'] ?>" data-variant-id="<?= $defaultVariantId ?>">
                        <i class="fa-heart fa-regular"></i>
                    </button>
                    <img src="<?= htmlspecialchars($productImage) ?>" 
                         alt="<?= htmlspecialchars($product['display_name']) ?>" 
                         class="product-image"
                         onclick="window.location.href='product_view.php?pmid=<?= $product['product_master_id'] ?>&shop_id=<?= $shopId ?>&variant_id=<?= $defaultVariantId ?>'">
                </div>
                
                <div class="product-name"><?= htmlspecialchars($product['display_name']) ?></div>
                
                <?php if (!empty($product['tamil_name'])): ?>
                    <div class="product-tamil-name"><?= htmlspecialchars($product['tamil_name']) ?></div>
                <?php endif; ?>
                
                <?php if (count($product['variants']) > 1): ?>
                    <div class="variants-container">
                        <div class="variant-buttons">
                            <?php foreach ($product['variants'] as $idx => $variant): ?>
                                <button 
                                    class="variant-btn <?= $idx === 0 ? 'active' : '' ?> <?= $variant['quantity'] <= 0 ? 'out-of-stock' : '' ?>"
                                    onclick="selectVariant(event, '<?= $cardId ?>', <?= htmlspecialchars(json_encode($variant), ENT_QUOTES, 'UTF-8') ?>)"
                                    <?= $variant['quantity'] <= 0 ? 'disabled' : '' ?>>
                                    <?= htmlspecialchars($variant['variant_name']) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php elseif (!empty($firstVariant['variant_name'])): ?>
                    <div class="product-variant"><?= htmlspecialchars($firstVariant['variant_name']) ?></div>
                <?php endif; ?>
                
                <div class="product-price-row">
                    <div class="product-price" data-price="<?= $defaultPrice ?>">
                        ₹<span class="price-value"><?= number_format($defaultPrice, 2) ?></span>
                    </div>
                    <?php if ($discount > 0): ?>
                        <div class="product-mrp" data-mrp="<?= $defaultMrp ?>">
                            ₹<span class="mrp-value"><?= number_format($defaultMrp, 2) ?></span>
                        </div>
                        <div class="discount-badge">
                            <span class="discount-value"><?= $discount ?></span>% OFF
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="product-cart-action">
                    <?php if (!empty($product['is_prebooking']) && strtolower($product['is_prebooking']) === 'yes'): ?>
                        <!-- Prebooking Product - Show Pre-Book Now Button -->
                        <?php
                        // Prepare variants for prebooking modal
                        $prebookVariants = [];
                        foreach ($product['variants'] as $v) {
                            $prebookVariants[] = [
                                'name' => $v['variant_name'] ?? '',
                                'price' => (float)($v['selling_price'] ?? 0)
                            ];
                        }
                        ?>
                        <button
                            type="button"
                            class="prebook-action-btn"
                            onclick="openPrebookingModal({id: <?= $product['product_master_id'] ?>, name: '<?= addslashes($product['display_name']) ?>', tamil_name: '<?= addslashes($product['tamil_name'] ?? '') ?>', price: <?= $defaultPrice ?>, image: '<?= addslashes($productImage) ?>', shop_id: <?= $shopId ?>, shop_name: '<?= addslashes($shop['shop_name']) ?>', variants: <?= htmlspecialchars(json_encode($prebookVariants), ENT_QUOTES) ?>})">
                            <i class="fa fa-calendar-check"></i> Pre-Book Now
                        </button>
                    <?php else: ?>
                        <!-- Regular Product - Show Add to Cart -->
                        <button class="add-to-cart-btn"
                                id="<?= $cardId ?>-add-btn"
                                data-variant-id="<?= $defaultVariantId ?>"
                                data-table-name="<?= htmlspecialchars($defaultTableName, ENT_QUOTES) ?>"
                                style="<?= $initialQty > 0 ? 'display:none;' : '' ?>"
                                onclick="addToCartFromCard('<?= $cardId ?>')">
                            <i class="fa fa-shopping-cart"></i> Add to Cart
                        </button>

                        <div class="qty-control"
                             id="<?= $cardId ?>-qty-control"
                             style="display: <?= $initialQty > 0 ? 'inline-flex' : 'none' ?>;">
                            <button class="qty-btn"
                                    id="<?= $cardId ?>-qty-minus"
                                    onclick="changeCardQty(event, '<?= $cardId ?>', -1)">-</button>
                            <span class="qty-display" id="<?= $cardId ?>-qty"><?= $initialQty > 0 ? $initialQty : 1 ?></span>
                            <button class="qty-btn"
                                    id="<?= $cardId ?>-qty-plus"
                                    onclick="changeCardQty(event, '<?= $cardId ?>', 1)">+</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

</div>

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

function updateCardCartUI(cardId, variantId, tableName, qty) {
    const card = document.getElementById(cardId);
    if (!card) return;

    const addBtn = card.querySelector('.add-to-cart-btn');
    const qtyControl = document.getElementById(`${cardId}-qty-control`);
    const qtyDisplay = document.getElementById(`${cardId}-qty`);
    const minusBtn = document.getElementById(`${cardId}-qty-minus`);
    const plusBtn = document.getElementById(`${cardId}-qty-plus`);

    if (addBtn) {
        addBtn.setAttribute('data-variant-id', variantId);
        addBtn.setAttribute('data-table-name', tableName);
    }

    if (qty > 0) {
        if (addBtn) addBtn.style.display = 'none';
        if (qtyControl) qtyControl.style.display = 'inline-flex';
        if (qtyDisplay) qtyDisplay.textContent = qty;
        if (minusBtn) {
            minusBtn.onclick = function(event) {
                changeCardQty(event, cardId, -1);
            };
        }
        if (plusBtn) {
            plusBtn.onclick = function(event) {
                changeCardQty(event, cardId, 1);
            };
        }
    } else {
        if (addBtn) {
            addBtn.style.display = 'flex';
            addBtn.disabled = false;
        }
        if (qtyControl) qtyControl.style.display = 'none';
        if (qtyDisplay) qtyDisplay.textContent = '0';
    }
}

function changeCardQty(event, cardId, delta) {
    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }

    const card = document.getElementById(cardId);
    if (!card) return;

    const addBtn = card.querySelector('.add-to-cart-btn');
    const variantId = parseInt(addBtn?.getAttribute('data-variant-id') || '0', 10);
    const tableName = addBtn?.getAttribute('data-table-name') || '';
    const qtyDisplay = document.getElementById(`${cardId}-qty`);
    const currentQty = parseInt(qtyDisplay?.innerText || '1', 10) || 1;
    const newQty = Math.max(0, currentQty + delta);

    if (!variantId) return;

    if (newQty > 6) {
        showCartToast('Maximum 6 items allowed', 'error');
        return;
    }

    updateCardQuantity(cardId, variantId, tableName, newQty);
}

function updateCardQuantity(cardId, variantId, tableName, qty) {
    fetch(BASE_CONFIG.ajax('cart_actions.php'), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: `action=update&variant_id=${variantId}&table_name=${encodeURIComponent(tableName || '')}&qty=${qty}`
    })
    .then(res => {
        if (!res.ok) {
            throw new Error(`HTTP ${res.status}`);
        }
        return res.json();
    })
    .then(data => {
        if (data.ok) {
            const itemKey = getCartItemKey(variantId, tableName);
            cartQuantities[itemKey] = qty > 0 ? qty : 0;
            updateCardCartUI(cardId, variantId, tableName, qty);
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
        showCartToast('âŒ Error updating cart', 'error');
    });
}

// Select variant and update card prices
function selectVariant(event, cardId, variant) {
    console.log('Variant clicked:', variant.variant_name);
    
    // Prevent any default behavior
    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }
    
    const card = document.getElementById(cardId);
    if (!card) {
        console.error('Card not found:', cardId);
        return;
    }
    
    // Get the clicked button - handle if clicked on text inside button
    const clickedButton = event && event.target ? event.target.closest('.variant-btn') : null;
    if (!clickedButton) {
        console.error('Button not found');
        return;
    }
    
    // Update active button
    const variantButtons = card.querySelectorAll('.variant-btn');
    variantButtons.forEach(btn => btn.classList.remove('active'));
    clickedButton.classList.add('active');
    
    console.log('Updated prices for:', variant.variant_name, 'Price:', variant.selling_price);
    
    // Update prices
    const priceElement = card.querySelector('.product-price');
    const priceValue = card.querySelector('.price-value');
    const mrpElement = card.querySelector('.product-mrp');
    const mrpValue = card.querySelector('.mrp-value');
    const discountBadge = card.querySelector('.discount-badge');
    const discountValue = card.querySelector('.discount-value');
    const priceRow = card.querySelector('.product-price-row');
    
    const sellingPrice = parseFloat(variant.selling_price);
    const mrp = parseFloat(variant.mrp);
    
    // Update selling price
    if (priceElement) {
        priceElement.setAttribute('data-price', sellingPrice);
        if (priceValue) {
            priceValue.textContent = sellingPrice.toFixed(2);
        }
    }
    
    // Calculate discount
    let discount = 0;
    if (mrp > 0 && mrp > sellingPrice) {
        discount = Math.round(((mrp - sellingPrice) / mrp) * 100);
    }
    
    // Update or show/hide MRP and discount
    if (discount > 0) {
        if (mrpElement) {
            mrpElement.setAttribute('data-mrp', mrp);
            if (mrpValue) {
                mrpValue.textContent = mrp.toFixed(2);
            }
            mrpElement.style.display = 'block';
        } else {
            // Create MRP element if doesn't exist
            const newMrp = document.createElement('div');
            newMrp.className = 'product-mrp';
            newMrp.setAttribute('data-mrp', mrp);
            newMrp.innerHTML = '₹<span class="mrp-value">' + mrp.toFixed(2) + '</span>';
            priceElement.after(newMrp);
        }
        
        if (discountBadge) {
            if (discountValue) {
                discountValue.textContent = discount;
            }
            discountBadge.style.display = 'block';
        } else {
            // Create discount badge if doesn't exist
            const newDiscount = document.createElement('div');
            newDiscount.className = 'discount-badge';
            newDiscount.innerHTML = '<span class="discount-value">' + discount + '</span>% OFF';
            priceRow.appendChild(newDiscount);
        }
    } else {
        // Hide MRP and discount if no discount
        if (mrpElement) mrpElement.style.display = 'none';
        if (discountBadge) discountBadge.style.display = 'none';
    }
    
    // Update stock
    const stockElement = card.querySelector('.product-stock');
    const stockText = card.querySelector('.stock-text');
    const quantity = parseInt(variant.quantity);
    
    let stockClass = '';
    let stockMessage = 'In Stock';
    
    if (quantity <= 0) {
        stockClass = 'out';
        stockMessage = 'Out of Stock';
    } else if (quantity < 10) {
        stockClass = 'low';
        stockMessage = 'Only ' + quantity + ' left';
    } else {
        stockMessage = quantity + ' available';
    }
    
    if (stockElement) {
        stockElement.className = 'product-stock ' + stockClass;
        stockElement.setAttribute('data-stock', quantity);
        if (stockText) {
            stockText.textContent = stockMessage;
        } else {
            stockElement.textContent = stockMessage;
        }
    }
    
    // Update add to cart button data
    const addBtn = card.querySelector('.add-to-cart-btn');
    if (addBtn) {
        addBtn.setAttribute('data-variant-id', variant.variant_id);
        addBtn.setAttribute('data-table-name', variant.table_name);
    }

    const currentQty = cartQuantities[getCartItemKey(variant.variant_id, variant.table_name)] || 0;
    updateCardCartUI(cardId, variant.variant_id, variant.table_name, currentQty);

}

// Add to cart from product card
function addToCartFromCard(cardId) {
    const card = document.getElementById(cardId);
    if (!card) return;
    
    const pmid = card.getAttribute('data-pmid');
    const addBtn = card.querySelector('.add-to-cart-btn');
    const variantId = addBtn.getAttribute('data-variant-id');
    const tableName = addBtn.getAttribute('data-table-name');
    const shopId = <?= $shopId ?>;
    
    addToCart(pmid, shopId, variantId, tableName, cardId);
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

// Add to cart function
function addToCart(pmid, shopId, variantId, tableName, cardId = null, forceReplace = false) {
    fetch(BASE_CONFIG.ajax('cart_actions.php'), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: `action=add&pmid=${pmid}&shop_id=${shopId}&variant_id=${variantId}&table_name=${encodeURIComponent(tableName)}&qty=1${forceReplace ? '&force_replace=1' : ''}`
    })
    .then(res => {
        if (!res.ok) {
            throw new Error(`HTTP ${res.status}`);
        }
        return res.json();
    })
    .then(data => {
        if (window.handleCartReplaceResponse && window.handleCartReplaceResponse(data, function() {
            addToCart(pmid, shopId, variantId, tableName, cardId, true);
        })) {
            return;
        }

        console.log(data);
        if (data.ok) {
            if (data.replaced_cart && window.clearCartStateMap) {
                window.clearCartStateMap(cartQuantities);
            }

            const itemKey = getCartItemKey(variantId, tableName);
            const nextQty = Number((data.item && data.item.qty) || 0) || ((cartQuantities[itemKey] || 0) + 1);
            cartQuantities[itemKey] = nextQty;
            if (cardId) {
                updateCardCartUI(cardId, variantId, tableName, nextQty);
            }
            showCartToast('✅ Product added to cart');
            // Update cart count in header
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<!-- Prebooking Modal Script -->
<script src="<?= asset_version('js/prebooking-modal.js') ?>"></script>
<style>
    /* ================= TABLET ================= */

@media (max-width:1024px){

.products-grid{
display:grid;
grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
gap:18px;
}

.product-card{
min-height:345px;
padding:16px;
}

.product-image{
height:140px;
}

.product-name{
font-size:15px;
}

.product-tamil-name{
font-size:13px;
}

.product-price{
font-size:18px;
}

.product-mrp{
font-size:14px;
}

.variant-btn{
font-size:12px;
padding:6px 10px;
}

.add-to-cart-btn{
font-size:14px;
padding:10px;
}

}
/* ================= MOBILE ================= */

@media (max-width:600px){
    /* shop header */

.page-container{
padding:12px 8px 20px;
overflow-x:hidden;
}

.shop-header{
padding:10px 8px;
border-radius:10px;
margin-bottom:10px;
}

/* header content */

.shop-header-content h1{
font-size:18px;
margin-bottom:6px;

display:flex;
align-items:center;
gap:6px;
}
.shop-header h1 i {
    font-size: 26px;
}

/* shop info row */

.shop-info-row{
display:flex;
flex-wrap:wrap;
gap:6px;
margin-bottom:6px;
}

/* info items */

.shop-info-item{
font-size:11px;
display:flex;
align-items:center;
gap:4px;
}

/* badge */

.total-products-badge{
font-size:13px;
padding:4px 8px;
display:inline-flex;
align-items:center;
gap:4px;
border-radius:6px;
margin-top:-3px;
}


.products-grid{
width:100%;
grid-template-columns:repeat(3,minmax(0,1fr));
gap:6px;
margin:0;
}

/* CARD FIX */
.product-card{
display:flex;
flex-direction:column;
justify-content:flex-start;

min-height:334px;
padding:3px;
width:100%;
min-width:0;
}

/* IMAGE */
.product-image{
height:120px;
object-fit:contain;
margin-bottom:8px;
}

/* PRODUCT NAME */
.product-name{
font-size:14px;
line-height:1.2;

display:-webkit-box;
-webkit-line-clamp:2;
-webkit-box-orient:vertical;
overflow:hidden;
margin-top:-10px;

min-height:36px;
}

/* TAMIL NAME */
.product-tamil-name{
font-size:12px;
margin-bottom:6px;
margin-top:5px;
}

/* VARIANT SECTION */
.variants-container{
min-height:58px;
margin-bottom:6px;
}

/* VARIANT BUTTON */
.variant-btn{
font-size:11px;
padding:5px 8px;
}

/* PRICE */
.product-price{
font-size:17px;
}

.product-mrp{
font-size:13px;
}

/* DISCOUNT BADGE */
.discount-badge{
font-size:10px;
padding:3px 7px;
top:8px;
right:8px;
}

/* BUTTON */
.add-to-cart-btn{
font-size:13px;
padding:9px;
margin-top:auto;
}

}






@media (min-width:300px) and (max-width:600px){

/* ===== GRID ===== */

.products-grid{
display:grid;
grid-template-columns:repeat(3,minmax(0,1fr));
gap:6px;
width:100%;
margin:0;
}

/* ===== CARD ===== */

.product-card{
display:flex;
flex-direction:column;

padding:6px;
border-radius:10px;

min-height:auto;
width:100%;
min-width:0;
}

/* ===== IMAGE ===== */

.product-image-box{
width:100%;
aspect-ratio:1/1;

display:flex;
align-items:center;
justify-content:center;

position:relative;
margin-bottom:2px;
height:84px;
margin-top:5px;
}

.product-image{
max-width:100%;
max-height:100%;
object-fit:contain;
}

/* ===== WISHLIST ===== */

.wishlist-heart{
position:absolute;
top:2px;
left:4px;

width:20px;
height:20px;

display:flex;
align-items:center;
justify-content:center;

font-size:10px;
}

.product-card .wishlist-heart {
    position: absolute !important;
    top: -2px;
    left: 5px;
    z-index: 50;
}
/* ===== NAME ===== */

.product-name{
font-size:12px;
text-align:center;
line-height:1.2;
margin-top:10px;

display:-webkit-box;
-webkit-line-clamp:2;
-webkit-box-orient:vertical;
overflow:hidden;
}

.product-tamil-name{
font-size:10px;
text-align:center;
color:#666;
margin-top:6px;
}
.category-header h2 {
        font-size: 19px;
    }
    .category-count {
    background: #670a6e;
    color: white;
    padding: 4px 14px;
    border-radius: 50px;
    font-size: 12px;
    font-weight: 600;
}

/* ===== VARIANTS ===== */
    .variants-container {
        min-height: 58px;
        margin-bottom: -26px;
    }

.variant-buttons{
display:flex;
flex-wrap:wrap;
justify-content:center;
gap:1px;
margin-top:-5px;
}

.variant-btn{
font-size:8px;
padding:2px 4px;
}

/* ===== PRICE ===== */

.product-price-row{
display:flex;
flex-direction:row;   /* horizontal */
align-items:center;
justify-content:center;
gap:4px;
margin-top:14px;
}

/* price */

.product-price{
font-size:11px;
font-weight:600;
}

/* mrp */

.product-mrp{
font-size:10px;
text-decoration:line-through;
color:#777;
}


.discount-badge{
font-size:8px;
padding:2px 4px;
}

/* ===== BUTTON ===== */

.add-to-cart-btn{
margin-top:auto;

display:flex;
align-items:center;
justify-content:center;

font-size:10px;
padding:4px 0;
gap:3px;
}

.add-to-cart-btn i{
font-size:11px;
}

}

@media (min-width:300px) and (max-width:380px){

.products-grid{
grid-template-columns:repeat(2,minmax(0,1fr));
gap:8px;
}

.product-card{
padding:8px;
}
    .discount-badge {
        font-size: 10px;
        padding: 2px 4px;
    }
        .variant-btn {
        font-size: 10px;
        padding: 2px 4px;
    }
    .page-content{
        padding:7px;
    }

}

/* ===== CARD HEIGHT / OVERFLOW FIX ===== */
.products-grid {
    align-items: stretch;
}

.product-card {
    height: 100%;
    min-height: auto !important;
    overflow: hidden;
    gap: 10px;
}

.product-image-box {
    flex-shrink: 0;
}

.product-name {
    min-height: auto;
    margin: 0;
}

.product-tamil-name,
.product-variant,
.variants-container,
.product-price-row {
    margin: 0;
}

.variants-container {
    min-height: 0;
}

.variant-buttons {
    margin-top: 0;
}

.product-price,
.product-mrp {
    margin-top: 0;
}

.product-cart-action {
    margin-top: auto;
    padding-top: 4px;
}

@media (max-width: 768px) {
    .product-card {
        padding: 12px;
        gap: 8px;
    }

    .product-name {
        min-height: 0;
        margin-top: 0;
    }

    .variants-container {
        margin-bottom: 0;
    }
}

@media (max-width: 600px) {
    .product-card {
        padding: 8px;
        gap: 6px;
    }

    .product-image-box {
        height: auto;
        min-height: 84px;
        margin-top: 0;
        margin-bottom: 0;
    }

    .product-name,
    .product-tamil-name,
    .product-price-row {
        margin-top: 0;
        margin-bottom: 0;
    }

    .variants-container {
        min-height: 0;
        margin-bottom: 0;
    }

    .variant-buttons {
        gap: 4px;
    }
    .page-content{
        padding:7px;
    }
}


</style>
