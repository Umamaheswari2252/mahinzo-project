<?php
// inventory_bulk_upload.php
// Handles bulk upload confirmation using preview data stored in session.
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: inventory_bulk_form.php');
    exit;
}

function bulkTableSlug(string $value): string
{
    return preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($value))));
}

function normalizeBulkDate($value): ?string
{
    $value = trim((string)$value);
    if ($value === '' || $value === '0000-00-00') {
        return null;
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return $value;
    }

    if (strpos($value, '/') !== false) {
        $parts = explode('/', $value);
        if (count($parts) === 3) {
            $d = (int)$parts[0];
            $m = (int)$parts[1];
            $y = (int)$parts[2];

            if ($y > 31) {
                return sprintf('%04d-%02d-%02d', $y, $m, $d);
            }

            return sprintf('%04d-%02d-%02d', $y, $d, $m);
        }
    }

    return $value;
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

function getShopContext(PDO $pdo, int $shopId, array $fallback = []): array
{
    $context = [
        'shop_id' => $shopId,
        'shop_name' => trim((string)($fallback['shop_name'] ?? '')),
        'location_id' => (int)($fallback['location_id'] ?? 0),
        'location_name' => trim((string)($fallback['location_name'] ?? '')),
    ];

    if ($shopId <= 0) {
        return $context;
    }

    $stmt = $pdo->prepare("
        SELECT s.shop_name, s.location_id, l.location_name
        FROM shops s
        LEFT JOIN locations l ON l.location_id = s.location_id
        WHERE s.id = ?
        LIMIT 1
    ");
    $stmt->execute([$shopId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        $context['shop_name'] = trim((string)($row['shop_name'] ?? ''));
        $context['location_id'] = (int)($row['location_id'] ?? 0);
        $context['location_name'] = trim((string)($row['location_name'] ?? ''));
    }

    return $context;
}

function tableExists(PDO $pdo, string $tableName): bool
{
    $stmt = $pdo->prepare("
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = ?
        LIMIT 1
    ");
    $stmt->execute([$tableName]);

    return (bool)$stmt->fetchColumn();
}

function buildCandidateTableName(string $prefix, string $baseTable): string
{
    $tableName = $prefix !== '' ? $prefix . '_' . $baseTable : $baseTable;
    $tableName = trim($tableName, '_');

    if ($tableName !== '' && !preg_match('/^[a-z]/', $tableName)) {
        $tableName = 's_' . $tableName;
    }

    return $tableName;
}

function resolveInventoryTables(PDO $pdo, string $category, string $shopName, string $locationName): array
{
    $categorySlug = bulkTableSlug($category);
    if ($categorySlug === '') {
        throw new RuntimeException('Category is empty.');
    }

    $baseProductsTable = $categorySlug . '_products';
    $baseVariantsTable = $categorySlug . '_variants';
    $prefix = trim(($locationName !== '' ? bulkTableSlug($locationName) . '_' : '') . bulkTableSlug($shopName), '_');

    $productCandidates = [];
    if ($prefix !== '') {
        $productCandidates[] = buildCandidateTableName($prefix, $baseProductsTable);
    }
    $productCandidates[] = buildCandidateTableName('', $baseProductsTable);
    $productCandidates = array_values(array_unique(array_filter($productCandidates)));

    $productsTable = null;
    foreach ($productCandidates as $candidate) {
        if (tableExists($pdo, $candidate)) {
            $productsTable = $candidate;
            break;
        }
    }

    if ($productsTable === null) {
        throw new RuntimeException('Products table not found for category "' . $category . '".');
    }

    $variantCandidates = [];
    if ($prefix !== '') {
        $variantCandidates[] = buildCandidateTableName($prefix, $baseVariantsTable);
    }
    $variantCandidates[] = buildCandidateTableName('', $baseVariantsTable);
    $variantCandidates = array_values(array_unique(array_filter($variantCandidates)));

    $variantsTable = null;
    foreach ($variantCandidates as $candidate) {
        if (tableExists($pdo, $candidate)) {
            $variantsTable = $candidate;
            break;
        }
    }

    if ($variantsTable === null) {
        throw new RuntimeException('Variants table not found for category "' . $category . '".');
    }

    return [
        'products' => $productsTable,
        'variants' => $variantsTable,
    ];
}

function getTableColumns(PDO $pdo, string $tableName, array &$cache): array
{
    if (!isset($cache[$tableName])) {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$tableName`");
        $cache[$tableName] = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    return $cache[$tableName];
}

$previewToken = trim((string)($_POST['preview_token'] ?? ''));
$previewPayload = $_SESSION['inventory_bulk_preview'][$previewToken] ?? null;

if ($previewToken === '' || !is_array($previewPayload) || empty($previewPayload['rows'])) {
    echo "<div style='color:red'><b>Preview expired.</b> Please upload the Excel file again from the bulk upload form.</div>";
    exit;
}

$editsJson = trim((string)($_POST['edits_json'] ?? ''));
$rowEdits = [];

if ($editsJson !== '') {
    $decodedEdits = json_decode($editsJson, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedEdits)) {
        echo "<div style='color:red'><b>Invalid preview data received.</b> Please go back and try the upload again.</div>";
        exit;
    }
    $rowEdits = $decodedEdits;
}

$previewRows = $previewPayload['rows'];
$shopContext = getShopContext($pdo, (int)($previewPayload['shop_id'] ?? 0), [
    'shop_name' => $previewPayload['shop_name'] ?? '',
    'location_id' => $previewPayload['location_id'] ?? 0,
    'location_name' => $previewPayload['location_name'] ?? '',
]);

$shopId = (int)$shopContext['shop_id'];
$shopName = $shopContext['shop_name'];
$locationId = (int)$shopContext['location_id'];
$locationName = $shopContext['location_name'];

$success = 0;
$errors = [];
$skippedPreviewRows = [];
$tableCache = [];
$columnCache = [];

foreach ($previewRows as $index => $row) {
    $editRow = isset($rowEdits[$index]) && is_array($rowEdits[$index]) ? $rowEdits[$index] : [];
    $sourceRow = (int)($row['source_row'] ?? ($index + 2));
    $rowError = trim((string)($row['row_error'] ?? ''));
    $uploadable = !empty($row['uploadable']);

    if (!$uploadable || $rowError !== '') {
        $skippedPreviewRows[] = 'Excel row ' . $sourceRow . ': ' . ($rowError !== '' ? $rowError : 'Blocked in preview.');
        continue;
    }

    $category = strtolower(trim((string)($row['category'] ?? '')));
    $subcategory = trim((string)($row['subcategory'] ?? ''));
    $productName = trim((string)($row['product_name'] ?? ''));
    $variantName = trim((string)($row['variant_name'] ?? ''));
    $quantity = (float)($row['qty'] ?? 0);
    $mrp = roundBulkAmount((float)($editRow['mrp'] ?? ($row['mrp'] ?? 0)));
    $purchasePrice = roundBulkAmount((float)($editRow['purchase_price'] ?? ($row['purchase_price'] ?? 0)));
    $expensePercent = (float)($editRow['expense_percent'] ?? ($row['expense_percent'] ?? 0));
    $marginPercent = (float)($editRow['margin_percent'] ?? ($row['margin_percent'] ?? 0));
    $gstPercent = (float)($editRow['gst_percent'] ?? ($row['gst_percent'] ?? 0));
    $barcode = trim((string)($row['barcode'] ?? ''));
    $batchNo = trim((string)($row['batch'] ?? ''));
    $variantWeight = (float)($row['variant_weight'] ?? 0);
    $originalQuantity = (float)($row['original_quantity'] ?? $quantity);
    $rate = (float)($row['rate'] ?? 0);
    $unitType = trim((string)($row['unit_type'] ?? 'piece'));
    $unitValue = (float)($row['unit_value'] ?? 1);
    $productMasterId = $row['product_master_id'] !== '' ? $row['product_master_id'] : null;
    $mfd = normalizeBulkDate($row['variant_mfd'] ?? null);
    $exp = normalizeBulkDate($row['variant_exp'] ?? null);

    if ($subcategory === '' && $productName !== '') {
        $pmStmt = $pdo->prepare("
            SELECT dsc.category_name
            FROM product_master pm
            JOIN default_shop_categories dsc ON pm.category_id = dsc.id
            WHERE pm.display_name = ?
            LIMIT 1
        ");
        $pmStmt->execute([$productName]);
        $autoSubcategory = $pmStmt->fetchColumn();
        if ($autoSubcategory) {
            $subcategory = trim((string)$autoSubcategory);
        }
    }

    if ($productMasterId === null && $productName !== '') {
        $pmIdStmt = $pdo->prepare('SELECT id FROM product_master WHERE display_name = ? LIMIT 1');
        $pmIdStmt->execute([$productName]);
        $productMasterId = $pmIdStmt->fetchColumn() ?: null;
    }

    $pricing = calculateBulkPricing($mrp, $purchasePrice, $expensePercent, $marginPercent, $gstPercent);
    $billingProfit = roundBulkAmount(($pricing['final_selling_price'] - $purchasePrice) * $quantity);

    if ($shopId <= 0 || $shopName === '' || $productName === '' || $category === '') {
        $errors[] = 'Excel row ' . $sourceRow . ': Missing shop, product_name, or category.';
        continue;
    }

    if ($productMasterId === null || (int)$productMasterId <= 0) {
        $errors[] = 'Excel row ' . $sourceRow . ': Product is missing in Product Master.';
        continue;
    }

    try {
        if (!isset($tableCache[$category])) {
            $tableCache[$category] = resolveInventoryTables($pdo, $category, $shopName, $locationName);
        }

        $productsTable = $tableCache[$category]['products'];
        $variantsTable = $tableCache[$category]['variants'];

        $productStmt = $pdo->prepare("SELECT id FROM `$productsTable` WHERE name = ? AND shop_id = ? LIMIT 1");
        $productStmt->execute([$productName, $shopId]);
        $productId = $productStmt->fetchColumn();

        if ($productId) {
            $updateProductStmt = $pdo->prepare("
                UPDATE `$productsTable`
                SET shop_name = ?, sub_category_name = ?, category_name = ?, product_master_id = ?
                WHERE id = ?
            ");
            $updateProductStmt->execute([$shopName, $subcategory, $category, $productMasterId, $productId]);
        } else {
            $insertProductStmt = $pdo->prepare("
                INSERT INTO `$productsTable`
                    (name, shop_id, shop_name, sub_category_name, category_name, product_master_id, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $insertProductStmt->execute([$productName, $shopId, $shopName, $subcategory, $category, $productMasterId]);
            $productId = $pdo->lastInsertId();
        }

        $existingVariantStmt = $pdo->prepare("SELECT id FROM `$variantsTable` WHERE product_id = ? AND batch_no = ? LIMIT 1");
        $existingVariantStmt->execute([$productId, $batchNo]);
        $variantId = $existingVariantStmt->fetchColumn();

        if (!$variantId) {
            $tableColumns = getTableColumns($pdo, $variantsTable, $columnCache);

            $variantData = [
                'product_id' => $productId,
                'variant_name' => $variantName,
                'purchase_price' => $purchasePrice,
                'selling_price' => $pricing['selling_price'],
                'mrp' => $mrp,
                'quantity' => $quantity,
                'batch_no' => $batchNo,
                'expense_percent' => $expensePercent,
                'expense_amt' => $pricing['expense_amt'],
                'margin_percent' => $marginPercent,
                'margin_amt' => $pricing['margin_amt'],
                'gst_percent' => $gstPercent,
                'gst_amt' => $pricing['gst_amt'],
                'final_selling_price' => $pricing['final_selling_price'],
                'offer_price' => $pricing['offer_amt'],
                'offer_percent' => $pricing['offer_percent'],
                'mfd' => $mfd,
                'exp' => $exp,
                'barcode' => $barcode,
                'variant_weight' => $variantWeight,
                'original_quantity' => $originalQuantity,
                'billing_profit' => $billingProfit,
                'rate' => $rate,
                'unit_type' => $unitType !== '' ? $unitType : 'piece',
                'unit_value' => $unitValue > 0 ? $unitValue : 1,
                'shop_id' => $shopId,
                'shop_name' => $shopName,
                'is_deleted' => 0,
                'auto_generated' => 1,
            ];

            $insertData = [];
            foreach ($variantData as $column => $value) {
                if (in_array($column, $tableColumns, true)) {
                    $insertData[$column] = $value;
                }
            }

            $columns = array_keys($insertData);
            $placeholders = array_fill(0, count($columns), '?');
            $insertSql = "INSERT INTO `$variantsTable` (`" . implode('`, `', $columns) . "`) VALUES (" . implode(', ', $placeholders) . ")";
            $insertVariantStmt = $pdo->prepare($insertSql);
            $insertVariantStmt->execute(array_values($insertData));
        }

        $success++;
    } catch (Throwable $e) {
        $errors[] = 'Excel row ' . $sourceRow . ': ' . $e->getMessage();
    }
}

unset($_SESSION['inventory_bulk_preview'][$previewToken]);

if ($success > 0 && empty($errors)) {
    $redirectCategory = '';
    foreach ($previewRows as $row) {
        $candidateCategory = strtolower(trim((string)($row['category'] ?? '')));
        if ($candidateCategory !== '') {
            $redirectCategory = $candidateCategory;
            break;
        }
    }

    $redirectUrl = 'unified_inventory.php?location_id=' . $locationId . '&shop_id=' . $shopId . '&category=' . urlencode($redirectCategory) . '&success=' . $success;
    echo "<script>window.location.href='" . $redirectUrl . "';</script>";
    exit;
}

if ($success > 0) {
    echo "<div style='color:green'><b>Uploaded rows:</b> " . $success . "</div>";
}

if ($skippedPreviewRows && $success === 0 && empty($errors)) {
    echo "<div style='color:#b25f00'><b>Skipped rows:</b><ul>";
    foreach ($skippedPreviewRows as $skippedRow) {
        echo '<li>' . htmlspecialchars($skippedRow) . '</li>';
    }
    echo "</ul></div>";
}

if ($errors) {
    echo "<div style='color:red'><b>Errors:</b><ul>";
    foreach ($errors as $error) {
        echo '<li>' . htmlspecialchars($error) . '</li>';
    }
    echo "</ul></div>";
    echo "<p><a href='inventory_bulk_form.php?location_id=" . (int)$locationId . "&shop_id=" . (int)$shopId . "'>Go back to bulk upload</a></p>";
    exit;
}

echo "<div style='color:#333'><b>No rows were uploaded.</b></div>";
