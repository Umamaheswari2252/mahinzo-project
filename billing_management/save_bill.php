<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php'; // REQUIRED for log_action()

header('Content-Type: application/json');

function build_shop_address(array $shopRow): string
{
    $parts = [
        trim((string)($shopRow['building_number'] ?? '')),
        trim((string)($shopRow['street'] ?? '')),
        trim((string)($shopRow['area'] ?? '')),
        trim((string)($shopRow['landmark'] ?? '')),
        trim((string)($shopRow['city'] ?? '')),
        trim((string)($shopRow['district'] ?? '')),
        trim((string)($shopRow['state'] ?? '')),
        trim((string)($shopRow['pincode'] ?? ''))
    ];

    $parts = array_values(array_filter($parts, static function ($value) {
        return $value !== '';
    }));

    return implode(', ', $parts);
}

// -----------------------------------------
// 1) AJAX: STOCK CHECK (Disabled for unified architecture)
// -----------------------------------------
if (isset($_GET['checkStock'])) {
    // Stock check disabled - would need category/shop info to find correct table
    echo json_encode(['available_qty' => 9999]);
    exit;
}

// -----------------------------------------
// 2) READ JSON INPUT
// -----------------------------------------
$body = file_get_contents('php://input');
$data = json_decode($body, true);

if (!$data) {
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

// -----------------------------------------
// 3) BASIC FIELDS
// -----------------------------------------
$edit_bill_id = intval($data['edit_bill_id'] ?? 0);

$customer_name    = trim($data['customer_name'] ?? ($data['customer']['name'] ?? ''));
$customer_phone   = trim($data['customer_phone'] ?? ($data['customer']['phone'] ?? ''));
$customer_address = trim($data['customer_address'] ?? ($data['customer']['address'] ?? ''));

$payment_method = trim($data['payment']['method'] ?? 'online');
$payment_ref    = trim($data['payment']['ref'] ?? '');

$items       = $data['items'] ?? [];
$discount    = floatval($data['discount'] ?? 0);
$tax_percent = floatval($data['tax_percent'] ?? 0);

if (empty($items)) {
    echo json_encode(['ok' => false, 'error' => 'No items']);
    exit;
}

try {
    $pdo->beginTransaction();

    // -----------------------------------------
    // 4) PREPARED STATEMENTS
    // -----------------------------------------
    // Unified architecture: billing.php already sends the selected
    // variant/product details, so we intentionally avoid preparing any
    // hardcoded `variants` / `products` table queries here.

    // -----------------------------------------
    // 5) PROCESS ITEMS
    // -----------------------------------------
    $subtotal = 0;

    foreach ($items as &$it) {

        $variant_id = intval($it['variant_id'] ?? $it['id'] ?? 0);
        $it['variant_id'] = $variant_id;

        $price = floatval($it['price']);
        $qty   = floatval($it['qty']);

        // Fetch variant - DISABLED FOR UNIFIED ARCHITECTURE
        // Skip variant fetch and stock update
        // All needed data comes from billing.php
        $v = [
            'product_id' => $it['product_id'] ?? 0,
            'product_name' => $it['product_name'] ?? '',
            'variant_name' => $it['variant_name'] ?? '',
            'batch_no' => $it['batch_no'] ?? '',
            'barcode' => $it['barcode'] ?? '',
            'product_shop_name' => $it['shop_name'] ?? '',
            'product_type' => 'piece', // Skip weight-based calculation
            'purchase_price' => 0, // Profit calc disabled - add field to prevent error
            'variant_weight' => 0,
            'whole_weight' => 0,
            'whole_weight_amount' => 0,
            'whole_weight_unit' => 'kg'
        ];

        /*
        $fetchVariantStmt->execute([':id' => $variant_id]);
        $v = $fetchVariantStmt->fetch(PDO::FETCH_ASSOC);

        if (!$v) {
            $pdo->rollBack();
            echo json_encode(['ok' => false, 'error' => "Variant ID {$variant_id} not found"]);
            exit;
        }
        */

        // Line total
        $line_total = $price * $qty;
        $it['line_total'] = $line_total;
        $subtotal += $line_total;

        // -----------------------------------------
        // PROFIT CALC
        // -----------------------------------------
        if ($v['product_type'] === 'weight_based') {

            $variant_weight = floatval($v['variant_weight']);
            $whole_weight   = floatval($v['whole_weight']);
            $whole_amount   = floatval($v['whole_weight_amount']);
            $unit           = $v['whole_weight_unit'];

            $whole_in_grams = ($unit === 'kg') ? $whole_weight * 1000 : $whole_weight;

            $total_variant_weight = $variant_weight * $qty;
            $fraction = ($whole_in_grams > 0) ? ($total_variant_weight / $whole_in_grams) : 0;

            $allocated_cost = $fraction * $whole_amount;
            $profit = $line_total - $allocated_cost;

        } else {
            $purchase_price = floatval($v['purchase_price']);
            $profit = ($price - $purchase_price) * $qty;
        }

        // Update stock + profit - DISABLED FOR UNIFIED ARCHITECTURE
        // Stock updates will be handled separately if needed
        /*
        $updateVariantStmt->execute([
            ':qty'    => $qty,
            ':profit' => round($profit, 2),
            ':id'     => $variant_id
        ]);
        */

        // Add missing fields
        $it['product_id']   = $v['product_id'];
        $it['product_name'] = $v['product_name'];
        $it['variant_name'] = $v['variant_name'];
        $it['batch_no']     = $v['batch_no'];
        $it['barcode']      = $v['barcode'];

        // Shop fix
        $shopNameInput = trim($it['shop_name'] ?? $v['product_shop_name'] ?? '');

        if ($shopNameInput !== '') {
            $shopLookup = $pdo->prepare("
                SELECT
                    id,
                    shop_phone,
                    building_number,
                    street,
                    area,
                    landmark,
                    city,
                    district,
                    state,
                    pincode
                FROM shops
                WHERE shop_name = ?
                LIMIT 1
            ");
            $shopLookup->execute([$shopNameInput]);
            $shopRow = $shopLookup->fetch(PDO::FETCH_ASSOC);

            if ($shopRow) {
                $it['shop_id']      = $shopRow['id'];
                $it['shop_name']    = $shopNameInput;
                $it['shop_address'] = build_shop_address($shopRow);
                $it['shop_phone']   = $shopRow['shop_phone'];
            } else {
                $it['shop_id']      = null;
                $it['shop_name']    = $shopNameInput;
                $it['shop_address'] = "";
                $it['shop_phone']   = "";
            }
        } else {
            $it['shop_id']      = null;
            $it['shop_name']    = "Unknown Shop";
            $it['shop_address'] = "";
            $it['shop_phone']   = "";
        }
    }
    unset($it);

    // -----------------------------------------
    // 6) TOTALS
    // -----------------------------------------
    $afterDisc = max(0, $subtotal - $discount);
    $tax_total = $afterDisc * ($tax_percent / 100);
    $grandTotal = $afterDisc + $tax_total;

    // Bill No
    $bill_no = $data['bill_no'] ?? ("BILL-" . time());

    // -----------------------------------------
    // 7) SHOPS JSON FOR PRINT
    // -----------------------------------------
    $shops = [];
    foreach ($items as $it) {

        $sname = $it['shop_name'] ?? 'Unknown Shop';

        if (!isset($shops[$sname])) {
            $shops[$sname] = [
                'shop_items'   => [],
                'shop_total'   => 0.0,
                'shop_address' => $it['shop_address'] ?? '',
                'shop_phone'   => $it['shop_phone'] ?? ''
            ];
        }

        $shops[$sname]['shop_items'][] = [
            'product_name' => $it['product_name'],
            'variant_name' => $it['variant_name'],
            'qty'          => $it['qty'],
            'price'        => $it['price'],
            'line_total'   => $it['line_total']
        ];

        $shops[$sname]['shop_total'] += floatval($it['line_total']);
    }

    $shops_json = json_encode($shops);

    // -----------------------------------------
    // 8) INSERT OR UPDATE BILL
    // -----------------------------------------
    if ($edit_bill_id > 0) {

        // Delete old items
        $pdo->prepare("DELETE FROM bill_items WHERE bill_id = ?")
            ->execute([$edit_bill_id]);

        // Update bill
        // Get first shop info for bill header
        $first_shop_id = null;
        $first_shop_address = '';
        if (!empty($items)) {
            $first_shop_id = $items[0]['shop_id'] ?? null;
            $first_shop_address = $items[0]['shop_address'] ?? '';
        }

        $updateBill = $pdo->prepare("
            UPDATE bills SET
                customer_name=?, customer_phone=?, customer_address=?,
                subtotal=?, discount=?, tax_percent=?, total=?, shops_json=?,
                payment_method=?, payment_ref=?, payment_mode=?, tax_total=?,
                shop_id=?, shop_address=?
            WHERE id=?
        ");

        $updateBill->execute([
            $customer_name, $customer_phone, $customer_address,
            round($subtotal, 2), round($discount, 2), round($tax_percent, 2),
            round($grandTotal, 2), $shops_json,
            $payment_method, $payment_ref, $payment_method,
            round($tax_total, 2),
            $first_shop_id, $first_shop_address,
            $edit_bill_id
        ]);

        // Audit log
        log_action($pdo, "bill", "edit", $edit_bill_id, [
            "customer" => $customer_name,
            "items"    => count($items),
            "total"    => $grandTotal
        ]);

        $bill_id = $edit_bill_id;

    } else {

        // Insert new bill
        // Get first shop info for bill header
        $first_shop_id = null;
        $first_shop_address = '';
        if (!empty($items)) {
            $first_shop_id = $items[0]['shop_id'] ?? null;
            $first_shop_address = $items[0]['shop_address'] ?? '';
        }

        $insertBill = $pdo->prepare("
            INSERT INTO bills
            (bill_no, customer_name, customer_phone, customer_address,
             subtotal, discount, tax_percent, total, shops_json,
             payment_method, payment_ref, created_at, payment_mode, tax_total,
             shop_id, shop_address)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");

        $insertBill->execute([
            $bill_no, $customer_name, $customer_phone, $customer_address,
            round($subtotal, 2), round($discount, 2), round($tax_percent, 2),
            round($grandTotal, 2), $shops_json,
            $payment_method, $payment_ref,
            date('Y-m-d H:i:s'), $payment_method,
            round($tax_total, 2),
            $first_shop_id, $first_shop_address
        ]);

        $bill_id = $pdo->lastInsertId();

        // Audit log
        log_action($pdo, "bill", "create", $bill_id, [
            "bill_no"  => $bill_no,
            "customer" => $customer_name,
            "total"    => $grandTotal
        ]);
    }

    // -----------------------------------------
    // 9) INSERT BILL ITEMS
    // -----------------------------------------
    $insertItem = $pdo->prepare("
        INSERT INTO bill_items
        (bill_id, shop_id, shop_name, product_id, variant_id, product_name, variant_name,
         batch_no, barcode, qty, price, subtotal)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
    ");

    foreach ($items as $it) {
        $insertItem->execute([
            $bill_id,
            $it['shop_id'],
            $it['shop_name'],
            $it['product_id'],
            $it['variant_id'],
            $it['product_name'],
            $it['variant_name'],
            $it['batch_no'],
            $it['barcode'],
            $it['qty'],
            $it['price'],
            $it['line_total']
        ]);

        // Log item add
        log_action($pdo, "bill_item", "add", $bill_id, [
            "product"  => $it['product_name'],
            "variant"  => $it['variant_name'],
            "qty"      => $it['qty'],
            "price"    => $it['price'],
            "subtotal" => $it['line_total'],
            "barcode"  => $it['barcode']
        ]);
    }

    // -----------------------------------------
    // 10) FINISH
    // -----------------------------------------
    $pdo->commit();

    echo json_encode([
        'ok'      => true,
        'bill_id' => $bill_id,
        'bill_no' => $bill_no
    ]);
    exit;

} catch (Exception $e) {

    $pdo->rollBack();
    echo json_encode([
        'ok'    => false,
        'error' => $e->getMessage()
    ]);
    exit;
}
