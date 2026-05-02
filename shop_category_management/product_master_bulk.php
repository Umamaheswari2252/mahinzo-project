<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../vendor/autoload.php';
/* ADD THIS IF NOT PRESENT */
if (!function_exists('normalizeKey')) {
    function normalizeKey($str) {
        $str = strtolower(trim($str));
        return preg_replace('/[^a-z0-9]/', '', $str);
    }
}

use PhpOffice\PhpSpreadsheet\IOFactory;

/* =========================================
   CONFIG
========================================= */

$allowedColumns = [
    // Common columns (in ALL templates)
    'display_name','tamil_name','brand','category_name','gst_percentage','description','tags','status','image_name',
    'hsn_code','sac_code','storage_type',

    // Bakery specific
    'bakery_flavour','bakery_contains_egg','bakery_ingredients','bakery_allergen_info',

    // Fruits & Vegetables specific
    'fv_variety','fv_organic',

    // Grocery specific
    'grocery_brand_category','grocery_manufacturer','grocery_ingredients',

    // Hotel / Snacks specific
    'hotel_food_type','hotel_cuisine',

    // Meat specific
    'meat_type','meat_skin_type',
    
    // Stationary specific
    'stationary_material_type','stationary_grade_quality',
    
    // Beauty & Personal Care specific
    'bpc_skin_hair_type','bpc_grade_quality','bpc_ingredients','bpc_allergen_info','bpc_contains_alcohol',
    
    // Home & Kitchen specific
    'hk_material_type','hk_grade_quality','hk_usage_type',
    
    // Kids & Toys specific
    'kt_material_type','kt_fabric_type','kt_season','kt_child_safe','kt_non_toxic',
    'kt_food_type','kt_ingredients','kt_allergenic_info','kt_bpa_free'
];

$successCount = 0;
$updatedCount = 0;
$errors = [];

/* =========================================
   PROCESS UPLOAD
========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (empty($_FILES['excel']['name'])) {
        $errors[] = "No Excel file uploaded.";
    } else {

        try {
            $spreadsheet = IOFactory::load($_FILES['excel']['tmp_name']);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, true);

            if (count($rows) < 2) {
                throw new Exception("Excel file is empty.");
            }

            /* HEADER */
            $header = array_map('trim', $rows[1]);
            unset($rows[1]);

            // Detect unknown columns (skip empty column headers)
            foreach ($header as $h) {
                // Skip empty columns
                if ($h === '') {
                    continue;
                }
                if (!in_array($h, $allowedColumns)) {
                    $errors[] = "Unknown column in Excel: '<b>$h</b>' (This column is not in the template. Please download fresh template and check column names.)";
                }
            }

            if ($errors) {
                $errorMsg = "Fix Excel template errors and retry:<br><br>" . implode('<br>', $errors);
                throw new Exception($errorMsg);
            }

            /* LOOP ROWS */
            foreach ($rows as $rowNum => $row) {
                // Skip completely empty rows
                $isEmpty = true;
                foreach ($header as $col => $name) {
                    if (isset($row[$col]) && trim($row[$col]) !== '') {
                        $isEmpty = false;
                        break;
                    }
                }
                if ($isEmpty) continue;

                try {
                    $data = [];

                    foreach ($header as $col => $name) {
                        // Skip empty column names
                        if ($name === '') {
                            continue;
                        }
                        $data[$name] = trim($row[$col] ?? '');
                    }

                    /* REQUIRED */
                    if ($data['display_name'] === '') {
                        throw new Exception("Display Name missing");
                    }

                    if ($data['category_name'] === '') {
                        throw new Exception("Category missing");
                    }

                    /* PRODUCT KEY */
                    $data['product_key'] = normalizeKey($data['display_name']);

                    /* STATUS */
                    if ($data['status'] === '') {
                        $data['status'] = 'Active';
                    }

/* =========================================
   CATEGORY NAME → ID (PARENT / CHILD SAFE)
========================================= */

$categoryName = trim($data['category_name']);
$statusCondition = defaultShopCategoryStatusCondition($pdo);

// Use default_shop_categories for category lookup
$catStmt = $pdo->prepare("
    SELECT id
    FROM default_shop_categories
    WHERE category_name = ?
      AND $statusCondition
    LIMIT 1
");
$catStmt->execute([$categoryName]);
$catId = $catStmt->fetchColumn();

if (!$catId) {
    throw new Exception("Invalid category: " . $categoryName);
}

$data['category_id'] = $catId;
unset($data['category_name']);


                    /* IMAGE HANDLING */
                    $image_path = null;
                    if (!empty($data['image_name'])) {

                        $source = __DIR__ . '/../location/uploads/master/' . $data['image_name'];

                        if (!file_exists($source)) {
                            throw new Exception("Image not found: ".$data['image_name']);
                        }

                        $ext = pathinfo($data['image_name'], PATHINFO_EXTENSION);
                        $newName = $data['product_key'] . '.' . $ext;
                        $target = __DIR__ . '/../location/uploads/master/' . $newName;

                        if ($source !== $target) {
                            rename($source, $target);
                        }

                        $image_path = 'mahinzo/location/uploads/master/' . $newName;
                    }

                    unset($data['image_name']);
                    $data['image_path'] = $image_path;

                    /* CHECK IF PRODUCT ALREADY EXISTS */
                    $checkStmt = $pdo->prepare("SELECT id FROM product_master WHERE product_key = ?");
                    $checkStmt->execute([$data['product_key']]);
                    $existingId = $checkStmt->fetchColumn();

                    if ($existingId) {
                        /* UPDATE EXISTING PRODUCT - Only update non-empty columns */
                        $updateParts = [];
                        $updateData = ['id' => $existingId];
                        
                        foreach ($data as $key => $value) {
                            // Skip empty keys and empty values
                            if ($key === '' || $value === '' || $value === null) {
                                continue;
                            }
                            $updateParts[] = "$key = :$key";
                            $updateData[$key] = $value;
                        }
                        
                        if (count($updateParts) > 0) {
                            $sql = "UPDATE product_master SET " . implode(', ', $updateParts) . " WHERE id = :id";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($updateData);
                        }
                        
                        $updatedCount++;
                    } else {
                        /* INSERT NEW PRODUCT */
                        // Filter out any empty column names
                        $data = array_filter($data, function($key) {
                            return $key !== '';
                        }, ARRAY_FILTER_USE_KEY);
                        
                        $cols = array_keys($data);
                        $placeholders = array_map(function($col) { return ":$col"; }, $cols);
                        
                        $sql = "INSERT INTO product_master (" .
                               implode(', ', $cols) .
                               ") VALUES (" .
                               implode(', ', $placeholders) . ")";

                        $stmt = $pdo->prepare($sql);
                        $stmt->execute($data);
                        
                        $successCount++;
                    }

                } catch (Exception $e) {
                    $errors[] = "Row {$rowNum}: ".$e->getMessage();
                }
            }

        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Bulk Upload – Product Master</title>

<style>
body{font-family:'Times New Roman',serif;background:#fff;margin:0}
.wrapper{padding:24px;max-width:900px}
h2{margin-bottom:10px}
.box{border:1px solid #ccc;border-radius:10px;padding:20px;background:#fafafa}
.btn{padding:8px 16px;border:none;border-radius:6px;font-weight:600;cursor:pointer}
.btn-primary{background:#530862;color:#fff}
.btn-outline{border:1px solid #530862;background:#fff;color:#530862}
.error{background:#ffe8e8;border-left:4px solid #d32f2f;padding:10px;margin-top:10px}
.success{background:#e8ffe8;border-left:4px solid green;padding:10px;margin-top:10px}
</style>
</head>
<body>

<?php require __DIR__.'/../location/header.php'; ?>

<div class="wrapper">


<h2>Bulk Upload – Product Master</h2>

<a class="btn btn-outline" href="<?php echo BASE_PATH; ?>shop_category_management/product_master.php">← Back</a>

<div style="margin-bottom:16px">
    <div style="display:flex; flex-wrap:wrap; gap:16px; margin-bottom:16px;">
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_bakery.php">
                    ⬇ Download Template for<br><b>Bakery</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_fruits_vegetables.php">
                    ⬇ Download Template for<br><b>Fruits & Vegetables</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_grocery.php">
                    ⬇ Download Template for<br><b>Grocery</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_meat.php">
                    ⬇ Download Template for<br><b>Meat</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_hotel_snacks.php">
                    ⬇ Download Template for<br><b>Hotel & Snacks</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_stationary.php">
                    ⬇ Download Template for<br><b>Stationary & Office Supplies</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_beauty_personal_care.php">
                    ⬇ Download Template for<br><b>Beauty & Personal Care</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_home_kitchen.php">
                    ⬇ Download Template for<br><b>Home & Kitchen</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_baby_kids_toys.php">
                    ⬇ Download Template for<br><b>Baby, Kids & Toys</b>
                </a>
                <a class="btn btn-outline" style="font-size:16px; padding:14px 24px; min-width:280px; text-align:center; box-shadow:0 2px 8px #eee;" href="product_master_template_flowers.php">
                    ⬇ Download Template for<br><b>Flowers</b>
                </a>
    </div>
</div>

<div class="box" style="margin-top:20px">
<form method="post" enctype="multipart/form-data">
        <label><strong>Select Excel File (.xlsx)</strong></label><br>
        <span style="font-size:13px;color:#555">Choose the correct template for your category. Only subcategories for the selected template will show in dropdowns.</span><br><br>
        <input type="file" name="excel" accept=".xlsx" required><br><br>
        <button class="btn btn-primary">Upload & Import</button>
</form>
</div>

<?php if ($successCount || $updatedCount): ?>
<div class="success">
    ✅ <b>Bulk Upload Summary:</b><br>
    <?php if ($successCount): ?>
        • <b><?= $successCount ?></b> new products added<br>
    <?php endif; ?>
    <?php if ($updatedCount): ?>
        • <b><?= $updatedCount ?></b> existing products updated<br>
    <?php endif; ?>
    <b>Total: <?= $successCount + $updatedCount ?></b> records processed successfully
</div>
<?php endif; ?>

<?php if ($errors): ?>
<div class="error">
    <b>Errors:</b>
    <ul>
        <?php foreach ($errors as $e): ?>
            <li><?= $e ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

</div>
</body>
</html>
