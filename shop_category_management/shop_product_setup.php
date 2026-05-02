<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

/* =====================================================
   SAVE (INSERT / UPDATE)
===================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = $_POST;
    
    // Remove row_id from data
    unset($data['row_id']);
    
    if (empty($_POST['row_id'])) {
        // Check if product already added to this shop
        $check = $pdo->prepare("SELECT id FROM shop_products WHERE shop_id = ? AND product_id = ?");
        $check->execute([$data['shop_id'], $data['product_id']]);
        
        if ($check->fetch()) {
            header("Location: shop_product_setup.php?error=" . urlencode("Product already added to this shop"));
            exit;
        }
        
        $cols = implode(',', array_keys($data));
        $vals = ':' . implode(',:', array_keys($data));
        $sql = "INSERT INTO shop_products ($cols) VALUES ($vals)";
    } else {
        $set = [];
        foreach ($data as $k => $v) {
            $set[] = "$k=:$k";
        }
        $sql = "UPDATE shop_products SET " . implode(',', $set) . " WHERE id=:id";
        $data['id'] = $_POST['row_id'];
    }
    
    $pdo->prepare($sql)->execute($data);
    header("Location: shop_product_setup.php?msg=Saved successfully");
    exit;
}

/* =====================================================
   DELETE
===================================================== */
if (isset($_GET['delete'])) {
    $pdo->prepare("DELETE FROM shop_products WHERE id=?")
        ->execute([(int)$_GET['delete']]);
    header("Location: shop_product_setup.php?msg=Deleted");
    exit;
}

require_once __DIR__ . '/../location/header.php';

/* =====================================================
   MODE HANDLING
===================================================== */
$mode = $_GET['mode'] ?? 'list';

/* =====================================================
   LOAD SHOPS
===================================================== */
$shops = $pdo->query("SELECT id, shop_name FROM shops ORDER BY shop_name")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   LOAD PRODUCTS FROM MASTER
===================================================== */
try {
    $products = $pdo->query("
        SELECT 
            pm.id, 
            pm.display_name, 
            COALESCE(pm.brand, '') AS brand, 
            pm.category_id,
            COALESCE(c.category_name, 'Uncategorized') AS category_name,
            COALESCE(c.shop_type, '') AS shop_type
        FROM product_master pm
        LEFT JOIN default_shop_categories c ON c.id = pm.category_id
        ORDER BY pm.display_name
    ")->fetchAll(PDO::FETCH_ASSOC);
    
    // Debug output - Remove this after checking
    if (empty($products)) {
        echo "<!-- DEBUG: No products found in product_master table -->";
    } else {
        echo "<!-- DEBUG: Found " . count($products) . " products -->";
    }
} catch (Exception $e) {
    $products = [];
    echo "<!-- DEBUG ERROR: " . htmlspecialchars($e->getMessage()) . " -->";
}

/* =====================================================
   FETCH LIST
===================================================== */
$where = [];
$params = [];

// Shop filter
if (!empty($_GET['shop_id'])) {
    $where[] = "sp.shop_id = :shop_id";
    $params[':shop_id'] = $_GET['shop_id'];
}

// Search
if (!empty($_GET['q'])) {
    $where[] = "(pm.display_name LIKE :q OR sp.shop_display_name LIKE :q)";
    $params[':q'] = '%' . trim($_GET['q']) . '%';
}

$sql = "
    SELECT sp.*, pm.display_name AS master_name, pm.brand, s.shop_name
    FROM shop_products sp
    JOIN product_master pm ON sp.product_id = pm.id
    JOIN shops s ON sp.shop_id = s.id
";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY s.shop_name, pm.display_name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   FETCH SINGLE FOR EDIT
===================================================== */
$edit = null;
if (in_array($mode, ['edit','view']) && isset($_GET['id'])) {
    $st = $pdo->prepare("SELECT * FROM shop_products WHERE id=?");
    $st->execute([(int)$_GET['id']]);
    $edit = $st->fetch(PDO::FETCH_ASSOC);
}

?>

<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Shop Product Setup</title>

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
    padding:20px;
    border-radius:10px;
    border:1px solid #ddd;
    background:#fafafa
}
.section h4{
    margin:0 0 16px;
    font-size:17px;
    font-weight:bold;
    color:#530862;
    border-bottom:2px solid #530862;
    padding-bottom:8px;
}
.grid{
    display:grid;
    grid-template-columns:repeat(2, 1fr);
    gap:16px;
    align-items:start;
}
.grid > div{
    display:flex;
    flex-direction:column;
}
label{
    display:block;
    margin-bottom:6px;
    font-weight:600;
    font-size:14px;
    color:#530862;
}
input,select,textarea{
    width:100%;
    padding:10px;
    border-radius:6px;
    border:1px solid #ccc;
    font-size:14px;
    box-sizing:border-box;
    font-family:'Times New Roman',serif;
}
input:focus,select:focus,textarea:focus{
    outline:none;
    border-color:#530862;
    box-shadow:0 0 0 2px rgba(83,8,98,0.1);
}
small{
    display:block;
    margin-top:4px;
    color:#666;
    font-size:12px;
}
.full-width{
    grid-column:span 2;
}
.toolbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin:14px 0;
    flex-wrap:wrap;
}
textarea{resize:vertical}

.search-dropdown {
    position: relative;
}
.search-dropdown input[type="text"] {
    width: 100%;
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 13px;
}
.search-dropdown-list {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    max-height: 300px;
    overflow-y: auto;
    background: white;
    border: 1px solid #ccc;
    border-top: none;
    border-radius: 0 0 6px 6px;
    display: none;
    z-index: 1000;
    box-shadow: 0 4px 6px rgba(0,0,0,0.1);
}
.search-dropdown-item {
    padding: 10px;
    cursor: pointer;
    border-bottom: 1px solid #f0f0f0;
}
.search-dropdown-item:hover {
    background: #f5f0ff;
}
.search-dropdown-item.selected {
    background: #530862;
    color: white;
}
</style>

<script>
// Product Search Dropdown
let allProducts = [];
let selectedProductId = null;

function initProductSearch() {
    const productSelect = document.getElementById('productSelect');
    const searchInput = document.getElementById('productSearchInput');
    const searchList = document.getElementById('productSearchList');
    
    if (!productSelect || !searchInput) return;
    
    // Store all products from select options
    allProducts = Array.from(productSelect.options)
        .filter(opt => opt.value !== '')
        .map(opt => ({
            id: opt.value,
            name: opt.textContent.trim(),
            shopType: opt.getAttribute('data-shop-type')
        }));
    
    // Hide original select
    productSelect.style.display = 'none';
    
    // Search input events
    searchInput.addEventListener('input', function() {
        const query = this.value.toLowerCase();
        
        if (query.length === 0) {
            searchList.style.display = 'none';
            return;
        }
        
        const filtered = allProducts.filter(p => 
            p.name.toLowerCase().includes(query)
        );
        
        if (filtered.length === 0) {
            searchList.innerHTML = '<div class="search-dropdown-item" style="color:#999">No products found</div>';
            searchList.style.display = 'block';
            return;
        }
        
        searchList.innerHTML = filtered.map(p => 
            `<div class="search-dropdown-item" data-id="${p.id}" data-shop-type="${p.shopType}">${p.name}</div>`
        ).join('');
        
        searchList.style.display = 'block';
        
        // Add click handlers
        searchList.querySelectorAll('.search-dropdown-item').forEach(item => {
            item.addEventListener('click', function() {
                const productId = this.getAttribute('data-id');
                const productName = this.textContent;
                const shopType = this.getAttribute('data-shop-type');
                
                searchInput.value = productName;
                productSelect.value = productId;
                selectedProductId = productId;
                searchList.style.display = 'none';
                
                // Trigger category sections update
                updateCategorySections();
            });
        });
    });
    
    // Close dropdown when clicking outside
    document.addEventListener('click', function(e) {
        if (!searchInput.contains(e.target) && !searchList.contains(e.target)) {
            searchList.style.display = 'none';
        }
    });
    
    // Set initial value if editing
    if (productSelect.value) {
        const selectedOption = productSelect.options[productSelect.selectedIndex];
        if (selectedOption) {
            searchInput.value = selectedOption.textContent.trim();
            selectedProductId = productSelect.value;
        }
    }
}

// Show/Hide sections based on product category
function updateCategorySections() {
    const productSelect = document.getElementById('productSelect');
    const selectedOption = productSelect.options[productSelect.selectedIndex];
    const shopType = selectedOption ? selectedOption.getAttribute('data-shop-type') : '';
    
    // Hide all sections
    document.querySelectorAll('.category-section').forEach(section => {
        section.style.display = 'none';
    });
    
    // Show matching section
    if (shopType) {
        const typeMapping = {
            'bakery': 'bakery',
            'grocery': 'grocery',
            'hotel': 'hotel',
            'snacks': 'hotel',
            'meat': 'meat',
            'meats': 'meat',
            'stationary': 'stationary',
            'stationery': 'stationary',
            'beauty': 'beauty',
            'beauty & personal care': 'beauty',
            'home': 'home',
            'home & kitchen': 'home',
            'kitchen': 'home',
            'kids': 'kids',
            'toys': 'kids',
            'baby': 'kids'
        };
        
        const normalizedType = shopType.toLowerCase().trim();
        const mappedType = typeMapping[normalizedType] || normalizedType;
        
        document.querySelectorAll('.category-section').forEach(section => {
            const sectionTypes = section.getAttribute('data-category').split(',');
            if (sectionTypes.some(type => type.trim() === mappedType)) {
                section.style.display = 'block';
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    initProductSearch();
    
    const productSelect = document.getElementById('productSelect');
    if (productSelect) {
        productSelect.addEventListener('change', updateCategorySections);
        updateCategorySections();
    }
});
</script>

</head>
<body>
<div class="wrapper">

<?php if($mode === 'list'): ?>

<h2>Shop Product Setup</h2>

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

<div class="toolbar">
    <form method="get" style="display:flex;gap:10px;align-items:center">
        <select name="shop_id">
            <option value="">-- All Shops --</option>
            <?php foreach($shops as $shop): ?>
                <option value="<?= $shop['id'] ?>" <?= ($_GET['shop_id'] ?? '')==$shop['id']?'selected':'' ?>>
                    <?= htmlspecialchars($shop['shop_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="text" name="q" placeholder="Search product" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>" style="min-width:250px">
        <button type="submit" class="btn btn-primary">Search</button>
        <a href="shop_product_setup.php" class="btn btn-outline">Reset</a>
    </form>
    
    <a class="btn btn-primary" href="?mode=add">+ Add Product to Shop</a>
</div>

<table>
<thead>
<tr>
<th>#</th>
<th>Shop Name</th>
<th>Master Product</th>
<th>Shop Display Name</th>
<th>Brand</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>
<tbody>
<?php foreach($rows as $i=>$r): ?>
<tr>
<td><?= $i+1 ?></td>
<td><?= htmlspecialchars($r['shop_name']) ?></td>
<td><?= htmlspecialchars($r['master_name']) ?></td>
<td><?= htmlspecialchars($r['shop_display_name'] ?: $r['master_name']) ?></td>
<td><?= htmlspecialchars($r['brand']) ?></td>
<td><?= htmlspecialchars($r['is_active'] ?? 'Yes') ?></td>
<td>
<a class="btn btn-outline" href="?mode=edit&id=<?= $r['id'] ?>">Edit</a>
<a class="btn btn-danger" onclick="return confirm('Delete?')" href="?delete=<?= $r['id'] ?>">Delete</a>
</td>
</tr>
<?php endforeach ?>
</tbody>
</table>

<?php else: ?>

<h2><?= ucfirst($mode) ?> Shop Product</h2>
<a class="btn btn-outline" href="shop_product_setup.php">← Back to List</a>

<form method="post">
<input type="hidden" name="row_id" value="<?= $edit['id'] ?? '' ?>">

<!-- BASIC -->
<div class="section">
<h4>Basic Details</h4>
<div class="grid">

<div>
<label>Shop Name *</label>
<select name="shop_id" required <?= $mode=='edit'?'disabled':'' ?>>
    <option value="">-- Select Shop --</option>
    <?php foreach($shops as $shop): ?>
        <option value="<?= $shop['id'] ?>" <?= ($edit && $edit['shop_id']==$shop['id'])?'selected':'' ?>>
            <?= htmlspecialchars($shop['shop_name']) ?>
        </option>
    <?php endforeach; ?>
</select>
</div>

<div>
<label>Product from Master *</label>
<div class="search-dropdown">
    <input type="text" 
           id="productSearchInput" 
           placeholder="Type to search products..." 
           autocomplete="off"
           <?= $mode=='edit'?'disabled':'' ?>>
    <div id="productSearchList" class="search-dropdown-list"></div>
</div>
<select name="product_id" id="productSelect" required <?= $mode=='edit'?'disabled':'' ?>>
    <option value="">-- Select Product --</option>
    <?php foreach($products as $prod): ?>
        <option value="<?= $prod['id'] ?>" 
                data-shop-type="<?= strtolower($prod['shop_type'] ?? '') ?>"
                <?= ($edit && $edit['product_id']==$prod['id'])?'selected':'' ?>>
            <?= htmlspecialchars($prod['display_name']) ?> (<?= htmlspecialchars($prod['brand']) ?>)
        </option>
    <?php endforeach; ?>
</select>
</div>

<div class="full-width">
<label>Shop Display Name (Optional)</label>
<input name="shop_display_name" placeholder="Leave blank to use master product name" 
       value="<?= $edit['shop_display_name'] ?? '' ?>">
<small>If empty, master product name will be shown to customers</small>
</div>

<div class="full-width">
<label>Shop Description (Optional)</label>
<textarea name="shop_description" placeholder="Shop-specific product description" rows="3"><?= $edit['shop_description'] ?? '' ?></textarea>
</div>

<div class="full-width">
<label>Shop Notes (Optional)</label>
<textarea name="shop_notes" placeholder="Internal notes for shop staff" rows="2"><?= $edit['shop_notes'] ?? '' ?></textarea>
</div>

<div>
<label>Status *</label>
<select name="is_active">
<option value="Yes" <?= ($edit['is_active']??'Yes')=='Yes'?'selected':'' ?>>Active</option>
<option value="No" <?= ($edit['is_active']??'')=='No'?'selected':'' ?>>Inactive</option>
</select>
</div>

<div>
<label>Display Order</label>
<input type="number" name="display_order" placeholder="0" value="<?= $edit['display_order'] ?? 0 ?>">
<small>Lower numbers appear first in list</small>
</div>

</div>
</div>

<!-- BAKERY SETTINGS -->
<div class="section category-section" data-category="bakery" style="display:none">
<h4>Bakery Shop Settings</h4>
<div class="grid">

<input name="bakery_pack_type" placeholder="Pack Type (Box/Pouch)" value="<?= $edit['bakery_pack_type'] ?? '' ?>">

<input name="bakery_units_per_pack" placeholder="Units per Pack" value="<?= $edit['bakery_units_per_pack'] ?? '' ?>">

</div>
</div>

<!-- GROCERY SETTINGS -->
<div class="section category-section" data-category="grocery" style="display:none">
<h4>Grocery Shop Settings</h4>
<div class="grid">

<input type="number" name="grocery_shelf_life_days" placeholder="Shelf Life (Days)" value="<?= $edit['grocery_shelf_life_days'] ?? '' ?>">

</div>
</div>

<!-- FRUITS & VEGETABLES SETTINGS -->
<div class="section category-section" data-category="fruits,vegetables,fruit,vegetable" style="display:none">
<h4>Fruits & Vegetables Shop Settings</h4>
<div class="grid">

<p style="grid-column: span 2; color:#666; font-style:italic;">
Note: Fruits & Vegetables have no shop-specific fields. All details are in Product Master.
</p>

</div>
</div>

<!-- HOTEL/SNACKS SETTINGS -->
<div class="section category-section" data-category="hotel" style="display:none">
<h4>Hotel/Snacks Shop Settings</h4>
<div class="grid">

<input type="number" name="hotel_prep_time" placeholder="Preparation Time (mins)" value="<?= $edit['hotel_prep_time'] ?? '' ?>">

<select name="hotel_meal_type">
<option value="">Meal Type</option>
<option value="Breakfast" <?= ($edit['hotel_meal_type']??'')=='Breakfast'?'selected':'' ?>>Breakfast</option>
<option value="Lunch" <?= ($edit['hotel_meal_type']??'')=='Lunch'?'selected':'' ?>>Lunch</option>
<option value="Dinner" <?= ($edit['hotel_meal_type']??'')=='Dinner'?'selected':'' ?>>Dinner</option>
<option value="Snacks" <?= ($edit['hotel_meal_type']??'')=='Snacks'?'selected':'' ?>>Snacks</option>
<option value="Beverages" <?= ($edit['hotel_meal_type']??'')=='Beverages'?'selected':'' ?>>Beverages</option>
</select>

<select name="hotel_spice_level">
<option value="">Spice Level</option>
<option value="Normal" <?= ($edit['hotel_spice_level']??'')=='Normal'?'selected':'' ?>>Normal</option>
<option value="Less Spicy" <?= ($edit['hotel_spice_level']??'')=='Less Spicy'?'selected':'' ?>>Less Spicy</option>
<option value="Medium" <?= ($edit['hotel_spice_level']??'')=='Medium'?'selected':'' ?>>Medium</option>
<option value="Extra Spicy" <?= ($edit['hotel_spice_level']??'')=='Extra Spicy'?'selected':'' ?>>Extra Spicy</option>
</select>

<select name="hotel_plate_type">
<option value="">Plate Type</option>
<option value="Full" <?= ($edit['hotel_plate_type']??'')=='Full'?'selected':'' ?>>Full</option>
<option value="Half" <?= ($edit['hotel_plate_type']??'')=='Half'?'selected':'' ?>>Half</option>
<option value="Family" <?= ($edit['hotel_plate_type']??'')=='Family'?'selected':'' ?>>Family</option>
</select>

<input type="number" name="hotel_serving_count" placeholder="Serving Count (people)" value="<?= $edit['hotel_serving_count'] ?? '' ?>">

<div style="grid-column: span 2;">
<textarea name="hotel_kitchen_notes" placeholder="Kitchen Notes" rows="2"><?= $edit['hotel_kitchen_notes'] ?? '' ?></textarea>
</div>

</div>
</div>

<!-- MEAT SETTINGS -->
<div class="section category-section" data-category="meat" style="display:none">
<h4>Meat Shop Settings</h4>
<div class="grid">

<select name="meat_cut_type">
<option value="">Cut Type</option>
<option value="Curry Cut" <?= ($edit['meat_cut_type']??'')=='Curry Cut'?'selected':'' ?>>Curry Cut</option>
<option value="Biryani Cut" <?= ($edit['meat_cut_type']??'')=='Biryani Cut'?'selected':'' ?>>Biryani Cut</option>
<option value="Boneless" <?= ($edit['meat_cut_type']??'')=='Boneless'?'selected':'' ?>>Boneless</option>
<option value="Full" <?= ($edit['meat_cut_type']??'')=='Full'?'selected':'' ?>>Full</option>
<option value="Fillet" <?= ($edit['meat_cut_type']??'')=='Fillet'?'selected':'' ?>>Fillet</option>
</select>

<select name="meat_cleaning_option">
<option value="">Cleaning Option</option>
<option value="Cleaned & Washed" <?= ($edit['meat_cleaning_option']??'')=='Cleaned & Washed'?'selected':'' ?>>Cleaned & Washed</option>
<option value="Not Cleaned" <?= ($edit['meat_cleaning_option']??'')=='Not Cleaned'?'selected':'' ?>>Not Cleaned</option>
<option value="Deep Cleaning" <?= ($edit['meat_cleaning_option']??'')=='Deep Cleaning'?'selected':'' ?>>Deep Cleaning</option>
</select>

<select name="meat_pack_unit">
<option value="">Pack Unit</option>
<option value="g" <?= ($edit['meat_pack_unit']??'')=='g'?'selected':'' ?>>Grams (g)</option>
<option value="kg" <?= ($edit['meat_pack_unit']??'')=='kg'?'selected':'' ?>>Kilogram (kg)</option>
</select>

</div>
</div>

<!-- STATIONARY SETTINGS -->
<div class="section category-section" data-category="stationary" style="display:none">
<h4>Stationary Shop Settings</h4>
<div class="grid">

<input name="stationary_pack_type" placeholder="Pack Type (Box/Bundle/Loose)" value="<?= $edit['stationary_pack_type'] ?? '' ?>">

<input name="stationary_paper_gsm" placeholder="Paper GSM" value="<?= $edit['stationary_paper_gsm'] ?? '' ?>">

<select name="stationary_eco_friendly">
<option value="">Eco Friendly?</option>
<option value="Yes" <?= ($edit['stationary_eco_friendly']??'')=='Yes'?'selected':'' ?>>Yes</option>
<option value="No" <?= ($edit['stationary_eco_friendly']??'')=='No'?'selected':'' ?>>No</option>
</select>

<select name="stationary_reuseable">
<option value="">Reusable?</option>
<option value="Yes" <?= ($edit['stationary_reuseable']??'')=='Yes'?'selected':'' ?>>Yes</option>
<option value="No" <?= ($edit['stationary_reuseable']??'')=='No'?'selected':'' ?>>No</option>
</select>

</div>
</div>

<!-- BEAUTY SETTINGS -->
<div class="section category-section" data-category="beauty" style="display:none">
<h4>Beauty & Personal Care Shop Settings</h4>
<div class="grid">

<input name="bpc_pack_type" placeholder="Pack Type (Bottle/Tube/Box)" value="<?= $edit['bpc_pack_type'] ?? '' ?>">

<input type="number" name="bpc_shelf_life" placeholder="Shelf Life (Days)" value="<?= $edit['bpc_shelf_life'] ?? '' ?>">

</div>
</div>

<!-- HOME & KITCHEN SETTINGS -->
<div class="section category-section" data-category="home" style="display:none">
<h4>Home & Kitchen Shop Settings</h4>
<div class="grid">

<select name="hk_fragile_item">
<option value="">Fragile Item?</option>
<option value="Yes" <?= ($edit['hk_fragile_item']??'')=='Yes'?'selected':'' ?>>Yes</option>
<option value="No" <?= ($edit['hk_fragile_item']??'')=='No'?'selected':'' ?>>No</option>
</select>

<select name="hk_warranty_available">
<option value="">Warranty Available?</option>
<option value="Yes" <?= ($edit['hk_warranty_available']??'')=='Yes'?'selected':'' ?>>Yes</option>
<option value="No" <?= ($edit['hk_warranty_available']??'')=='No'?'selected':'' ?>>No</option>
</select>

<input name="hk_pack_type" placeholder="Pack Type (Box/Loose/Wrap)" value="<?= $edit['hk_pack_type'] ?? '' ?>">

</div>
</div>

<!-- KIDS & TOYS SETTINGS -->
<div class="section category-section" data-category="kids" style="display:none">
<h4>Kids & Toys Shop Settings</h4>
<div class="grid">

<select name="kt_wash_care">
<option value="">Wash Care</option>
<option value="Hand Wash" <?= ($edit['kt_wash_care']??'')=='Hand Wash'?'selected':'' ?>>Hand Wash</option>
<option value="Machine Wash" <?= ($edit['kt_wash_care']??'')=='Machine Wash'?'selected':'' ?>>Machine Wash</option>
</select>

<input name="kt_suitable_age_from" placeholder="Suitable Age From (e.g. 6+ months)" value="<?= $edit['kt_suitable_age_from'] ?? '' ?>">

<select name="kt_contains_sugar">
<option value="">Contains Sugar?</option>
<option value="Yes" <?= ($edit['kt_contains_sugar']??'')=='Yes'?'selected':'' ?>>Yes</option>
<option value="No" <?= ($edit['kt_contains_sugar']??'')=='No'?'selected':'' ?>>No</option>
</select>

<select name="kt_contains_salt">
<option value="">Contains Salt?</option>
<option value="Yes" <?= ($edit['kt_contains_salt']??'')=='Yes'?'selected':'' ?>>Yes</option>
<option value="No" <?= ($edit['kt_contains_salt']??'')=='No'?'selected':'' ?>>No</option>
</select>

<select name="kt_absorbency_level">
<option value="">Absorbency Level</option>
<option value="Low" <?= ($edit['kt_absorbency_level']??'')=='Low'?'selected':'' ?>>Low</option>
<option value="Medium" <?= ($edit['kt_absorbency_level']??'')=='Medium'?'selected':'' ?>>Medium</option>
<option value="High" <?= ($edit['kt_absorbency_level']??'')=='High'?'selected':'' ?>>High</option>
</select>

<select name="kt_wetness_indicator">
<option value="">Wetness Indicator?</option>
<option value="Yes" <?= ($edit['kt_wetness_indicator']??'')=='Yes'?'selected':'' ?>>Yes</option>
<option value="No" <?= ($edit['kt_wetness_indicator']??'')=='No'?'selected':'' ?>>No</option>
</select>

<select name="kt_battery_required">
<option value="">Battery Required?</option>
<option value="Yes" <?= ($edit['kt_battery_required']??'')=='Yes'?'selected':'' ?>>Yes</option>
<option value="No" <?= ($edit['kt_battery_required']??'')=='No'?'selected':'' ?>>No</option>
</select>

<select name="kt_educational_skill">
<option value="">Educational Skill</option>
<option value="Motor Skills" <?= ($edit['kt_educational_skill']??'')=='Motor Skills'?'selected':'' ?>>Motor Skills</option>
<option value="Logic" <?= ($edit['kt_educational_skill']??'')=='Logic'?'selected':'' ?>>Logic</option>
<option value="Math" <?= ($edit['kt_educational_skill']??'')=='Math'?'selected':'' ?>>Math</option>
<option value="Creativity" <?= ($edit['kt_educational_skill']??'')=='Creativity'?'selected':'' ?>>Creativity</option>
</select>

</div>
</div>

<div style="text-align:right; margin-top:20px;">
    <button class="btn btn-primary" style="padding:12px 40px; font-size:18px; font-weight:bold;">Save Shop Product</button>
</div>

</form>
<?php endif ?>

</div>
<?php include __DIR__ . '/../location/footer.php'; ?>
</body>
</html>
