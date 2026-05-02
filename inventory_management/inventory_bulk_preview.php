<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo '<div style="color:red">No file uploaded. <a href="inventory_bulk_form.php">Go back</a></div>';
    exit;
}

if (!isset($_FILES['excel_file']) || ($_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    die('Excel file is required');
}

function getCol(array $map, array $row, string $key, $default = '')
{
    return isset($map[$key]) ? ($row[$map[$key]] ?? $default) : $default;
}

function normalizeHeaderKey(string $value): string
{
    $value = strtolower(trim($value));
    $value = str_replace([' ', '-'], '_', $value);
    $value = preg_replace('/[^a-z0-9_]+/', '', $value);
    $value = preg_replace('/_+/', '_', $value);

    return trim($value, '_');
}

function normalizeLookupKey(string $value): string
{
    return strtolower(trim($value));
}

function roundBulkAmount(float $value): float
{
    return round($value, 0);
}

function calculateBulkPricing(float $mrp, float $purchasePrice, float $expensePercent, float $marginPercent, float $gstPercent): array
{
    $expenseAmt = roundBulkAmount(($purchasePrice * $expensePercent) / 100);
    $marginAmt = roundBulkAmount(($purchasePrice * $marginPercent) / 100);
    $sellingPrice = roundBulkAmount($purchasePrice + $expenseAmt + $marginAmt);
    $gstAmt = roundBulkAmount(($sellingPrice * $gstPercent) / 100);
    $finalSellingPrice = roundBulkAmount($sellingPrice + $gstAmt);
    $offerAmt = roundBulkAmount($mrp - $finalSellingPrice);
    $offerPercent = $mrp > 0 ? round(($offerAmt / $mrp) * 100, 2) : 0;

    return [
        'expense_amt' => $expenseAmt,
        'margin_amt' => $marginAmt,
        'selling_price' => $sellingPrice,
        'gst_amt' => $gstAmt,
        'final_selling_price' => $finalSellingPrice,
        'offer_amt' => $offerAmt,
        'offer_percent' => $offerPercent,
    ];
}

function cleanupBulkPreviewSession(): void
{
    if (!isset($_SESSION['inventory_bulk_preview']) || !is_array($_SESSION['inventory_bulk_preview'])) {
        $_SESSION['inventory_bulk_preview'] = [];
        return;
    }

    $expiry = time() - 7200;
    foreach ($_SESSION['inventory_bulk_preview'] as $token => $payload) {
        if (($payload['created_at'] ?? 0) < $expiry) {
            unset($_SESSION['inventory_bulk_preview'][$token]);
        }
    }
}

function buildProductMasterLookup(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            pm.id,
            pm.display_name,
            COALESCE(pm.gst_percentage, 0) AS gst_percentage,
            COALESCE(dsc.shop_type, '') AS main_category,
            COALESCE(dsc.category_name, '') AS subcategory
        FROM product_master pm
        LEFT JOIN default_shop_categories dsc ON dsc.id = pm.category_id
        ORDER BY pm.display_name
    ");

    $lookup = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = normalizeLookupKey((string)($row['display_name'] ?? ''));
        if ($key === '' || isset($lookup[$key])) {
            continue;
        }

        $lookup[$key] = [
            'id' => (int)($row['id'] ?? 0),
            'display_name' => trim((string)($row['display_name'] ?? '')),
            'gst_percent' => (float)($row['gst_percentage'] ?? 0),
            'main_category' => trim((string)($row['main_category'] ?? '')),
            'subcategory' => trim((string)($row['subcategory'] ?? '')),
        ];
    }

    return $lookup;
}

function buildCategoryMarginLookup(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT category_name, margin_percent, expenses_percent FROM shop_categories");
    $lookup = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = normalizeLookupKey((string)($row['category_name'] ?? ''));
        if ($key === '') {
            continue;
        }

        $lookup[$key] = [
            'margin_percent' => (float)($row['margin_percent'] ?? 0),
            'expense_percent' => (float)($row['expenses_percent'] ?? 0),
        ];
    }

    return $lookup;
}

function resolveCategoryMargins(array $lookup, string $category): array
{
    return $lookup[normalizeLookupKey($category)] ?? [
        'margin_percent' => 0.0,
        'expense_percent' => 0.0,
    ];
}

function isWideFormatTemplate($sheet): bool
{
    return normalizeHeaderKey((string)$sheet->getCell('A1')->getFormattedValue()) === 'category'
        && normalizeHeaderKey((string)$sheet->getCell('B1')->getFormattedValue()) === 'product_name'
        && normalizeHeaderKey((string)$sheet->getCell('O1')->getFormattedValue()) === 'mrp'
        && normalizeHeaderKey((string)$sheet->getCell('P1')->getFormattedValue()) === 'purchase_price'
        && normalizeHeaderKey((string)$sheet->getCell('Q1')->getFormattedValue()) === 'quantity';
}

function isTruthyVariantMarker(string $value): bool
{
    return in_array(strtolower(trim($value)), ['x', 'yes', 'y', '1', 'ok', 'selected', 'true'], true);
}

function generatePreviewBatch(int $sourceRow, string $variantName, int $variantIndex): string
{
    return 'BATCH-' . strtoupper(substr(md5($sourceRow . '|' . $variantName . '|' . $variantIndex . '|' . uniqid('', true)), 0, 10));
}

function generatePreviewBarcode(string $category, string $providedBarcode, string $variantName, int $sourceRow, int $variantIndex, int $variantCount): string
{
    $providedBarcode = trim($providedBarcode);
    if ($providedBarcode !== '' && $variantCount <= 1) {
        return $providedBarcode;
    }

    if ($providedBarcode !== '') {
        $suffix = preg_replace('/[^A-Za-z0-9]+/', '', strtoupper($variantName));
        if ($suffix === '') {
            $suffix = (string)($variantIndex + 1);
        }

        return $providedBarcode . '-' . substr($suffix, 0, 12);
    }

    $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]+/', '', $category), 0, 3));
    if ($prefix === '') {
        $prefix = 'INV';
    }

    return $prefix . '-' . strtoupper(substr(md5($sourceRow . '|' . $variantName . '|' . $variantIndex . '|' . uniqid('', true)), 0, 10));
}

function parseVariantMetrics(string $variantName): array
{
    $variantName = trim($variantName);
    if ($variantName === '') {
        return ['variant_weight' => 0.0, 'unit_type' => 'piece', 'unit_value' => 1.0];
    }

    $normalized = strtolower($variantName);
    if (in_array($normalized, ['piece', 'pieces', 'pc', 'pcs', 'count'], true)) {
        return ['variant_weight' => 1.0, 'unit_type' => 'piece', 'unit_value' => 1.0];
    }

    if (preg_match('/^\s*([\d.]+)\s*(kg|g|mg|ml|l|lt|ltr|litre|litres|pc|pcs|piece|pieces|count)\s*$/i', $variantName, $matches)) {
        $value = (float)$matches[1];
        $unit = strtolower($matches[2]);
        $unitMap = [
            'kg' => 'kg',
            'g' => 'g',
            'mg' => 'mg',
            'ml' => 'ml',
            'l' => 'litre',
            'lt' => 'litre',
            'ltr' => 'litre',
            'litre' => 'litre',
            'litres' => 'litre',
            'pc' => 'piece',
            'pcs' => 'piece',
            'piece' => 'piece',
            'pieces' => 'piece',
            'count' => 'count',
        ];

        return [
            'variant_weight' => $value,
            'unit_type' => $unitMap[$unit] ?? 'piece',
            'unit_value' => $value > 0 ? $value : 1.0,
        ];
    }

    return ['variant_weight' => 0.0, 'unit_type' => 'piece', 'unit_value' => 1.0];
}

function buildPreviewRow(array $baseData, ?array $productMaster, array $categoryMarginLookup): array
{
    $category = trim((string)($baseData['category'] ?? ''));
    $subcategory = trim((string)($baseData['subcategory'] ?? ''));
    $productName = trim((string)($baseData['product_name'] ?? ''));
    $variantName = trim((string)($baseData['variant_name'] ?? ''));
    $mrp = roundBulkAmount((float)($baseData['mrp'] ?? 0));
    $purchasePrice = roundBulkAmount((float)($baseData['purchase_price'] ?? 0));
    $qty = (float)($baseData['qty'] ?? 0);

    if ($productMaster) {
        if (trim((string)($productMaster['main_category'] ?? '')) !== '') {
            $category = trim((string)$productMaster['main_category']);
        }
        if (trim((string)($productMaster['subcategory'] ?? '')) !== '') {
            $subcategory = trim((string)$productMaster['subcategory']);
        }
    }

    $marginInfo = resolveCategoryMargins($categoryMarginLookup, $category);
    $expensePercent = (float)($baseData['expense_percent'] ?? $marginInfo['expense_percent']);
    $marginPercent = (float)($baseData['margin_percent'] ?? $marginInfo['margin_percent']);
    $gstPercent = (float)($baseData['gst_percent'] ?? ($productMaster['gst_percent'] ?? 0));
    $variantMetrics = parseVariantMetrics($variantName);
    $pricing = calculateBulkPricing($mrp, $purchasePrice, $expensePercent, $marginPercent, $gstPercent);

    $messages = [];
    if ($productName === '') {
        $messages[] = 'Product name is required.';
    }
    if (!$productMaster) {
        $messages[] = 'This product is not available in Product Master.';
    }
    if ($category === '') {
        $messages[] = 'Category could not be resolved.';
    }
    if ($variantName === '') {
        $messages[] = 'Variant is required.';
    }
    if ($qty <= 0) {
        $messages[] = 'Quantity must be greater than 0.';
    }
    if (trim((string)($baseData['row_error'] ?? '')) !== '') {
        $messages[] = trim((string)$baseData['row_error']);
    }

    $messages = array_values(array_unique(array_filter(array_map('trim', $messages))));
    $rowError = implode(' ', $messages);

    return [
        'source_row' => (int)($baseData['source_row'] ?? 0),
        'category' => $category,
        'subcategory' => $subcategory,
        'product_name' => $productName,
        'variant_name' => $variantName,
        'mrp' => $mrp,
        'purchase_price' => $purchasePrice,
        'expense_percent' => $expensePercent,
        'margin_percent' => $marginPercent,
        'gst_percent' => $gstPercent,
        'qty' => $qty,
        'barcode' => trim((string)($baseData['barcode'] ?? '')),
        'batch' => trim((string)($baseData['batch'] ?? '')),
        'variant_mfd' => trim((string)($baseData['variant_mfd'] ?? '')),
        'variant_exp' => trim((string)($baseData['variant_exp'] ?? '')),
        'variant_weight' => (float)($baseData['variant_weight'] ?? $variantMetrics['variant_weight']),
        'original_quantity' => (float)($baseData['original_quantity'] ?? $qty),
        'rate' => (float)($baseData['rate'] ?? 0),
        'unit_type' => trim((string)($baseData['unit_type'] ?? $variantMetrics['unit_type'])) ?: 'piece',
        'unit_value' => (float)($baseData['unit_value'] ?? $variantMetrics['unit_value']),
        'product_master_id' => $productMaster['id'] ?? ($baseData['product_master_id'] ?? ''),
        'expense_amt' => $pricing['expense_amt'],
        'margin_amt' => $pricing['margin_amt'],
        'selling_price' => $pricing['selling_price'],
        'gst_amt' => $pricing['gst_amt'],
        'final_selling_price' => $pricing['final_selling_price'],
        'offer_amt' => $pricing['offer_amt'],
        'offer_percent' => $pricing['offer_percent'],
        'row_error' => $rowError,
        'uploadable' => $rowError === '',
    ];
}

function parseLegacyRows(array $rows, array $productMasterLookup, array $categoryMarginLookup): array
{
    $header = array_map(static fn($value) => normalizeHeaderKey((string)$value), $rows[0] ?? []);
    $map = array_flip($header);
    $previewRows = [];

    // Carry-forward values from previous row
    $prevCategory = '';
    $prevProductName = '';
    $prevMrp = 0.0;
    $prevPurchasePrice = 0.0;

    foreach (array_slice($rows, 1, null, true) as $index => $row) {
        $sourceRow = $index + 1;
        
        // Read current row values
        $category = trim((string)getCol($map, $row, 'category'));
        $subcategory = trim((string)getCol($map, $row, 'subcategory'));
        if ($subcategory === '') {
            $subcategory = trim((string)getCol($map, $row, 'sub_category'));
        }
        $productName = trim((string)getCol($map, $row, 'product_name'));
        $variantName = trim((string)getCol($map, $row, 'variant_name'));
        $qty = (float)getCol($map, $row, 'quantity', 0);
        $mrp = (float)getCol($map, $row, 'mrp', 0);
        $purchasePrice = (float)getCol($map, $row, 'purchase_price', 0);
        $barcodeInput = trim((string)getCol($map, $row, 'barcode'));

        // Skip completely blank rows
        $rowLooksBlank = $category === '' && $subcategory === '' && $productName === '' && $variantName === '' && $qty <= 0 && $mrp <= 0 && $purchasePrice <= 0 && $barcodeInput === '';
        if ($rowLooksBlank) {
            continue;
        }

        // Carry forward from previous row if current is empty
        if ($category === '' && $prevCategory !== '') {
            $category = $prevCategory;
        }
        if ($productName === '' && $prevProductName !== '') {
            $productName = $prevProductName;
        }
        if ($mrp <= 0 && $prevMrp > 0) {
            $mrp = $prevMrp;
        }
        if ($purchasePrice <= 0 && $prevPurchasePrice > 0) {
            $purchasePrice = $prevPurchasePrice;
        }

        // Update previous values for next iteration
        if ($category !== '') {
            $prevCategory = $category;
        }
        if ($productName !== '') {
            $prevProductName = $productName;
        }
        if ($mrp > 0) {
            $prevMrp = $mrp;
        }
        if ($purchasePrice > 0) {
            $prevPurchasePrice = $purchasePrice;
        }

        $productMaster = $productMasterLookup[normalizeLookupKey($productName)] ?? null;
        $resolvedCategory = $category !== '' ? $category : trim((string)($productMaster['main_category'] ?? ''));
        $previewRows[] = buildPreviewRow([
            'source_row' => $sourceRow,
            'category' => $category,
            'subcategory' => $subcategory,
            'product_name' => $productName,
            'variant_name' => $variantName,
            'mrp' => $mrp,
            'purchase_price' => $purchasePrice,
            'qty' => $qty,
            'barcode' => generatePreviewBarcode($resolvedCategory, $barcodeInput, $variantName, $sourceRow, 0, 1),
            'batch' => trim((string)getCol($map, $row, 'batch_no')) ?: generatePreviewBatch($sourceRow, $variantName, 0),
            'variant_mfd' => trim((string)getCol($map, $row, 'mfd', '')),
            'variant_exp' => trim((string)getCol($map, $row, 'exp', '')),
            'variant_weight' => (float)getCol($map, $row, 'variant_weight', 0),
            'original_quantity' => (float)getCol($map, $row, 'original_quantity', $qty),
            'rate' => (float)getCol($map, $row, 'rate', 0),
            'unit_type' => trim((string)getCol($map, $row, 'unit_type', '')),
            'unit_value' => (float)getCol($map, $row, 'unit_value', 0),
            'product_master_id' => getCol($map, $row, 'product_master_id', ''),
        ], $productMaster, $categoryMarginLookup);
    }

    return $previewRows;
}

function parseWideRows(array $rows, array $productMasterLookup, array $categoryMarginLookup): array
{
    $previewRows = [];
    $row2 = $rows[1] ?? [];
    $row3 = $rows[2] ?? [];
    $variantLabels = [];

    for ($columnIndex = 2; $columnIndex <= 13; $columnIndex++) {
        $label = trim((string)($row3[$columnIndex] ?? ''));
        if ($label === '') {
            $label = trim((string)($row2[$columnIndex] ?? ''));
        }
        $variantLabels[$columnIndex] = $label;
    }

    foreach (array_slice($rows, 3, null, true) as $index => $row) {
        $sourceRow = $index + 1;
        $category = trim((string)($row[0] ?? ''));
        $productName = trim((string)($row[1] ?? ''));
        $mrp = (float)($row[14] ?? 0);
        $purchasePrice = (float)($row[15] ?? 0);
        $fallbackQuantity = (float)($row[16] ?? 0);
        $variantMfd = trim((string)($row[17] ?? ''));
        $variantExp = trim((string)($row[18] ?? ''));
        $barcodeInput = trim((string)($row[19] ?? ''));
        $subcategory = trim((string)($row[20] ?? ''));

        $variantCells = [];
        foreach ($variantLabels as $columnIndex => $label) {
            if ($label === '') {
                continue;
            }
            $variantCells[] = trim((string)($row[$columnIndex] ?? ''));
        }

        $rowLooksBlank = $category === '' && $productName === '' && $subcategory === '' && $mrp <= 0 && $purchasePrice <= 0 && $fallbackQuantity <= 0 && $variantMfd === '' && $variantExp === '' && $barcodeInput === '' && !array_filter($variantCells, static fn($value) => $value !== '');
        if ($rowLooksBlank) {
            continue;
        }

        $productMaster = $productMasterLookup[normalizeLookupKey($productName)] ?? null;
        $selectedVariants = [];
        $selectedMarkers = [];

        foreach ($variantLabels as $columnIndex => $label) {
            if ($label === '') {
                continue;
            }

            $rawValue = trim((string)($row[$columnIndex] ?? ''));
            if ($rawValue === '') {
                continue;
            }

            if (is_numeric($rawValue)) {
                $quantity = (float)$rawValue;
                if ($quantity > 0) {
                    $selectedVariants[] = ['variant_name' => $label, 'qty' => $quantity];
                }
                continue;
            }

            if (isTruthyVariantMarker($rawValue) || normalizeLookupKey($rawValue) === normalizeLookupKey($label)) {
                $selectedMarkers[] = $label;
            }
        }

        $sharedRowError = '';
        if (empty($selectedVariants) && empty($selectedMarkers)) {
            $selectedVariants[] = ['variant_name' => '', 'qty' => $fallbackQuantity];
            $sharedRowError = 'Select at least one variant column.';
        } elseif (empty($selectedVariants) && !empty($selectedMarkers)) {
            if (count($selectedMarkers) === 1 && $fallbackQuantity > 0) {
                $selectedVariants[] = ['variant_name' => $selectedMarkers[0], 'qty' => $fallbackQuantity];
            } elseif (count($selectedMarkers) > 1 && $fallbackQuantity > 0) {
                $selectedVariants[] = ['variant_name' => implode(', ', $selectedMarkers), 'qty' => $fallbackQuantity];
                $sharedRowError = 'Enter quantity in each variant column when one row contains multiple variants.';
            } else {
                $selectedVariants[] = ['variant_name' => implode(', ', $selectedMarkers), 'qty' => $fallbackQuantity];
                $sharedRowError = 'Quantity is required for the selected variant.';
            }
        }

        $variantCount = count($selectedVariants);
        foreach ($selectedVariants as $variantIndex => $variantData) {
            $variantName = trim((string)($variantData['variant_name'] ?? ''));
            $resolvedCategory = $category !== '' ? $category : trim((string)($productMaster['main_category'] ?? ''));

            $previewRows[] = buildPreviewRow([
                'source_row' => $sourceRow,
                'category' => $category,
                'subcategory' => $subcategory,
                'product_name' => $productName,
                'variant_name' => $variantName,
                'mrp' => $mrp,
                'purchase_price' => $purchasePrice,
                'qty' => (float)($variantData['qty'] ?? 0),
                'barcode' => generatePreviewBarcode($resolvedCategory, $barcodeInput, $variantName, $sourceRow, $variantIndex, $variantCount),
                'batch' => generatePreviewBatch($sourceRow, $variantName, $variantIndex),
                'variant_mfd' => $variantMfd,
                'variant_exp' => $variantExp,
                'original_quantity' => (float)($variantData['qty'] ?? 0),
                'row_error' => $sharedRowError,
            ], $productMaster, $categoryMarginLookup);
        }
    }

    return $previewRows;
}

$shopId = (int)($_POST['shop_id'] ?? 0);
$locationId = (int)($_POST['location_id'] ?? 0);
$locationName = trim((string)($_POST['location_name'] ?? ''));
$shopName = '';

if ($shopId > 0) {
    $shopStmt = $pdo->prepare("
        SELECT s.shop_name, s.location_id, l.location_name
        FROM shops s
        LEFT JOIN locations l ON l.location_id = s.location_id
        WHERE s.id = ?
        LIMIT 1
    ");
    $shopStmt->execute([$shopId]);
    $shopRow = $shopStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $shopName = trim((string)($shopRow['shop_name'] ?? ''));
    if (!$locationId) {
        $locationId = (int)($shopRow['location_id'] ?? 0);
    }
    if ($locationName === '') {
        $locationName = trim((string)($shopRow['location_name'] ?? ''));
    }
}

if ($shopId <= 0 || $shopName === '') {
    echo '<div style="color:red">Please select a valid shop before uploading. <a href="inventory_bulk_form.php">Go back</a></div>';
    exit;
}

$spreadsheet = IOFactory::load($_FILES['excel_file']['tmp_name']);
$sheet = $spreadsheet->getActiveSheet();
$rows = $sheet->toArray('', true, true, false);

if (empty($rows)) {
    echo '<div style="color:red">Excel file is empty. <a href="inventory_bulk_form.php">Go back</a></div>';
    exit;
}

$productMasterLookup = buildProductMasterLookup($pdo);
$categoryMarginLookup = buildCategoryMarginLookup($pdo);
$previewRows = isWideFormatTemplate($sheet)
    ? parseWideRows($rows, $productMasterLookup, $categoryMarginLookup)
    : parseLegacyRows($rows, $productMasterLookup, $categoryMarginLookup);

if (empty($previewRows)) {
    echo '<div style="color:red">No product rows found in the Excel file. <a href="inventory_bulk_form.php">Go back</a></div>';
    exit;
}

$uploadableCount = 0;
$blockedCount = 0;
foreach ($previewRows as $previewRow) {
    if (!empty($previewRow['uploadable'])) {
        $uploadableCount++;
    } else {
        $blockedCount++;
    }
}

$sourceRows = array_filter(array_values(array_unique(array_map(static fn($row) => (int)($row['source_row'] ?? 0), $previewRows))), static fn($value) => $value > 0);

cleanupBulkPreviewSession();
$previewToken = bin2hex(random_bytes(16));
$_SESSION['inventory_bulk_preview'][$previewToken] = [
    'created_at' => time(),
    'shop_id' => $shopId,
    'shop_name' => $shopName,
    'location_id' => $locationId,
    'location_name' => $locationName,
    'rows' => $previewRows,
];

require_once __DIR__ . '/../includes/header.php';
?>
<style>
    .bulk-preview-wrap { padding: 20px; }
    .bulk-preview-meta { margin-bottom: 18px; color: #444; font-size: 14px; display: flex; gap: 12px; flex-wrap: wrap; }
    .bulk-preview-note { margin-bottom: 16px; padding: 12px 14px; border-radius: 8px; background: #fff4e5; color: #7a4a00; border: 1px solid #ffd39a; }
    .bulk-preview-table-wrap { overflow-x: auto; }
    .bulk-preview-table { border-collapse: collapse; width: 100%; min-width: 1650px; }
    .bulk-preview-table th, .bulk-preview-table td { border: 1px solid #888; padding: 8px; text-align: center; vertical-align: middle; }
    .bulk-preview-table th { background: #4b1468; color: #fff; position: sticky; top: 0; }
    .bulk-preview-table .warn { background: #ffeede; }
    .bulk-preview-table .row-invalid { background: #ffe0e0; }
    .bulk-preview-table .status-cell { text-align: left; min-width: 260px; font-size: 13px; line-height: 1.45; }
    .status-ready { color: #0f6b2e; font-weight: 700; }
    .status-blocked { color: #b00020; font-weight: 600; }
    .bulk-preview-table input[type="number"] { width: 78px; padding: 4px 6px; }
    .bulk-preview-actions { margin-top: 18px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
    .bulk-preview-actions button, .bulk-preview-actions a { padding: 10px 16px; border-radius: 6px; border: none; text-decoration: none; cursor: pointer; }
    .bulk-preview-actions button { background: #4b1468; color: #fff; }
    .bulk-preview-actions button:disabled { background: #aaa; cursor: not-allowed; }
    .bulk-preview-btn-secondary { background: #b25f00 !important; color: #fff; }
    .bulk-preview-actions a { background: #f3f3f3; color: #333; }
    .bulk-preview-status { margin-top: 10px; font-size: 14px; color: #4b1468; }
</style>

<div class="bulk-preview-wrap">
    <h2>Bulk Inventory Preview</h2>
    <div class="bulk-preview-meta">
        <span><strong>Shop:</strong> <?= htmlspecialchars($shopName) ?></span>
        <?php if ($locationName !== ''): ?><span><strong>Location:</strong> <?= htmlspecialchars($locationName) ?></span><?php endif; ?>
        <span><strong>Excel Rows:</strong> <?= count($sourceRows) ?></span>
        <span><strong>Generated Variant Rows:</strong> <?= count($previewRows) ?></span>
        <span><strong>Ready To Upload:</strong> <?= $uploadableCount ?></span>
        <span><strong>Blocked:</strong> <?= $blockedCount ?></span>
    </div>

    <?php if ($blockedCount > 0): ?>
        <div class="bulk-preview-note">Blocked rows will not be uploaded. Rows with products missing from Product Master are highlighted in red so you can fix the Excel and upload again.</div>
    <?php endif; ?>

    <form method="post" action="inventory_bulk_upload.php" id="bulkPreviewForm">
        <input type="hidden" name="preview_token" value="<?= htmlspecialchars($previewToken) ?>">
        <input type="hidden" name="edits_json" id="editsJson" value="">

        <div class="bulk-preview-table-wrap">
            <table class="bulk-preview-table">
                <thead>
                    <tr>
                        <th>Excel Row</th>
                        <th>Status</th>
                        <th>Category</th>
                        <th>Subcategory</th>
                        <th>Product Name</th>
                        <th>Variant</th>
                        <th>MRP</th>
                        <th>Purchase Price</th>
                        <th>Expense %</th>
                        <th>Expense Amt</th>
                        <th>Margin %</th>
                        <th>Margin Amt</th>
                        <th>Selling Price</th>
                        <th>GST (%)</th>
                        <th>GST Amt</th>
                        <th>Final Selling Price</th>
                        <th>Offer Price</th>
                        <th>Offer %</th>
                        <th>Qty</th>
                        <th>Barcode</th>
                        <th>Batch</th>
                        <th>MFD</th>
                        <th>EXP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($previewRows as $index => $previewRow): ?>
                        <?php $rowClasses = empty($previewRow['uploadable']) ? ['row-invalid'] : (($previewRow['final_selling_price'] > $previewRow['mrp']) ? ['warn'] : []); ?>
                        <tr class="<?= htmlspecialchars(implode(' ', $rowClasses)) ?>" data-row-index="<?= $index ?>" data-uploadable="<?= !empty($previewRow['uploadable']) ? '1' : '0' ?>">
                            <td><?= (int)($previewRow['source_row'] ?? 0) ?></td>
                            <td class="status-cell">
                                <?php if (!empty($previewRow['uploadable'])): ?>
                                    <span class="status-ready">Ready</span>
                                <?php else: ?>
                                    <span class="status-blocked"><?= htmlspecialchars($previewRow['row_error']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($previewRow['category']) ?></td>
                            <td><?= htmlspecialchars($previewRow['subcategory']) ?></td>
                            <td><?= htmlspecialchars($previewRow['product_name']) ?></td>
                            <td><?= htmlspecialchars($previewRow['variant_name']) ?></td>
                            <td><input type="number" step="1" min="0" data-field="mrp" value="<?= htmlspecialchars((string)$previewRow['mrp']) ?>" <?= empty($previewRow['uploadable']) ? 'disabled' : '' ?>></td>
                            <td><input type="number" step="1" min="0" data-field="purchase_price" value="<?= htmlspecialchars((string)$previewRow['purchase_price']) ?>" <?= empty($previewRow['uploadable']) ? 'disabled' : '' ?>></td>
                            <td><input type="number" step="0.01" min="0" data-field="expense_percent" value="<?= htmlspecialchars((string)$previewRow['expense_percent']) ?>" <?= empty($previewRow['uploadable']) ? 'disabled' : '' ?>></td>
                            <td class="expense_amt"><?= htmlspecialchars((string)$previewRow['expense_amt']) ?></td>
                            <td><input type="number" step="0.01" min="0" data-field="margin_percent" value="<?= htmlspecialchars((string)$previewRow['margin_percent']) ?>" <?= empty($previewRow['uploadable']) ? 'disabled' : '' ?>></td>
                            <td class="margin_amt"><?= htmlspecialchars((string)$previewRow['margin_amt']) ?></td>
                            <td class="selling_price"><?= htmlspecialchars((string)$previewRow['selling_price']) ?></td>
                            <td><input type="number" step="0.01" min="0" data-field="gst_percent" value="<?= htmlspecialchars((string)$previewRow['gst_percent']) ?>" <?= empty($previewRow['uploadable']) ? 'disabled' : '' ?>></td>
                            <td class="gst_amt"><?= htmlspecialchars((string)$previewRow['gst_amt']) ?></td>
                            <td class="final_selling_price"><?= htmlspecialchars((string)$previewRow['final_selling_price']) ?></td>
                            <td class="offer_amt"><?= htmlspecialchars((string)$previewRow['offer_amt']) ?></td>
                            <td class="offer_percent"><?= htmlspecialchars((string)$previewRow['offer_percent']) ?></td>
                            <td><?= htmlspecialchars((string)$previewRow['qty']) ?></td>
                            <td><?= htmlspecialchars($previewRow['barcode']) ?></td>
                            <td><?= htmlspecialchars($previewRow['batch']) ?></td>
                            <td><?= htmlspecialchars($previewRow['variant_mfd']) ?></td>
                            <td><?= htmlspecialchars($previewRow['variant_exp']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="bulk-preview-actions">
            <button type="button" class="bulk-preview-btn-secondary" id="applyMarginBtn" <?= $uploadableCount === 0 ? 'disabled' : '' ?>>Apply Margin %</button>
            <button type="submit" id="confirmUploadBtn" <?= $uploadableCount === 0 ? 'disabled' : '' ?>>Confirm & Upload</button>
            <a href="inventory_bulk_form.php?location_id=<?= (int)$locationId ?>&shop_id=<?= (int)$shopId ?>">Cancel</a>
        </div>
        <div class="bulk-preview-status" id="marginApplyStatus"><?php if ($uploadableCount === 0): ?>No uploadable rows available. Fix the blocked rows in Excel and upload again.<?php endif; ?></div>
    </form>
</div>
<script>
function roundAmount(value){return Math.round(value);}
function calculatePricing(mrp,purchase,expensePercent,marginPercent,gstPercent){var expenseAmt=roundAmount((purchase*expensePercent)/100);var marginAmt=roundAmount((purchase*marginPercent)/100);var sellingPrice=roundAmount(purchase+expenseAmt+marginAmt);var gstAmt=roundAmount((sellingPrice*gstPercent)/100);var finalSellingPrice=roundAmount(sellingPrice+gstAmt);var offerAmt=roundAmount(mrp-finalSellingPrice);var offerPercent=mrp>0?Math.round(((offerAmt/mrp)*100)*100)/100:0;return{mrp:mrp,purchase:purchase,expensePercent:expensePercent,marginPercent:marginPercent,gstPercent:gstPercent,expenseAmt:expenseAmt,marginAmt:marginAmt,sellingPrice:sellingPrice,gstAmt:gstAmt,finalSellingPrice:finalSellingPrice,offerAmt:offerAmt,offerPercent:offerPercent};}
function updateRowDisplay(row,pricing){row.querySelector('[data-field="mrp"]').value=pricing.mrp;row.querySelector('[data-field="purchase_price"]').value=pricing.purchase;row.querySelector('.expense_amt').textContent=pricing.expenseAmt;row.querySelector('.margin_amt').textContent=pricing.marginAmt;row.querySelector('.selling_price').textContent=pricing.sellingPrice;row.querySelector('.gst_amt').textContent=pricing.gstAmt;row.querySelector('.final_selling_price').textContent=pricing.finalSellingPrice;row.querySelector('.offer_amt').textContent=pricing.offerAmt;row.querySelector('.offer_percent').textContent=pricing.offerPercent.toFixed(2);if(row.dataset.uploadable==='1'){if(pricing.finalSellingPrice>pricing.mrp){row.classList.add('warn');}else{row.classList.remove('warn');}}}
function recalculateRow(row){var mrp=roundAmount(parseFloat(row.querySelector('[data-field="mrp"]').value)||0);var purchase=roundAmount(parseFloat(row.querySelector('[data-field="purchase_price"]').value)||0);var expensePercent=parseFloat(row.querySelector('[data-field="expense_percent"]').value)||0;var marginPercent=parseFloat(row.querySelector('[data-field="margin_percent"]').value)||0;var gstPercent=parseFloat(row.querySelector('[data-field="gst_percent"]').value)||0;var pricing=calculatePricing(mrp,purchase,expensePercent,marginPercent,gstPercent);updateRowDisplay(row,pricing);return pricing;}
function findAdjustedMarginPercent(pricing){var targetFinalSellingPrice=Math.max(pricing.mrp-2,0);if(pricing.finalSellingPrice<=pricing.mrp||pricing.purchase<=0){return pricing.marginPercent;}var currentMarginAmount=roundAmount((pricing.purchase*pricing.marginPercent)/100);for(var marginAmount=currentMarginAmount;marginAmount>=0;marginAmount--){var candidateMarginPercent=Math.round(((marginAmount/pricing.purchase)*100)*100)/100;var candidatePricing=calculatePricing(pricing.mrp,pricing.purchase,pricing.expensePercent,candidateMarginPercent,pricing.gstPercent);if(candidatePricing.finalSellingPrice<=targetFinalSellingPrice){return candidateMarginPercent;}}return 0;}
document.querySelectorAll('#bulkPreviewForm tbody tr[data-uploadable="1"]').forEach(function(row){row.querySelectorAll('input[data-field]').forEach(function(input){input.addEventListener('input',function(){recalculateRow(row);});});});
var applyMarginBtn=document.getElementById('applyMarginBtn');if(applyMarginBtn){applyMarginBtn.addEventListener('click',function(){var adjustedRows=0;var unresolvedRows=0;var statusEl=document.getElementById('marginApplyStatus');document.querySelectorAll('#bulkPreviewForm tbody tr[data-uploadable="1"]').forEach(function(row){var pricing=recalculateRow(row);if(pricing.finalSellingPrice>pricing.mrp){var marginInput=row.querySelector('[data-field="margin_percent"]');var adjustedMarginPercent=findAdjustedMarginPercent(pricing);marginInput.value=adjustedMarginPercent.toFixed(2);var updatedPricing=recalculateRow(row);if(updatedPricing.finalSellingPrice<=Math.max(updatedPricing.mrp-2,0)){adjustedRows++;}else{unresolvedRows++;}}});if(adjustedRows===0&&unresolvedRows===0){statusEl.textContent='No highlighted rows require a margin adjustment.';}else if(unresolvedRows===0){statusEl.textContent=adjustedRows+' highlighted row(s) were adjusted successfully.';}else{statusEl.textContent=adjustedRows+' row(s) were adjusted successfully. '+unresolvedRows+' row(s) could not reach the MRP - 2 target without reducing margin below 0%.';}});}
document.getElementById('bulkPreviewForm').addEventListener('submit',function(){var edits=[];document.querySelectorAll('#bulkPreviewForm tbody tr[data-row-index]').forEach(function(row){var mrpField=row.querySelector('[data-field="mrp"]');var purchaseField=row.querySelector('[data-field="purchase_price"]');var expenseField=row.querySelector('[data-field="expense_percent"]');var marginField=row.querySelector('[data-field="margin_percent"]');var gstField=row.querySelector('[data-field="gst_percent"]');edits.push({mrp:mrpField?mrpField.value:'',purchase_price:purchaseField?purchaseField.value:'',expense_percent:expenseField?expenseField.value:'',margin_percent:marginField?marginField.value:'',gst_percent:gstField?gstField.value:''});});document.getElementById('editsJson').value=JSON.stringify(edits);});
</script>


