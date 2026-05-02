<?php
// inventory_import.php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;



if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
/* 🔥 REQUIRED: DEFINE STEP */
$step = $_POST['step'] ?? '';
/* ==========================
   HELPER: NORMALIZE EXCEL COLUMN NAMES
   ========================== */
function norm_col($h) {
    $h = strtolower(trim($h));
    $h = str_replace(
        [' ', '-', '(', ')', '.', '/'],
        ['_', '_', '', '', '', ''],
        $h
    );
    return $h;
}


/**
 * This file has 3 modes:
 *  1) ?download_template=1  -> outputs sample CSV
 *  2) GET (normal)          -> shows upload form
 *  3) POST step=upload      -> validates + shows preview
 *  4) POST step=confirm     -> applies updates + logs audit
 */

/* ==========================
   1) DOWNLOAD SAMPLE EXCEL (.xlsx)
   ========================== */
if (isset($_GET['download_template'])) {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    // HEADER ROW
    $headers = [
        'Shop',
         // 🔥 CATEGORY VALIDATION
    'Category Name',
    'Sub Category Name',
        'Product',
        'Variant',
        'Qty',
        'Purchase Price',
        'Selling Price',
        'Barcode',
        'Batch',
        'MFD (YYYY-MM-DD)',
        'EXP (YYYY-MM-DD)',

        // 🔥 MEAT FIELDS
        'Meat Type',
        'Cutting Type',
        'Cleaning Required',
        'Pack Weight',
        'Pack Unit',

        // 🔥 HOTEL FIELDS
        'Veg Type',
        'Meal Type',
        'Cuisine',
        'Spice Level',
        'Prep Time (mins)',
        'Serving Count'
    ];

    $col = 'A';
    foreach ($headers as $h) {
        $sheet->setCellValue($col.'1', $h);
        $sheet->getColumnDimension($col)->setAutoSize(true);
        $col++;
    }

    // SAMPLE ROW
    $sheet->fromArray([
    'Main Shop',
    'Hotel',
    'Lunch',
    'Chicken 65',
    'Full Plate',
    '10',
    '180',
    '220',
    'CHI65001',
    'BATCH-01',
    '2025-01-01',
    '2025-01-01',
    '', '', '', '', '',
    'Non-Veg', 'Dinner', 'Indian', 'Medium', '15', '1'
], null, 'A2');


    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename=inventory_import_template.xlsx');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

require_once __DIR__ . '/../includes/header.php';
/* ==========================
   2) POST: UPLOAD & VALIDATE
   ========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'upload') {

    if (empty($_FILES['excel_file']['tmp_name'])) {
        $errors[] = "Please choose an Excel (.xlsx) file.";
    } else {

        try {
            $spreadsheet = IOFactory::load($_FILES['excel_file']['tmp_name']);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);
        } catch (Exception $e) {
            $errors[] = "Invalid Excel file.";
        }

        if (empty($errors) && !empty($rows)) {

            // HEADER ROW
            $header = array_shift($rows);

            // Map columns
            $map = [];
            foreach ($header as $col => $name) {
                $map[norm_col($name)] = $col;
            }

            // Required columns
           $required = [
    'shop',
    'category_name',
    'sub_category_name',
    'product',
    'variant',
    'qty',
    'purchase_price',
    'selling_price',
    'barcode',
    'batch',
    'mfd_yyyy-mm-dd',
    'exp_yyyy-mm-dd',
];

            foreach ($required as $col) {
                if (!isset($map[$col])) {
                    $errors[] = "Missing column in Excel: {$col}";
                }
            }

            if (empty($errors)) {

                $rowNum = 1;
                $validRows = [];
                $seenVariants = [];

                foreach ($rows as $row) {
                    $rowNum++;

                    $productName = trim($row[$map['product']] ?? '');
                    $barcode     = trim($row[$map['barcode']] ?? '');

                    if ($productName === '' && $barcode === '') {
                        continue;
                    }

                    $stats['total_rows']++;

                    $shopName    = trim($row[$map['shop']] ?? '');
                    $categoryName    = trim($row[$map['category_name']] ?? '');
                    $subCategoryName = trim($row[$map['sub_category_name']] ?? '');
                    $variantName = trim($row[$map['variant']] ?? '');
                    $qtyStr      = trim($row[$map['qty']] ?? '');
                    $purchaseStr = trim($row[$map['purchase_price']] ?? '');
                    $sellingStr  = trim($row[$map['selling_price']] ?? '');
                    $batch       = trim($row[$map['batch']] ?? '');
                    $mfdStr      = trim($row[$map['mfd_yyyy-mm-dd']] ?? '');
                    $expStr      = trim($row[$map['exp_yyyy-mm-dd']] ?? '');

                    $rowErrors = [];

                    /* 1) SHOP VALIDATION */
                    if ($shopName === '') {
                        $rowErrors[] = "Shop is empty.";
                    } else {
                        $stmt = $pdo->prepare("SELECT id FROM shops WHERE shop_name = ? LIMIT 1");
                        $stmt->execute([$shopName]);
                        $shop = $stmt->fetch(PDO::FETCH_ASSOC);
                        if (!$shop) {
                            $rowErrors[] = "Shop not found: {$shopName}";
                        }
                    }
/* 2.5) CATEGORY VALIDATION */
if (empty($shop)) {
    // Skip category check if shop itself is invalid
} elseif ($categoryName === '' || $subCategoryName === '') {
    $rowErrors[] = "Category or Subcategory is empty.";
} else {


    // Parent category
    $catStmt = $pdo->prepare("
    SELECT id
    FROM categories
    WHERE name = ?
      AND parent_id IS NULL
      AND shop_id = ?
    LIMIT 1
");
$catStmt->execute([$categoryName, $shop['id']]);

    $cat = $catStmt->fetch(PDO::FETCH_ASSOC);

    if (!$cat) {
        $rowErrors[] = "Category not found: {$categoryName}";
    } else {

        // Sub category
       $subStmt = $pdo->prepare("
    SELECT id
    FROM categories
    WHERE name = ?
      AND parent_id = ?
      AND shop_id = ?
    LIMIT 1
");
$subStmt->execute([$subCategoryName, $cat['id'], $shop['id']]);

        $sub = $subStmt->fetch(PDO::FETCH_ASSOC);

        if (!$sub) {
            $rowErrors[] = "Subcategory not found under {$categoryName}: {$subCategoryName}";
        }
    }
}


                    /* 2) PRODUCT VALIDATION */
                    if ($productName === '') {
    $rowErrors[] = "Product is empty.";
} elseif (!empty($sub)) {
    $prodStmt = $pdo->prepare("
        SELECT id
        FROM products
        WHERE name = ?
          AND shop_id = ?
          AND sub_category_id = ?
        LIMIT 1
    ");
    $prodStmt->execute([$productName, $shop['id'], $sub['id']]);
    $product = $prodStmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        $rowErrors[] = "Product not found for shop.";
    }
}


                    /* 3) QTY VALIDATION */
                    if (!is_numeric($qtyStr) || (float)$qtyStr <= 0) {
                        $rowErrors[] = "Qty must be numeric and > 0.";
                    }
                    $qty = (float)$qtyStr;

                    /* 4) PRICE VALIDATION */
                    if (!is_numeric($purchaseStr)) {
                        $rowErrors[] = "Purchase price invalid.";
                    }
                    if (!is_numeric($sellingStr)) {
                        $rowErrors[] = "Selling price invalid.";
                    }

                    $purchase = (float)$purchaseStr;
                    $selling  = (float)$sellingStr;

                    /* 5) DATE VALIDATION */
                    $mfd = null;
                    $exp = null;

                    if ($mfdStr !== '') {
                        $d = DateTime::createFromFormat('Y-m-d', $mfdStr);
                        if (!$d || $d->format('Y-m-d') !== $mfdStr) {
                            $rowErrors[] = "Invalid MFD date.";
                        } else {
                            $mfd = $mfdStr;
                        }
                    }

                    if ($expStr !== '') {
                        $d = DateTime::createFromFormat('Y-m-d', $expStr);
                        if (!$d || $d->format('Y-m-d') !== $expStr) {
                            $rowErrors[] = "Invalid EXP date.";
                        } else {
                            $exp = $expStr;
                        }
                    }

                    /* 6) FIND VARIANT */
                    $variantRow = null;

                    if ($barcode !== '') {
                        $stmt = $pdo->prepare("
                            SELECT v.*, p.shop_name
                            FROM variants v
                            JOIN products p ON p.id = v.product_id
                            WHERE v.barcode = ? AND p.name = ? AND p.shop_name = ?
                            LIMIT 1
                        ");
                        $stmt->execute([$barcode, $productName, $shopName]);
                        $variantRow = $stmt->fetch(PDO::FETCH_ASSOC);
                    }

                    if (!$variantRow) {
                        $stmt = $pdo->prepare("
                            SELECT v.*, p.shop_name
                            FROM variants v
                            JOIN products p ON p.id = v.product_id
                            WHERE p.name = ? AND p.shop_name = ?
                              AND v.variant_name = ? AND v.batch_no = ?
                            LIMIT 1
                        ");
                        $stmt->execute([$productName, $shopName, $variantName, $batch]);
                        $variantRow = $stmt->fetch(PDO::FETCH_ASSOC);
                    }

                    if (!$variantRow) {
                        $rowErrors[] = "Variant not found.";
                    }

                    /* HANDLE ERRORS */
                    if (!empty($rowErrors)) {
                        $errors[] = "Row {$rowNum}: " . implode(' | ', $rowErrors);
                        $stats['error_rows']++;
                        continue;
                    }

                    /* VALID ROW */
                    $stats['valid_rows']++;

                    $currentQty = (float)$variantRow['quantity'];
                    $newQty = $currentQty + $qty;

                    $stats['total_add_qty'] += $qty;
                    if (!in_array($variantRow['id'], $seenVariants, true)) {
                        $seenVariants[] = $variantRow['id'];
                    }

                    $previewRows[] = [
                        'row_no'           => $rowNum,
                        'shop'             => $shopName,
                        'product'          => $productName,
                        'variant'          => $variantName,
                        'batch'            => $batch,
                        'barcode'          => $barcode,
                        'current_qty'      => $currentQty,
                        'add_qty'          => $qty,
                        'new_qty'          => $newQty,
                        'current_purchase' => $variantRow['purchase_price'],
                        'new_purchase'     => $purchase,
                        'current_selling'  => $variantRow['selling_price'],
                        'new_selling'      => $selling,
                        'variant_id'       => $variantRow['id'],
                        'mfd'              => $mfd,
                        'exp'              => $exp,
                    ];

                    $validRows[] = [
                        'variant_id'   => $variantRow['id'],
                        'add_qty'      => $qty,
                        'purchase'     => $purchase,
                        'selling'      => $selling,
                        'mfd'          => $mfd,
                        'exp'          => $exp,
                        'batch'        => $batch,
                        'barcode'      => $barcode,
                        'row_no'       => $rowNum,
                        'shop'         => $shopName,
                        'product'      => $productName,
                        'variant_name' => $variantName,
                    ];
                }

                $stats['variants_touched'] = count($seenVariants);

                $_SESSION['stock_import'] = [
                    'rows'  => $validRows,
                    'stats' => $stats,
                ];
            }
        }
    }
}

/* ==========================
   3) POST: CONFIRM IMPORT
   ========================== */
$doneSummary = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'confirm') {

    $importData = $_SESSION['stock_import'] ?? null;

    if (!$importData || empty($importData['rows'])) {
        $errors[] = "No prepared import data found. Please upload CSV again.";
    } else {
        $validRows = $importData['rows'];
        $stats     = $importData['stats'];

        try {
            $pdo->beginTransaction();

            $updatedCount = 0;
            $totalQtyAdded = 0;

            foreach ($validRows as $row) {
                $vid = (int)$row['variant_id'];

                // Fetch latest variant (again) for safe audit
                $stmtV = $pdo->prepare("SELECT * FROM variants WHERE id = ? LIMIT 1");
                $stmtV->execute([$vid]);
                $before = $stmtV->fetch(PDO::FETCH_ASSOC);

                if (!$before) {
                    // skip if somehow missing
                    continue;
                }

                $newQty = (float)$before['quantity'] + (float)$row['add_qty'];
                $totalQtyAdded += (float)$row['add_qty'];

                // Update variant
                $upd = $pdo->prepare("
                    UPDATE variants
                    SET quantity = :qty,
                        purchase_price = :pp,
                        selling_price = :sp,
                        mfd = :mfd,
                        exp = :exp,
                        batch_no = :batch,
                        barcode = :barcode
                    WHERE id = :id
                ");
                $upd->execute([
                    ':qty'   => $newQty,
                    ':pp'    => $row['purchase'],
                    ':sp'    => $row['selling'],
                    ':mfd'   => $row['mfd'],
                    ':exp'   => $row['exp'],
                    ':batch' => $row['batch'],
                    ':barcode' => $row['barcode'],
                    ':id'    => $vid,
                ]);

                // Fetch after for logging
                $stmtV2 = $pdo->prepare("SELECT * FROM variants WHERE id = ? LIMIT 1");
                $stmtV2->execute([$vid]);
                $after = $stmtV2->fetch(PDO::FETCH_ASSOC);

                // Audit log: entity=stock, action=update (fits your audit_log filter)
                log_action($pdo, "stock", "update", $vid, [
                    "source"      => "excel_import",
                    "row_no"      => $row['row_no'],
                    "shop"        => $row['shop'],
                    "product"     => $row['product'],
                    "variant"     => $row['variant_name'],
                    "added_qty"   => $row['add_qty'],
                    "before"      => [
                        "quantity"       => $before['quantity'],
                        "purchase_price" => $before['purchase_price'],
                        "selling_price"  => $before['selling_price'],
                        "mfd"            => $before['mfd'],
                        "exp"            => $before['exp'],
                        "batch_no"       => $before['batch_no'],
                        "barcode"        => $before['barcode'],
                    ],
                    "after"       => [
                        "quantity"       => $after['quantity'],
                        "purchase_price" => $after['purchase_price'],
                        "selling_price"  => $after['selling_price'],
                        "mfd"            => $after['mfd'],
                        "exp"            => $after['exp'],
                        "batch_no"       => $after['batch_no'],
                        "barcode"        => $after['barcode'],
                    ],
                ]);

                $updatedCount++;
            }

            $pdo->commit();

            // Import summary (for UI)
            $doneSummary = [
                'rows'           => count($validRows),
                'updated'        => $updatedCount,
                'total_qty_add'  => $totalQtyAdded,
                'stats'          => $stats,
            ];

            // Clear stored data
            unset($_SESSION['stock_import']);

        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = "Import failed: " . $e->getMessage();
        }
    }
}

// If we just validated (upload step), $previewRows is already set
// But if errors exist, we won't show preview
?>
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Inventory Import - Mahinzo</title>
    <style>
        body {
            font-family: "Times New Roman", serif;
            background:#f5f7fb;
            margin:0;
            padding:0;
        }
        .page-wrap {
            max-width:1200px;
            margin:20px auto;
            padding:20px;
        }
        .box {
            background:#fff;
            padding:18px;
            border-radius:10px;
            box-shadow:0 4px 18px rgba(0,0,0,0.08);
            margin-bottom:18px;
        }
        .title {
            font-size:22px;
            font-weight:bold;
            margin-bottom:10px;
            color:#0b63ce;
        }
        .btn {
            padding:8px 14px;
            border-radius:6px;
            border:none;
            cursor:pointer;
            font-size:14px;
            font-weight:600;
        }
        .btn-primary { background:#0b63ce; color:white; }
        .btn-outline { background:white; border:1px solid #0b63ce; color:#0b63ce; }
        .btn-danger { background:#d9534f; color:white; }
        table {
            border-collapse:collapse;
            width:100%;
            font-size:13px;
        }
        th, td {
            border:1px solid #ddd;
            padding:6px 8px;
        }
        th {
            background:#e9f1ff;
        }
        .error-box {
            background:#ffe2e2;
            border-left:4px solid #d32f2f;
            padding:10px;
            margin-bottom:10px;
            border-radius:6px;
            font-size:13px;
        }
        .success-box {
            background:#e4ffea;
            border-left:4px solid #2e7d32;
            padding:10px;
            margin-bottom:10px;
            border-radius:6px;
            font-size:13px;
        }
        .muted { color:#555; font-size:13px; }
        .stat-chip {
            display:inline-block;
            background:#eef3ff;
            padding:4px 8px;
            border-radius:999px;
            margin-right:6px;
            font-size:12px;
        }
    </style>
</head>
<body>

<div class="page-wrap">
    <div class="box">
        <div class="title">📥 Import Inventory from Excel</div>
        <p class="muted">
            Step 1: <a href="inventory_import.php?download_template=1">Download Excel template (.xlsx)</a><br>
            Step 2: Fill the Excel file (.xlsx).<br>
            Step 3: Upload the Excel file here→ system will validate & show summary before updating.
        </p>

        <?php if (!empty($errors)): ?>
            <div class="error-box">
                <strong>Errors:</strong><br>
                <ul style="margin:6px 0 0 18px;">
                    <?php foreach ($errors as $e): ?>
                        <li><?= htmlspecialchars($e) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($doneSummary): ?>
            <div class="success-box">
                <strong>Import Complete.</strong><br>
                <span class="stat-chip">Rows in file: <?= (int)$doneSummary['stats']['total_rows'] ?></span>
                <span class="stat-chip">Valid rows: <?= (int)$doneSummary['stats']['valid_rows'] ?></span>
                <span class="stat-chip">Errors in validation: <?= (int)$doneSummary['stats']['error_rows'] ?></span>
                <span class="stat-chip">Variants Updated: <?= (int)$doneSummary['stats']['variants_touched'] ?></span>
                <span class="stat-chip">Total Qty Added: <?= (float)$doneSummary['total_qty_add'] ?></span>
            </div>
        <?php endif; ?>

        <?php if ($step !== 'upload' || !empty($errors)): ?>
            <!-- Upload form (shown initially OR if errors) -->
            <form method="post" enctype="multipart/form-data" style="margin-top:10px;">
                <input type="hidden" name="step" value="upload">
                <label style="font-size:14px; font-weight:bold;">Choose Excel (.xlsx) file:</label><br>
                <input type="file" name="excel_file" accept=".xlsx" required
                       style="margin-top:6px; margin-bottom:10px;"><br>
                <button class="btn btn-primary">Upload & Validate</button>
                <a href="inventory.php" class="btn btn-outline">Back to Inventory</a>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($step === 'upload' && empty($errors) && !empty($previewRows)): ?>
        <!-- PREVIEW TABLE -->
        <div class="box">
            <div class="title">🧾 Proposed Update Summary</div>

            <div style="margin-bottom:8px;">
                <span class="stat-chip">Total rows in file: <?= (int)$stats['total_rows'] ?></span>
                <span class="stat-chip">Valid rows: <?= (int)$stats['valid_rows'] ?></span>
                <span class="stat-chip">Error rows: <?= (int)$stats['error_rows'] ?></span>
                <span class="stat-chip">Variants touched: <?= (int)$stats['variants_touched'] ?></span>
                <span class="stat-chip">Total Qty to add: <?= (float)$stats['total_add_qty'] ?></span>
            </div>

            <div class="muted" style="margin-bottom:8px;">
               System will <strong>ADD</strong> Qty from Excel to existing stock, and update prices / dates / batch / barcode.
            </div>

            <div style="max-height:420px; overflow:auto; border:1px solid #ddd; border-radius:6px;">
                <table>
                    <thead>
                    <tr>
                        <th>Row</th>
                        <th>Shop</th>
                        <th>Product</th>
                        <th>Variant</th>
                        <th>Batch</th>
                        <th>Barcode</th>
                        <th>Current Qty</th>
                        <th>+Qty</th>
                        <th>New Qty</th>
                        <th>Purchase (old → new)</th>
                        <th>Selling (old → new)</th>
                        <th>MFD</th>
                        <th>EXP</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($previewRows as $r): ?>
                        <tr>
                            <td><?= (int)$r['row_no'] ?></td>
                            <td><?= htmlspecialchars($r['shop']) ?></td>
                            <td><?= htmlspecialchars($r['product']) ?></td>
                            <td><?= htmlspecialchars($r['variant']) ?></td>
                            <td><?= htmlspecialchars($r['batch']) ?></td>
                            <td><?= htmlspecialchars($r['barcode']) ?></td>
                            <td style="text-align:right;"><?= (float)$r['current_qty'] ?></td>
                            <td style="text-align:right;"><?= (float)$r['add_qty'] ?></td>
                            <td style="text-align:right; font-weight:bold;"><?= (float)$r['new_qty'] ?></td>
                            <td style="text-align:right;">
                                <?= number_format($r['current_purchase'],2) ?>
                                →
                                <strong><?= number_format($r['new_purchase'],2) ?></strong>
                            </td>
                            <td style="text-align:right;">
                                <?= number_format($r['current_selling'],2) ?>
                                →
                                <strong><?= number_format($r['new_selling'],2) ?></strong>
                            </td>
                            <td><?= $r['mfd'] ?: '-' ?></td>
                            <td><?= $r['exp'] ?: '-' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <form method="post" style="margin-top:12px;">
                <input type="hidden" name="step" value="confirm">
                <button class="btn btn-primary"
                        onclick="return confirm('Apply these changes to inventory?');">
                    ✅ Confirm & Update Inventory
                </button>
                <a href="inventory_import.php" class="btn btn-outline">Cancel / Start Over</a>
            </form>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>