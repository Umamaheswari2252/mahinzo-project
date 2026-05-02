<?php
require_once __DIR__ . '/../db.php';

$order_id = (int)($_GET['order_id'] ?? 0);
if ($order_id <= 0) {
    die("Invalid order ID.");
}

// Fetch order
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) {
    die("Order not found.");
}

function mhnz_resolve_order_item_shops(PDO $pdo, array $items): array
{
    $variantIds = [];
    foreach ($items as $item) {
        $currentShopName = trim((string)($item['resolved_shop_name'] ?? ''));
        if ($currentShopName !== '' && strcasecmp($currentShopName, 'Unknown Shop') !== 0) {
            continue;
        }

        $variantId = (int)($item['variant_id'] ?? 0);
        if ($variantId > 0) {
            $variantIds[$variantId] = $variantId;
        }
    }

    if (empty($variantIds)) {
        return $items;
    }

    $variantToShopId = [];
    $variantTablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
    $variantTables = array_map(static fn($row) => (string)$row[0], $variantTablesResult);

    foreach ($variantTables as $tableName) {
        $resolvedVariantIds = array_map('intval', array_keys($variantToShopId));
        $remainingVariantIds = array_values(array_diff(array_values($variantIds), $resolvedVariantIds));
        if (empty($remainingVariantIds)) {
            break;
        }

        try {
            $variantColumns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
            $hasVariantShopId = in_array('shop_id', $variantColumns, true);
            $hasProductId = in_array('product_id', $variantColumns, true);

            $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
            $productsTableExists = false;
            $productsHasShopId = false;

            if ($hasProductId) {
                $productsCheck = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
                if ($productsCheck && $productsCheck->rowCount() > 0) {
                    $productsTableExists = true;
                    $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
                    $productsHasShopId = in_array('shop_id', $productsColumns, true);
                }
            }

            if (!$hasVariantShopId && !($hasProductId && $productsTableExists && $productsHasShopId)) {
                continue;
            }

            $placeholders = implode(',', array_fill(0, count($remainingVariantIds), '?'));
            $shopIdExpr = 'NULL';
            if ($hasVariantShopId && $hasProductId && $productsTableExists && $productsHasShopId) {
                $shopIdExpr = 'COALESCE(v.shop_id, p.shop_id)';
            } elseif ($hasVariantShopId) {
                $shopIdExpr = 'v.shop_id';
            } elseif ($hasProductId && $productsTableExists && $productsHasShopId) {
                $shopIdExpr = 'p.shop_id';
            }

            $query = "
                SELECT
                    v.id AS variant_id,
                    {$shopIdExpr} AS shop_id
                FROM `$tableName` v
                " . ($hasProductId && $productsTableExists ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
                WHERE v.id IN ($placeholders)
            ";

            $stmt = $pdo->prepare($query);
            $stmt->execute($remainingVariantIds);

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $resolvedShopId = (int)($row['shop_id'] ?? 0);
                $resolvedVariantId = (int)($row['variant_id'] ?? 0);
                if ($resolvedShopId > 0 && $resolvedVariantId > 0) {
                    $variantToShopId[$resolvedVariantId] = $resolvedShopId;
                }
            }
        } catch (Exception $e) {
            continue;
        }
    }

    if (empty($variantToShopId)) {
        return $items;
    }

    $shopIds = array_values(array_unique(array_map('intval', array_values($variantToShopId))));
    $shopMap = [];

    if (!empty($shopIds)) {
        $shopPlaceholders = implode(',', array_fill(0, count($shopIds), '?'));
        $shopStmt = $pdo->prepare(" 
            SELECT
                id,
                shop_name,
                CONCAT_WS(', ',
                    NULLIF(building_number, ''),
                    NULLIF(street, ''),
                    NULLIF(area, ''),
                    NULLIF(city, ''),
                    NULLIF(state, ''),
                    NULLIF(pincode, '')
                ) AS shop_address,
                shop_phone
            FROM shops
            WHERE id IN ($shopPlaceholders)
        ");
        $shopStmt->execute($shopIds);

        foreach ($shopStmt->fetchAll(PDO::FETCH_ASSOC) as $shopRow) {
            $shopMap[(int)$shopRow['id']] = $shopRow;
        }
    }

    foreach ($items as &$item) {
        $currentShopName = trim((string)($item['resolved_shop_name'] ?? ''));
        $isUnknown = ($currentShopName === '' || strcasecmp($currentShopName, 'Unknown Shop') === 0);
        if (!$isUnknown) {
            continue;
        }

        $variantId = (int)($item['variant_id'] ?? 0);
        $shopId = (int)($variantToShopId[$variantId] ?? 0);
        if ($shopId <= 0 || !isset($shopMap[$shopId])) {
            continue;
        }

        $resolvedShop = $shopMap[$shopId];
        $item['resolved_shop_name'] = $resolvedShop['shop_name'] ?? $item['resolved_shop_name'];

        if (trim((string)($item['shop_address'] ?? '')) === '') {
            $item['shop_address'] = $resolvedShop['shop_address'] ?? '';
        }
        if (trim((string)($item['shop_phone'] ?? '')) === '') {
            $item['shop_phone'] = $resolvedShop['shop_phone'] ?? '';
        }
    }
    unset($item);

    return $items;
}

// Fetch items with shop details (fallback to orders.shop_id when order_items.shop_id is NULL)
$stmt = $pdo->prepare("
    SELECT oi.*,
           COALESCE(
               NULLIF(oi.shop_name, ''),
               s.shop_name,
               os.shop_name,
               'Unknown Shop'
           ) AS resolved_shop_name,
           COALESCE(
               CONCAT_WS(', ',
                   NULLIF(s.building_number, ''),
                   NULLIF(s.street, ''),
                   NULLIF(s.area, ''),
                   NULLIF(s.city, ''),
                   NULLIF(s.state, ''),
                   NULLIF(s.pincode, '')
               ),
               CONCAT_WS(', ',
                   NULLIF(os.building_number, ''),
                   NULLIF(os.street, ''),
                   NULLIF(os.area, ''),
                   NULLIF(os.city, ''),
                   NULLIF(os.state, ''),
                   NULLIF(os.pincode, '')
               )
           ) AS shop_address,
           COALESCE(s.shop_phone, os.shop_phone) AS shop_phone
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    LEFT JOIN shops s  ON s.id  = oi.shop_id
    LEFT JOIN shops os ON os.id = o.shop_id
    WHERE oi.order_id = ?
    ORDER BY COALESCE(oi.shop_id, o.shop_id) ASC, oi.id ASC
");
$stmt->execute([$order_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Backfill missing shop details from variant/product tables for older orders.
$items = mhnz_resolve_order_item_shops($pdo, $items);

// Generate consistent order number
$display_order_number = generate_order_number($order['id'], $order['created_at']);

// Group by shop
$shops = [];
foreach ($items as $item) {
    $sname = trim((string)($item['resolved_shop_name'] ?? ''));
    if ($sname === '') {
        $sname = 'Unknown Shop';
    }
    if (!isset($shops[$sname])) {
        $shops[$sname] = [
            'items'        => [],
            'shop_total'   => 0.0,
            'shop_address' => $item['shop_address'] ?? '',
            'shop_phone'   => $item['shop_phone'] ?? '',
        ];
    }
    $qty   = (float)($item['qty'] ?? 1);
    $price = (float)($item['price'] ?? 0);
    $shops[$sname]['items'][]    = $item;
    $shops[$sname]['shop_total'] += $qty * $price;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Preview – <?= htmlspecialchars($display_order_number) ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Times New Roman', Times, serif;
            background: linear-gradient(135deg, #d4d9eb 0%, #9c8fa9 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .page-wrapper {
            max-width: 860px;
            margin: 0 auto;
        }

        /* ---- top bar ---- */
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .top-bar h1 {
            color: #fff;
            font-size: 1.4rem;
        }
        .top-bar-actions { display: flex; gap: 10px; }

        /* ---- buttons ---- */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 10px 18px;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: opacity .2s;
        }
        .btn:hover { opacity: .85; }
        .btn-back    { background: rgba(255,255,255,0.25); color: #fff; }
        .btn-print   { background: #10b981; color: #fff; font-size: 1rem; padding: 12px 28px; }

        /* ---- card ---- */
        .card {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 8px 32px rgba(0,0,0,.15);
            margin-bottom: 20px;
            overflow: hidden;
        }

        .card-header {
            padding: 16px 22px;
            font-size: 1rem;
            font-weight: 700;
            color: #fff;
        }
        .card-header.purple { background: linear-gradient(90deg,#667eea,#764ba2); }
        .card-header.teal   { background: linear-gradient(90deg,#06b6d4,#0891b2); }
        .card-header.orange { background: linear-gradient(90deg,#f59e0b,#d97706); }

        .card-body { padding: 20px 22px; }

        /* ---- order meta grid ---- */
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 14px;
        }
        .meta-item label {
            display: block;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #6b7280;
            margin-bottom: 4px;
        }
        .meta-item span {
            font-size: 0.95rem;
            color: #111827;
            font-weight: 600;
        }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.78rem;
            font-weight: 700;
        }
        .badge-online  { background:#dbeafe; color:#1d4ed8; }
        .badge-cod     { background:#fef3c7; color:#92400e; }
        .badge-paid    { background:#d1fae5; color:#065f46; }
        .badge-pending { background:#fef9c3; color:#713f12; }
        .badge-processing { background:#e0e7ff; color:#3730a3; }
        .badge-shipped { background:#ede9fe; color:#5b21b6; }
        .badge-delivered { background:#d1fae5; color:#065f46; }
        .badge-cancelled { background:#fee2e2; color:#991b1b; }

        /* ---- shop section ---- */
        .shop-block { margin-bottom: 24px; }
        .shop-block:last-child { margin-bottom: 0; }

        .shop-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f3f4f6;
            border-left: 4px solid #764ba2;
            padding: 10px 14px;
            border-radius: 6px;
            margin-bottom: 10px;
            flex-wrap: wrap;
            gap: 6px;
        }
        .shop-title .shop-name {
            font-weight: 700;
            font-size: 1rem;
            color: #374151;
        }
        .shop-title .shop-meta {
            font-size: 0.8rem;
            color: #6b7280;
        }
        .shop-title .shop-total {
            font-weight: 700;
            color: #764ba2;
            font-size: 0.95rem;
        }

        table.items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }
        table.items-table thead th {
            background: #f9fafb;
            padding: 10px 12px;
            text-align: left;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #6b7280;
            border-bottom: 1px solid #e5e7eb;
        }
        table.items-table thead th:last-child { text-align: right; }
        table.items-table tbody td {
            padding: 10px 12px;
            border-bottom: 1px solid #f3f4f6;
            color: #1f2937;
        }
        table.items-table tbody td:last-child { text-align: right; font-weight: 600; }
        table.items-table tbody tr:last-child td { border-bottom: none; }

        /* ---- grand total row ---- */
        .grand-total-bar {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 20px;
            padding: 14px 22px;
            background: #f9fafb;
            border-top: 2px solid #e5e7eb;
            flex-wrap: wrap;
        }
        .grand-total-bar .gt-label {
            font-size: 0.85rem;
            color: #6b7280;
            font-weight: 600;
        }
        .grand-total-bar .gt-value {
            font-size: 1.3rem;
            font-weight: 800;
            color: #10b981;
        }

        /* ---- print footer ---- */
        .print-footer {
            text-align: center;
            padding: 24px 0 6px;
        }

        @media (max-width: 600px) {
            .meta-grid { grid-template-columns: 1fr 1fr; }
        }

        /* Print Styles */
        @media print {
            body {
                background: white !important;
                color: black !important;
                font-family: 'Times New Roman', Times, serif;
                margin: 0;
                padding: 0;
            }

            .page-wrapper {
                max-width: none;
                margin: 0;
                padding: 10px;
            }

            .top-bar {
                display: none !important;
            }

            .card {
                background: white !important;
                box-shadow: none !important;
                border: 1px solid #ccc !important;
                margin-bottom: 15px;
                page-break-inside: avoid;
            }

            .card-header {
                background: #f0f0f0 !important;
                color: black !important;
                border-bottom: 1px solid #ccc !important;
                padding: 12px 15px;
            }

            .card-body {
                padding: 15px;
            }

            .badge {
                background: #f0f0f0 !important;
                color: black !important;
                border: 1px solid #ccc !important;
            }

            .shop-title {
                background: #f8f8f8 !important;
                border-left: 4px solid #666 !important;
                color: black !important;
            }

            .shop-name {
                color: black !important;
            }

            .shop-meta {
                color: #666 !important;
            }

            .shop-total {
                color: black !important;
            }

            table.items-table thead th {
                background: #f0f0f0 !important;
                color: black !important;
                border-bottom: 2px solid #ccc !important;
            }

            table.items-table tbody td {
                color: black !important;
                border-bottom: 1px solid #ddd !important;
            }

            .grand-total-bar {
                background: #f8f8f8 !important;
                border-top: 2px solid #ccc !important;
                color: black !important;
            }

            .gt-label {
                color: #666 !important;
            }

            .gt-value {
                color: black !important;
            }

            .print-footer {
                display: none !important;
            }

            /* Ensure all text is black */
            * {
                color: black !important;
                background: white !important;
            }

            /* Hide any colored backgrounds */
            .badge-online, .badge-cod, .badge-paid, .badge-pending,
            .badge-processing, .badge-shipped, .badge-delivered, .badge-cancelled {
                background: #f0f0f0 !important;
                color: black !important;
                border: 1px solid #ccc !important;
            }
        }
    </style>
</head>
<body>
<div class="page-wrapper">

    <!-- Top bar -->
    <div class="top-bar">
        <h1>🖨️ Print Preview</h1>
        <div class="top-bar-actions">
            <a href="order_master_list.php" class="btn btn-back">← Back to Orders</a>
        </div>
    </div>

    <!-- Order Info Card -->
    <div class="card">
        <div class="card-header purple">Order Details – <?= htmlspecialchars($display_order_number) ?></div>
        <div class="card-body">
            <div class="meta-grid">
                <div class="meta-item">
                    <label>Order Number</label>
                    <span><?= htmlspecialchars($display_order_number) ?></span>
                </div>
                <div class="meta-item">
                    <label>Date</label>
                    <span><?= htmlspecialchars(date('d-m-Y h:i A', strtotime($order['created_at']))) ?></span>
                </div>
                <div class="meta-item">
                    <label>Customer</label>
                    <span><?= htmlspecialchars($order['customer_name'] ?? '—') ?></span>
                </div>
                <div class="meta-item">
                    <label>Phone</label>
                    <span><?= htmlspecialchars($order['customer_phone'] ?? '—') ?></span>
                </div>
                <div class="meta-item">
                    <label>Payment</label>
                    <span>
                        <span class="badge badge-<?= strtolower($order['payment_method'] ?? 'cod') ?>">
                            <?= strtoupper(htmlspecialchars($order['payment_method'] ?? 'COD')) ?>
                        </span>
                        &nbsp;
                        <span class="badge badge-<?= strtolower($order['payment_status'] ?? 'pending') ?>">
                            <?= strtolower(htmlspecialchars($order['payment_status'] ?? 'pending')) ?>
                        </span>
                    </span>
                </div>
                <div class="meta-item">
                    <label>Status</label>
                    <span>
                        <span class="badge badge-<?= strtolower($order['order_status'] ?? 'pending') ?>">
                            <?= ucfirst(htmlspecialchars($order['order_status'] ?? 'pending')) ?>
                        </span>
                    </span>
                </div>
                <div class="meta-item" style="grid-column: 1 / -1;">
                    <label>Delivery Address</label>
                    <span><?= htmlspecialchars(trim(implode(', ', array_filter([
                        $order['address']  ?? '',
                        $order['city']     ?? '',
                        $order['state']    ?? '',
                        $order['pincode']  ?? '',
                    ])))) ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Shop-wise Items Card -->
    <div class="card">
        <div class="card-header teal">🏪 Shop-wise Items</div>
        <div class="card-body">
            <?php if (empty($shops)): ?>
                <p style="color:#6b7280;text-align:center;padding:20px 0;">No items found for this order.</p>
            <?php else: ?>
                <?php foreach ($shops as $shopName => $shopData): ?>
                <div class="shop-block">
                    <div class="shop-title">
                        <div>
                            <div class="shop-name">🏪 <?= htmlspecialchars($shopName) ?></div>
                            <?php if (!empty($shopData['shop_address']) || !empty($shopData['shop_phone'])): ?>
                            <div class="shop-meta">
                                <?php if (!empty($shopData['shop_address'])): ?>
                                    📍 <?= htmlspecialchars($shopData['shop_address']) ?>
                                <?php endif; ?>
                                <?php if (!empty($shopData['shop_phone'])): ?>
                                    &nbsp;|&nbsp; 📞 <?= htmlspecialchars($shopData['shop_phone']) ?>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="shop-total">Shop Total: ₹<?= number_format($shopData['shop_total'], 2) ?></div>
                    </div>

                    <table class="items-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Product</th>
                                <th>Variant</th>
                                <th>Qty</th>
                                <th>Price</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $sno = 1; foreach ($shopData['items'] as $item): ?>
                            <tr>
                                <td><?= $sno++ ?></td>
                                <td><?= htmlspecialchars($item['product_name'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($item['variant_name'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($item['qty'] ?? 1) ?></td>
                                <td>₹<?= number_format((float)($item['price'] ?? 0), 2) ?></td>
                                <td>₹<?= number_format((float)($item['qty'] ?? 1) * (float)($item['price'] ?? 0), 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Grand Total -->
        <div class="grand-total-bar">
            <?php if (!empty($order['delivery_charges']) && (float)$order['delivery_charges'] > 0): ?>
            <div>
                <span class="gt-label">Delivery:</span>
                <span style="font-weight:700;color:#374151;"> ₹<?= number_format((float)$order['delivery_charges'], 2) ?></span>
            </div>
            <?php endif; ?>
            <?php if (!empty($order['discount_amount']) && (float)$order['discount_amount'] > 0): ?>
            <div>
                <span class="gt-label">Discount:</span>
                <span style="font-weight:700;color:#ef4444;"> -₹<?= number_format((float)$order['discount_amount'], 2) ?></span>
            </div>
            <?php endif; ?>
            <div>
                <span class="gt-label">Grand Total:</span>
                <span class="gt-value"> ₹<?= number_format((float)($order['total_amount'] ?? 0), 2) ?></span>
            </div>
        </div>
    </div>

    <!-- Print Button -->
    <div class="print-footer">
        <button onclick="window.print()" class="btn btn-print">
            🖨️ &nbsp; Print Bill (Browser Print)
        </button>
        &nbsp;&nbsp;
        <a href="escpos_print.php?order_id=<?= $order_id ?>" class="btn btn-print" style="background: #6b7280;">
            🖨️ &nbsp; Print Bill (ESC/POS Thermal)
        </a>
    </div>

</div>
</body>
</html>
