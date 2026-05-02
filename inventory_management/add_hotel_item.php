<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';
// Enforce location_id in URL
$locationId = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
if (!$locationId) {
  header('Location: ' . BASE_PATH . 'location/mahinzo_locations.php');
  exit;
}
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Add Hotel / Snacks Item</title>

<style>
body{font-family:'Times New Roman',serif;background:#f6f7ff;margin:0;}
.page{max-width:1450px;margin:20px auto;padding:18px;}
.card{background:#fff;border:1px solid #7a0e6a33;border-radius:10px;padding:16px;}

.title{
 background:linear-gradient(135deg,#7a0e6a,#4f064d);
 color:white;padding:10px 14px;border-radius:8px;
 font-weight:700;font-size:20px;
}

.row{display:flex;flex-wrap:wrap;gap:12px;margin-bottom:8px;}
.col{flex:0 0 220px;}

label{font-weight:700;color:#7a0e6a;font-size:13px;margin-bottom:3px;display:block;}

input,select,textarea{
 width:100%;padding:7px;border-radius:6px;
 border:1px solid #b88ac2;
}

input[readonly],select[disabled]{background:#f3e8ff;border-color:#7a0e6a;}

.tbl{width:100%;border-collapse:collapse;margin-top:8px;font-size:13px;}
.tbl th{background:#7a0e6a;color:white;padding:8px;}
.tbl td{border:1px solid #d9b1d9;padding:6px;}

.btn{padding:8px 10px;border-radius:7px;font-weight:700;cursor:pointer;border:none;}
.primary{background:linear-gradient(135deg,#7a0e6a,#4f064d);color:white;}
.outline{border:2px solid #7a0e6a;background:white;color:#7a0e6a;}
.small{padding:5px 9px;background:#7a0e6a;color:white;border-radius:6px;font-size:12px;}
.danger{background:#b01414;}
</style>
</head>

<body>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="page">

<?php
$locationName = '';
if (isset($_GET['location_id'])) {
  $locationId = (int)$_GET['location_id'];
  $stmt = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
  $stmt->execute([$locationId]);
  $locationName = $stmt->fetchColumn();
}
?>
<div class="title">
<?= $locationName ? htmlspecialchars($locationName) . ' - ' : '' ?>Add Hotel / Snacks Product
</div>

<div class="card">

<form method="post" action="unified_save_product.php<?= isset($_GET['location_id']) ? '?location_id='.(int)$_GET['location_id'] : '' ?>">

<input type="hidden" name="product_id" id="product_id">
<input type="hidden" name="product_master_id" id="product_master_id">
<input type="hidden" name="name" id="product_name_hidden">
<input type="hidden" name="brand" id="brand_hidden">

<!-- store category + sub category names -->
<input type="hidden" name="category_name" id="category_name">
<input type="hidden" name="sub_category_name" id="sub_category_name">

<!-- REQUIRED for hotel/snacks mode -->
<input type="hidden" name="category_mode" id="category_mode">

<!-- ================= SHOP / CATEGORY ================= -->
<div class="row">

<div class="col">
<label>Shop *</label>
<select id="shop_id" name="shop_id" required>
<option value="">-- Select Shop --</option>
<?php
$locationId = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;
if ($locationId) {
  $stmt = $pdo->prepare("SELECT id, shop_name FROM shops WHERE location_id = ? ORDER BY shop_name");
  $stmt->execute([$locationId]);
  $shops = $stmt->fetchAll(PDO::FETCH_ASSOC);
  if (empty($shops)) {
    echo '<option value="">No shops available for this location</option>';
  } else {
    foreach($shops as $s) {
      echo '<option value="'.htmlspecialchars($s['id']).'">'.htmlspecialchars($s['shop_name']).'</option>';
    }
  }
}
?>
</select>
</div>

<div class="col">
<label>Category *</label>
<select id="category_id" name="category_id" required>
<option>-- Select Shop First --</option>
</select>
</div>

<div class="col">
<label>Sub Category *</label>
<select id="sub_category_id" name="sub_category_id" required>
<option>-- Select Category First --</option>
</select>
</div>

</div>

<!-- ================= PRODUCT MASTER SEARCH ================= -->
<div class="row">

<div class="col" style="position:relative;">
<label>Product *</label>
<input type="text" id="product_name" autocomplete="off" required>

<div id="suggestions"
 style="position:absolute;top:100%;left:0;right:0;background:white;
border:1px solid #ccc;border-radius:6px;display:none;z-index:99;"></div>
</div>

<div class="col">
<label>Image URL</label>
<input id="image_path" name="image_path">
</div>

</div>

<!-- ================= MASTER BIND DEFAULTS ================= -->
<h3 style="color:#4f064d;">Hotel Master Defaults</h3>

<div class="row">
<div class="col"><label>Food Type</label><input name="food_type" id="food_type" readonly></div>
<div class="col"><label>Prep Time</label><input name="prep_time" id="prep_time" readonly></div>
<div class="col"><label>Meal Type</label><input name="meal_type" id="meal_type" readonly></div>
<div class="col"><label>Spice Level</label><input name="spice_level" id="spice_level" readonly></div>
</div>

<div class="row">
<div class="col"><label>Cuisine</label><input name="cuisine" id="cuisine" readonly></div>
<div class="col"><label>Plate Type</label><input name="plate_type" id="plate_type" readonly></div>
<div class="col"><label>Serving Count</label><input name="serving_count" id="serving_count" readonly></div>
</div>

<label>Kitchen Notes</label>
<textarea name="kitchen_notes" id="kitchen_notes" readonly></textarea>

<!-- ================= VARIANTS ================= -->
<h3 style="color:#7a0e6a;margin-top:16px;">Plate Variants</h3>

<table class="tbl" id="variants_tbl">
<thead><tr>
<th>Variant</th>
<th>MRP</th>
<th>Purchase</th>
<th>Expense %</th>
<th>Expense Amt</th>
<th>Margin %</th>
<th>Margin Amt</th>
<th>Selling</th>
<th>GST %</th>
<th>GST Amt</th>
<th>Final Selling</th>
<th>Offer</th>
<th>Offer %</th>
<th>Qty</th>
<th>Barcode</th>
<th></th>
</tr></thead>
<tbody></tbody>
</table>

<button type="button" class="small" onclick="addVariant()">+ Add Variant</button>

<!-- ================= ADDONS ================= -->
<h3 style="color:#7a0e6a;margin-top:16px;">Add-ons</h3>

<table class="tbl" id="addons_tbl">
<thead><tr>
<th>Add-on</th><th>Price</th><th></th>
</tr></thead>
<tbody></tbody>
</table>

<button type="button" class="small" onclick="addAddon()">+ Add Add-on</button>

<div style="text-align:right;margin-top:12px;">
<a href="hotel_inventory.php<?= $locationId ? '?location_id=' . (int)$locationId : '' ?>" class="btn outline">Cancel</a>
<button class="btn primary">Save Hotel Item</button>
</div>

</form>
</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>

<script>
// 🔧 Default values (will be replaced when category is selected)
let currentCategoryExpense = 0;
let currentCategoryMargin  = 0;
let lastFetchedGst = '';

// Fetch margin/expense/gst when category changes
category_id.addEventListener("change", ()=>{
  const opt = category_id.options[category_id.selectedIndex];
  if (!opt) return;
  const cname = opt.text.trim();
  category_name.value = cname;
  
  console.log('📊 Category changed to:', cname);
  
  // Fetch margin/expenses for this category
  const catId = opt.value;
  if (catId) {
    fetch('ajax_get_category_margin_expense.php?category_id='+catId)
    .then(r=>r.json())
    .then(data=>{
      console.log('📊 Category defaults fetched:', data);
      
      currentCategoryExpense = parseFloat(data.expenses_percent) || 0;
      currentCategoryMargin  = parseFloat(data.margin_percent) || 0;
      lastFetchedGst = parseFloat(data.gst_percent) || '';
      
      console.log('✅ Updated - Expense:', currentCategoryExpense, '% | Margin:', currentCategoryMargin, '% | GST:', lastFetchedGst, '%');
      
      // Apply to existing rows
      document.querySelectorAll('#variants_tbl tbody tr').forEach(tr => {
        const margin = tr.querySelector('input[name="margin_percent[]"]');
        const expense = tr.querySelector('input[name="expense_percent[]"]');
        const gst = tr.querySelector('input[name="gst[]"]');
        if (margin) margin.value = currentCategoryMargin;
        if (expense) expense.value = currentCategoryExpense;
        if (gst && lastFetchedGst) gst.value = lastFetchedGst;
        if (margin) margin.dispatchEvent(new Event('input',{bubbles:true}));
        if (expense) expense.dispatchEvent(new Event('input',{bubbles:true}));
      });
    })
    .catch(err => console.error('❌ Error fetching category defaults:', err));
  }
});
/* ---------- SHOP → CATEGORY ---------- */
shop_id.onchange = ()=>{
 fetch("ajax_get_categories.php?shop_id="+shop_id.value)
 .then(r=>r.text())
 .then(html=>{
   category_id.innerHTML = html;
   sub_category_id.innerHTML = "<option>-- Select Category First --</option>";
   category_name.value = "";
   sub_category_name.value = "";
   category_mode.value = "";
 });
};

/* ---------- MODE MAP ---------- */
const MODE_MAP = {
 "hotel":"hotel","meals":"hotel","tiffin":"hotel",
 "biryani":"hotel","parotta":"hotel","curry":"hotel",
 "snacks":"snacks","fried items":"snacks","quick bites":"snacks",
 "hot snacks":"snacks","tiffin snacks":"snacks"
};

function detectCategoryMode(name){
 const text = name.toLowerCase();
 let mode = "hotel";
 for(const key in MODE_MAP){
   if(text.includes(key)){ mode = MODE_MAP[key]; break; }
 }
 document.getElementById("category_mode").value = mode;
}

/* ---------- CATEGORY → SUB CATEGORY ---------- */
category_id.onchange = ()=>{

 const opt = category_id.options[category_id.selectedIndex];
 if(!opt) return;

 const cname = opt.text.trim();
 category_name.value = cname;

 detectCategoryMode(cname);

 const sid = shop_id.value;
 sub_category_id.innerHTML = "<option>Loading...</option>";

 fetch(
   "ajax_get_subcategories.php?shop_id="+sid+
   "&main="+encodeURIComponent(cname)
 )
 .then(r=>r.text())
 .then(html=>{
   sub_category_id.innerHTML = html;

   if(sub_category_id.options.length > 1){
      sub_category_id.selectedIndex = 1;
      sub_category_name.value =
         sub_category_id.options[1].text.trim();
   }
 });
};

/* ---------- SUB CATEGORY SELECT ---------- */
sub_category_id.onchange = ()=>{
 const o = sub_category_id.options[sub_category_id.selectedIndex];
 sub_category_name.value = o?.text.trim() || "";
 detectCategoryMode(sub_category_name.value);
};

/* ---------- PRODUCT MASTER SEARCH ---------- */
product_name.addEventListener("input",()=>{
 let q = product_name.value.trim();
 if(!q){ suggestions.style.display="none"; return; }

 // 🌟 Pass shop_id to get customized product names
 const sid = shop_id.value || 0;
 fetch("ajax_search_product_master.php?q="+encodeURIComponent(q)+"&shop_id="+sid)
 .then(r=>r.text())
 .then(html=>{
   suggestions.innerHTML = html;
   suggestions.style.display = html.trim() ? "block" : "none";
 });
});

/* ---------- SELECT PRODUCT FROM MASTER ---------- */
suggestions.addEventListener("click",e=>{
 let item = e.target.closest(".ps-item");
 if(!item) return;

 product_name.value = item.dataset.name;
 product_id.value   = item.dataset.id;

 product_name.setAttribute("readonly","readonly");
 suggestions.style.display="none";

 loadDefaults(item.dataset.id);
});

/* ---------- LOAD MASTER DEFAULT VALUES ---------- */
function loadDefaults(id){
 // 🌟 Pass shop_id to get customized product details
 const sid = shop_id.value || 0;
 fetch("ajax_get_product_master.php?id="+id+"&shop_id="+sid)
 .then(r=>r.json())
 .then(d=>{
   if (!d || !d.id) return;
   
   console.log('🔍 Product Master Data:', d);
   
   // ✅ Set product master ID (CRITICAL for saving)
   document.getElementById('product_master_id').value = d.id;
   
   // ✅ Set product name and brand (for display in inventory)
   document.getElementById('product_name_hidden').value = d.display_name || '';
   document.getElementById('brand_hidden').value = d.brand || '';
   
   // Set image
   image_path.value = d.image_path ?? '';
   
   // Hotel-specific fields
   food_type.value      = d.hotel_food_type ?? '';
   prep_time.value      = d.hotel_prep_time ?? '';
   meal_type.value      = d.hotel_meal_type ?? '';
   spice_level.value    = d.hotel_spice_level ?? '';
   cuisine.value        = d.hotel_cuisine ?? '';
   plate_type.value     = d.hotel_plate_type ?? '';
   serving_count.value  = d.hotel_serving_count ?? '';
   kitchen_notes.value  = d.hotel_kitchen_notes ?? '';
   
   // ✅ Auto-detect category and subcategory
   if (d.category_name || d.main_category_name) {
     const mainCat = d.category_name || d.main_category_name;
     const subCat = d.sub_category_name || d.subcategory_name;
     
     document.getElementById('category_name').value = mainCat;
     if (subCat) {
       document.getElementById('sub_category_name').value = subCat;
     }
     
     console.log('✅ Auto-detected - Category:', mainCat, '| Subcategory:', subCat);
   }
   
   // ✅ Auto-fetch GST from product master (FIXED: gst_percent not gst_percentage)
   const gstValue = d.gst_percentage || d.gst_percent;
   console.log('🔍 GST Value from Product Master:', gstValue);
   
   if (gstValue) {
     lastFetchedGst = parseFloat(gstValue);
     console.log('✅ GST Set:', lastFetchedGst);
     
     // Apply to existing variant rows
     document.querySelectorAll('#variants_tbl tbody tr').forEach(tr => {
       const gst = tr.querySelector('input[name="gst[]"]');
       if (gst) {
         gst.value = lastFetchedGst;
         console.log('✅ Applied GST to existing row:', lastFetchedGst);
         // Trigger recalculation
         gst.dispatchEvent(new Event('input', { bubbles: true }));
       }
     });
   } else {
     console.warn('⚠️ No GST found in product master data');
   }
 });
}

/* ---------- VARIANTS ---------- */
function addVariant(){
 console.log('➕ Adding variant with GST:', lastFetchedGst);
 
 let tr=document.createElement("tr");
 tr.innerHTML=`
 <td><input type="text" class="variant-input" name="variant_name[]" placeholder="e.g 250g" required></td>
 <td><input type="number" step="0.01" name="mrp[]" required></td>
 <td><input type="number" step="0.01" name="purchase_price[]" required></td>
 <td><input type="number" step="0.01" name="expense_percent[]" value="${currentCategoryExpense}" required></td>
 <td><input type="number" step="0.01" name="expense_amt[]" class="expense-amt-field" readonly></td>
 <td><input type="number" step="0.01" name="margin_percent[]" value="${currentCategoryMargin}" required></td>
 <td><input type="number" step="0.01" name="margin_amt[]" class="margin-amt-field" readonly></td>
 <td><input type="number" step="0.01" name="selling_price[]" readonly></td>
 <td><input type="number" step="0.01" name="gst[]" class="gst-field" value="${lastFetchedGst}"></td>
 <td><input type="number" step="0.01" name="gst_amt[]" class="gst-amt-field" readonly></td>
 <td><input type="number" step="0.01" name="final_selling_price[]" class="final-selling-price-field" readonly></td>
 <td><input type="number" step="0.01" name="offer_price[]" readonly></td>
 <td><input type="number" step="0.01" name="offer_percent[]" readonly></td>
 <td><input type="number" step="0.001" name="quantity[]"></td>
 <td class="col-barcode">
   <input type="text" class="barcode-input" name="barcode[]" readonly>
   <img class="barcode-preview" style="height:28px;vertical-align:middle;">
   <input type="checkbox" class="auto_cb" checked title="Auto-generate barcode">
 </td>
 <td style="text-align:center;">
   <button type="button" class="small danger" onclick="this.closest('tr').remove()">X</button>
 </td>
 `;
 variants_tbl.querySelector("tbody").appendChild(tr);

 // Barcode logic
 const auto = tr.querySelector(".auto_cb");
 const barcode = tr.querySelector(".barcode-input");
 const preview = tr.querySelector(".barcode-preview");
 auto.addEventListener("change",()=>{
     if (auto.checked){
         barcode.setAttribute("readonly","readonly");
         const cat = document.getElementById("category_name").value;
         const prefix = cat ? (cat.substring(0,3).toUpperCase()) : "CAT";
         const code = prefix+Math.floor(Math.random()*900+100);
         barcode.value = code;
         preview.src="barcode_image.php?code="+code;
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

 // ✅ CALCULATION LOGIC (Same as add_product.php)
 const price = tr.querySelector('input[name="purchase_price[]"]');
 const expense = tr.querySelector('input[name="expense_percent[]"]');
 const margin = tr.querySelector('input[name="margin_percent[]"]');
 const mrp = tr.querySelector('input[name="mrp[]"]');
 const selling = tr.querySelector('input[name="selling_price[]"]');
 const offer = tr.querySelector('input[name="offer_price[]"]');
 const offerPercent = tr.querySelector('input[name="offer_percent[]"]');
 const expenseAmt = tr.querySelector('input[name="expense_amt[]"]');
 const marginAmt = tr.querySelector('input[name="margin_amt[]"]');
 const gst = tr.querySelector('input[name="gst[]"]');
 const gstAmt = tr.querySelector('input[name="gst_amt[]"]');
 const finalSelling = tr.querySelector('input[name="final_selling_price[]"]');

 function compute(){
   const p = parseFloat(price.value) || 0;
   const e = parseFloat(expense.value) || 0;
   const m = parseFloat(margin.value) || 0;
   const g = parseFloat(gst.value) || 0;
   
   // 1. Expense Amount = Purchase * Expense% / 100
   const expAmt = p * e / 100;
   expenseAmt.value = expAmt.toFixed(2);
   
   // 2. Margin Amount = Purchase * Margin% / 100
   const marAmt = p * m / 100;
   marginAmt.value = marAmt.toFixed(2);
   
   // 3. Selling Price = Purchase + Expense Amount + Margin Amount
   const sell = p + expAmt + marAmt;
   selling.value = sell ? sell.toFixed(2) : '';
   
   // 4. GST Amount = Selling * GST% / 100
   const gstAmount = sell * g / 100;
   gstAmt.value = gstAmount ? gstAmount.toFixed(2) : '';
   
   // 5. Final Selling Price = Purchase + Expense Amount + Margin Amount + GST Amount
   const finalSellingValue = p + expAmt + marAmt + gstAmount;
   finalSelling.value = finalSellingValue.toFixed(2);
   
   // 6. Offer Price = MRP - Final Selling Price
   const mrpValue = parseFloat(mrp.value) || 0;
   if (mrpValue > 0 && finalSellingValue > 0) {
     const offerValue = mrpValue - finalSellingValue;
     offer.value = offerValue > 0 ? offerValue.toFixed(2) : '0.00';
     
     // 7. Offer Percent = (Offer / MRP) * 100
     if (offerValue > 0) {
       offerPercent.value = ((offerValue / mrpValue) * 100).toFixed(2);
     } else {
       offerPercent.value = '0.00';
     }
   } else {
     offer.value = '';
     offerPercent.value = '';
   }
 }
 
 // Attach listeners
 [price, expense, margin, gst, mrp].forEach(inp => inp.addEventListener('input', compute));
 compute();
}

/* ---------- ADDONS ---------- */
function addAddon(){
 let tr=document.createElement("tr");
 tr.innerHTML=`
 <td><input name="addon_name[]" required></td>
 <td><input name="addon_price[]" type="number" step="0.01" required></td>
 <td><button type="button" class="small danger" onclick="this.closest('tr').remove()">X</button></td>
 `;
 addons_tbl.querySelector("tbody").appendChild(tr);
}
</script>
<script>
// Update all navigation links to include location_id
document.addEventListener('DOMContentLoaded', function() {
  var locationId = <?= $locationId ?>;
  document.querySelectorAll('a').forEach(function(link) {
    var href = link.getAttribute('href');
    if (!href || href.startsWith('javascript:') || href.startsWith('#') || href.startsWith('mailto:')) return;
    if (href.indexOf('location_id=') !== -1) return;
    if (href.match(/^(http|https|\/)\/) && !href.includes('mahinzo/')) return;
    if (href.endsWith('.php')) {
      link.setAttribute('href', href + (href.indexOf('?') === -1 ? '?' : '&') + 'location_id=' + locationId);
    }
  });
});
</script>
</html>
