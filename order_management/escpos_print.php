<?php
require __DIR__ . "/../vendor/autoload.php";
require __DIR__ . "/../db.php";

use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;

// ------------------------
// CONFIG
// ------------------------
// Use the Windows shared printer name, not the display name.
// Your printer is shared on Windows as "RP3200".
$printerName = "RP3200";


// ------------------------
// INPUT
// ------------------------
$bill_id  = (int)($_GET["bill_id"]  ?? 0);
$order_id = (int)($_GET["order_id"] ?? 0);
$isOrderPrint = $order_id > 0;

if ($bill_id <= 0 && $order_id <= 0) {
    die("Invalid bill id or order id");
}

function mhnz_resolve_unknown_order_item_shops(PDO $pdo, array $items): array
{
    $variantIds = [];
    foreach ($items as $item) {
        $shopName = trim((string)($item['shop_name'] ?? ''));
        if ($shopName !== '' && strcasecmp($shopName, 'Unknown Shop') !== 0) {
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
                    NULLIF(landmark, ''),
                    NULLIF(city, ''),
                    NULLIF(district, ''),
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
        $shopName = trim((string)($item['shop_name'] ?? ''));
        $isUnknown = ($shopName === '' || strcasecmp($shopName, 'Unknown Shop') === 0);
        if (!$isUnknown) {
            continue;
        }

        $variantId = (int)($item['variant_id'] ?? 0);
        $shopId = (int)($variantToShopId[$variantId] ?? 0);
        if ($shopId <= 0 || !isset($shopMap[$shopId])) {
            continue;
        }

        $resolvedShop = $shopMap[$shopId];
        $item['shop_name'] = $resolvedShop['shop_name'] ?? $item['shop_name'];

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

/**
 * 🔥 NEW FUNCTION: Fetch purchase_price for variant IDs from variants tables
 */
function mhnz_fetch_purchase_prices(PDO $pdo, array $items): array
{
    $variantIds = [];
    foreach ($items as $item) {
        $variantId = (int)($item['variant_id'] ?? 0);
        if ($variantId > 0) {
            $variantIds[$variantId] = $variantId;
        }
    }

    if (empty($variantIds)) {
        return $items;
    }

    $variantToPurchasePrice = [];
    $variantTablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
    $variantTables = array_map(static fn($row) => (string)$row[0], $variantTablesResult);

    foreach ($variantTables as $tableName) {
        $resolvedVariantIds = array_keys($variantToPurchasePrice);
        $remainingVariantIds = array_values(array_diff(array_values($variantIds), $resolvedVariantIds));
        
        if (empty($remainingVariantIds)) {
            break;
        }

        try {
            $variantColumns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
            $hasPurchasePrice = in_array('purchase_price', $variantColumns, true);
            
            if (!$hasPurchasePrice) {
                continue;
            }

            $placeholders = implode(',', array_fill(0, count($remainingVariantIds), '?'));
            $query = "
                SELECT
                    id AS variant_id,
                    COALESCE(purchase_price, 0) AS purchase_price
                FROM `$tableName`
                WHERE id IN ($placeholders)
            ";

            $stmt = $pdo->prepare($query);
            $stmt->execute($remainingVariantIds);

            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $variantId = (int)($row['variant_id'] ?? 0);
                $purchasePrice = (float)($row['purchase_price'] ?? 0);
                if ($variantId > 0) {
                    $variantToPurchasePrice[$variantId] = $purchasePrice;
                }
            }
        } catch (Exception $e) {
            continue;
        }
    }

    // Update items with purchase prices
    foreach ($items as &$item) {
        $variantId = (int)($item['variant_id'] ?? 0);
        if ($variantId > 0 && isset($variantToPurchasePrice[$variantId])) {
            $item['purchase_price'] = $variantToPurchasePrice[$variantId];
        } else {
            $item['purchase_price'] = 0.00;
        }
    }
    unset($item);

    return $items;
}

// ------------------------
// MODE: ORDER (from order management)
// ------------------------
if ($order_id > 0) {

    // Fetch order header
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        die("Order not found.");
    }

    // Build bill-compatible array from order
    $bill = [
        'id'               => $order['id'],
        'bill_no'          => generate_order_number($order['id'], $order['created_at'] ?? null),
        'customer_name'    => $order['customer_name'] ?? '',
        'customer_phone'   => $order['customer_phone'] ?? '',
        'customer_address' => trim(implode(', ', array_filter([
            $order['address']  ?? '',
            $order['city']     ?? '',
            $order['state']    ?? '',
            $order['pincode']  ?? '',
        ]))),
        'subtotal'         => (float)($order['subtotal'] ?? $order['total_amount'] ?? 0),
        'discount'         => (float)($order['discount_amount'] ?? 0),
        'tax_percent'      => 0.0,
        'delivery_charges' => (float)($order['delivery_charges'] ?? 0),
        'total'            => (float)($order['total_amount'] ?? 0),
        'payment_method'   => $order['payment_method'] ?? 'ONLINE',
        'payment_mode'     => $order['payment_method'] ?? 'ONLINE',
        'created_at'       => $order['created_at'] ?? date('Y-m-d H:i:s'),
    ];

    // Fetch order items with shop address/phone AND purchase_price from variants
    $sql = "
    SELECT oi.*,
           COALESCE(NULLIF(oi.shop_name, ''), s.shop_name, os.shop_name, 'Unknown Shop') AS shop_name,
           COALESCE(
               CONCAT_WS(', ',
                   NULLIF(s.building_number, ''),
                   NULLIF(s.street, ''),
                   NULLIF(s.area, ''),
                   NULLIF(s.landmark, ''),
                   NULLIF(s.city, ''),
                   NULLIF(s.district, ''),
                   NULLIF(s.state, ''),
                   NULLIF(s.pincode, '')
               ),
               CONCAT_WS(', ',
                   NULLIF(os.building_number, ''),
                   NULLIF(os.street, ''),
                   NULLIF(os.area, ''),
                   NULLIF(os.landmark, ''),
                   NULLIF(os.city, ''),
                   NULLIF(os.district, ''),
                   NULLIF(os.state, ''),
                   NULLIF(os.pincode, '')
               )
           ) AS shop_address,
           COALESCE(s.shop_phone, os.shop_phone) AS shop_phone,
           COALESCE(oi.purchase_price, 0.00) AS purchase_price
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
    LEFT JOIN shops s ON s.id = oi.shop_id
    LEFT JOIN shops os ON os.id = o.shop_id
    WHERE oi.order_id = ?
    ORDER BY COALESCE(oi.shop_id, o.shop_id) ASC, oi.id ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$order_id]);
    $raw_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Backfill unknown shop rows using variant->shop mapping.
    $raw_items = mhnz_resolve_unknown_order_item_shops($pdo, $raw_items);
    
    // 🔥 Fetch purchase prices from variants tables AS FALLBACK (for old orders without purchase_price)
    // New orders will have purchase_price already stored in order_items table
    $raw_items = mhnz_fetch_purchase_prices($pdo, $raw_items);

    // Normalize to bill_items-compatible structure
    $items = [];
    foreach ($raw_items as $oi) {
        $items[] = [
            'product_name'  => $oi['product_name'] ?? '',
            'variant_name'  => $oi['variant_name'] ?? '',
            'qty'           => (float)($oi['qty'] ?? 1),
            'price'         => (float)($oi['price'] ?? 0),
            'purchase_price' => (float)($oi['purchase_price'] ?? 0),
            'variant_id'    => $oi['variant_id'] ?? null,
            'shop_name'     => $oi['shop_name'],
            'shop_id'       => $oi['shop_id'] ?? null,
            'shop_address'  => $oi['shop_address'] ?? '',
            'shop_phone'    => $oi['shop_phone'] ?? '',
        ];
    }

    $redirect_url = '../order_management/order_master_list.php?printed=1';

} else {

// ------------------------
// MODE: BILL (from billing management)
// ------------------------

// Fetch bill header
$stmt = $pdo->prepare("SELECT * FROM bills WHERE id = ?");
$stmt->execute([$bill_id]);
$bill = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$bill) {
    die("Bill not found.");
}

// Fetch bill items WITH purchase_price from variants table
$sql = "
SELECT bi.*,
       COALESCE(NULLIF(bi.shop_name, ''), s.shop_name, 'Unknown Shop') AS shop_name,
       CONCAT_WS(', ',
           NULLIF(s.building_number, ''),
           NULLIF(s.street, ''),
           NULLIF(s.area, ''),
           NULLIF(s.landmark, ''),
           NULLIF(s.city, ''),
           NULLIF(s.district, ''),
           NULLIF(s.state, ''),
           NULLIF(s.pincode, '')
       ) AS shop_address,
       s.shop_phone AS shop_phone,
       0.00 AS purchase_price
FROM bill_items bi
LEFT JOIN shops s ON s.id = bi.shop_id
WHERE bi.bill_id = ?
ORDER BY bi.id ASC
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$bill_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 🔥 Fetch purchase prices from variants tables for bill items
$items = mhnz_fetch_purchase_prices($pdo, $items);

    $redirect_url = 'billing.php?printed=1';

} // end mode switch

// ------------------------
// GROUP ITEMS BY SHOP
// ------------------------
$shops = []; // shop_name => ['items' => [], 'shop_total' => float, 'shop_address', 'shop_phone']
$grand_shops_total = 0.0;
$calc_subtotal = 0.0;

foreach ($items as $it) {
    $sname = trim($it['shop_name'] ?: 'Unknown Shop');

    if (!isset($shops[$sname])) {
        $shops[$sname] = [
            'items'        => [],
            'shop_total'   => 0.0,
            'shop_address' => $it['shop_address'] ?? '',
            'shop_phone'   => $it['shop_phone'] ?? ''
        ];
    }

    $qty             = (float)($it['qty'] ?? 0);
    $price           = (float)($it['price'] ?? 0);
    $purchase_price  = (float)($it['purchase_price'] ?? 0);
    $variant_id      = $it['variant_id'] ?? null;
    
    // Use final selling price for line total calculations
    $line_total = $qty * $price;

    $shops[$sname]['items'][] = [
        'product_name'   => $it['product_name'] ?? '',
        'variant_name'   => $it['variant_name'] ?? '',
        'qty'            => $qty,
        'price'          => $price,
        'purchase_price' => $purchase_price,
        'variant_id'     => $variant_id,
        'line_total'     => $line_total,
    ];

    $shops[$sname]['shop_total'] += $line_total;
    $grand_shops_total           += $line_total;
    $calc_subtotal               += $line_total;
}

// ------------------------
// TOTALS (MATCH print_bill.php LOGIC)
// ------------------------
$subtotal        = isset($bill['subtotal']) ? (float)$bill['subtotal'] : $calc_subtotal;
$tax_percent     = isset($bill['tax_percent']) ? (float)$bill['tax_percent'] : 0.0;
$tax_total       = $subtotal * $tax_percent / 100;
$delivery_fee    = isset($bill['delivery_charges']) ? (float)$bill['delivery_charges'] : 0.0;
$grand_total     = isset($bill['total']) ? (float)$bill['total'] : ($subtotal + $tax_total + $delivery_fee);

// ------------------------
// COMPANY INFO (SAME AS print_bill.php)
// ------------------------
$company = [
    'name'   => 'MAHINZO',
    'addr1'  => '23A, Old Busstand Road',
    'addr2'  => 'Aruppukottai',
    'city'   => 'Tamil Nadu - 626101',
    'phone'  => '9876543210',
    'footer' => 'THANK YOU - VISIT AGAIN!!!!'
];

// ------------------------
// HELPER FUNCTIONS
// ------------------------
function billDate(array $bill): string
{
    return date('d-m-Y H:i', strtotime($bill['created_at'] ?? 'now'));
}

function lineSep(): string
{
    // 32 characters
    return str_repeat('-', 32) . "\n";
}
function lineNormal(Printer $printer) {
    $printer->selectPrintMode(); // remove bold / double height / double width
    $printer->text(str_repeat("-", 32) . "\n");
}


function formatQty(float $qty): string
{
    // same idea as print_bill.php
    $s = number_format($qty, 3, '.', '');
    $s = rtrim(rtrim($s, '0'), '.');
    return $s === '' ? '0' : $s;
}

/**
 * One-line item row (truncates name to 14 chars)
 * Layout (32 chars total):
 * %-14s %3s %6s %6s
 * 14 + 1 + 3 + 1 + 6 + 1 + 6 = 32
 */
function printItemRow(Printer $printer, $sno, string $name, float $qty, float $rate, float $value): void
{
    $name = substr($name, 0, 14);

    $qtyStr   = formatQty($qty);
    $rateStr  = number_format($rate, 2, '.', '');
    $valueStr = number_format($value, 2, '.', '');

    $line = sprintf(
        "%-3s %-14s %4s %8s %8s\n",  // <-- %-3s instead of %-3d
        $sno,                         // <-- now accepts "1." "2." "3."
        $name,
        $qtyStr,
        $rateStr,
        $valueStr
    );

    $printer->text($line);
}



function pageEnd(Printer $printer): void
{
    // give enough feed before cut on RP3220
    $printer->feed(5);
    $printer->cut(Printer::CUT_FULL);
    $printer->pulse();
}

/**
 * Print company header (same for every page)
 */
function printCompanyHeader(Printer $printer, array $company): void
{
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(
    Printer::MODE_DOUBLE_WIDTH |
    Printer::MODE_DOUBLE_HEIGHT |
    Printer::MODE_EMPHASIZED
);
$printer->text("M A H I N Z O\n");
$printer->selectPrintMode();

 // LINE AFTER MAHINZO
    lineNormal($printer);

    // COMPANY LEGAL NAME (Professional bold)
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_EMPHASIZED); // bold
    $printer->text("MAHIN RETAILS PVT LTD\n");
    $printer->selectPrintMode();

// ADDRESS (Small + Bold + Center) — NO EXTRA SPACE
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(
    Printer::MODE_FONT_B |
    Printer::MODE_EMPHASIZED
);
$printer->setLineSpacing(30);   // RESET to normal spacing

$printer->text("23A, Old Busstand Road\n");
$printer->text("Aruppukottai\n");
$printer->text("Tamil Nadu - 626101\n");
$printer->text("Phone: 9962820101\n \n");



// RESET print mode back to normal
$printer->selectPrintMode();

}

/**
 * CUSTOMER / MERCHANT BILL (full bill)
 */
function printFullBillCopy(
    Printer $printer,
    array $company,
    array $bill,
    array $items,
    float $grand_total,
    string $mode = 'CUSTOMER'
): void {
    $printer->setLineSpacing(30); // reset spacing before header
    printCompanyHeader($printer, $company);
    // BILL TITLE
$printer->setJustification(Printer::JUSTIFY_CENTER);

// Turn OFF bold (reset to normal)
//$printer->selectPrintMode();


// ================================
// CUSTOMER DETAILS (CENTERED + ALIGNED)
// ================================

// Top separator (center-safe)
$printer->setJustification(Printer::JUSTIFY_CENTER);


// Reduce line spacing inside block
$printer->setLineSpacing(4);

// Bold small text
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

// CENTER every line
$printer->setJustification(Printer::JUSTIFY_CENTER);

//
// --- LINE 1 (Bill No + Date) ----
//  
$left  = sprintf("Bill No : %-8s", $bill['bill_no']);
$right = "   Date : " . billDate($bill);

// 32-char center formatted line
$line1 = sprintf("%-10s%-22s", substr($left, 0, 20), substr($right, 0, 20));
$printer->text($line1 . "\n");

$printer->text(str_repeat("-", 44) . "\n"); 
//
// --- LINE 2 (Customer + Phone) ---
//
$customerName  = substr(($bill['customer_name'] ?: 'CASH'), 0, 10);
$customerPhone = $bill['customer_phone'] ?: '-';
$left  = sprintf("Cust    :  %-8s", $customerName);
$right = "    Phone: ".$customerPhone;

$line2 = sprintf("%-10s%-22s", substr($left, 0, 20), substr($right, 0, 20));
$printer->text($line2 . "\n");

//
// --- LINE 3 (Address, MORE LEFT aligned) ---
//
$printer->setJustification(Printer::JUSTIFY_LEFT);
if (!empty($bill['customer_address'])) {

    // Wrap at 24 characters
    $wrapped = wordwrap($bill['customer_address'],24, "\n");
    $lines   = explode("\n", $wrapped);

    // FIRST LINE
    $printer->text("       Address :  " . $lines[0] . "\n");

    // NEXT LINES (6 spaces)
    for ($i = 1; $i < count($lines); $i++) {
        $printer->text("             " . $lines[$i] . "\n");
    }
    
}
$printer->setJustification(Printer::JUSTIFY_CENTER);
// Restore spacing
$printer->setLineSpacing(30);
$printer->text(str_repeat("-", 44) . "\n"); 
// Bottom separator


// Reset font
$printer->selectPrintMode();



    /// ================================
// TABLE HEADER (Small + Bold + Center, NO EXTRA SPACE)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);

// Small + Bold
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

// Header
$header = sprintf("%-3s %-14s %4s %8s %8s", "SNo", "Particulars", "Qty", "Rate", "Value");
$printer->text($header . "\n");

// Line under header (no extra line space)
$printer->selectPrintMode();
lineNormal($printer);


// ================================
// TABLE ITEMS (Small + Bold + Center, NO EXTRA SPACE)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
//$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
$printer->selectPrintMode(Printer::MODE_FONT_B);
$sno = 1;
foreach ($items as $it) {

    $product = trim($it['product_name'] ?? '');
    $variant = $it['variant_name'] ?? ($it['pv_variant_label'] ?? '');
    $name    = trim($product . ($variant ? " - {$variant}" : ''));

    $qty        = (float)$it['qty'];
    $price      = (float)$it['price'];
    $line_total = $qty * $price;

    printItemRow($printer, $sno . ".", $name, $qty, $price, $line_total);
    $sno++;
}


// Reset back to normal
$printer->selectPrintMode();
$printer->text(lineSep());
// ================================
// TOTAL ITEMS, TOTAL QTY, TOTAL RS (ONE LINE)
// ================================
$totalItems = count($items);
$totalQty = 0;
$totalRs  = 0;

foreach ($items as $it) {
    $totalQty += (float)$it['qty'];
    $totalRs  += ((float)$it['qty'] * (float)$it['price']);
}

$printer->setJustification(Printer::JUSTIFY_LEFT);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

// FORMAT: Items: X   Qty: Y   Rs: Z
$lineTotals = sprintf(
    "%-14s %-16s %s",
    "       Items: " . $totalItems,
    "        Qty: " . number_format($totalQty),
    "      Rs: " . number_format($totalRs, 2)
);

$printer->text($lineTotals . "\n");
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->text("\n");

// Reset
$printer->selectPrintMode();

// ================================
// Delivery Fee (if applicable)
// ================================
$delivery_fee = isset($bill['delivery_charges']) ? (float)$bill['delivery_charges'] : 0.0;
if ($delivery_fee > 0) {
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
    $printer->text("Delivery Fee: Rs. " . number_format($delivery_fee, 2) . "\n");
    $printer->selectPrintMode();
    $printer->text("\n");
}

// ================================
// Grand Total (SMALL + BOLD)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_EMPHASIZED);
$printer->text("   Grand Total: Rs. " . number_format($grand_total, 2) . "\n");
//$printer->selectPrintMode(Printer::MODE_FONT_B| Printer::MODE_EMPHASIZED);
$printer->selectPrintMode();
//$printer->text(str_repeat("-", 32) . "\n");
$printer->text("\n");

// ================================
// Payment Mode (SMALL + BOLD)
// ================================
$paymentMode = strtoupper($bill['payment_mode'] ?? 'ONLINE');
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
$printer->text("Payment: {$paymentMode}\n");
$printer->selectPrintMode();
//$printer->text(str_repeat("-", 32) . "\n");
$printer->text("\n");

// ================================
// BILL TYPE (SMALL + BOLD)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
$printer->text("******** MAHINZO - " . ($mode === 'CUSTOMER' ? "CUSTOMER BILL ********" : "MERCHANT BILL ********") . "\n");
$printer->selectPrintMode();

lineNormal($printer);

// ================================
// Footer (SMALL + BOLD)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
$printer->text($company['footer'] . "\n");
$printer->selectPrintMode();

lineNormal($printer);

// CENTER everything
$printer->setJustification(Printer::JUSTIFY_CENTER);


// ---- Small neat barcode WITHOUT TEXT ----
// Make it small & neat
$printer->setBarcodeWidth(2);      // thin
$printer->setBarcodeHeight(50);    // short

// No text below barcode
$printer->setBarcodeTextPosition(Printer::BARCODE_TEXT_NONE);

// Code128 formatting for your printer version
$barcode = "{B" . $bill['bill_no'];

// Print only the barcode
$printer->barcode($barcode, Printer::BARCODE_CODE128);
// 👉 Add one line spacing below barcode
$printer->text("\n");
// Print Bill line (SMALL FONT)
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B); // small font
$printer->text("Bill: {$bill['bill_no']} | " . billDate($bill) . "\n");
$printer->selectPrintMode(); // reset

$printer->feed(1);
pageEnd($printer);
}




/**
 * DELIVERY BILL PER SHOP
 */
function printDeliveryShopCopy(
    Printer $printer,
    array $company,
    array $bill,
    string $shop_name,
    array $shop_data
): void {

    // HEADER
   // MAHINZO header (same as customer/merchant bill)
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(
    Printer::MODE_DOUBLE_WIDTH |
    Printer::MODE_DOUBLE_HEIGHT |
    Printer::MODE_EMPHASIZED
);
$printer->text("M A H I N Z O\n");
$printer->selectPrintMode();

lineNormal($printer);

// Delivery Bill Title
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_EMPHASIZED);
$printer->text("MAHIN RETAILS PVT LTD\n");
$printer->text("\n");
$printer->selectPrintMode();
//lineNormal($printer);

  // ================================
// BILL DETAILS (Small + Bold + Center)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

// Bill No + Date in same line
$billNo = $bill['bill_no'];
$billDate = billDate($bill);

// Create one clean line
$printer->text("  Bill No: $billNo | Date: $billDate\n");

// underline
$printer->selectPrintMode();
lineNormal($printer);


// ================================
// SHOP DETAILS (Small + Bold + Center)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

// Shop Name
$printer->text("SHOP: {$shop_name}\n");

// Address (only if exists)
if (!empty($shop_data['shop_address'])) {
    $printer->text("Address : {$shop_data['shop_address']}\n");
}

// Phone (only if exists)
if (!empty($shop_data['shop_phone'])) {
    $printer->text("Phone : {$shop_data['shop_phone']}\n");
}
// underline
$printer->selectPrintMode();
lineNormal($printer);
// ================================
// TABLE HEADER (Small + Bold + Center)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

$header = sprintf("%-3s %-14s %4s %8s %8s", "SNo", "Particulars", "Qty", "Rate", "Value");
$printer->text($header . "\n");

// underline
$printer->selectPrintMode();
lineNormal($printer);

// ================================
// TABLE ITEMS (Small + Bold + Center)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B);

$sno = 1;
foreach ($shop_data['items'] as $it) {
    $product = trim($it['product_name'] ?? '');
    $variant = $it['variant_name'] ?? '';
    $name    = trim($product . ($variant ? " - {$variant}" : ''));
    
    // 🔥 FOR SHOP BILLS: Use PURCHASE PRICE instead of final selling price
    $shop_price = (float)($it['purchase_price'] ?? 0);
    
    // Fallback to regular price if purchase_price is 0
    if ($shop_price <= 0) {
        $shop_price = (float)$it['price'];
    }
    
    $qty = (float)$it['qty'];
    $shop_line_total = $qty * $shop_price;

    printItemRow(
    $printer,
    $sno . ".",
    $name,
    $qty,
    $shop_price,
    $shop_line_total
);

    $sno++;
}


// reset
$printer->selectPrintMode();
lineNormal($printer);
// ================================
// TOTAL ITEMS, TOTAL QTY & TOTAL AMOUNT (USING PURCHASE PRICE)
// ================================
$totalItems = count($shop_data['items']);
$totalQty   = 0;
$totalAmount = 0;

foreach ($shop_data['items'] as $it) {
    $qty = (float)$it['qty'];
    // 🔥 FOR SHOP BILLS: Calculate using PURCHASE PRICE
    $shop_price = (float)($it['purchase_price'] ?? 0);
    
    // Fallback to regular price if purchase_price is 0
    if ($shop_price <= 0) {
        $shop_price = (float)$it['price'];
    }
    
    $totalQty    += $qty;
    $totalAmount += ($qty * $shop_price);
}

// Left + bold small
$printer->setJustification(Printer::JUSTIFY_LEFT);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

// FORMAT: Items: X   Qty: Y   Rs: Z
$lineTotals = sprintf(
    "%-14s %-16s %s",
    "Items: " . $totalItems,
    "  Qty: " . number_format($totalQty),
    "Rs: " . number_format($totalAmount, 2)
);
// Single-line output
//$lineTotals = sprintf(
   // "%-14s %-16s %s",
   // "Items : " . $totalItems,
    //"    Qty : " . number_format($totalQty, 3),
   // "   Rs. " . number_format($totalAmount, 2)
//);

$printer->text("       " . $lineTotals . "\n\n");
$printer->setJustification(Printer::JUSTIFY_CENTER);

// Reset
$printer->selectPrintMode();




// ================================
// SHOP TOTAL (SMALL + BOLD) - RECALCULATED WITH PURCHASE PRICE
// ================================
// Recalculate shop total using purchase price
$shop_total_purchase = 0;
foreach ($shop_data['items'] as $it) {
    $qty = (float)$it['qty'];
    $shop_price = (float)($it['purchase_price'] ?? 0);
    
    if ($shop_price <= 0) {
        $shop_price = (float)$it['price'];
    }
    
    $shop_total_purchase += ($qty * $shop_price);
}

$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_EMPHASIZED);
$printer->text("        Shop Total: Rs " . number_format($shop_total_purchase, 2) . "\n");
$printer->text("\n");
$printer->selectPrintMode();
//lineNormal($printer);

// ================================
// Delivery Bill Title (SMALL + BOLD)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
$printer->text("******** MAHINZO - DELIVERY BILL ********\n");
$printer->selectPrintMode();
lineNormal($printer);

// ================================
// FOOTER (SMALL + BOLD)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
$printer->text($company['footer'] . "\n \n");
$printer->selectPrintMode();

$printer->feed(1);
pageEnd($printer);
}


/**
 * DELIVERY SUMMARY PAGE
 */
function printDeliverySummary(
    Printer $printer,
    array $company,
    array $bill,
    array $shops,
    float $grand_shops_total
): void {

    // 🔥 RECALCULATE SHOP TOTALS USING PURCHASE PRICES (NOT FINAL SELLING PRICES)
    $purchase_totals = [];
    $grand_purchase_total = 0.0;
    
    foreach ($shops as $shop_name => $sdata) {
        $shop_purchase_total = 0.0;
        
        foreach ($sdata['items'] as $item) {
            $qty = (float)($item['qty'] ?? 0);
            $purchase_price = (float)($item['purchase_price'] ?? 0);
            
            // Fallback to regular price if purchase_price is 0
            if ($purchase_price <= 0) {
                $purchase_price = (float)($item['price'] ?? 0);
            }
            
            $shop_purchase_total += ($qty * $purchase_price);
        }
        
        $purchase_totals[$shop_name] = $shop_purchase_total;
        $grand_purchase_total += $shop_purchase_total;
    }

    // MAHINZO header (same as others)
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(
    Printer::MODE_DOUBLE_WIDTH |
    Printer::MODE_DOUBLE_HEIGHT |
    Printer::MODE_EMPHASIZED
);
$printer->text("M A H I N Z O\n");
$printer->selectPrintMode();

lineNormal($printer);

$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_EMPHASIZED);
$printer->text("MAHIN RETAILS PVT LTD\n");
$printer->text("\n");
$printer->selectPrintMode();
//lineNormal($printer);

    

   // ================================
// BILL DETAILS (Small + Bold + Center)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

// Bill No + Date in same line
$billNo = $bill['bill_no'];
$billDate = billDate($bill);

// Create one clean line
$printer->text("  Bill No: $billNo | Date: $billDate\n");

// underline
$printer->selectPrintMode();
lineNormal($printer);
//$printer->setJustification(Printer::JUSTIFY_CENTER);

// Small + Bold
//$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

// Header
//$header = sprintf("%-3s %-14s %4s %8s %8s", "SNo", "Particulars", "Qty", "Rate", "Value");
//$printer->text($header . "\n");

// Line under header (no extra line space)
//$printer->selectPrintMode();
//lineNormal($printer);

// ================================
// NEW ROW: S.No | Shop Name | Total Rs
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);

$header = sprintf("%-5s %-20s %-10s", "S.No", "Shop Name", "Total Rs");
$printer->text($header . "\n");

$printer->selectPrintMode();
lineNormal($printer);

// ================================
// SHOP TOTALS (SMALL + BOLD + CLEAN + ALIGNED)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B);

$sno = 1;
foreach ($shops as $shop_name => $sdata) {

    // 🔥 USE PURCHASE PRICE TOTAL (NOT FINAL SELLING PRICE)
    $shop_total_to_display = $purchase_totals[$shop_name] ?? 0;
    
    // Example output:
    // "1.   Shop A             Rs 2300.00"
    $line = sprintf(
        "%-5s %-20s Rs %.2f",
        $sno . ".",                 // S.No with dot
        substr($shop_name, 0, 20),  // Shop name trimmed
        $shop_total_to_display      // PURCHASE PRICE TOTAL
    );

    $printer->text($line . "\n");
    $sno++;
}

$printer->selectPrintMode();
lineNormal($printer);



   // ================================
// GRAND TOTAL (SMALL + BOLD) - USING PURCHASE PRICES, NO DELIVERY FEE
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_EMPHASIZED);
$printer->text("TOTAL FOR ALL SHOPS: Rs " . number_format($grand_purchase_total, 2) . "\n");
$printer->selectPrintMode();
$printer->text("\n");
//lineNormal($printer);

// ================================
// Delivery Summary Title (SMALL + BOLD)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
$printer->text("****** MAHINZO - DELIVERY SUMMARY *******\n");
$printer->selectPrintMode();
lineNormal($printer);

// ================================
// FOOTER (SMALL + BOLD)
// ================================
$printer->setJustification(Printer::JUSTIFY_CENTER);
$printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
$printer->text($company['footer'] . "\n");
$printer->selectPrintMode();

$printer->feed(1);
pageEnd($printer);
}

/**
 * GODOWN BILL (for warehouse handoff + scan)
 */
function printGodownBillCopy(
    Printer $printer,
    array $company,
    array $bill,
    array $items,
    string $godownScanCode
): void {
    $printer->setLineSpacing(30);
    printCompanyHeader($printer, $company);

    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_EMPHASIZED);
    $printer->text("GODOWN DISPATCH BILL\n");
    $printer->selectPrintMode();
    lineNormal($printer);

    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
    $printer->text("Order: {$bill['bill_no']}\n");
    $printer->text("Date : " . billDate($bill) . "\n");
    $printer->selectPrintMode();
    lineNormal($printer);

    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
    $header = sprintf("%-3s %-14s %4s %8s %8s", "SNo", "Particulars", "Qty", "Rate", "Value");
    $printer->text($header . "\n");
    $printer->selectPrintMode();
    lineNormal($printer);

    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_FONT_B);
    $sno = 1;
    $totalQty = 0.0;
    $totalAmount = 0.0;
    foreach ($items as $it) {
        $name = trim(($it['product_name'] ?? '') . (!empty($it['variant_name']) ? ' - ' . $it['variant_name'] : ''));
        $qty = (float)($it['qty'] ?? 0);
        $price = (float)($it['price'] ?? 0);
        $lineTotal = $qty * $price;

        printItemRow($printer, $sno . ".", $name, $qty, $price, $lineTotal);
        $sno++;
        $totalQty += $qty;
        $totalAmount += $lineTotal;
    }
    $printer->selectPrintMode();
    lineNormal($printer);

    $printer->setJustification(Printer::JUSTIFY_LEFT);
    $printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
    $totalsLine = sprintf("%-12s %-12s %s", "Items: " . count($items), "Qty: " . number_format($totalQty), "Rs: " . number_format($totalAmount, 2));
    $printer->text("   " . $totalsLine . "\n");
    $printer->selectPrintMode();

    // ================================
    // Delivery Fee (if applicable)
    // ================================
    $delivery_fee = isset($bill['delivery_charges']) ? (float)$bill['delivery_charges'] : 0.0;
    if ($delivery_fee > 0) {
        $printer->setJustification(Printer::JUSTIFY_CENTER);
        $printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
        $printer->text("Delivery Fee: Rs. " . number_format($delivery_fee, 2) . "\n");
        $printer->selectPrintMode();
    }

    // ================================
    // GRAND TOTAL (SMALL + BOLD)
    // ================================
    $godown_grand_total = $totalAmount + $delivery_fee;
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_EMPHASIZED);
    $printer->text("Grand Total: Rs. " . number_format($godown_grand_total, 2) . "\n");
    $printer->selectPrintMode();

    $printer->text("\n");
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_EMPHASIZED);
    $printer->text("SCAN THIS BILL IN GODOWN\n");
    $printer->selectPrintMode();

    $barcode = "{B" . $godownScanCode;
    $printer->setBarcodeWidth(2);
    $printer->setBarcodeHeight(55);
    $printer->setBarcodeTextPosition(Printer::BARCODE_TEXT_NONE);
    $printer->barcode($barcode, Printer::BARCODE_CODE128);
    $printer->text("\n");

    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_FONT_B);
    $printer->text("Code: {$godownScanCode}\n");
    $printer->text("Scan Page: /mahinzo/order_management/godown_scan.php\n");
    $printer->selectPrintMode();

    lineNormal($printer);
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->selectPrintMode(Printer::MODE_FONT_B | Printer::MODE_EMPHASIZED);
    $printer->text("****** MAHINZO - GODOWN BILL ******\n");
    $printer->selectPrintMode();

    $printer->feed(1);
    pageEnd($printer);
}

// ------------------------
// DO THE PRINTING
// ------------------------
try {
    $connector = new WindowsPrintConnector($printerName);
    $printer   = new Printer($connector);

    // 1) Customer Bill
    printFullBillCopy($printer, $company, $bill, $items, $grand_total, 'CUSTOMER');

    // 2) Merchant Bill
    printFullBillCopy($printer, $company, $bill, $items, $grand_total, 'MERCHANT');

    // 3..) Delivery bills per shop
    foreach ($shops as $shop_name => $sdata) {
        printDeliveryShopCopy($printer, $company, $bill, $shop_name, $sdata);
    }

    // Last: Delivery summary
    printDeliverySummary($printer, $company, $bill, $shops, $grand_shops_total);

    // Final: Godown bill for warehouse dispatch scan (order print flow only)
    if ($isOrderPrint && $order_id > 0) {
        $godownScanCode = 'GDN-' . (int)$order_id;
        printGodownBillCopy($printer, $company, $bill, $items, $godownScanCode);
    }

    $printer->close();
    // 👉 Auto return to source page
    echo "<script>
        setTimeout(function() {
            window.location.href = " . json_encode($redirect_url) . ";
        }, 200);
    </script>";
    exit;

} catch (Exception $e) {
    echo "ESC/POS Print Error: " . $e->getMessage();
}
