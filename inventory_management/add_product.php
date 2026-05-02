<?php
// Set CSRF token for every form render (always fresh)
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (empty($_SESSION['form_token'])) {
    $_SESSION['form_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

// Enforce location_id in URL
$locationId = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
if (!$locationId) {
    header('Location: ' . BASE_PATH . 'location/mahinzo_locations.php');
    exit;
}

// Check if editing existing product
$editMode = false;
$editProduct = null;
$editVariants = [];
$editProductId = isset($_GET['edit_id']) ? (int)$_GET['edit_id'] : 0;
$editShopId = isset($_GET['shop_id']) ? (int)$_GET['shop_id'] : 0;
$editCategory = isset($_GET['category']) ? trim($_GET['category']) : '';

if ($editProductId > 0 && $editShopId > 0 && $editCategory) {
    $editMode = true;
    
    // Get shop and location details
    $shopStmt = $pdo->prepare("SELECT shop_name, location_id FROM shops WHERE id = ?");
    $shopStmt->execute([$editShopId]);
    $shopData = $shopStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($shopData) {
        $shopName = $shopData['shop_name'];
        $locStmt = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ?");
        $locStmt->execute([$shopData['location_id']]);
        $locationName = $locStmt->fetchColumn();
        
        // Build table names
        $shopSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($shopName))));
        $locationSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($locationName))));
        $categorySlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($editCategory))));
        $prefix = trim(($locationSlug ? $locationSlug . '_' : '') . $shopSlug, '_');
        
        $productsTable = $prefix . '_' . $categorySlug . '_products';
        $variantsTable = $prefix . '_' . $categorySlug . '_variants';
        
        if (!preg_match('/^[a-z]/', $productsTable)) $productsTable = 's_' . $productsTable;
        if (!preg_match('/^[a-z]/', $variantsTable)) $variantsTable = 's_' . $variantsTable;
        
        // Fetch product data
        try {
            $prodStmt = $pdo->prepare("SELECT * FROM `$productsTable` WHERE id = ?");
            $prodStmt->execute([$editProductId]);
            $editProduct = $prodStmt->fetch(PDO::FETCH_ASSOC);
            
            // Fetch variants if table exists
            try {
                $varStmt = $pdo->prepare("SELECT * FROM `$variantsTable` WHERE product_id = ?");
                $varStmt->execute([$editProductId]);
                $editVariants = $varStmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                // Variants table doesn't exist
            }
        } catch (Exception $e) {
            $editMode = false;
        }
    }
}

// Load categories for barcode prefix map
$categories = getCategoryList($pdo, 500);

$catPrefixMap = [];
foreach ($categories as $c) {
    $catPrefixMap[$c['name']] = $c['base_barcode'];
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Add Product – Mahinzo Inventory</title>

<style>
/* ===================================================================
   PAGE THEME
=================================================================== */
body {
    font-family:'Times New Roman', serif;
    background:#f5f8ff;
    margin:0;
    padding:0;
}

.page-wrapper {
    max-width:100%;
    width:100%;
    margin:10px auto;
    padding:15px;
}

.card {
    background:#fff;
    border-radius:10px;
    border:1px solid #53086233;
    box-shadow:0 6px 25px rgba(0,0,0,0.06);
    padding:20px;
}

.page-title {
    background:linear-gradient(135deg,#670a6e,#530862);
    color:#fff;
    padding:14px 20px;
    border-radius:8px;
    font-size:22px;
    font-weight:700;
    margin-bottom:18px;
}

/* ===================================================================
   FORM GRID
=================================================================== */
.form-row {
    display:flex;
    flex-wrap:wrap;
    gap:15px;
    align-items:flex-end;
    margin-bottom:10px;
}

.col {
    flex:0 0 150px;
}

label {
    display:block;
    margin-bottom:2px;
    font-weight:600;
    color:#530862;
    font-size:13px;
}

input[type=text],
input[type=number],
input[type=date],
select,
textarea {
    width:100%;
    padding:6px 8px;
    border-radius:6px;
    border:1px solid #b79ace;
    font-size:13px;
    box-sizing:border-box;
}

input:focus,
select:focus {
    outline:none;
    border-color:#530862;
    box-shadow:0 0 0 2px rgba(83,8,98,.25);
}

input[readonly],
textarea[readonly],
select[data-locked="1"] {
    background:#f3eaff;
    border-color:#530862;
    cursor:not-allowed;
}

.small-muted {
    font-size:10px;
    color:#666;
}

/* ===================================================================
   BUTTONS
=================================================================== */
.btn {
    padding:8px 13px;
    border-radius:6px;
    font-weight:700;
    font-size:13px;
    border:none;
    cursor:pointer;
    transition:.2s;
}

.btn-primary { background:linear-gradient(135deg,#670a6e,#530862); color:#fff; }
.btn-primary:hover { background:#530862; }

.btn-add { background:#2e7d32; color:#fff; }
.btn-add:hover { background:#1b5e20; }

.btn-danger { background:#d32f2f; color:#fff; }
.btn-danger:hover { background:#b71c1c; }

/* ===================================================================
   VARIANTS TABLE
=================================================================== */
.variants-table {
    width:100%;
    border-collapse:collapse;
    margin-top:12px;
    font-size:13px;
}

.variants-table th {
    background:linear-gradient(135deg,#670a6e,#530862);
    color:#fff;
    padding:7px;
    border:1px solid #fff;
}

.variants-table td {
    background:#fff;
    padding:7px;
    border:1px solid #530862;
}

.barcode-preview {
    height:26px;
    margin-top:4px;
    filter:grayscale(100%) contrast(200%);
}

.remove-btn {
    background:#d32f2f;
    color:#fff;
    padding:4px 6px;
    border-radius:6px;
    border:none;
}

/* ===================================================================
   RESPONSIVE
=================================================================== */
@media(max-width:1200px){ .col{flex:1 1 45%} }
@media(max-width:700px){ .col{flex:1 1 100%} }
</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/header.php'; ?>
<script>
// Update all navigation links to include location_id
document.addEventListener('DOMContentLoaded', function() {
    var locationId = <?= $locationId ?>;
    document.querySelectorAll('a').forEach(function(link) {
        var href = link.getAttribute('href');
        if (!href || href.startsWith('javascript:') || href.startsWith('#') || href.startsWith('mailto:')) return;
        if (href.indexOf('location_id=') !== -1) return;
        if (href.match(/^(http|https|\/)/) && !href.includes('mahinzo/')) return;
        if (href.endsWith('.php')) {
            link.setAttribute('href', href + (href.indexOf('?') === -1 ? '?' : '&') + 'location_id=' + locationId);
        }
    });
});
</script>

<div class="page-wrapper">

<div style="display:flex;align-items:center;justify-content:space-between;gap:20px;">
    <div class="page-title">
        <?php
        $locationName = '';
        if (!empty($locationId)) {
                $stmt = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
                $stmt->execute([$locationId]);
                $locationName = $stmt->fetchColumn();
        }
        $pageTitle = $editMode ? 'Edit Product' : 'Add Product';
        echo $locationName ? htmlspecialchars($locationName) . ' - ' . $pageTitle : $pageTitle;
        ?>
    </div>
    <a href="inventory_bulk_form.php<?= $locationId ? '?location_id=' . (int)$locationId : '' ?>" class="btn btn-outline" style="font-size:15px;">⬆️ Bulk Upload</a>
</div>

<div class="card">

<form method="post" action="unified_save_product.php<?= isset($_GET['location_id']) ? '?location_id='.(int)$_GET['location_id'] : '' ?>" id="productForm" enctype="multipart/form-data" onsubmit="return checkCategoryModeBeforeSubmit()">
<script>
function checkCategoryModeBeforeSubmit() {
    // IMPORTANT: Always use MAIN category name, never subcategory!
    // Subcategory is for classification only, table names come from main category
    var cat = document.getElementById('category_name').value || '';
    
    if (cat) {
        console.log('Submitting: category_name =', cat);
        detectCategoryMode(cat);
    }
    
    var mode = document.getElementById('category_mode').value;
    if (!mode) {
        alert('category_mode is empty!');
        return false;
    }
    // Debug only in console, do not block UI
    console.log('Submitting with category_mode:', mode);
    return true;
}

// On page load, set category_mode based on current selection
document.addEventListener('DOMContentLoaded', function() {
    var cat = document.getElementById('category_name').value;
    // ONLY use main category name, not subcategory
    if (cat && cat.trim() !== '') {
        detectCategoryMode(cat);
    }

    // Auto-select subcategory from URL or edit mode
    var urlParams = new URLSearchParams(window.location.search);
    var subcategoryFromUrl = urlParams.get('subcategory');
    var subcategoryFromEdit = "<?= isset($editProduct['sub_category_name']) ? addslashes($editProduct['sub_category_name']) : '' ?>";
    var subcategoryToSelect = subcategoryFromUrl || subcategoryFromEdit;
    if (subcategoryToSelect) {
        // Wait until dropdown has more than 1 option and is not loading
        function trySelectSubcategory() {
            const subSel = document.getElementById('sub_category');
            if (subSel && subSel.options.length > 1) {
                let found = false;
                for (let i = 0; i < subSel.options.length; i++) {
                    let optVal = (subSel.options[i].value || '').trim().toLowerCase();
                    let optText = (subSel.options[i].text || '').trim().toLowerCase();
                    let target = subcategoryToSelect.trim().toLowerCase();
                    if (optVal === target || optText === target) {
                        subSel.selectedIndex = i;
                        subSel.dispatchEvent(new Event('change'));
                        console.log('Subcategory dropdown set:', subSel.options[i].text);
                        found = true;
                        break;
                    }
                }
                if (!found) {
                    // Try again after a short delay if not found
                    setTimeout(trySelectSubcategory, 500);
                }
            } else {
                // Wait for dropdown to load
                setTimeout(trySelectSubcategory, 500);
            }
        }
        trySelectSubcategory();
    }

    <?php if ($editMode && $editProduct): ?>
    // PRE-FILL EDIT DATA
    console.log('Edit mode active, loading product data...');
    setTimeout(function() {
        // Set shop
        const shopSelect = document.getElementById('shop_id');
        if (shopSelect) {
            shopSelect.value = '<?= $editShopId ?>';
            console.log('Shop set to:', shopSelect.value);
            shopSelect.dispatchEvent(new Event('change'));
        }
        
        // Wait for category dropdown to populate
        setTimeout(function() {
            const catSelect = document.getElementById('category_id');
            if (catSelect && catSelect.options.length > 1) {
                // Find category option by text match
                for (let i = 0; i < catSelect.options.length; i++) {
                    if (catSelect.options[i].text.toLowerCase().includes('<?= strtolower($editCategory) ?>')) {
                        catSelect.selectedIndex = i;
                        console.log('Category set to:', catSelect.options[i].text);
                        catSelect.dispatchEvent(new Event('change'));
                        break;
                    }
                }
            }
            
            // Wait for subcategory to load, then fill product fields
            setTimeout(function() {
                // Set product name
                const prodName = document.getElementById('product_name');
                if (prodName) {
                    prodName.value = '<?= addslashes($editProduct['name'] ?? '') ?>';
                    console.log('Product name set');
                }
                
                // Set unit type
                const unitType = document.getElementById('unit_type');
                if (unitType) {
                    unitType.value = '<?= $editProduct['unit_type'] ?? 'piece' ?>';
                }
                
                // Set expiry type
                const expiryType = document.querySelector('input[name="expiry_type"][value="<?= $editProduct['expiry_type'] ?? 'manual' ?>"]');
                if (expiryType) {
                    expiryType.checked = true;
                }
                
                // Set best before months
                const bestBefore = document.getElementById('best_before_months');
                if (bestBefore) {
                    bestBefore.value = '<?= $editProduct['best_before_months'] ?? '' ?>';
                }
                
                // Set product type if field exists
                const productType = document.getElementById('product_type');
                if (productType) {
                    productType.value = '<?= $editProduct['product_type'] ?? 'normal' ?>';
                }
                
                // Clear default empty row
                const tbody = document.querySelector('#variants_table tbody');
                if (tbody && tbody.children.length === 1) {
                    tbody.innerHTML = '';
                }
                
                <?php if (!empty($editVariants)): ?>
                // Add variant rows with existing data
                console.log('Adding <?= count($editVariants) ?> variant rows...');
                <?php foreach ($editVariants as $idx => $variant): ?>
                addVariantRow({
                    variant_name: '<?= addslashes($variant['variant_name'] ?? '') ?>',
                    variant_weight: '<?= $variant['variant_weight'] ?? '' ?>',
                    purchase_price: '<?= $variant['purchase_price'] ?? '' ?>',
                    selling_price: '<?= $variant['selling_price'] ?? '' ?>',
                    mrp: '<?= $variant['mrp'] ?? '' ?>',
                    quantity: '<?= $variant['quantity'] ?? '' ?>',
                    original_quantity: '<?= $variant['original_quantity'] ?? $variant['quantity'] ?? '' ?>',
                    barcode: '<?= addslashes($variant['barcode'] ?? '') ?>',
                    batch_no: '<?= addslashes($variant['batch_no'] ?? '') ?>',
                    mfd: '<?= $variant['mfd'] ?? '' ?>',
                    exp: '<?= $variant['exp'] ?? '' ?>',
                    expense_percent: '<?= $variant['expense_percent'] ?? '' ?>',
                    margin_percent: '<?= $variant['margin_percent'] ?? '' ?>',
                    gst_percent: '<?= $variant['gst_percent'] ?? '' ?>',
                    unit_type: '<?= $variant['unit_type'] ?? '' ?>',
                    unit_value: '<?= $variant['unit_value'] ?? '' ?>',
                    offer_price: '<?= $variant['offer_price'] ?? '' ?>',
                    offer_percent: '<?= $variant['offer_percent'] ?? '' ?>',
                    rate: '<?= $variant['rate'] ?? '' ?>',
                    expense_amt: '<?= $variant['expense_amt'] ?? '' ?>',
                    margin_amt: '<?= $variant['margin_amt'] ?? '' ?>',
                    gst_amt: '<?= $variant['gst_amt'] ?? '' ?>',
                    final_selling_price: '<?= $variant['final_selling_price'] ?? '' ?>',
                    auto_generated: '<?= $variant['auto_generated'] ?? 1 ?>'
                });
                <?php endforeach; ?>
                console.log('Variants loaded');
                <?php endif; ?>
            }, 1500);
        }, 1000);
    }, 500);
    <?php endif; ?>
});
</script>
<input type="hidden" name="form_token" value="<?=$_SESSION['form_token']?>">
<input type="hidden" name="category_mode" id="category_mode">
<input type="hidden" name="category_name" id="category_name">
<input type="hidden" name="sub_category_name" id="sub_category_name">
<?php if ($editMode && $editProductId > 0): ?>
<input type="hidden" name="edit_id" value="<?=$editProductId?>">
<?php endif; ?>


<!-- ===============================================================
   TOP SECTION — SHOP / CATEGORY / SUB / PRODUCT MASTER
================================================================ -->
<div class="form-row">

<div class="col">
<label>Select Shop *</label>
       <select id="shop_id" name="shop_id" required>
           <option value="">-- Select Shop --</option>
           <?php
           $stmt = $pdo->prepare("SELECT id, shop_name FROM shops WHERE location_id = ? ORDER BY shop_name");
           $stmt->execute([$locationId]);
           $shops = $stmt->fetchAll(PDO::FETCH_ASSOC);
           if (empty($shops)) {
               echo '<option value="">No shops available for this location</option>';
           } else {
               foreach($shops as $s):
           ?>
           <option value="<?=$s['id']?>"><?=$s['shop_name']?></option>
           <?php endforeach; }
           ?>
       </select>
</div>

<div class="col">
<label>Category *</label>
<select id="category_id" name="category_id">
<option value="">-- Select Shop First --</option>
</select>
</div>

<div class="col">

<label>Sub Category *</label>
<select id="sub_category" name="sub_category">
<option value="">-- Select Category First --</option>
</select>
</div>

<div class="col">

<div class="col" style="position:relative;">
<label>Product Name *</label>

<input type="text" id="product_name" name="product_name" autocomplete="off" required>
<input type="hidden" id="product_master_id" name="product_master_id">

<div id="productSuggestions" style="
position:absolute;top:100%;left:0;right:0;
background:#fff;border:1px solid #ccc;border-radius:6px;
max-height:220px;overflow-y:auto;display:none;z-index:9999;">
</div>
</div>

</div>

<!-- ===============================================================
   WEIGHT / EXPIRY BLOCK
================================================================ -->


<div class="col">
<label>Unit Type</label>
<select id="unit_type" name="unit_type">
    <!-- Weight -->
    <option value="kg">Kilogram (kg)</option>
    <option value="g">Gram (g)</option>
    <option value="mg">Milligram (mg)</option>

    <!-- Volume -->
    <option value="litre">Litre (L)</option>
    <option value="ml">Millilitre (ml)</option>

    <!-- Count -->
    <option value="piece">Piece</option>
    <option value="count">Count</option>

    <!-- Packaging -->
    <option value="pack">Pack</option>
    <option value="box">Box</option>
    <option value="bundle">Bundle</option>
    <option value="set">Set</option>

    <!-- Wholesale -->
    <option value="dozen">Dozen</option>
    <option value="pair">Pair</option>

    <!-- Length -->
    <option value="meter">Meter</option>
    <option value="cm">Centimeter</option>
    <option value="inch">Inch</option>
    <option value="roll">Roll</option>
</select>

</div>




<div class="col">
<label>Expiry Type</label>
<label><input type="radio" name="expiry_type" value="auto" checked> Auto</label>
<label><input type="radio" name="expiry_type" value="manual"> Manual</label>
</div>

<div class="col">
<label>Best Before (Months)</label>
<input type="number" id="best_before_months" name="best_before_months">
</div>
<div class="col">
<div style="display:none">
<label>Whole Weight</label>
<input type="number" step="0.001" id="whole_weight" name="whole_weight">
</div>
</div>


<div class="col">
<div style="display:none">
<label>Unit</label>
<select id="whole_weight_unit" name="whole_weight_unit">
<option value="kg">Kg</option>
<option value="g">Gram</option>
</select>
</div>
</div>


<div class="col">
<div style="display:none">
<label>Total Purchase</label>
<input type="number" step="0.01" id="whole_weight_amount" name="whole_weight_amount">
</div>
</div>

</div>

<!-- ===============================================================
    VARIANTS TABLE
================================================================ -->
<table id="variants_table" class="variants-table">
<thead>
<tr>
</tr>
<tr>
<th>Variant</th>
<th class="col-mrp">MRP</th>
<th>Purchase Price</th>
<th class="col-exp">Expense %</th>
<th>Expense Amt</th>
<th class="col-margin">Margin %</th>
<th>Margin Amt</th>
<th>Selling Price</th>
<th>GST (%)</th>
<th>GST Amt</th>
<th>Final Selling Price</th>
<th class="col-offer">Offer Price</th>
<th class="col-offer-percent">Offer %</th>
<th>Qty</th>
<th class="col-mfd">MFD</th>
<th class="col-expdate">EXP</th>
<th class="col-barcode">Barcode</th>
<th class="col-batch">Batch</th>
<th class="col-auto">Auto</th>
<th>Remove</th>
</tr>
</thead>
<tbody></tbody>
</table>

<div style="margin-top:12px;display:flex;gap:10px;flex-wrap:wrap;">
<button type="button" class="btn btn-add" onclick="addVariantRow()">+ Add Variant</button>
<button type="submit" class="btn btn-primary">Save Product</button>
<button type="button" class="btn" onclick="window.history.back()" style="background:#6c757d;color:#fff">← Back</button>
</div>

</form>
</div>
</div>

<!-- =================================================================
   JAVASCRIPT ENGINE
================================================================= -->
<script>
const catPrefixMap = <?=json_encode($catPrefixMap)?>;
let lastFetchedGst = '';

// 🔧 Default values (will be replaced when category is selected)
let currentCategoryExpense = 0;
let currentCategoryMargin  = 0;


/* =============================================================
   AUTO-DETECT CATEGORY - No manual mapping needed!
   Category name is used directly as table suffix
============================================================= */
function detectCategoryMode(categoryName)
{
    // Simply normalize the category name for table slug
    let normalized = categoryName.toLowerCase()
        .replace(/\s+/g, '_')           // spaces to underscores
        .replace(/[^a-z0-9_]/g, '_')    // remove special chars
        .replace(/_+/g, '_')            // multiple underscores to single
        .replace(/^_|_$/g, '');         // trim underscores
    
    console.log('detectCategoryMode input:', categoryName, '| normalized:', normalized);
    return normalized;
}

function detectCategoryMode(categoryName)
{
    // Simply normalize the category name for table slug
    let normalized = categoryName.toLowerCase()
        .replace(/\s+/g, '_')           // spaces to underscores
        .replace(/[^a-z0-9_]/g, '_')    // remove special chars
        .replace(/_+/g, '_')            // multiple underscores to single
        .replace(/^_|_$/g, '');         // trim underscores
    
    console.log('detectCategoryMode input:', categoryName, '| normalized:', normalized);
    
    document.getElementById("category_mode").value = normalized;

    // Enable debug mode for sub-category AJAX (set to true to see debug info)
    window.subcatDebugMode = false; // Change to true for debugging
    applyCategoryRules(normalized);
    applyCategoryBehavior(normalized);
    
    return normalized;
}

function updateMRPsForFruit(){
    // Removed fruit-specific MRP calculation - all categories use standard pricing
    return;
    try{
        if (document.getElementById('category_mode').value !== 'fruits') return;

        document.querySelectorAll('#variants_table tbody tr').forEach(tr=>{
            const sellingEl = tr.querySelector('input[name="selling_price[]"]');
            const mrpEl     = tr.querySelector('input[name="mrp[]"]');

            const selling = parseFloat(sellingEl?.value) || 0;
            if (selling > 0 && mrpEl){
                const mrp = selling * 1.4; // +40%
                mrpEl.value = mrp.toFixed(2);
            }
        });
    }catch(e){}
}


/* =============================================================
   BARCODE / COLUMN VISIBILITY RULES
============================================================= */
function applyCategoryRules(mode)
{
    // All categories now show all fields - no conditional hiding
    // Keep all barcode, batch, and auto columns visible
}

/* =============================================================
   UNIFIED FORM — All categories use same fields
============================================================= */
function applyCategoryBehavior(mode)
{
    // All categories now use the same form - no special handling
    // Keep all fields visible for consistency
}

/* =============================================================
   SHOP → CATEGORY → SUB-CATEGORY
============================================================= */
const shopSel = document.getElementById("shop_id");
const catSel  = document.getElementById("category_id");
const subSel  = document.getElementById("sub_category");

shopSel.addEventListener("change", ()=>{
    const sid = shopSel.value;
    catSel.innerHTML = '<option>Loading...</option>';
    subSel.innerHTML = '<option>-- Select Category First --</option>';
    if (!sid) return;

    let locParam = '';
    <?php if (isset($_GET['location_id'])): ?>
    locParam = '&location_id=<?= (int)$_GET['location_id'] ?>';
    <?php endif; ?>

    fetch("ajax_get_categories.php?shop_id="+sid+locParam)
    .then(r=>r.text())
    .then(html=>{
        catSel.innerHTML = html;

        if (catSel.options.length>1){
            catSel.selectedIndex=1;
            catSel.dispatchEvent(new Event("change"));
        }
    });
});

catSel.addEventListener("change", ()=>{
    const opt = catSel.options[catSel.selectedIndex];
    if (!opt) return;

    const cname = opt.text.trim();
    document.getElementById("category_name").value = cname;
    if (cname.toLowerCase().includes("veg")) {
        detectCategoryMode("vegetables");
    } else {
        detectCategoryMode(cname);
    }

    // Fetch margin/expenses for this category
    const catId = opt.value;
    if (catId) {
        fetch('ajax_get_category_margin_expense.php?category_id='+catId)
.then(r=>r.json())
.then(data=>{
    console.log('📊 Category defaults fetched:', data);

    // SAVE current category defaults
    currentCategoryExpense = parseFloat(data.expenses_percent) || 0;
    currentCategoryMargin  = parseFloat(data.margin_percent) || 0;
    
    console.log('✅ Updated - Expense:', currentCategoryExpense, '% | Margin:', currentCategoryMargin, '%');

    // Apply to existing rows
    document.querySelectorAll('#variants_table tbody tr').forEach(tr => {
        const margin = tr.querySelector('input[name="margin_percent[]"]');
        const expense = tr.querySelector('input[name="expense_percent[]"]');
        if (margin) margin.value = currentCategoryMargin;
        if (expense) expense.value = currentCategoryExpense;

        if (margin) margin.dispatchEvent(new Event('input',{bubbles:true}));
        if (expense) expense.dispatchEvent(new Event('input',{bubbles:true}));
    });
})
.catch(err => console.error('❌ Error fetching category defaults:', err));

    } else {
        document.querySelectorAll('#variants_table tbody tr').forEach(tr => {
            const margin = tr.querySelector('input[name="margin_percent[]"]');
            const expense = tr.querySelector('input[name="expense_percent[]"]');
            if (margin) margin.value = '';
            if (expense) expense.value = '';
        });
    }

    const sid = shopSel.value;
   // Send shop_type text (NOT category id) — backend filters by shop_type
const main = opt.text.toLowerCase();

    subSel.innerHTML='<option>Loading...</option>';

    let subUrl = "ajax_get_subcategories.php?shop_id="+sid+"&main="+encodeURIComponent(main);
    <?php if (isset($_GET['location_id'])): ?>
    subUrl += '&location_id=<?= (int)$_GET['location_id'] ?>';
    <?php endif; ?>
    // Debug: log request & response to console to help diagnose missing sub-categories
    console.log('Fetching sub-categories:', subUrl);

    fetch(subUrl)
    .then(r=>r.text())
    .then(html=>{
        console.log('Sub-categories response:', html);
        subSel.innerHTML = html;
        if (subSel.options.length>1){
            subSel.selectedIndex=1;
            document.getElementById("sub_category_name").value =
                subSel.options[1].text.trim();
        }
    })
    .catch(err=>{
        console.error('Failed loading sub-categories', err);
        subSel.innerHTML = '<option value="">-- Error loading --</option>';
    });
});

subSel.addEventListener("change", ()=>{
    const o = subSel.options[subSel.selectedIndex];
    const subName = o ? o.text.trim() : "";

    document.getElementById("sub_category_name").value = subName;

    // DO NOT re-detect category mode from subcategory!
    // The main category already set the correct mode
    // If we use subcategory name, it will create wrong table names
});

/* =============================================================
   VARIANT ROW BUILDER
============================================================= */
function escapeHtml(s){return s?.toString().replace(/[&<>"']/g,m=>({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#039;"}[m]))||"";}

function addVariantRow(data={})
{
    const tbody=document.querySelector("#variants_table tbody");
    const tr=document.createElement("tr");

    const batch = data.batch_no || ("BATCH-"+Math.random().toString(36).substring(2,8).toUpperCase());

    tr.innerHTML=`
<td>
<input type="text" class="variant-input" name="variant_name[]" placeholder="e.g 250g" value="${escapeHtml(data.variant_name||'')}">
<input type="hidden" class="variant_weight" name="variant_weight[]" value="${escapeHtml(data.variant_weight||'')}">
</td>
<td class="col-mrp"><input type="number" step="0.01" name="mrp[]" value="${escapeHtml(data.mrp||'')}" oninput="updateRate(this)"></td>
<td><input type="number" step="0.01" name="purchase_price[]" value="${escapeHtml(data.purchase_price||'')}" oninput="updateRate(this)"></td>
<td class="col-exp"><input type="number" step="0.01" name="expense_percent[]" value="${escapeHtml(data.expense_percent ?? currentCategoryExpense)}"></td>
<td><input type="number" step="0.01" name="expense_amt[]" class="expense-amt-field" value="${escapeHtml(data.expense_amt||'')}" readonly></td>
<td class="col-margin"><input type="number" step="0.01" name="margin_percent[]" value="${escapeHtml(data.margin_percent ?? currentCategoryMargin)}"></td>
<td><input type="number" step="0.01" name="margin_amt[]" class="margin-amt-field" value="${escapeHtml(data.margin_amt||'')}" readonly></td>
<td><input type="number" step="0.01" name="selling_price[]" value="${escapeHtml(data.selling_price||'')}"></td>
<td><input type="number" step="0.01" name="gst[]" class="gst-field" value="${escapeHtml(data.gst_percent || data.gst || lastFetchedGst || '')}"></td>
<td><input type="number" step="0.01" name="gst_amt[]" class="gst-amt-field" value="${escapeHtml(data.gst_amt||'')}" readonly></td>
<td><input type="number" step="0.01" name="final_selling_price[]" class="final-selling-price-field" value="${escapeHtml(data.final_selling_price||'')}" readonly></td>
<td class="col-offer"><input type="number" step="0.01" name="offer_price[]" value="${escapeHtml(data.offer_price||'')}"></td>
<td class="col-offer-percent"><input type="number" step="0.01" name="offer_percent[]" value="${escapeHtml(data.offer_percent||'0')}"></td>
<td><input type="number" step="0.001" name="quantity[]" value="${escapeHtml(data.quantity||'')}"></td>
<td class="col-mfd"><input type="date" name="variant_mfd[]" value="${escapeHtml(data.mfd||'')}"></td>
<td class="col-expdate"><input type="date" name="variant_exp[]" value="${escapeHtml(data.exp||'')}"></td>
<td class="col-barcode">
<input type="text" class="barcode-input" name="barcode[]" value="${escapeHtml(data.barcode||'')}" readonly>
<img class="barcode-preview">
</td>
<td class="col-batch"><input type="text" name="batch_no[]" readonly value="${escapeHtml(data.batch_no || batch)}"></td>
<td class="col-auto" style="text-align:center;">
<input type="checkbox" class="auto_cb" ${data.auto_generated === 0 ? '' : 'checked'}>
</td>
<td style="text-align:center;">
<button type="button" class="remove-btn">X</button>
</td>`;

    tbody.appendChild(tr);

        // Attach live update listeners for MRP, Purchase, and Expense % fields
        setTimeout(() => {
            const mrpInput = tr.querySelector('input[name="mrp[]"]');
            const purchaseInput = tr.querySelector('input[name="purchase_price[]"]');
            const expensePctInput = tr.querySelector('input[name="expense_percent[]"]');
            const marginPctInput = tr.querySelector('input[name="margin_percent[]"]');
            const sellingInput = tr.querySelector('input[name="selling_price[]"]');
            const gstInput = tr.querySelector('input[name="gst[]"]');
            const offerInput = tr.querySelector('input[name="offer_price[]"]');
            const finalSellingInput = tr.querySelector('input[name="final_selling_price[]"]');
            const mfdInput = tr.querySelector('input[name="variant_mfd[]"]');
            const expInput = tr.querySelector('input[name="variant_exp[]"]');
            
            if (mrpInput) mrpInput.addEventListener('input', function() { updateRate(mrpInput); updateOfferPrice(tr); updateOfferPercent(tr); });
            if (purchaseInput) purchaseInput.addEventListener('input', function() { updateRate(purchaseInput); updateOfferPrice(tr); updateOfferPercent(tr); });
            if (expensePctInput) expensePctInput.addEventListener('input', function() { updateRate(expensePctInput); updateOfferPrice(tr); updateOfferPercent(tr); });
            if (marginPctInput) marginPctInput.addEventListener('input', function() { updateRate(marginPctInput); updateOfferPrice(tr); updateOfferPercent(tr); });
            if (sellingInput) sellingInput.addEventListener('input', function() { updateRate(sellingInput); updateOfferPrice(tr); updateOfferPercent(tr); });
            if (gstInput) gstInput.addEventListener('input', function() { updateRate(gstInput); });
            if (offerInput) offerInput.addEventListener('input', function() { updateOfferPercent(tr); });
            if (finalSellingInput) finalSellingInput.addEventListener('input', function() { updateFinalSellingPrice(); });
            
            // Auto-calculate expiry date when MFD changes
            if (mfdInput) mfdInput.addEventListener('change', function() { autoCalculateExpiry(tr); });
            
            updateRate(mrpInput);
            updateOfferPrice(tr);
            updateOfferPercent(tr);
            updateFinalSellingPrice(tr);
        }, 10);
// Update Offer Price as MRP - Selling Price
function updateOfferPrice(tr) {
    if (!tr) return;

    const mrp =
        parseFloat(tr.querySelector('input[name="mrp[]"]').value) || 0;

    const finalSelling =
        parseFloat(tr.querySelector('input[name="final_selling_price[]"]').value) || 0;

    const offerInput =
        tr.querySelector('input[name="offer_price[]"]');

    if (offerInput && mrp > 0 && finalSelling > 0) {
        const offerAmt = mrp - finalSelling;
        offerInput.value = offerAmt > 0 ? offerAmt.toFixed(2) : '';
    } else {
        offerInput.value = '';
    }
}



// Update Offer % as (Offer Price / MRP) * 100
function updateOfferPercent(tr) {
    if (!tr) return;

    const mrp =
        parseFloat(tr.querySelector('input[name="mrp[]"]').value) || 0;

    const offer =
        parseFloat(tr.querySelector('input[name="offer_price[]"]').value) || 0;

    const offerPctInput =
        tr.querySelector('input[name="offer_percent[]"]');

    if (offerPctInput && mrp > 0 && offer > 0) {
        offerPctInput.value = ((offer / mrp) * 100).toFixed(2);
    } else {
        offerPctInput.value = '';
    }
}


// In addVariantRow's setTimeout, after updateRate, add:
const finalSellingInput = tr.querySelector('input[name="final_selling_price[]"]');
if (finalSellingInput) {
    finalSellingInput.addEventListener('input', function () {
        updateOfferPrice(tr);
        updateOfferPercent(tr);
    });
}

function updateFinalSellingPrice(tr){
    if (!tr) return;

    const purchase =
        parseFloat(tr.querySelector('input[name="purchase_price[]"]').value) || 0;

    const gstAmt =
        parseFloat(tr.querySelector('input[name="gst_amt[]"]').value) || 0;

    const expenseAmt =
        parseFloat(tr.querySelector('input[name="expense_amt[]"]').value) || 0;

    const marginAmt =
        parseFloat(tr.querySelector('input[name="margin_amt[]"]').value) || 0;

    const finalSellingInput =
        tr.querySelector('input[name="final_selling_price[]"]');

    if (finalSellingInput) {
        finalSellingInput.value = (purchase + gstAmt + expenseAmt + marginAmt).toFixed(2);
    }
}


    // Attach remove handler (avoid using inline onclick which can't access local `tr`)
    const removeBtn = tr.querySelector('.remove-btn');
    if (removeBtn) {
        removeBtn.addEventListener('click', ()=>{ tr.remove(); calculateWeights(); });
    }

    const name = tr.querySelector(".variant-input");

    // Update rate when MRP or Purchase changes
function updateRate(el) {
    let tr = el && el.closest ? el.closest('tr') : null;
    if (!tr) {
        // If not called with an element, update all rows
        document.querySelectorAll('#variants_table tbody tr').forEach(row => {
            const purchase = parseFloat(row.querySelector('input[name="purchase_price[]"]').value) || 0;
            const expensePct = parseFloat(row.querySelector('input[name="expense_percent[]"]').value) || 0;
            const expenseAmtInput = row.querySelector('input[name="expense_amt[]"]');
            if (expenseAmtInput) {
                expenseAmtInput.value = (purchase * expensePct / 100).toFixed(2);
            }
            const marginPct = parseFloat(row.querySelector('input[name="margin_percent[]"]').value) || 0;
            const marginAmtInput = row.querySelector('input[name="margin_amt[]"]');
            if (marginAmtInput) {
                marginAmtInput.value = (purchase * marginPct / 100).toFixed(2);
            }
        });
        return;
    }
    const purchase = parseFloat(tr.querySelector('input[name="purchase_price[]"]').value) || 0;
    const expensePct = parseFloat(tr.querySelector('input[name="expense_percent[]"]').value) || 0;
    const expenseAmtInput = tr.querySelector('input[name="expense_amt[]"]');
    let expenseAmt = 0;
    if (expenseAmtInput) {
        expenseAmt = purchase * expensePct / 100;
        expenseAmtInput.value = expenseAmt.toFixed(2);
    }
    const marginPct = parseFloat(tr.querySelector('input[name="margin_percent[]"]').value) || 0;
    const marginAmtInput = tr.querySelector('input[name="margin_amt[]"]');
    let marginAmt = 0;
    if (marginAmtInput) {
        marginAmt = purchase * marginPct / 100;
        marginAmtInput.value = marginAmt.toFixed(2);
    }
    // Calculate Selling Price
    const sellingInput = tr.querySelector('input[name="selling_price[]"]');
    if (sellingInput) {
        sellingInput.value = (purchase + expenseAmt + marginAmt).toFixed(2);
    }
    // Calculate GST Amt: (selling price - purchase price) * gst% / 100
    const gstInput = tr.querySelector('input[name="gst[]"]');
    const gstAmtInput = tr.querySelector('input[name="gst_amt[]"]');
    if (gstInput && gstAmtInput && sellingInput) {
        const gstPct = parseFloat(gstInput.value) || 0;
        const selling = parseFloat(sellingInput.value) || 0;
        const gstAmt = selling * gstPct / 100;
        gstAmtInput.value = gstAmt > 0 ? gstAmt.toFixed(2) : '';
    }
    // Final Selling Price calculation
    if (typeof updateFinalSellingPrice === 'function') updateFinalSellingPrice(tr);
}
    const weight = tr.querySelector(".variant_weight");

    const auto = tr.querySelector(".auto_cb");
    const barcode = tr.querySelector(".barcode-input");
    const preview = tr.querySelector(".barcode-preview");

    auto.addEventListener("change",()=>{
        if (auto.checked){
            barcode.setAttribute("readonly","readonly");
            const cat = document.getElementById("category_name").value;
            if (cat){
                const prefix = catPrefixMap[cat] || "CAT";
                const code = prefix+Math.floor(Math.random()*900+100);
                barcode.value = code; // Set the actual barcode value
                preview.src="barcode_image.php?code="+code;
            } else {
                barcode.value = "";
            }
        } else {
            barcode.removeAttribute("readonly");
            barcode.value = "";
            preview.src="";
            barcode.focus();
        }
    });

    barcode.addEventListener("input",()=>{
        if (!barcode.value.trim()){preview.src="";return;}
        preview.src="barcode_image.php?code="+barcode.value.trim();
    });

    name.addEventListener("input",()=>{
        const u=document.getElementById("unit_type").value;
        const t=name.value.toLowerCase();
        const num=parseFloat(t);
        if (isNaN(num)){weight.value=0;}
        else if (t.includes("kg")) weight.value=num*1000;
        else weight.value=num;
        calculateWeights();
    });

        // PRICING CALCULATOR: purchase, expense%, margin%, selling, gst%
        const purchase = tr.querySelector('input[name="purchase_price[]"]');
        const expense = tr.querySelector('input[name="expense_percent[]"]');
        const margin = tr.querySelector('input[name="margin_percent[]"]');
        const mrp = tr.querySelector('input[name="mrp[]"]');
        const selling = tr.querySelector('input[name="selling_price[]"]');
        const offer = tr.querySelector('input[name="offer_price[]"]');
        const offerPct = tr.querySelector('input[name="offer_percent[]"]');

       
function computePricing(from){
    const p = parseFloat(purchase.value) || 0;
    const e = parseFloat(expense.value) || 0;
    const m = parseFloat(margin.value) || 0;

    let mrpVal = parseFloat(mrp?.value) || 0;

    /* ===========================================================
       CASE 1 — USER EDITED SELLING PRICE
    =========================================================== */
    if (from === 'selling') {

        const sellVal = parseFloat(selling.value) || 0;

        // Compute margin = % profit over cost+expense
        const costWithExpense = p * (1 + e/100);
        if (costWithExpense > 0){
            const mm = (sellVal - costWithExpense) / costWithExpense * 100;
            margin.value = mm.toFixed(2);
        }

        // Offer = MRP − Selling
        let offerAmt = mrpVal - sellVal;
        if (offerAmt > 0){
            const roundedOffer = Math.round(offerAmt);
            offer.value = roundedOffer.toFixed(2);
            offerPct.value = mrpVal > 0
                ? Math.round((roundedOffer / mrpVal) * 100)
                : '';
        } else {
            offer.value = '';
            offerPct.value = '';
        }

        return;
    }

    /* ===========================================================
       CASE 2 — USER EDITED OFFER AMOUNT
    =========================================================== */
    if (from === 'offer'){
        const offerVal = parseFloat(offer.value) || 0;

        if (mrpVal > 0){
            const sellFromOffer = mrpVal - offerVal;
            selling.value = sellFromOffer ? sellFromOffer.toFixed(2) : '';

            const costWithExpense = p * (1 + e/100);
            if (costWithExpense > 0){
                const mm = ((parseFloat(selling.value)||0) - costWithExpense)
                            / costWithExpense * 100;
                margin.value = mm.toFixed(2);
            }

            offerPct.value = Math.round((offerVal / mrpVal) * 100);
        } else {
            selling.value = '';
        }

        return;
    }

    /* ===========================================================
       CASE 3 — USER EDITED OFFER %
    =========================================================== */
    if (from === 'offerPct'){
        const pct = parseFloat(offerPct.value) || 0;

        if (mrpVal > 0){
            const offerAmount = mrpVal * (pct / 100);
            const roundedOffer = Math.round(offerAmount);

            offer.value = roundedOffer ? roundedOffer.toFixed(2) : '';

            const sellFromPct = mrpVal - roundedOffer;
            selling.value = sellFromPct ? sellFromPct.toFixed(2) : '';

            const costWithExpense = p * (1 + e/100);
            if (costWithExpense > 0){
                const mm = ((parseFloat(selling.value)||0) - costWithExpense)
                            / costWithExpense * 100;
                margin.value = mm.toFixed(2);
            }
        }

        return;
    }

    /* ===========================================================
       CASE 4 — DEFAULT (purchase / expense / margin changed)
    =========================================================== */
    const base = p * (1 + e/100);
    const sell = base * (1 + m/100);
    selling.value = sell ? sell.toFixed(2) : '';

    const sellVal2 = parseFloat(selling.value) || 0;

    // Standard calculation for all categories
    if (false && mrp){
        const calcMrp = sellVal2 * 1.40;
        mrp.value = calcMrp.toFixed(2);
        mrpVal = calcMrp;
    }

    // Offer = MRP − Selling
    let offerAmt2 = mrpVal - sellVal2;
    if (offerAmt2 > 0){
        const rounded2 = Math.round(offerAmt2);
        offer.value = rounded2.toFixed(2);
        offerPct.value = mrpVal > 0
            ? Math.round((rounded2 / mrpVal) * 100)
            : '';
    } else {
        offer.value = '';
        offerPct.value = '';
    }

    // GST hint (kept as your original behavior)
    const totalGstPct = 0;
    const gstAmt = sellVal2 * totalGstPct / 100;
    const finalPrice = sellVal2 + gstAmt;
    selling.title = 'Price incl GST: ' +
        finalPrice.toFixed(2) + ' (GST: ' + gstAmt.toFixed(2) + ')';
}

    // attach listeners only for inputs that exist (some columns may be commented)
    [purchase, expense, margin, mrp].filter(Boolean).forEach(inp=>{
        inp.addEventListener('input',()=>computePricing('calc'));
    });

    offer.addEventListener('input',()=>computePricing('offer'));
    offerPct.addEventListener('input',()=>computePricing('offerPct'));
    selling.addEventListener('input',()=>computePricing('selling'));
    selling.addEventListener('change',()=>computePricing('selling'));
    selling.addEventListener('blur',()=>computePricing('selling'));

    // ensure initial computation for this row (will also populate MRP for fruits)
    computePricing('selling');

    applyCategoryBehavior(document.getElementById("category_mode").value);
}

/* =============================================================
   WEIGHT + COST ENGINE
============================================================= */
function calculateWeights()
{
    const unitType=document.getElementById("unit_type").value;

    if (unitType==="piece" || unitType==="count"){
        return;
    }

    let whole=parseFloat(document.getElementById("whole_weight").value)||0;
    const unit=document.getElementById("whole_weight_unit").value;

    if (unit==="kg"||unit==="litre") whole*=1000;

    let used=0;

    document.querySelectorAll("#variants_table tbody tr").forEach(tr=>{
        const w=parseFloat(tr.querySelector(".variant_weight")?.value||0);
        const q=parseFloat(tr.querySelector('input[name="quantity[]"]')?.value||0);
        used += w*q;
    });

    const remain=whole-used;

    // weight summary UI removed — values are computed but not displayed
}

/* =============================================================
   PRODUCT MASTER LOOKUP
============================================================= */
const pname=document.getElementById("product_name");
const pid=document.getElementById("product_master_id");
const box=document.getElementById("productSuggestions");

pname.addEventListener("input",()=>{
    const q=pname.value.trim();
    pid.value="";
    if (!q){box.style.display="none";return;}

    // 🌟 Pass shop_id to get customized product names
    const shopSel = document.getElementById("shop_id");
    const sid = shopSel ? shopSel.value : 0;
    
    fetch("ajax_search_product_master.php?q="+encodeURIComponent(q)+"&shop_id="+sid)
    .then(r=>r.text())
    .then(html=>{
        box.innerHTML=html;
        box.style.display=html.trim()?"block":"none";
    });
});

box.addEventListener("click",e=>{
    const item=e.target.closest(".ps-item");
    if (!item) return;

    pname.value=item.dataset.name;
    pid.value=item.dataset.id;
    pname.setAttribute("readonly","readonly");
    box.style.display="none";

    loadProductMasterDefaults(item.dataset.id);
});

/* =============================================================
   PRODUCT MASTER DEFAULT LOADER
============================================================= */
function loadProductMasterDefaults(id)
{
    // 🌟 Pass shop_id to get customized product details
    const shopSel = document.getElementById("shop_id");
    const sid = shopSel ? shopSel.value : 0;
    
    fetch("ajax_get_product_master.php?id="+id+"&shop_id="+sid)
    .then(r=>r.json())
    .then(data=>{
        if (!data?.id) return;

        const protectedKeys=[
            "category_id","sub_category",
            "category_name","sub_category_name"
        ];

        Object.keys(data).forEach(key=>{
            if (protectedKeys.includes(key)) return;

            // Try direct name first, then fallback to array-style inputs (name[])
            let el = document.querySelector(`[name="${key}"]`);
            if (!el) el = document.querySelector(`[name="${key}[]"]`);
            if (!el) {
                const els = document.querySelectorAll(`[name="${key}[]"]`);
                if (els.length) el = els[0];
            }
            if (!el) return;

            el.value = data[key] ?? "";

            // Dispatch an input event so per-row listeners recompute pricing (MRP, margin, offers)
            try{ el.dispatchEvent(new Event('input',{bubbles:true})); }catch(e){}

            if (["brand","description","tags"].some(p=>key.startsWith(p)))
                el.setAttribute("readonly","readonly");
        });

        // Set GST % in all variant rows if available
        if (data.gst_percentage !== undefined && data.gst_percentage !== null) {
            lastFetchedGst = data.gst_percentage;
            document.querySelectorAll('input.gst-field').forEach(el => {
                el.value = data.gst_percentage;
                try{ el.dispatchEvent(new Event('input',{bubbles:true})); }catch(e){}
            });
        }

        // Auto-detect and set category & subcategory from product master
        if (data.category_name || data.main_category_name) {
            const mainCategory = data.category_name || data.main_category_name;
            const subCategory = data.sub_category_name || data.subcategory_name;
            
            console.log('Auto-detecting category:', mainCategory, '| Subcategory:', subCategory);
            
            // Set hidden category fields
            document.getElementById('category_name').value = mainCategory;
            if (subCategory) {
                document.getElementById('sub_category_name').value = subCategory;
            }
            
            // Trigger category mode detection
            if (typeof detectCategoryMode === 'function') {
                detectCategoryMode(mainCategory);
            }
            
            // Try to match and select category in dropdown
            const catSel = document.getElementById('category_id');
            if (catSel) {
                for (let i = 0; i < catSel.options.length; i++) {
                    if (catSel.options[i].text.toLowerCase().includes(mainCategory.toLowerCase())) {
                        catSel.selectedIndex = i;
                        catSel.dispatchEvent(new Event('change'));
                        console.log('Category dropdown set to:', catSel.options[i].text);
                        break;
                    }
                }
            }
            
            // Wait for subcategory dropdown to load, then select it
            if (subCategory) {
                setTimeout(() => {
                    const subSel = document.getElementById('sub_category');
                    if (subSel && subSel.options.length > 1) {
                        for (let i = 0; i < subSel.options.length; i++) {
                            if (subSel.options[i].text.toLowerCase().includes(subCategory.toLowerCase())) {
                                subSel.selectedIndex = i;
                                subSel.dispatchEvent(new Event('change'));
                                console.log('Subcategory dropdown set to:', subSel.options[i].text);
                                break;
                            }
                        }
                    }
                }, 500);
            }
        }
    });
}

/* =============================================================
   AUTO EXPIRY DATE CALCULATION
============================================================= */
function autoCalculateExpiry(tr) {
    // Check if auto mode is enabled
    const expiryTypeAuto = document.querySelector('input[name="expiry_type"][value="auto"]');
    if (!expiryTypeAuto || !expiryTypeAuto.checked) {
        return; // Manual mode, don't auto-calculate
    }
    
    // Get best before months
    const bestBeforeMonths = parseInt(document.getElementById('best_before_months')?.value) || 0;
    if (bestBeforeMonths <= 0) {
        return; // No valid best before months
    }
    
    // Get MFD input
    const mfdInput = tr.querySelector('input[name="variant_mfd[]"]');
    const expInput = tr.querySelector('input[name="variant_exp[]"]');
    
    if (!mfdInput || !expInput || !mfdInput.value) {
        return; // No MFD date entered
    }
    
    // Calculate expiry date
    const mfdDate = new Date(mfdInput.value);
    if (isNaN(mfdDate.getTime())) {
        return; // Invalid date
    }
    
    // Add months to MFD date
    const expDate = new Date(mfdDate);
    expDate.setMonth(expDate.getMonth() + bestBeforeMonths);
    
    // Format as YYYY-MM-DD
    const year = expDate.getFullYear();
    const month = String(expDate.getMonth() + 1).padStart(2, '0');
    const day = String(expDate.getDate()).padStart(2, '0');
    
    expInput.value = `${year}-${month}-${day}`;
    
    console.log('Auto-calculated expiry:', {
        mfd: mfdInput.value,
        bestBefore: bestBeforeMonths,
        exp: expInput.value
    });
}

// Add event listener for best_before_months to recalculate all expiry dates
document.addEventListener('DOMContentLoaded', function() {
    const bestBeforeInput = document.getElementById('best_before_months');
    if (bestBeforeInput) {
        bestBeforeInput.addEventListener('input', function() {
            document.querySelectorAll('#variants_table tbody tr').forEach(tr => {
                autoCalculateExpiry(tr);
            });
        });
    }
    
    // Add event listeners for expiry type radio buttons
    document.querySelectorAll('input[name="expiry_type"]').forEach(radio => {
        radio.addEventListener('change', function() {
            if (this.value === 'auto') {
                // Recalculate all expiry dates when switching to auto mode
                document.querySelectorAll('#variants_table tbody tr').forEach(tr => {
                    autoCalculateExpiry(tr);
                });
            }
        });
    });
});

/* =============================================================
   INITIALIZE FIRST ROW
============================================================= */
addVariantRow();
// Update all rates on page load (in case of prefilled data)
updateRate();

</script>
<script>
const form = document.getElementById('productForm');
let formLocked = false;

form.addEventListener('submit', function(e) {

    if (formLocked) {
        e.preventDefault();
        return false;
    }

    formLocked = true;

    const btn = form.querySelector('button[type="submit"]');
    if (btn) {
        btn.disabled = true;
        btn.textContent = "Saving...";
    }
});
</script>

</body>
</html>
