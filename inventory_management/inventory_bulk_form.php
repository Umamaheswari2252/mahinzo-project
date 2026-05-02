<?php require_once __DIR__ . '/../db.php'; ?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>

<style>

.page-wrapper{
max-width:760px;
margin:40px auto;
padding:0 20px;
}

.card{
background:#fff;
border-radius:12px;
padding:32px;
box-shadow:0 6px 24px rgba(0,0,0,0.08);
border:1px solid #eee;
}

.page-header{
display:flex;
align-items:center;
justify-content:space-between;
margin-bottom:25px;
}

.page-title{
font-size:22px;
font-weight:600;
color:#530862;
}

.location-badge{
background:#f5ecff;
color:#530862;
padding:6px 12px;
border-radius:20px;
font-size:13px;
font-weight:600;
}

.form-group{
margin-bottom:22px;
}

.form-group label{
display:block;
font-weight:600;
margin-bottom:6px;
color:#333;
}

.form-control{
width:100%;
padding:10px 12px;
border:1px solid #ddd;
border-radius:6px;
font-size:14px;
}

.form-control:focus{
outline:none;
border-color:#530862;
}

/* drag upload */

.upload-area{
border:2px dashed #ccc;
border-radius:10px;
padding:30px;
text-align:center;
background:#fafafa;
cursor:pointer;
transition:all .2s;
}

.upload-area:hover{
border-color:#530862;
background:#f9f3ff;
}

.upload-icon{
font-size:32px;
margin-bottom:10px;
color:#530862;
}

.file-name{
margin-top:10px;
font-size:13px;
color:#555;
}

.btn{
display:inline-block;
padding:10px 18px;
border-radius:6px;
font-size:14px;
text-decoration:none;
cursor:pointer;
}

.btn-primary{
background:#530862;
color:white;
border:none;
}

.btn-primary:hover{
background:#6e0f7f;
}

.btn-outline{
border:1px solid #ccc;
background:white;
color:#333;
}

.btn-outline:hover{
background:#f5f5f5;
}

.button-group{
margin-top:24px;
}

</style>

<div class="page-wrapper">

<?php
$locationId = isset($_GET['location_id']) ? (int)$_GET['location_id'] : 0;

if (!$locationId) {
echo '<div style="color:red;padding:20px;">Please select a location first. <a href="location/mahinzo_locations.php">Go to Locations</a></div>';
exit;
}

$stmt = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
$stmt->execute([$locationId]);
$location_name = $stmt->fetchColumn() ?: '';

$stmt = $pdo->prepare("SELECT id, shop_name FROM shops WHERE location_id = ? ORDER BY shop_name");
$stmt->execute([$locationId]);
$shops = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card">

<div class="page-header">
<div class="page-title">Bulk Inventory Upload</div>
<div class="location-badge"><?= htmlspecialchars($location_name) ?></div>
</div>

<form method="post" action="inventory_bulk_preview.php" enctype="multipart/form-data" id="bulkUploadForm">

<input type="hidden" name="location_id" value="<?= $locationId ?>">
<input type="hidden" name="location_name" value="<?= htmlspecialchars($location_name) ?>">

<div class="form-group">

<label>Select Shop *</label>

<select name="shop_id" id="shop_id" class="form-control" required>

<option value="">-- Select Shop --</option>

<?php 
$selectedShopId = isset($_GET['shop_id']) ? (int)$_GET['shop_id'] : 0;

foreach ($shops as $s): ?>

<option value="<?= $s['id'] ?>" <?= $selectedShopId == $s['id'] ? 'selected' : '' ?>>
<?= htmlspecialchars($s['shop_name']) ?>
</option>

<?php endforeach; ?>

</select>

</div>

<div class="form-group">

<label>Upload Excel File *</label>

<div class="upload-area" id="uploadArea">

<div class="upload-icon">📂</div>

<div>Drag & Drop Excel File Here</div>

<div style="font-size:12px;color:#888;">or click to browse (.xlsx / .xls)</div>

<input type="file" name="excel_file" id="excelFile" accept=".xlsx,.xls" required style="display:none">

<div class="file-name" id="fileName"></div>

</div>

</div>

<div class="button-group">

<button type="submit" class="btn btn-primary">
Upload Bulk Inventory
</button>

<a href="inventory_bulk_template.php" class="btn btn-outline" style="margin-left:10px;">
⬇ Download Template
</a>

<a href="add_product.php?location_id=<?= $locationId ?>" class="btn btn-outline" style="margin-left:10px;">
← Back
</a>

</div>

</form>

</div>

</div>

<script>

var uploadArea=document.getElementById("uploadArea");
var fileInput=document.getElementById("excelFile");
var fileName=document.getElementById("fileName");

uploadArea.addEventListener("click",function(){
fileInput.click();
});

fileInput.addEventListener("change",function(){
if(this.files.length>0){
fileName.innerHTML="Selected: "+this.files[0].name;
}
});

uploadArea.addEventListener("dragover",function(e){
e.preventDefault();
uploadArea.style.borderColor="#530862";
});

uploadArea.addEventListener("dragleave",function(){
uploadArea.style.borderColor="#ccc";
});

uploadArea.addEventListener("drop",function(e){
e.preventDefault();

fileInput.files=e.dataTransfer.files;

if(fileInput.files.length>0){
fileName.innerHTML="Selected: "+fileInput.files[0].name;
}
});

document.getElementById('bulkUploadForm').addEventListener('submit',function(e){

var shopSel=document.getElementById('shop_id');

if(!shopSel.value){
alert('Please select the shop before uploading.');
e.preventDefault();
}

});

</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>