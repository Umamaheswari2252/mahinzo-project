<?php
require_once __DIR__ . '/includes/config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Helper function to resolve product images from variant_id
if (!function_exists('mhnz_resolve_order_item_images')) {
    function mhnz_resolve_order_item_images(PDO $pdo, array $items): array
    {
        $variantIds = [];
        $productNames = [];
        foreach ($items as $item) {
            $productName = trim((string) ($item['product_name'] ?? ''));
            if ($productName !== '') {
                $productNames[$productName] = $productName;
            }

            $variantId = (int) ($item['variant_id'] ?? 0);
            if ($variantId > 0) {
                $variantIds[$variantId] = $variantId;
            }
        }

        $imageMap = [];

        if (!empty($productNames)) {
            try {
                $names = array_values($productNames);
                $placeholders = implode(',', array_fill(0, count($names), '?'));
                $stmt = $pdo->prepare("
                    SELECT display_name, image_path
                    FROM product_master
                    WHERE display_name IN ($placeholders)
                ");
                $stmt->execute($names);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $name = trim((string) ($row['display_name'] ?? ''));
                    if ($name !== '') {
                        $imageMap['name:' . strtolower($name)] = (string) ($row['image_path'] ?? '');
                    }
                }
            } catch (Exception $e) {
                // Keep unresolved name-only items on the default image.
            }
        }

        if (!empty($variantIds)) {
            $tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
            $variantTables = array_map(static fn($row) => $row[0], $tablesResult);

            foreach ($variantTables as $tableName) {
                $resolvedIds = array_map('intval', array_keys(array_filter($imageMap, 'is_int', ARRAY_FILTER_USE_KEY)));
                $remainingIds = array_values(array_diff(array_values($variantIds), $resolvedIds));

                if (empty($remainingIds)) {
                    break;
                }

                try {
                    $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
                    $hasProductId = in_array('product_id', $columns, true);
                    $hasProductMasterId = in_array('product_master_id', $columns, true);

                    if (!$hasProductId && !$hasProductMasterId) {
                        continue;
                    }

                    $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
                    $productsTableExists = false;
                    $productsColumns = [];

                    try {
                        $productsCheck = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
                        if ($productsCheck && $productsCheck->rowCount() > 0) {
                            $productsTableExists = true;
                            $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
                        }
                    } catch (Exception $e) {
                        $productsTableExists = false;
                    }

                    $pmJoinKey = 'NULL';
                    if ($productsTableExists && $hasProductId && in_array('product_master_id', $productsColumns, true)) {
                        $pmJoinKey = 'p.product_master_id';
                    } elseif ($hasProductMasterId) {
                        $pmJoinKey = 'v.product_master_id';
                    }

                    if ($pmJoinKey === 'NULL') {
                        continue;
                    }

                    $placeholders = implode(',', array_fill(0, count($remainingIds), '?'));
                    $query = "
                        SELECT
                            v.id AS variant_id,
                            pm.image_path
                        FROM `$tableName` v
                        " . ($productsTableExists && $hasProductId ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
                        LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
                        WHERE v.id IN ($placeholders)
                    ";

                    $stmt = $pdo->prepare($query);
                    $stmt->execute($remainingIds);

                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $imageMap[(int) $row['variant_id']] = (string) ($row['image_path'] ?? '');
                    }
                } catch (Exception $e) {
                    continue;
                }
            }
        }

        foreach ($items as &$item) {
            $variantId = (int) ($item['variant_id'] ?? 0);
            $productName = trim((string) ($item['product_name'] ?? ''));
            $imagePath = $imageMap[$variantId] ?? '';
            $imagePath = $imagePath !== '' ? $imagePath : ($imageMap['name:' . strtolower($productName)] ?? '');
            $item['product_image_url'] = $imagePath !== ''
                ? image_url($imagePath)
                : asset('images/no-image.png');
        }
        unset($item);

        return $items;
    }
}

// Fetch user's orders
$orders = [];

try {
   $stmt = $pdo->prepare("
    SELECT 
        o.*,
        COUNT(oi.id) as item_count,
        'order' as order_type
    FROM orders o
    LEFT JOIN order_items oi ON o.id = oi.order_id
    WHERE o.user_id = ? 
    AND o.payment_status = 'paid'
    GROUP BY o.id
    ORDER BY o.created_at DESC
");
    $stmt->execute([$user_id]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Fetch order items for each order
    foreach ($orders as &$order) {
        $stmtItems = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
        $stmtItems->execute([$order['id']]);
        $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
        $order['items'] = mhnz_resolve_order_item_images($pdo, $items);
    }
    unset($order);
    
} catch (PDOException $e) {
    // If orders table doesn't exist yet, just show empty state
    $orders = [];
}

$is_embed = (isset($_GET['embed']) && $_GET['embed'] === '1')
    || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe');
$embed_query = $is_embed ? '&embed=1' : '';
$embed_first_query = $is_embed ? '?embed=1' : '';
if (!$is_embed) {
    require_once __DIR__ . '/includes/header.php';
} else {
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">';
    echo '<script src="' . asset_version('js/config.js') . '"></script>';
}
?>

<style>
.orders-page-container {
    max-width: 1200px;
    margin: 40px auto;
    padding: 0 20px;
}

.orders-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    padding: 10px 18px;
    border-radius: 12px;
    background: #ffffff;
    color: #4c1d95;
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    border: 1px solid rgba(124, 58, 237, 0.12);
    box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease, color 0.2s ease;
}

.orders-back-btn:hover {
    background: #4c1d95;
    color: #ffffff;
    transform: translateX(-2px);
    box-shadow: 0 12px 22px rgba(76, 29, 149, 0.18);
}

.page-header {
    margin-bottom: 30px;
}

.page-header h1 {
    font-size: 32px;
    margin-bottom: 8px;
    color: #1f2937;
    font-weight: 700;
}

.page-header p {
    color: #6b7280;
    font-size: 16px;
}

.orders-container {
    background: transparent;
    padding: 0;
    border-radius: 8px;
    min-height: 400px;
}

.order-card {
    margin-bottom: 24px;
    transition: transform 0.2s, box-shadow 0.2s;
}

.order-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 24px rgba(0,0,0,0.15) !important;
}

.order-products-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 12px;
}

.order-product-card {
    width: 100%;
    min-width: 0;
    margin-bottom: 0 !important;
}

.order-product-card--cancelled {
    background: #fef2f2 !important;
    border-color: #fecaca !important;
}

.order-product-card.is-hidden {
    display: none !important;
}

.order-product-card__content {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.order-product-card__details {
    flex: 1;
    min-width: 0;
}

.order-product-card__summary {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
    flex-shrink: 0;
}

.order-product-card__name--cancelled {
    color: #7f1d1d !important;
}

.order-product-card__price--cancelled {
    color: #dc2626 !important;
}

.order-product-card__badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 12px;
    border-radius: 999px;
    background: #fee2e2;
    color: #b91c1c;
    font-size: 12px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.order-products-grid__more {
    grid-column: 1 / -1;
}

.order-products-toggle {
    grid-column: 1 / -1;
    justify-self: center;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 16px;
    border: none;
    background: transparent;
    color: #6b7280;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: color 0.2s ease, transform 0.2s ease;
}

.order-products-toggle:hover {
    color: #4c1d95;
    transform: translateY(-1px);
}

.order-card-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.order-card-action-btn {
    flex: 1 1 0;
    min-width: 150px;
    display: inline-block;
    padding: 12px 20px;
    color: #ffffff;
    text-decoration: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 14px;
    text-align: center;
}

.order-card-action-btn--details {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
}

.order-card-action-btn--track {
    background: #10b981;
}

.order-card-action-btn--review {
    background: #f59e0b;
}

@media (min-width: 701px) {
    .order-products-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 768px) {
    .page-header h1 {
        font-size: 24px;
    }
    
    .order-card {
        margin-bottom: 16px;
    }

    .order-product-card__content {
        flex-direction: column;
        align-items: flex-start;
    }

    .order-product-card__summary {
        width: 100%;
        align-items: flex-start;
    }
}

@media (max-width: 600px) {
    .orders-page-container {
        max-width: 1200px;
        margin: 4px auto;
        padding: 0px;
    }
}

@media (min-width: 300px) and (max-width: 600px) {
    .order-card-actions {
        gap: 8px;
    }

    .order-card-action-btn {
        flex: 1 1 calc(50% - 4px);
        min-width: 0;
        padding: 12px 10px;
        font-size: 13px;
    }
}
</style>

<div class="orders-page-container">
    <?php if (!$is_embed): ?>
    <a href="javascript:history.back()" class="orders-back-btn">
        <i class="fa fa-arrow-left"></i>
        <span>Back</span>
    </a>
    <div class="page-header">
        <h1>My Orders</h1>
        <p>View and track all your orders in one place</p>
    </div>
    <?php endif; ?>

    <div class="orders-container">
        
        <?php if (empty($orders)): ?>
            <!-- Empty State -->
            <div style="text-align: center; padding: 80px 20px; background: white; border-radius: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                <div style="font-size: 100px; margin-bottom: 20px; opacity: 0.6;">📦</div>
                <h2 style="color: #374151; font-size: 28px; margin-bottom: 15px; font-weight: 600;">No Orders Yet</h2>
                <p style="color: #6b7280; margin-bottom: 35px; font-size: 16px;">Start shopping and your orders will appear here!</p>
                <a href="products.php<?= $embed_first_query ?>" style="display: inline-block; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 16px 48px; border-radius: 50px; text-decoration: none; font-weight: 600; font-size: 16px; box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4); transition: all 0.3s;">
                    <i class="fa fa-shopping-bag"></i> Start Shopping
                </a>
            </div>
        <?php else: ?>
            <!-- Orders List -->
            <div class="order-card" style="display: grid; gap: 24px;">
                
                <?php foreach ($orders as $order): ?>
                <?php 
                $isPrebooking = isset($order['order_type']) && $order['order_type'] === 'prebooking';
                $hidden_item_count = !$isPrebooking ? max(0, count($order['items'] ?? []) - 3) : 0;
                ?>
                <div style="background: white; border-radius: 12px; padding: 0; box-shadow: 0 2px 8px rgba(0,0,0,0.1); overflow: hidden;">
                    
                    <!-- Order/Prebooking Header -->
                    <div style="background: <?= $isPrebooking ? 'linear-gradient(135deg, #ff6600 0%, #ff8833 100%)' : 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)' ?>; padding: 20px 25px; color: white;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
                            <div>
                                <h3 style="margin: 0 0 5px 0; font-size: 18px; font-weight: 600;">
                                    <?php if ($isPrebooking): ?>
                                        <i class="fa fa-calendar-check"></i> Pre-Booking #<?= $order['id'] ?>
                                    <?php else: ?>
                                        Order #<?= generate_order_number($order['id'], $order['created_at'] ?? null) ?>
                                    <?php endif; ?>
                                </h3>
                                <p style="margin: 0; opacity: 0.9; font-size: 13px;">
                                    <i class="fa fa-calendar"></i> <?= date('d M Y, h:i A', strtotime($order['created_at'] ?? 'now')) ?>
                                </p>
                                <?php if ($isPrebooking && !empty($order['delivery_date'])): ?>
                                <p style="margin: 5px 0 0 0; opacity: 0.9; font-size: 13px;">
                                    <i class="fa fa-truck"></i> Delivery: <?= date('d M Y', strtotime($order['delivery_date'])) ?>
                                </p>
                                <?php endif; ?>
                            </div>
                            <div style="text-align: right;">
                                <?php 
                                $status = $order['order_status'] ?? $order['status'] ?? 'pending';
                                $statusColors = [
                                    'pending' => '#FF9800',
                                    'confirmed' => '#2196F3',
                                    'processing' => '#9C27B0',
                                    'packed' => '#673AB7',
                                    'shipped' => '#00BCD4',
                                    'out_for_delivery' => '#03A9F4',
                                    'delivered' => '#4CAF50',
                                    'completed' => '#4CAF50',
                                    'cancelled' => '#f44336'
                                ];
                                $statusColor = $statusColors[$status] ?? '#999';
                                $statusLabels = [
                                    'pending' => 'Pending Confirmation',
                                    'confirmed' => 'Confirmed',
                                    'completed' => 'Completed'
                                ];
                                $statusLabel = $statusLabels[$status] ?? ucfirst($status);
                                ?>
                                <span style="display: inline-block; padding: 8px 20px; background: rgba(255,255,255,0.2); backdrop-filter: blur(10px); border-radius: 20px; font-size: 12px; font-weight: bold; text-transform: uppercase; border: 1px solid rgba(255,255,255,0.3);">
                                    <?= htmlspecialchars($statusLabel) ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Products List -->
                    <div class="order-products-grid" style="padding: 20px 25px;">
                        <?php if ($isPrebooking): ?>
                            <!-- Prebooking Single Product -->
                            <div style="display: flex; gap: 15px; align-items: center; padding: 15px; background: #fef3e2; border-radius: 10px; margin-bottom: 12px; border: 2px solid #ff6600;">
                                <!-- Product Image -->
                                <div style="flex: 0 0 90px; width: 90px; height: 90px; border-radius: 10px; overflow: hidden; background: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                                    <img src="<?= htmlspecialchars(image_url($order['product_image'] ?? 'assets/images/no-image.png')) ?>" 
                                         alt="<?= htmlspecialchars($order['product_name']) ?>"
                                         style="width: 100%; height: 100%; object-fit: cover;">
                                </div>
                                
                                <!-- Product Details -->
                                <div style="flex: 1;">
                                    <div style="display: flex; align-items: start; gap: 8px; margin-bottom: 8px;">
                                        <h4 style="margin: 0; font-size: 16px; color: #1f2937; font-weight: 600; flex: 1;">
                                            <?= htmlspecialchars($order['product_name']) ?>
                                        </h4>
                                        <span style="background: #ff6600; color: white; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 700; white-space: nowrap;">
                                            PRE-BOOKING
                                        </span>
                                    </div>
                                    <?php if (!empty($order['shop_name'])): ?>
                                    <p style="margin: 0 0 8px 0; color: #6b7280; font-size: 13px;">
                                        <i class="fa fa-store"></i> <?= htmlspecialchars($order['shop_name']) ?>
                                    </p>
                                    <?php endif; ?>
                                    <div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
                                        <span style="color: #ff6600; font-weight: 700; font-size: 18px;">
                                            ₹<?= number_format($order['unit_price'], 2) ?> / kg
                                        </span>
                                        <span style="color: #6b7280; font-size: 14px;">
                                            Qty: <strong><?= number_format($order['quantity'], 2) ?> kg</strong>
                                        </span>
                                        <span style="color: #374151; font-weight: 600; font-size: 15px;">
                                            Total: ₹<?= number_format($order['total_amount'], 2) ?>
                                        </span>
                                    </div>
                                    <?php if (!empty($order['special_instructions'])): ?>
                                    <p style="margin: 10px 0 0 0; color: #6b7280; font-size: 13px; font-style: italic;">
                                        <i class="fa fa-note-sticky"></i> <?= htmlspecialchars($order['special_instructions']) ?>
                                    </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php elseif (!empty($order['items'])): ?>
                            <!-- Regular Order Items -->
                            <?php foreach ($order['items'] as $index => $item): ?>
                            <?php $isItemCancelled = (int) ($item['is_cancelled'] ?? 0) === 1; ?>
                            <div class="order-product-card<?= $index >= 3 ? ' is-hidden' : '' ?><?= $isItemCancelled ? ' order-product-card--cancelled' : '' ?>"<?= $index >= 3 ? ' data-order-extra-item="true"' : '' ?> style="display: flex; gap: 15px; align-items: center; padding: 15px; background: #f9fafb; border-radius: 10px; margin-bottom: 12px; border: 1px solid #e5e7eb;">
                                <!-- Product Image -->
                                <div style="flex: 0 0 90px; width: 90px; height: 90px; border-radius: 10px; overflow: hidden; background: white; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                                    <img src="<?= htmlspecialchars($item['product_image_url'] ?? 'assets/images/no-image.png') ?>" 
                                         alt="<?= htmlspecialchars($item['product_name'] ?? 'Product') ?>"
                                         style="width: 100%; height: 100%; object-fit: cover;">
                                </div>
                                
                                <!-- Product Details -->
                                <div class="order-product-card__content">
                                    <div class="order-product-card__details">
                                        <h4 class="<?= $isItemCancelled ? 'order-product-card__name--cancelled' : '' ?>" style="margin: 0 0 5px 0; font-size: 16px; color: #1f2937; font-weight: 600;">
                                            <?= htmlspecialchars($item['product_name'] ?? 'Product') ?>
                                        </h4>
                                        <?php if (!empty($item['variant_name'])): ?>
                                        <p style="margin: 0 0 8px 0; color: #6b7280; font-size: 13px;">
                                            <i class="fa fa-tag" style="opacity: 0.6;"></i> <?= htmlspecialchars($item['variant_name']) ?>
                                        </p>
                                        <?php endif; ?>
                                        <div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
                                            <span class="<?= $isItemCancelled ? 'order-product-card__price--cancelled' : '' ?>" style="color: #059669; font-weight: 700; font-size: 18px;">
                                                ₹<?= number_format($item['price'] ?? 0, 2) ?>
                                            </span>
                                            <span style="color: #6b7280; font-size: 14px;">
                                                Qty: <strong><?= htmlspecialchars($item['qty'] ?? 1) ?></strong>
                                            </span>
                                            <?php if (isset($item['total_amount']) && $item['total_amount'] > 0): ?>
                                            <span style="color: #374151; font-weight: 600; font-size: 15px;">
                                                Total: ₹<?= number_format($item['total_amount'], 2) ?>
                                            </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if ($isItemCancelled): ?>
                                    <div class="order-product-card__summary">
                                        <span class="order-product-card__badge">Cancelled</span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            
                            <?php if ($hidden_item_count > 0): ?>
                            <button
                                type="button"
                                class="order-products-toggle"
                                data-order-toggle="true"
                                data-more-label="+<?= $hidden_item_count ?> more items"
                                data-less-label="Show fewer items"
                                aria-expanded="false"
                            >
                                <i class="fa fa-box"></i>
                                <span>+<?= $hidden_item_count ?> more items</span>
                            </button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Order Summary & Actions -->
                    <div style="padding: 20px 25px; background: #f9fafb; border-top: 2px solid #e5e7eb;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
                            <div>
                                <p style="margin: 0 0 5px 0; color: #6b7280; font-size: 13px;">Total Amount</p>
                                <div style="font-size: 28px; font-weight: bold; color: <?= $isPrebooking ? '#ff6600' : '#059669' ?>;">
                                    ₹<?= number_format($order['total_amount'] ?? 0, 2) ?>
                                </div>
                            </div>
                            <div style="text-align: right;">
                                <?php if (!$isPrebooking): ?>
                                <p style="margin: 0 0 5px 0; color: #6b7280; font-size: 13px;">
                                    <i class="fa fa-box"></i> <?= htmlspecialchars($order['item_count'] ?? '0') ?> Items
                                </p>
                                <p style="margin: 0; color: #6b7280; font-size: 13px;">
                                    <i class="fa fa-credit-card"></i> <?= htmlspecialchars($order['payment_method'] ?? 'COD') ?>
                                    <span style="color: <?= $order['payment_status'] === 'paid' ? '#059669' : '#f59e0b' ?>; font-weight: 600; margin-left: 5px;">
                                        (<?= ucfirst($order['payment_status'] ?? 'pending') ?>)
                                    </span>
                                </p>
                                <?php else: ?>
                                <p style="margin: 0 0 5px 0; color: #6b7280; font-size: 13px;">
                                    <i class="fa fa-weight"></i> <?= number_format($order['quantity'], 2) ?> kg
                                </p>
                                <p style="margin: 0; color: #6b7280; font-size: 13px;">
                                    <i class="fa fa-calendar-check"></i> Pre-booking Request
                                </p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="order-card-actions">
                            <?php if ($isPrebooking): ?>
                                <?php if ($status === 'pending'): ?>
                                    <button disabled class="order-card-action-btn" style="background: #6b7280; cursor: not-allowed; flex: 1;">
                                        <i class="fa fa-clock"></i> Awaiting Shop Confirmation
                                    </button>
                                    <button onclick="if(confirm('Are you sure you want to cancel this pre-booking?')) window.location.href='ajax/cancel_prebooking.php?id=<?= $order['id'] ?>'" 
                                            class="order-card-action-btn" style="background: #ef4444; flex: 0 0 auto; min-width: 120px;">
                                        <i class="fa fa-times"></i> Cancel
                                    </button>
                                <?php elseif ($status === 'confirmed'): ?>
                                    <a href="checkout.php?prebooking_id=<?= $order['id'] ?>" 
                                       class="order-card-action-btn" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4); flex: 1;">
                                        <i class="fa fa-shopping-cart"></i> Proceed to Checkout
                                    </a>
                                <?php elseif ($status === 'completed'): ?>
                                    <button disabled class="order-card-action-btn" style="background: #10b981; cursor: not-allowed; flex: 1;">
                                        <i class="fa fa-check-circle"></i> Order Completed
                                    </button>
                                <?php elseif ($status === 'cancelled'): ?>
                                    <button disabled class="order-card-action-btn" style="background: #ef4444; cursor: not-allowed; flex: 1;">
                                        <i class="fa fa-times-circle"></i> Cancelled
                                    </button>
                                <?php endif; ?>
                            <?php else: ?>
                                <!-- Regular Order Actions -->
                                <a href="order-details.php?order_id=<?= urlencode($order['id']) ?><?= $embed_query ?>" 
                                   class="order-card-action-btn order-card-action-btn--details">
                                    <i class="fa fa-file-lines"></i> View Details
                                </a>
                                <a href="track-order.php?order_id=<?= urlencode($order['id']) ?><?= $embed_query ?>" 
                                   class="order-card-action-btn order-card-action-btn--track">
                                    <i class="fa fa-location-dot"></i> Track Order
                                </a>
                                <?php if ($status === 'delivered' && !($order['is_reviewed'] ?? 0)): ?>
                                <a href="order-details.php?order_id=<?= urlencode($order['id']) ?><?= $embed_query ?>#review" 
                                   class="order-card-action-btn order-card-action-btn--review">
                                    <i class="fa fa-star"></i> Rate Order
                                </a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
                <?php endforeach; ?>

            </div>
        <?php endif; ?>

        <!-- Quick Help Section -->
        <?php if (!empty($orders)): ?>
        <div style="margin-top: 40px; padding: 35px; background: white; border-radius: 16px; box-shadow: 0 2px 12px rgba(0,0,0,0.08);">
            <h2 style="font-size: 22px; color: #1f2937; margin-bottom: 25px; font-weight: 700;">
                <i class="fa fa-headset" style="color: #667eea;"></i> Need Help with Your Order?
            </h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                <a href="track-order.php<?= $embed_first_query ?>" style="display: flex; align-items: center; gap: 15px; padding: 20px; background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border-radius: 12px; text-decoration: none; color: #1f2937; transition: all 0.3s; border: 1px solid #bbf7d0;">
                    <div style="width: 50px; height: 50px; background: linear-gradient(135deg, #10b981 0%, #059669 100%); border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa fa-location-dot" style="font-size: 24px; color: white;"></i>
                    </div>
                    <div>
                        <div style="font-weight: 700; font-size: 15px; margin-bottom: 3px;">Track Order</div>
                        <div style="font-size: 13px; color: #6b7280;">Check delivery status</div>
                    </div>
                </a>
                <a href="refund.php<?= $embed_first_query ?>" style="display: flex; align-items: center; gap: 15px; padding: 20px; background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); border-radius: 12px; text-decoration: none; color: #1f2937; transition: all 0.3s; border: 1px solid #fde047;">
                    <div style="width: 50px; height: 50px; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa fa-rotate-left" style="font-size: 24px; color: white;"></i>
                    </div>
                    <div>
                        <div style="font-weight: 700; font-size: 15px; margin-bottom: 3px;">Returns & Refunds</div>
                        <div style="font-size: 13px; color: #6b7280;">Return policy</div>
                    </div>
                </a>
                <a href="contact.php<?= $embed_first_query ?>" style="display: flex; align-items: center; gap: 15px; padding: 20px; background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%); border-radius: 12px; text-decoration: none; color: #1f2937; transition: all 0.3s; border: 1px solid #93c5fd;">
                    <div style="width: 50px; height: 50px; background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa fa-headset" style="font-size: 24px; color: white;"></i>
                    </div>
                    <div>
                        <div style="font-weight: 700; font-size: 15px; margin-bottom: 3px;">Customer Support</div>
                        <div style="font-size: 13px; color: #6b7280;">Get instant help</div>
                    </div>
                </a>
                <a href="faq.php<?= $embed_first_query ?>" style="display: flex; align-items: center; gap: 15px; padding: 20px; background: linear-gradient(135deg, #f3e8ff 0%, #e9d5ff 100%); border-radius: 12px; text-decoration: none; color: #1f2937; transition: all 0.3s; border: 1px solid #d8b4fe;">
                    <div style="width: 50px; height: 50px; background: linear-gradient(135deg, #9333ea 0%, #7e22ce 100%); border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa fa-circle-question" style="font-size: 24px; color: white;"></i>
                    </div>
                    <div>
                        <div style="font-weight: 700; font-size: 15px; margin-bottom: 3px;">FAQs</div>
                        <div style="font-size: 13px; color: #6b7280;">Quick answers</div>
                    </div>
                </a>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<script>
document.addEventListener('click', (event) => {
    const toggleButton = event.target.closest('[data-order-toggle="true"]');

    if (!toggleButton) {
        return;
    }

    const productsGrid = toggleButton.closest('.order-products-grid');

    if (!productsGrid) {
        return;
    }

    const hiddenItems = Array.from(productsGrid.querySelectorAll('[data-order-extra-item="true"]'));
    const isExpanded = toggleButton.getAttribute('aria-expanded') === 'true';
    const nextExpanded = !isExpanded;
    const buttonLabel = toggleButton.querySelector('span');

    hiddenItems.forEach((item) => {
        item.classList.toggle('is-hidden', !nextExpanded);
    });

    toggleButton.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');

    if (buttonLabel) {
        buttonLabel.textContent = nextExpanded
            ? (toggleButton.dataset.lessLabel || 'Show fewer items')
            : (toggleButton.dataset.moreLabel || 'Show more items');
    }
});
</script>

<?php if (!$is_embed) {
    require_once __DIR__ . '/includes/footer.php';
} ?>
