<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

/* =====================================================
   HELPERS
===================================================== */
function normalizeKey($str) {
    return preg_replace('/[^a-z0-9]/', '', strtolower($str));
}

function normalizeImagePath($path) {
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }

    // Use global helper so URL mapping stays consistent in frontend/backend.
    if (function_exists('image_url')) {
        $resolved = image_url($path);
        if ($resolved !== '') {
            return $resolved;
        }
    }

    // Final safe fallback.
    return BASE_PATH . ltrim($path, '/');
}

/* =====================================================
   SAVE (INSERT / UPDATE) - Must be before header.php to allow redirects
===================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    $data['product_key'] = normalizeKey($data['display_name']);
    $data['tamil_name'] = $_POST['tamil_name'] ?? null;
    $data['hsn_code'] = $_POST['hsn_code'] ?? null;
    $data['sac_code'] = $_POST['sac_code'] ?? null;
    $data['storage_type'] = $_POST['storage_type'] ?? null;

    // Default status
   if (!isset($data['status']) || $data['status'] === '') {
    $data['status'] = 'Active';
}


    /* IMAGE UPLOAD */
    if (!empty($_FILES['image']['name'])) {
        // Save to location/uploads/master
        $dir = __DIR__ . "/../location/uploads/master/";
        if (!is_dir($dir)) mkdir($dir, 0777, true);

        $file = $data['product_key'] . "_" . time() . "." .
                pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);

        move_uploaded_file($_FILES['image']['tmp_name'], $dir . $file);
        // Store portable relative path for both localhost and production.
        $data['image_path'] = "uploads/master/" . $file;
    }

    unset($data['row_id']); // important

    if (empty($_POST['row_id'])) {
        // Check if product_key already exists
        $check = $pdo->prepare("SELECT id FROM product_master WHERE product_key = ?");
        $check->execute([$data['product_key']]);
        
        if ($check->fetch()) {
            header("Location: product_master.php?error=" . urlencode("Product '{$data['display_name']}' already exists"));
            exit;
        }
        
        $cols = implode(',', array_keys($data));
        $vals = ':' . implode(',:', array_keys($data));
        $sql  = "INSERT INTO product_master ($cols) VALUES ($vals)";
    } else {
        // When updating, check if product_key exists for a different product
        $check = $pdo->prepare("SELECT id FROM product_master WHERE product_key = ? AND id != ?");
        $check->execute([$data['product_key'], $_POST['row_id']]);
        
        if ($check->fetch()) {
            header("Location: product_master.php?error=" . urlencode("Product name '{$data['display_name']}' already used by another product"));
            exit;
        }
        
        $set = [];
        foreach ($data as $k => $v) {
            $set[] = "$k=:$k";
        }
        $sql = "UPDATE product_master SET " . implode(',', $set) . " WHERE id=:id";
        $data['id'] = $_POST['row_id'];
    }

    $pdo->prepare($sql)->execute($data);
    header("Location: product_master.php?msg=Saved successfully");
    exit;
}

/* =====================================================
   DELETE - Must be before header.php to allow redirects
===================================================== */
if (isset($_GET['delete'])) {
    $pdo->prepare("DELETE FROM product_master WHERE id=?")
        ->execute([(int)$_GET['delete']]);
    header("Location: product_master.php?msg=Deleted");
    exit;
}

// Only include header.php if not an AJAX view request
if (!isset($_GET['ajax_view'])) {
    require_once __DIR__ . '/../location/header.php';
}

/* =====================================================
   MODE HANDLING
===================================================== */
$mode = $_GET['mode'] ?? 'list'; // list | add | edit | view

/* =====================================================
   LOAD CATEGORIES
===================================================== */

// Fetch all default categories, grouping by shop_type (case-insensitive) and category_name

$statusCondition = defaultShopCategoryStatusCondition($pdo);
$cats = $pdo->query("
    SELECT id, LOWER(shop_type) as shop_type, category_name as name
    FROM default_shop_categories
    WHERE $statusCondition
    ORDER BY shop_type, category_name
")->fetchAll(PDO::FETCH_ASSOC);

// Normalize group names for display (capitalize, handle common aliases)
$shopTypeAliases = [
    'meat' => 'Meats',
    'meats' => 'Meats',
    'vegetable' => 'Vegetables',
    'vegetables' => 'Vegetables',
    'fruits' => 'Fruits',
    'fruit' => 'Fruits',
    'grocery' => 'Grocery',
    'bakery' => 'Bakery',
    'hotel' => 'Hotel',
    'snacks' => 'Snacks',
    'stationary' => 'Stationary',
    'stationery' => 'Stationary',
    'stationery & office supplies' => 'Stationary & Office Supplies',
    'beauty' => 'Beauty & Personal Care',
    'personalcare' => 'Beauty & Personal Care',
    'home' => 'Home & Kitchen',
    'kitchen' => 'Home & Kitchen',
    'kids' => 'Kids & Toys',
    'toys' => 'Kids & Toys',
    'baby' => 'Kids & Toys',
    'baby, kids & toys' => 'Kids & Toys',
    'other' => 'Other',
];
$groups = [];
foreach ($cats as $c) {
    $typeKey = strtolower(trim($c['shop_type']));
    $groupName = $shopTypeAliases[$typeKey] ?? ucfirst($typeKey);
    $groups[$groupName][] = $c;
}

/* =====================================================
   FETCH LIST
===================================================== */
$where = [];
$params = [];

// Text search
if (!empty($_GET['q'])) {
    $searchTerm = '%' . trim($_GET['q']) . '%';
    $where[] = "(
        pm.display_name LIKE :q1
        OR pm.brand LIKE :q2
        OR pm.tags LIKE :q3
        OR c.category_name LIKE :q4
    )";
    $params[':q1'] = $searchTerm;
    $params[':q2'] = $searchTerm;
    $params[':q3'] = $searchTerm;
    $params[':q4'] = $searchTerm;
}

// Status filter
if (!empty($_GET['status'])) {
    $where[] = "pm.status = :status";
    $params[':status'] = $_GET['status'];
}

$sql = "
    SELECT pm.*, c.category_name AS category_name
    FROM product_master pm
    LEFT JOIN default_shop_categories c ON c.id = pm.category_id
";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY pm.display_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   FETCH SINGLE
===================================================== */
$edit = null;
if (in_array($mode, ['edit','view']) && isset($_GET['id'])) {
    $st = $pdo->prepare("SELECT * FROM product_master WHERE id=?");
    $st->execute([(int)$_GET['id']]);
    $edit = $st->fetch(PDO::FETCH_ASSOC);
    $edit['tamil_name'] = $edit['tamil_name'] ?? '';
    $edit['hsn_code'] = $edit['hsn_code'] ?? '';
    $edit['sac_code'] = $edit['sac_code'] ?? '';
    $edit['storage_type'] = $edit['storage_type'] ?? '';
    $edit['is_prebooking'] = $edit['is_prebooking'] ?? 'No';
}
if (isset($_GET['ajax_view'])) {
    $id = (int)$_GET['ajax_view'];

    $st = $pdo->prepare("
        SELECT pm.*, c.category_name AS category_name
        FROM product_master pm
        LEFT JOIN default_shop_categories c ON c.id = pm.category_id
        WHERE pm.id = ?
        LIMIT 1
    ");
    $st->execute([$id]);
    $p = $st->fetch(PDO::FETCH_ASSOC);

    if (!$p) {
        echo "<p>Product not found.</p>";
        exit;
    }
    ?>

    <table style="width:100%; border-collapse:collapse;">

        <tr><th align="left">Name</th><td><?= htmlspecialchars($p['display_name']) ?></td></tr>
        <tr><th align="left">Brand</th><td><?= htmlspecialchars($p['brand']) ?></td></tr>
        <tr><th align="left">Category</th><td><?= htmlspecialchars($p['category_name']) ?></td></tr>
        <tr><th align="left">GST</th><td><?= htmlspecialchars($p['gst_percentage']) ?></td></tr>
        <tr>
            <th align="left">Status</th>
            <td><?= htmlspecialchars($p['status'] ?? 'Active') ?></td>
        </tr>
        <tr>
            <th align="left">Is Prebooking</th>
            <td>
                <?php if (($p['is_prebooking'] ?? 'No') == 'Yes'): ?>
                    <span style="background:#ff6b6b; color:#fff; padding:4px 12px; border-radius:4px; font-weight:600;">YES - PREBOOKING ONLY</span>
                <?php else: ?>
                    <span style="background:#51cf66; color:#fff; padding:4px 12px; border-radius:4px;">No - Regular Product</span>
                <?php endif; ?>
            </td>
        </tr>

        <?php if ($p['image_path']): ?>
        <tr>
            <th align="left">Image</th>
            <td><img src="<?= normalizeImagePath($p['image_path']) ?>" style="width:120px"></td>
        </tr>
        <?php endif; ?>

        <tr><th align="left">Description</th><td><?= nl2br(htmlspecialchars($p['description'])) ?></td></tr>
        <tr><th align="left">Tags</th><td><?= htmlspecialchars($p['tags']) ?></td></tr>
    </table>

    <hr>

    <h4>Category Defaults</h4>

    <table style="width:100%; border-collapse:collapse;">
        <?php
        $map = [
    'bakery_flavour' => 'Flavour',
    'bakery_contains_egg' => 'Contains Egg',
    'bakery_pack_type' => 'Pack Type',
    'bakery_units_per_pack' => 'Units / Pack',
    'bakery_ingredients' => 'Ingredients',
    'bakery_allergen_info' => 'Allergen Info',

    'fv_variety' => 'Variety',
    'fv_organic' => 'Organic',

    // Use common HSN and Storage Type
    'hsn_code' => 'HSN Code',

    'grocery_shelf_life_days' => 'Shelf Life',
    'grocery_brand_category' => 'Brand Category',
    'grocery_manufacturer' => 'Manufacturer',
    'grocery_ingredients' => 'Ingredients',

    'hotel_food_type' => 'Food Type',
    'hotel_prep_time' => 'Preparation Time',
    'hotel_meal_type' => 'Meal Type',
    'hotel_spice_level' => 'Spice Level',
    'hotel_cuisine' => 'Cuisine',
    'hotel_plate_type' => 'Plate Type',
    'hotel_serving_count' => 'Serving Count',
    'hotel_kitchen_notes' => 'Kitchen Notes',

    'meat_type' => 'Meat Type',
    'meat_skin_type' => 'Skin Type',
    'meat_cleaning_option' => 'Cleaning Option',
    'meat_pack_unit' => 'Pack Unit',
    // Stationary Defaults
    'stationary_material_type' => 'Material Type',
    'stationary_grade_quality' => 'Grade/Quality',
    'stationary_pack_type' => 'Pack Type',
    'stationary_paper_gsm' => 'Paper GSM',
    'stationary_eco_friendly' => 'Eco Friendly',
    'stationary_reuseable' => 'Reusable',
    // Beauty & Personal Care Defaults
    'bpc_skin_hair_type' => 'Skin/Hair Type',
    'bpc_grade_quality' => 'Grade/Quality',
    'bpc_ingredients' => 'Ingredients',
    'bpc_allergen_info' => 'Allergen Info',
    'bpc_pack_type' => 'Pack Type',
    'bpc_shelf_life' => 'Shelf Life',
    'bpc_contains_alcohol' => 'Contains Alcohol',
    // Home & Kitchen Defaults
    'hk_material_type' => 'Material Type',
    'hk_grade_quality' => 'Grade/Quality',
    'hk_usage_type' => 'Usage Type',
    'hk_fragile_item' => 'Fragile Item',
    'hk_warranty_available' => 'Warranty Available',
    'hk_pack_type' => 'Pack Type',

    // Add common storage type
    'storage_type' => 'Storage Type',
    'is_prebooking' => 'Is Prebooking Only'
        ];

        foreach ($map as $col => $label) {
            if (!empty($p[$col])) {
                echo "<tr><th align='left'>{$label}</th><td>".htmlspecialchars($p[$col])."</td></tr>";
            }
        }
        ?>
    </table>

    <?php
    exit;
}

?>

<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Product Master</title>

<style>
body{font-family:'Times New Roman',serif;background:#fff;margin:0}
.wrapper{padding:24px}
h2{margin:0 0 10px; font-size:32px; font-weight:bold;}

.btn{padding:6px 12px;border-radius:6px;border:none;font-weight:600;cursor:pointer}
.btn-primary{background:#530862;color:#fff}
.btn-outline{border:1px solid #530862;background:#fff;color:#530862}
.btn-danger{background:#c62828;color:#fff}

table{width:100%;border-collapse:collapse;margin-top:20px}
th{background:#530862;color:#fff;padding:8px}
td{border:1px solid #ddd;padding:8px}

.section{
    margin-top:18px;
    padding:14px;
    border-radius:10px;
    border:1px solid #ddd;
    background:#fafafa
}
.section h4{
    margin:0 0 10px;
    font-size:15px;
    color:#530862
}
.grid{
    display:grid;
    grid-template-columns:repeat(auto-fill,minmax(220px,1fr));
    gap:10px
}
input,select,textarea{
    width:100%;
    padding:6px;
    border-radius:6px;
    border:1px solid #ccc;
    font-size:13px
}
.toolbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin:14px 0;
    flex-wrap:wrap;
}

.toolbar-form{
    display:flex;
    align-items:center;
    gap:8px;
    flex-wrap:wrap;
}

.toolbar-form input{
    min-width:260px;
}

.toolbar-actions{
    display:flex;
    align-items:center;
    gap:8px;
}
/* FORCE ONE-LINE TOOLBAR */
.toolbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    margin:14px 0;
    flex-wrap:nowrap;   /* ❗ NO WRAP */
}

.toolbar-form{
    display:flex;
    flex-direction:column;
    align-items:flex-start;
    gap:0;
    background:#f5f5f5;
    padding:10px 15px;
    border-radius:8px;
    border:1px solid #ddd;
}

.toolbar-form input,
.toolbar-form select{
    width:auto !important;   /* ❗ OVERRIDE 100% */
    height:34px;
}

.toolbar-form input{
    min-width:280px;
}

.toolbar-actions{
    display:flex;
    align-items:center;
    gap:8px;
    flex-wrap:nowrap;
    background:#f5f5f5;
    padding:10px 15px;
    border-radius:8px;
    border:1px solid #ddd;
}

.toolbar-actions .btn,
.toolbar-form .btn{
    height:34px;
    white-space:nowrap;
}


/* Mobile safety */
/*@media (max-width: 768px){
    .toolbar{
        flex-direction:column;
        align-items:stretch;
    }
    .toolbar-form,
    .toolbar-actions{
        justify-content:flex-start;
    }
}*/

textarea{resize:vertical}
img.thumb{width:50px;border-radius:4px}
</style>

<script>
document.addEventListener('keydown', function (e) {

    const fields = Array.from(
        document.querySelectorAll('input, select, textarea')
    ).filter(el => !el.disabled && el.offsetParent !== null);

    const index = fields.indexOf(document.activeElement);

    // ➡ Enter or Right Arrow → NEXT field
    if ((e.key === 'Enter' || e.key === 'ArrowRight') && index > -1) {
        e.preventDefault();
        if (fields[index + 1]) {
            fields[index + 1].focus();
        }
    }

    // ⬅ Left Arrow → PREVIOUS field
    if (e.key === 'ArrowLeft' && index > 0) {
        e.preventDefault();
        fields[index - 1].focus();
    }
});
</script>

<script>
function viewProduct(id){
    fetch('product_master.php?ajax_view=' + id)
        .then(res => res.text())
        .then(html => {
            document.getElementById('viewContent').innerHTML = html;
            document.getElementById('viewModal').style.display = 'block';
        });
}

function closeView(){
    document.getElementById('viewModal').style.display = 'none';
    document.getElementById('viewContent').innerHTML = '';
}

// Show/Hide defaults sections based on category selection
document.addEventListener('DOMContentLoaded', function() {
    const categorySelect = document.getElementById('categorySelect');
    if (!categorySelect) return;

    // Mapping of shop types to section names
    const typeMapping = {
        'meat': 'meat',
        'meats': 'meat',
        'vegetable': 'vegetables',
        'vegetables': 'vegetables',
        'fruit': 'vegetables',
        'fruits': 'vegetables',
        'grocery': 'grocery',
        'bakery': 'bakery',
        'hotel': 'hotel',
        'snacks': 'hotel',
        'stationary': 'stationary',
        'stationery': 'stationary',
        'stationery & office supplies': 'stationary',
        'beauty': 'beauty',
        'beauty & personal care': 'beauty',
        'personalcare': 'beauty',
        'home': 'home',
        'home & kitchen': 'home',
        'kitchen': 'home',
        'kids': 'kids',
        'toys': 'kids',
        'baby': 'kids',
        'baby, kids & toys': 'kids'
    };

    function updateDefaultsSections() {
        const selectedOption = categorySelect.options[categorySelect.selectedIndex];
        const shopType = selectedOption ? selectedOption.getAttribute('data-shop-type') : '';

        // Hide all defaults sections first
        document.querySelectorAll('.defaults-section').forEach(section => {
            section.style.display = 'none';
        });

        // Show matching section if category is selected
        if (shopType) {
            const normalizedType = shopType.toLowerCase().trim();
            const mappedType = typeMapping[normalizedType] || normalizedType;
            
            console.log('Selected shop type:', normalizedType, '-> Mapped to:', mappedType);
            
            let foundMatch = false;
            document.querySelectorAll('.defaults-section').forEach(section => {
                const sectionTypes = section.getAttribute('data-section').split(',');
                if (sectionTypes.some(type => type.trim() === mappedType)) {
                    section.style.display = 'block';
                    foundMatch = true;
                    console.log('Showing section:', section.getAttribute('data-section'));
                }
            });
            
            if (!foundMatch) {
                console.warn('No matching section found for:', normalizedType);
            }
        }
    }

    // Run on category change
    categorySelect.addEventListener('change', updateDefaultsSections);

    // Run on page load
    updateDefaultsSections();
});
</script>

</head>
<body>
<div class="wrapper">

<?php if($mode === 'list'): ?>

<h2>Product Master</h2>

<?php if(isset($_GET['msg'])): ?>
<div style="padding:12px;background:#4caf50;color:#fff;border-radius:6px;margin-bottom:15px">
    ✓ <?= htmlspecialchars($_GET['msg']) ?>
</div>
<?php endif; ?>

<?php if(isset($_GET['error'])): ?>
<div style="padding:12px;background:#f44336;color:#fff;border-radius:6px;margin-bottom:15px">
    ✗ <?= htmlspecialchars($_GET['error']) ?>
</div>
<?php endif; ?>

<h4 style="margin:15px 0 10px 0; color:#530862; font-size:18px; font-weight:600;">Search Product</h4>

<div class="toolbar">

    <form method="get" class="toolbar-form">
        
        <input type="hidden" name="mode" value="list">

        <div style="display:flex; align-items:center; gap:8px; margin-bottom:10px;">
            <label style="font-weight:600; color:#333;">Product Name:</label>
            <input
                type="text"
                name="q"
                placeholder="Search product / brand / tag / category"
                value="<?= htmlspecialchars($_GET['q'] ?? '') ?>"
                style="flex:1; min-width:250px;"
            >
        </div>

        <div style="display:flex; align-items:center; gap:8px; margin-bottom:10px;">
            <label style="font-weight:600; color:#333;">Status:</label>
            <select name="status" style="width:200px;">
                <option value="">           All Status</option>
                <option value="Active" <?= ($_GET['status'] ?? '')=='Active'?'selected':'' ?>>Active</option>
                <option value="Inactive" <?= ($_GET['status'] ?? '')=='Inactive'?'selected':'' ?>>Inactive</option>
            </select>
        </div>

        <div style="display:flex; gap:8px; justify-content:flex-end; padding-right:150px;">
            <button type="submit" class="btn btn-primary" style="min-width:100px;">Search</button>
            <a href="product_master.php" class="btn btn-primary" style="min-width:100px; text-align:center; text-decoration:none; display:inline-block; box-sizing:border-box;">Reset</a>
        </div>
    </form>

    <div style="display:flex; flex-direction:column; gap:10px;">
        <h4 style="margin:0; color:#530862; font-size:18px; font-weight:600;">Add Product</h4>
        <div class="toolbar-actions">
            <a class="btn btn-primary" href="?mode=add">+ Add Product</a>
            <a class="btn btn-outline" href="product_master_bulk.php">⬆ Bulk Upload</a>
        </div>
    </div>

</div>



<table>
<thead>
<tr>
<th>#</th>
<th>Image</th>
<th>Name</th>
<th>Category</th>
<th>Status</th>
<th>GST</th>
<th>Actions</th>
</tr>
</thead>
<tbody>
<?php foreach($rows as $i=>$r): ?>
<tr>
<td><?= $i+1 ?></td>
<td>
<?php if($r['image_path']): ?>
<img src="<?= normalizeImagePath($r['image_path']) ?>" class="thumb">
<?php else: ?>—<?php endif ?>
</td>
<td><?= htmlspecialchars($r['display_name']) ?></td>
<td><?= htmlspecialchars($r['category_name']) ?></td>
<td><?= htmlspecialchars($r['status'] ?? 'Active') ?></td>
<td><?= htmlspecialchars($r['gst_percentage'] ?? '') ?></td>
<td>
<button class="btn btn-outline" onclick="viewProduct(<?= $r['id'] ?>)">View</button>
<a class="btn btn-outline" href="?mode=edit&id=<?= $r['id'] ?>">Edit</a>
<a class="btn btn-danger" onclick="return confirm('Delete?')" href="?delete=<?= $r['id'] ?>">Delete</a>
</td>
</tr>
<?php endforeach ?>
</tbody>
</table>

<?php else: ?>

<h2><?= ucfirst($mode) ?> Product</h2>
<a class="btn btn-outline" href="product_master.php">← Back to List</a>

<form method="post" enctype="multipart/form-data">
<input type="hidden" name="row_id" value="<?= $edit['id'] ?? '' ?>">

<!-- BASIC -->
<div class="section">
<h4>Basic Details</h4>
<div class="grid">
<input name="display_name" placeholder="Display Name *" required
    value="<?= $edit['display_name'] ?? '' ?>" <?= $mode=='view'?'disabled':'' ?>>
<input name="tamil_name" placeholder="Tamil Name" 
    value="<?= $edit['tamil_name'] ?? '' ?>" <?= $mode=='view'?'disabled':'' ?>>
<input name="brand" placeholder="Brand"
       value="<?= $edit['brand'] ?? '' ?>" <?= $mode=='view'?'disabled':'' ?>>
<input
    name="hsn_code"
    placeholder="HSN Code (Ex: 1905, 0402)"
    value="<?= $edit['hsn_code'] ?? '' ?>"
    <?= $mode=='view'?'disabled':'' ?>
>
    <input
        name="sac_code"
        placeholder="SAC Code (Ex: 9963, 9985)"
        value="<?= $edit['sac_code'] ?? '' ?>"
        <?= $mode=='view'?'disabled':'' ?>
    >
    
<select name="category_id" id="categorySelect" <?= $mode=='view'?'disabled':'' ?>>
    <option value="">-- Select Category --</option>

    <?php foreach ($groups as $groupName => $cats): ?>
        <optgroup label="<?= htmlspecialchars($groupName) ?>">
            <?php foreach ($cats as $c): ?>
                <option value="<?= $c['id'] ?>" data-shop-type="<?= strtolower($c['shop_type']) ?>"
                    <?= ($edit && $edit['category_id'] == $c['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['name']) ?>
                </option>
            <?php endforeach; ?>
        </optgroup>
    <?php endforeach; ?>
</select>

<!-- GST Percentage -->
<select name="gst_percentage" <?= $mode=='view'?'disabled':'' ?>>
    <option value="">GST</option>
    <option value="0"  <?= (($edit['gst_percentage'] ?? '')=='0')?'selected':'' ?>>0%</option>
    <option value="5"  <?= (($edit['gst_percentage'] ?? '')=='5')?'selected':'' ?>>5%</option>
    <option value="12" <?= (($edit['gst_percentage'] ?? '')=='12')?'selected':'' ?>>12%</option>
    <option value="18" <?= (($edit['gst_percentage'] ?? '')=='18')?'selected':'' ?>>18%</option>
</select>

<select name="status" <?= $mode=='view'?'disabled':'' ?>>
<option value="Active" <?= ($edit['status']??'')=='Active'?'selected':'' ?>>Active</option>
<option value="Inactive" <?= ($edit['status']??'')=='Inactive'?'selected':'' ?>>Inactive</option>
</select>
<select name="storage_type" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Storage Type</option>
        <option value="Room Temperature" <?= (($edit['storage_type'] ?? '')=='Room Temperature')?'selected':'' ?>>Room Temperature</option>
        <option value="Refrigerated" <?= (($edit['storage_type'] ?? '')=='Refrigerated')?'selected':'' ?>>Refrigerated</option>
        <option value="Cool & Dry Place" <?= (($edit['storage_type'] ?? '')=='Cool & Dry Place')?'selected':'' ?>>Cool & Dry Place</option>
    </select>
<select name="is_prebooking" <?= $mode=='view'?'disabled':'' ?>>
    <option value="">Is Prebooking?</option>
    <option value="Yes" <?= (($edit['is_prebooking'] ?? '')=='Yes')?'selected':'' ?>>Yes</option>
    <option value="No" <?= (($edit['is_prebooking'] ?? 'No')=='No')?'selected':'' ?>>No</option>
</select>
<div style="grid-column: span 2;">
    <textarea name="description" placeholder="Description (Add as many lines as needed)" rows="10"
    <?= $mode=='view'?'disabled':'' ?>><?= $edit['description'] ?? '' ?></textarea>
</div>

<div style="grid-column: span 2;">
    <textarea name="tags" placeholder="Tags (One per line or comma separated - unlimited)" rows="4"
    <?= $mode=='view'?'disabled':'' ?>><?= $edit['tags'] ?? '' ?></textarea>
</div>
<input type="file" name="image" <?= $mode=='view'?'disabled':'' ?>>
<?php if(!empty($edit['image_path'])): ?>
<img src="<?= normalizeImagePath($edit['image_path']) ?>" style="width:80px">
<?php endif ?>
</div>
</div>

<!-- BAKERY DEFAULTS -->
<div class="section defaults-section" data-section="bakery">
<h4>Bakery Defaults</h4>

<div class="grid">
    <input
        name="bakery_flavour"
        placeholder="Flavour (Chocolate, Vanilla, Butter)"
        value="<?= $edit['bakery_flavour'] ?? '' ?>"
        <?= $mode=='view'?'disabled':'' ?>
    >

    <select name="bakery_contains_egg" <?= $mode=='view'?'disabled':'' ?>>
        <option value="">Contains Egg?</option>
        <option value="Yes" <?= (($edit['bakery_contains_egg'] ?? '')=='Yes')?'selected':'' ?>>Yes</option>
        <option value="No"  <?= (($edit['bakery_contains_egg'] ?? '')=='No')?'selected':'' ?>>No</option>
    </select>

    <textarea
        name="bakery_ingredients"
        placeholder="Ingredients"
        <?= $mode=='view'?'disabled':'' ?>
    ><?= $edit['bakery_ingredients'] ?? '' ?></textarea>

    <textarea
        name="bakery_allergen_info"
        placeholder="Allergen Information"
        <?= $mode=='view'?'disabled':'' ?>
    ><?= $edit['bakery_allergen_info'] ?? '' ?></textarea>

</div>
</div>

<!-- FV -->
<div class="section defaults-section" data-section="vegetables"><h4>Fruits & Vegetables Defaults</h4><div class="grid">
<input name="fv_variety" placeholder="Variety" value="<?= $edit['fv_variety'] ?? '' ?>" <?= $mode=='view'?'disabled':'' ?>>
<select name="fv_organic" <?= $mode=='view'?'disabled':'' ?>>
<option value="">Organic?</option>
<option value="Yes" <?= (($edit['fv_organic'] ?? '')=='Yes')?'selected':'' ?>>Yes</option>
<option value="No"  <?= (($edit['fv_organic'] ?? '')=='No')?'selected':'' ?>>No</option>
</select>
</div></div>

<!-- GROCERY DEFAULTS -->
<div class="section defaults-section" data-section="grocery">
    <h4>Grocery Defaults</h4>

    <div class="grid">

        <!-- BRAND CATEGORY -->
        <select name="grocery_brand_category" <?= $mode=='view'?'disabled':'' ?>>
            <option value="">Brand Category</option>
            <option value="Premium" <?= (($edit['grocery_brand_category'] ?? '')=='Premium')?'selected':'' ?>>Premium</option>
            <option value="Economy" <?= (($edit['grocery_brand_category'] ?? '')=='Economy')?'selected':'' ?>>Economy</option>
            <option value="Local" <?= (($edit['grocery_brand_category'] ?? '')=='Local')?'selected':'' ?>>Local</option>
        </select>

        <!-- MANUFACTURER -->
        <input
            name="grocery_manufacturer"
            placeholder="Manufacturer (Ex: ITC, Britannia)"
            value="<?= $edit['grocery_manufacturer'] ?? '' ?>"
            <?= $mode=='view'?'disabled':'' ?>
        >

        <!-- INGREDIENTS -->
        <textarea
            name="grocery_ingredients"
            placeholder="Ingredients (Optional)"
            <?= $mode=='view'?'disabled':'' ?>
        ><?= $edit['grocery_ingredients'] ?? '' ?></textarea>

    </div>
 </div>

 <!-- STATIONARY DEFAULTS -->
 <div class="section defaults-section" data-section="stationary">
 <h4>Stationary Defaults</h4>
 <div class="grid">
     <select name="stationary_material_type" <?= $mode=='view'?'disabled':'' ?> >
         <option value="">Material Type</option>
         <option value="Paper" <?= (($edit['stationary_material_type'] ?? '')=='Paper')?'selected':'' ?>>Paper</option>
         <option value="Plastic" <?= (($edit['stationary_material_type'] ?? '')=='Plastic')?'selected':'' ?>>Plastic</option>
         <option value="Metal" <?= (($edit['stationary_material_type'] ?? '')=='Metal')?'selected':'' ?>>Metal</option>
         <option value="Mixed" <?= (($edit['stationary_material_type'] ?? '')=='Mixed')?'selected':'' ?>>Mixed</option>
     </select>

     <select name="stationary_grade_quality" <?= $mode=='view'?'disabled':'' ?> >
         <option value="">Grade/Quality</option>
         <option value="Premium" <?= (($edit['stationary_grade_quality'] ?? '')=='Premium')?'selected':'' ?>>Premium</option>
         <option value="Standard" <?= (($edit['stationary_grade_quality'] ?? '')=='Standard')?'selected':'' ?>>Standard</option>
         <option value="Economy" <?= (($edit['stationary_grade_quality'] ?? '')=='Economy')?'selected':'' ?>>Economy</option>
     </select>
 </div>
 </div>
</div>


<!-- HOTEL / SNACKS DEFAULTS -->
<div class="section defaults-section" data-section="hotel">
    <h4>Hotel / Snacks Defaults</h4>

    <div class="grid">

        <!-- FOOD TYPE -->
        <select name="hotel_food_type" <?= $mode=='view'?'disabled':'' ?>>
            <option value="">Food Type</option>
            <option value="veg"     <?= (($edit['hotel_food_type'] ?? '')=='veg')?'selected':'' ?>>Veg</option>
            <option value="nonveg"  <?= (($edit['hotel_food_type'] ?? '')=='nonveg')?'selected':'' ?>>Non-Veg</option>
            <option value="egg"     <?= (($edit['hotel_food_type'] ?? '')=='egg')?'selected':'' ?>>Egg</option>
        </select>

        <!-- CUISINE -->
        <select name="hotel_cuisine" <?= $mode=='view'?'disabled':'' ?>>
            <option value="">Cuisine</option>
            <option value="South Indian" <?= (($edit['hotel_cuisine'] ?? '')=='South Indian')?'selected':'' ?>>South Indian</option>
            <option value="North Indian" <?= (($edit['hotel_cuisine'] ?? '')=='North Indian')?'selected':'' ?>>North Indian</option>
            <option value="Chinese"      <?= (($edit['hotel_cuisine'] ?? '')=='Chinese')?'selected':'' ?>>Chinese</option>
            <option value="Fast Food"    <?= (($edit['hotel_cuisine'] ?? '')=='Fast Food')?'selected':'' ?>>Fast Food</option>
            <option value="Arabian"      <?= (($edit['hotel_cuisine'] ?? '')=='Arabian')?'selected':'' ?>>Arabian</option>
            <option value="Continental"  <?= (($edit['hotel_cuisine'] ?? '')=='Continental')?'selected':'' ?>>Continental</option>
            <option value="Desserts"     <?= (($edit['hotel_cuisine'] ?? '')=='Desserts')?'selected':'' ?>>Desserts</option>
            <option value="Beverages"    <?= (($edit['hotel_cuisine'] ?? '')=='Beverages')?'selected':'' ?>>Beverages</option>
        </select>

    </div>
</div>


<!-- MEAT -->
<div class="section defaults-section" data-section="meat">
<h4>Meat Defaults</h4>

<div class="grid">

<!-- Meat Type -->
<select name="meat_type" <?= $mode=='view'?'disabled':'' ?>>
    <option value="">-- Select Meat --</option>
    <option value="Chicken" <?= (($edit['meat_type'] ?? '')=='Chicken')?'selected':'' ?>>Chicken</option>
    <option value="Mutton" <?= (($edit['meat_type'] ?? '')=='Mutton')?'selected':'' ?>>Mutton</option>
    <option value="Fish" <?= (($edit['meat_type'] ?? '')=='Fish')?'selected':'' ?>>Fish</option>
    <option value="Prawns" <?= (($edit['meat_type'] ?? '')=='Prawns')?'selected':'' ?>>Prawns</option>
    <option value="Crab" <?= (($edit['meat_type'] ?? '')=='Crab')?'selected':'' ?>>Crab</option>
    <option value="Beef" <?= (($edit['meat_type'] ?? '')=='Beef')?'selected':'' ?>>Beef</option>
</select>

<!-- Skin Type -->
<select name="meat_skin_type" <?= $mode=='view'?'disabled':'' ?>>
    <option value="">Not Applicable</option>
    <option value="Skin" <?= (($edit['meat_skin_type'] ?? '')=='Skin')?'selected':'' ?>>Skin</option>
    <option value="Skinless" <?= (($edit['meat_skin_type'] ?? '')=='Skinless')?'selected':'' ?>>Skinless</option>
</select>

</div>
</div>
<!-- BEAUTY & PERSONAL CARE DEFAULTS -->
<div class="section defaults-section" data-section="beauty">
<h4>Beauty & Personal Care Defaults</h4>
<div class="grid">
    <!-- Skin/Hair Type -->
    <select name="bpc_skin_hair_type" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Skin/Hair Type</option>
        <option value="Dry" <?= (($edit['bpc_skin_hair_type'] ?? '')=='Dry')?'selected':'' ?>>Dry</option>
        <option value="Oily" <?= (($edit['bpc_skin_hair_type'] ?? '')=='Oily')?'selected':'' ?>>Oily</option>
        <option value="Normal" <?= (($edit['bpc_skin_hair_type'] ?? '')=='Normal')?'selected':'' ?>>Normal</option>
        <option value="All" <?= (($edit['bpc_skin_hair_type'] ?? '')=='All')?'selected':'' ?>>All</option>
    </select>

    <!-- Grade/Quality -->
    <select name="bpc_grade_quality" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Grade/Quality</option>
        <option value="Premium" <?= (($edit['bpc_grade_quality'] ?? '')=='Premium')?'selected':'' ?>>Premium</option>
        <option value="Standard" <?= (($edit['bpc_grade_quality'] ?? '')=='Standard')?'selected':'' ?>>Standard</option>
        <option value="Economy" <?= (($edit['bpc_grade_quality'] ?? '')=='Economy')?'selected':'' ?>>Economy</option>
    </select>

    <!-- Ingredients -->
    <textarea name="bpc_ingredients" placeholder="Ingredients" <?= $mode=='view'?'disabled':'' ?> ><?= $edit['bpc_ingredients'] ?? '' ?></textarea>

    <!-- Allergen Information -->
    <textarea name="bpc_allergen_info" placeholder="Allergen Information" <?= $mode=='view'?'disabled':'' ?> ><?= $edit['bpc_allergen_info'] ?? '' ?></textarea>

    <!-- Contains Alcohol -->
    <select name="bpc_contains_alcohol" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Contains Alcohol?</option>
        <option value="Yes" <?= (($edit['bpc_contains_alcohol'] ?? '')=='Yes')?'selected':'' ?>>Yes</option>
        <option value="No" <?= (($edit['bpc_contains_alcohol'] ?? '')=='No')?'selected':'' ?>>No</option>
    </select>
 </div>
</div>
<!-- HOME & KITCHEN DEFAULTS -->
<div class="section defaults-section" data-section="home">
<h4>Home & Kitchen Defaults</h4>
<div class="grid">
    <!-- Material Type -->
    <select name="hk_material_type" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Material Type</option>
        <option value="Steel" <?= (($edit['hk_material_type'] ?? '')=='Steel')?'selected':'' ?>>Steel</option>
        <option value="Plastic" <?= (($edit['hk_material_type'] ?? '')=='Plastic')?'selected':'' ?>>Plastic</option>
        <option value="Glass" <?= (($edit['hk_material_type'] ?? '')=='Glass')?'selected':'' ?>>Glass</option>
        <option value="Wood" <?= (($edit['hk_material_type'] ?? '')=='Wood')?'selected':'' ?>>Wood</option>
        <option value="Aluminum" <?= (($edit['hk_material_type'] ?? '')=='Aluminum')?'selected':'' ?>>Aluminum</option>
        <option value="Mixed" <?= (($edit['hk_material_type'] ?? '')=='Mixed')?'selected':'' ?>>Mixed</option>
    </select>

    <!-- Grade/Quality -->
    <select name="hk_grade_quality" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Grade/Quality</option>
        <option value="Premium" <?= (($edit['hk_grade_quality'] ?? '')=='Premium')?'selected':'' ?>>Premium</option>
        <option value="Standard" <?= (($edit['hk_grade_quality'] ?? '')=='Standard')?'selected':'' ?>>Standard</option>
        <option value="Economy" <?= (($edit['hk_grade_quality'] ?? '')=='Economy')?'selected':'' ?>>Economy</option>
    </select>

    <!-- Usage Type -->
    <select name="hk_usage_type" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Usage Type</option>
        <option value="Kitchen" <?= (($edit['hk_usage_type'] ?? '')=='Kitchen')?'selected':'' ?>>Kitchen</option>
        <option value="Home" <?= (($edit['hk_usage_type'] ?? '')=='Home')?'selected':'' ?>>Home</option>
        <option value="Both" <?= (($edit['hk_usage_type'] ?? '')=='Both')?'selected':'' ?>>Both</option>
    </select>
 </div>
</div>
</div>

<!-- KIDS & TOYS DEFAULTS -->
<div class="section defaults-section" data-section="kids">
<h4>Kids & Toys Defaults</h4>
<div class="grid">
    <!-- Material Type -->
    <select name="kt_material_type" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Material Type</option>
        <option value="Plastic" <?= (($edit['kt_material_type'] ?? '')=='Plastic')?'selected':'' ?>>Plastic</option>
        <option value="Wood" <?= (($edit['kt_material_type'] ?? '')=='Wood')?'selected':'' ?>>Wood</option>
        <option value="Fabric" <?= (($edit['kt_material_type'] ?? '')=='Fabric')?'selected':'' ?>>Fabric</option>
        <option value="Silicon" <?= (($edit['kt_material_type'] ?? '')=='Silicon')?'selected':'' ?>>Silicon</option>
        <option value="Steel" <?= (($edit['kt_material_type'] ?? '')=='Steel')?'selected':'' ?>>Steel</option>
    </select>

    <!-- Fabric Type -->
    <select name="kt_fabric_type" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Fabric Type</option>
        <option value="Cotton" <?= (($edit['kt_fabric_type'] ?? '')=='Cotton')?'selected':'' ?>>Cotton</option>
        <option value="Polyester" <?= (($edit['kt_fabric_type'] ?? '')=='Polyester')?'selected':'' ?>>Polyester</option>
        <option value="Wool" <?= (($edit['kt_fabric_type'] ?? '')=='Wool')?'selected':'' ?>>Wool</option>
        <option value="Cotton Blend" <?= (($edit['kt_fabric_type'] ?? '')=='Cotton Blend')?'selected':'' ?>>Cotton Blend</option>
    </select>

    <!-- Season -->
    <select name="kt_season" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Season</option>
        <option value="Summer" <?= (($edit['kt_season'] ?? '')=='Summer')?'selected':'' ?>>Summer</option>
        <option value="Winter" <?= (($edit['kt_season'] ?? '')=='Winter')?'selected':'' ?>>Winter</option>
        <option value="All Season" <?= (($edit['kt_season'] ?? '')=='All Season')?'selected':'' ?>>All Season</option>
    </select>

    <!-- Child Safe -->
    <select name="kt_child_safe" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Child Safe?</option>
        <option value="Yes" <?= (($edit['kt_child_safe'] ?? '')=='Yes')?'selected':'' ?>>Yes</option>
        <option value="No" <?= (($edit['kt_child_safe'] ?? '')=='No')?'selected':'' ?>>No</option>
    </select>

    <!-- Non Toxic -->
    <select name="kt_non_toxic" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Non Toxic?</option>
        <option value="Yes" <?= (($edit['kt_non_toxic'] ?? '')=='Yes')?'selected':'' ?>>Yes</option>
        <option value="No" <?= (($edit['kt_non_toxic'] ?? '')=='No')?'selected':'' ?>>No</option>
    </select>

    <!-- Food Type -->
    <select name="kt_food_type" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">Food Type</option>
        <option value="Powder" <?= (($edit['kt_food_type'] ?? '')=='Powder')?'selected':'' ?>>Powder</option>
        <option value="Liquid" <?= (($edit['kt_food_type'] ?? '')=='Liquid')?'selected':'' ?>>Liquid</option>
        <option value="Solid" <?= (($edit['kt_food_type'] ?? '')=='Solid')?'selected':'' ?>>Solid</option>
    </select>

    <!-- Ingredients -->
    <textarea name="kt_ingredients" placeholder="Ingredients" <?= $mode=='view'?'disabled':'' ?> ><?= $edit['kt_ingredients'] ?? '' ?></textarea>

    <!-- Allergenic Information -->
    <textarea name="kt_allergenic_info" placeholder="Allergenic Information" <?= $mode=='view'?'disabled':'' ?> ><?= $edit['kt_allergenic_info'] ?? '' ?></textarea>

    <!-- BPA Free -->
    <select name="kt_bpa_free" <?= $mode=='view'?'disabled':'' ?> >
        <option value="">BPA Free?</option>
        <option value="Yes" <?= (($edit['kt_bpa_free'] ?? '')=='Yes')?'selected':'' ?>>Yes</option>
        <option value="No" <?= (($edit['kt_bpa_free'] ?? '')=='No')?'selected':'' ?>>No</option>
    </select>
 </div>
</div>

<?php if($mode!=='view'): ?>
<div style="text-align:right; margin-top:20px; padding-right:330px;">
    <button class="btn btn-primary" style="padding:12px 40px; font-size:18px; font-weight:bold;">Save Product</button>
</div>
<?php endif ?>

</form>
<?php endif ?>

</div>
<div id="viewModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.6); z-index:9999;">
    <div style="background:#fff; max-width:900px; margin:40px auto; padding:20px; border-radius:10px; position:relative;">
        <h3 style="margin-top:0">Product Details</h3>

        <div id="viewContent" style="max-height:70vh; overflow:auto;"></div>

        <button onclick="closeView()" class="btn btn-outline" style="margin-top:12px">Close</button>
    </div>
</div>
<?php include __DIR__ . '/../location/footer.php'; ?>
