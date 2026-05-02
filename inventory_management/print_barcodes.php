<?php
require_once __DIR__ . '/../includes/header.php';

require_once __DIR__ . '/../db.php';


// Get location/shop context
$locationId = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
$shopId = isset($_GET['shop_id']) ? (int)$_GET['shop_id'] : 0;

// Fetch locations
$locations = $pdo->query("SELECT location_id, location_name FROM locations ORDER BY location_name")->fetchAll(PDO::FETCH_ASSOC);

// Fetch shops for selected location
$shops = [];
if ($locationId) {
    $stmt = $pdo->prepare("SELECT id, shop_name FROM shops WHERE location_id = ? ORDER BY shop_name");
    $stmt->execute([$locationId]);
    $shops = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function shop_table_slug($str) {
    return preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($str))));
}

$shop_name = '';
$location_name = '';
if ($shopId) {
    $stmt = $pdo->prepare("SELECT shop_name, location_id FROM shops WHERE id = ?");
    $stmt->execute([$shopId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $shop_name = $row['shop_name'];
        $ls = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ?");
        $ls->execute([$row['location_id']]);
        $location_name = $ls->fetchColumn() ?: '';
    }
}
$shop_slug = shop_table_slug($shop_name);
$location_slug = shop_table_slug($location_name);
$prefix = trim(($location_slug ? $location_slug . '_' : '') . $shop_slug, '_');

// Auto-detect tables based on category - No manual mapping!
$category = strtolower(trim($_GET['category'] ?? ''));
$productsTable = '';
$variantsTable = '';

if ($category && $prefix) {
    $category_slug = shop_table_slug($category);
    $productsTable = $prefix . '_' . $category_slug . '_products';
    $variantsTable = $prefix . '_' . $category_slug . '_variants';
    
    // Add 's_' prefix if table doesn't start with letter
    if (!preg_match('/^[a-z]/', $productsTable)) $productsTable = 's_' . $productsTable;
    if (!preg_match('/^[a-z]/', $variantsTable)) $variantsTable = 's_' . $variantsTable;
}

// Get available categories for selected shop
$shopCategories = [];
if ($shopId) {
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT shop_type 
            FROM categories 
            WHERE shop_id = ? AND status = 1 
            ORDER BY shop_type
        ");
        $stmt->execute([$shopId]);
        $results = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($results as $cat) {
            $cleaned = strtolower(trim($cat));
            $urlSafe = str_replace([' ', ',', '&', '--'], ['_', '', '', '_'], $cleaned);
            $urlSafe = preg_replace('/_+/', '_', $urlSafe);
            $urlSafe = trim($urlSafe, '_');
            $shopCategories[] = $urlSafe;
        }
    } catch (Exception $e) {
        // Fallback to empty
    }
}

// Render location/shop dropdowns at the top

// Always show location/shop/category selection at the top
echo '<div id="locationShopBar" style="margin:16px 0;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">';
echo '<form method="get" id="contextForm" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">';

echo '<select name="location_id" id="locationSelect" onchange="this.form.submit()" style="padding:8px;border-radius:5px;">';
echo '<option value="">-- Select Location --</option>';
foreach ($locations as $loc) {
    $sel = $locationId == $loc['location_id'] ? 'selected' : '';
    echo "<option value=\"{$loc['location_id']}\" $sel>" . htmlspecialchars($loc['location_name']) . "</option>";
}
echo '</select>';

echo '<select name="shop_id" id="shopSelect" onchange="this.form.submit()" style="padding:8px;border-radius:5px;">';
echo '<option value="">-- Select Shop --</option>';
foreach ($shops as $s) {
    $sel = $shopId == $s['id'] ? 'selected' : '';
    echo "<option value=\"{$s['id']}\" $sel>" . htmlspecialchars($s['shop_name']) . "</option>";
}
echo '</select>';

// Category dropdown
if (!empty($shopCategories)) {
    echo '<select name="category" id="categorySelect" onchange="this.form.submit()" style="padding:8px;border-radius:5px;">';
    echo '<option value="">-- Select Category --</option>';
    foreach ($shopCategories as $cat) {
        $sel = $category === $cat ? 'selected' : '';
        $display = ucfirst(str_replace('_', ' ', $cat));
        echo "<option value=\"{$cat}\" $sel>{$display}</option>";
    }
    echo '</select>';
}

echo '<button type="submit" style="padding:8px 16px;border-radius:5px;background:#530862;color:#fff;border:none;cursor:pointer;">Go</button>';
echo '</form>';
echo '</div>';

// ---------------------------------------------
// READ DATE FILTER FROM URL
// ---------------------------------------------
$start = $_GET['start'] ?? '';
$end   = $_GET['end'] ?? '';

// ---------------------------------------------
// SQL WITH DATE FILTER
// ---------------------------------------------



if (!$variantsTable || !$productsTable || !$shopId || !$locationId || !$category) {
    echo '<div style="color:red;font-weight:bold;margin:20px 0;padding:15px;background:#fff3cd;border:2px solid #ffc107;border-radius:8px;">';
    echo '⚠️ Please select location, shop, and category from the dropdowns above to view barcodes.';
    echo '</div>';
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$sql = "
    SELECT v.*, p.name AS product_name, p.category_name
    FROM `$variantsTable` v
    JOIN `$productsTable` p ON p.id = v.product_id
    WHERE v.barcode IS NOT NULL AND v.barcode != ''
";

$params = [];

if ($start !== '') {
    $sql .= " AND DATE(v.created_at) >= :start";
    $params[':start'] = $start;
}

if ($end !== '') {
    $sql .= " AND DATE(v.created_at) <= :end";
    $params[':end'] = $end;
}

$sql .= " ORDER BY v.id DESC";


$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$variants = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<style>

/* Global */
body{
font-family:Arial, sans-serif;
}

/* CARD */
.card{
background:#ffffff;
padding:20px;
border-radius:10px;
border-top:5px solid #530862;
box-shadow:0 3px 10px rgba(0,0,0,0.15);
margin-bottom:20px;
}

/* LABEL GRID */
.labels{
display:flex;
flex-wrap:wrap;
gap:6px;
}

/* LABEL */
.label{

width:1.9in;
height:0.9in;

border:1px solid #530862;
border-radius:4px;
background:#fff;

padding:4px;
box-sizing:border-box;

display:flex;
flex-direction:column;
justify-content:space-between;

overflow:hidden;
position:relative;

}

/* TOP SECTION */

.label-top{

display:flex;
align-items:flex-start;
gap:6px;

}

/* LOGO */

.label-logo{

width:36px;
height:36px;
object-fit:contain;
flex-shrink:0;

}

/* TEXT AREA */

.text-wrap{

flex:1;
overflow:hidden;

display:flex;
flex-direction:column;
justify-content:center;

}

/* PRODUCT NAME */

.label-title{

font-size:10px;
font-weight:600;
color:#530862;

display:-webkit-box;
-webkit-line-clamp:2;
-webkit-box-orient:vertical;

overflow:hidden;
line-height:1.1;

}

/* PRICE */

.label-price{

font-size:10px;
font-weight:800;
color:#000;
margin-top:2px;

}

/* BARCODE */

.barcode-img{

width:100%;
height:32px;

object-fit:contain;

filter:grayscale(100%) contrast(200%);

-webkit-print-color-adjust:exact;
print-color-adjust:exact;

}

/* BARCODE NUMBER */

.label-code{

font-size:8px;
font-weight:bold;

text-align:center;

margin-top:-2px;

}

/* PRINT */

@media print{

.no-print,
header,
nav,
.sidebar,
.topbar,
.menu{

display:none !important;

}

#locationShopBar{

display:flex !important;

}

body{

margin:0;
padding:0;

}

.labels{

gap:4px;

}

.label{

page-break-inside:avoid;

}

}

</style>
<div class="card">

<h2>Print Barcodes</h2>

<!-- TOP TOOLBAR -->
<div class="no-print"
style="margin:15px 0; display:flex; flex-wrap:wrap; gap:10px; align-items:center;">

<input type="text" id="searchInput" placeholder="Search..."
style="padding:8px; width:220px; border:1px solid #ccc; border-radius:5px;">

<button id="clearBtn" class="btn" style="padding:6px 12px;">Clear</button>

<label style="font-weight:bold;">Date:</label>

<input type="date" id="startDate"
value="<?= htmlspecialchars($start) ?>"
style="padding:6px;border:1px solid #ccc;border-radius:5px;">

<input type="date" id="endDate"
value="<?= htmlspecialchars($end) ?>"
style="padding:6px;border:1px solid #ccc;border-radius:5px;">

<button onclick="applyDateFilter()" class="btn" style="padding:6px 12px;">Apply</button>

<button onclick="quickFilter('today')" class="btn btn-outline" style="padding:6px 12px;">Today</button>
<button onclick="quickFilter('yesterday')" class="btn btn-outline" style="padding:6px 12px;">Yesterday</button>

<label style="margin-left:10px;">Copies:</label>

<input type="number" id="copyCount"
value="1" min="1"
style="width:70px;padding:6px;border-radius:5px;border:1px solid #ccc;">

<button type="button"
onclick="printSelected()"
class="btn"
style="padding:6px 12px;">Print Selected</button>

<button type="button"
onclick="window.print()"
class="btn btn-outline"
style="padding:6px 12px;">Print All</button>

<a href="dashboard.php<?php
$params = [];
if ($locationId) $params[]='location_id='.urlencode($locationId);
if ($shopId) $params[]='shop_id='.urlencode($shopId);
if (!empty($_GET['category'])) $params[]='category='.urlencode($_GET['category']);
echo $params ? '?' . implode('&',$params) : '';
?>"
class="btn"
style="padding:6px 12px;">Back</a>

</div>

<!-- LABEL GRID -->

<div class="labels">

<?php foreach ($variants as $v): ?>

<div class="label">

<input type="checkbox"
class="no-print select-label"
value="<?= $v['id'] ?>"
style="position:absolute;top:2px;right:2px;">

<!-- TOP AREA -->
<div class="label-top">

<img src="mahinzo%20logo%20png.png"
class="label-logo"
alt="Mahinzo Logo">

<div class="text-wrap">

<div class="label-title">
<?= htmlspecialchars($v['product_name']) ?>
</div>

<div class="label-price">
₹<?= number_format((float)$v['final_selling_price'],0) ?>
</div>

</div>
</div>

<!-- BARCODE -->

<?php if (!empty($v['barcode'])): ?>

<img src="barcode_image.php?code=<?= urlencode($v['barcode']) ?>"
class="barcode-img">

<div class="label-code">
<?= htmlspecialchars($v['barcode']) ?>
</div>

<?php else: ?>

<div style="color:red;font-size:10px;margin-top:6px;">
No Barcode
</div>

<?php endif; ?>

</div>

<?php endforeach; ?>

</div>

</div>
<script>
// LIVE SEARCH
document.getElementById("searchInput").addEventListener("keyup", function () {
    let filter = this.value.toLowerCase();
    document.querySelectorAll(".label").forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(filter)
                            ? "block" : "none";
    });
});

// CLEAR SEARCH
document.getElementById("clearBtn").addEventListener("click", function () {
    document.getElementById("searchInput").value = "";
    document.querySelectorAll(".label").forEach(row => row.style.display = "block");
});

// PRINT SELECTED
function printSelected() {
    let count = parseInt(document.getElementById("copyCount").value);
    if (count < 1) count = 1;

    let selected = document.querySelectorAll(".select-label:checked");
    if (selected.length === 0) {
        alert("Please select at least one label.");
        return;
    }

    document.querySelectorAll(".label").forEach(l => l.style.display = "none");

    selected.forEach(chk => {
        let lbl = chk.parentElement;

        for (let i = 0; i < count; i++) {
            let copy = lbl.cloneNode(true);
            copy.querySelector(".select-label").remove();
            copy.classList.remove("no-print");
            copy.style.display = "block";
            document.body.appendChild(copy);
        }
    });

    window.print();
    location.reload();
}

// DATE FILTER
function applyDateFilter() {
    let start = document.getElementById("startDate").value;
    let end   = document.getElementById("endDate").value;

    // Preserve location, shop, category
    let params = [];
    let loc = document.getElementById('locationSelect').value;
    let shop = document.getElementById('shopSelect').value;
    let catSelect = document.getElementById('categorySelect');
    let cat = catSelect ? catSelect.value : '';
    
    if (loc) params.push('location_id=' + encodeURIComponent(loc));
    if (shop) params.push('shop_id=' + encodeURIComponent(shop));
    if (cat) params.push('category=' + encodeURIComponent(cat));
    if (start) params.push('start=' + encodeURIComponent(start));
    if (end) params.push('end=' + encodeURIComponent(end));

    window.location.href = 'print_barcodes.php?' + params.join('&');
}

// TODAY / YESTERDAY FILTER
function quickFilter(type) {
    let today = new Date();
    let yyyy = today.getFullYear();
    let mm   = String(today.getMonth() + 1).padStart(2, '0');
    let dd   = String(today.getDate()).padStart(2, '0');

    let dateToday = `${yyyy}-${mm}-${dd}`;

    // Yesterday
    let yesterday = new Date(today);
    yesterday.setDate(yesterday.getDate() - 1);
    let yyyyY = yesterday.getFullYear();
    let mmY = String(yesterday.getMonth() + 1).padStart(2, '0');
    let ddY = String(yesterday.getDate()).padStart(2,'0');
    let dateYesterday = `${yyyyY}-${mmY}-${ddY}`;

    // Preserve location, shop, category
    let params = [];
    let loc = document.getElementById('locationSelect').value;
    let shop = document.getElementById('shopSelect').value;
    let catSelect = document.getElementById('categorySelect');
    let cat = catSelect ? catSelect.value : '';
    
    if (loc) params.push('location_id=' + encodeURIComponent(loc));
    if (shop) params.push('shop_id=' + encodeURIComponent(shop));
    if (cat) params.push('category=' + encodeURIComponent(cat));

    if (type === "today") {
        params.push('start=' + dateToday);
        params.push('end=' + dateToday);
    }
    if (type === "yesterday") {
        params.push('start=' + dateYesterday);
        params.push('end=' + dateYesterday);
    }
    window.location.href = 'print_barcodes.php?' + params.join('&');
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>