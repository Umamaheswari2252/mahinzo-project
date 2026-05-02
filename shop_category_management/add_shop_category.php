<?php
require_once __DIR__ . '/../db.php';

$success = $error = "";

/* =============================
   DELETE CATEGORY - Must be before header.php to allow redirects
============================= */
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    
    // Get category name to generate table names
    $cat = $pdo->prepare("SELECT category_name FROM shop_categories WHERE id = ?");
    $cat->execute([$id]);
    $categoryRow = $cat->fetch(PDO::FETCH_ASSOC);
    
    if ($categoryRow) {
        // Generate table-safe slug from category name
        $categorySlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($categoryRow['category_name']))));
        
        $productsTable = $categorySlug . '_products';
        $variantsTable = $categorySlug . '_variants';
        $addonsTable = $categorySlug . '_addons';
        
        try {
            // Drop base tables if they exist
            $pdo->exec("DROP TABLE IF EXISTS `$variantsTable`");
            $pdo->exec("DROP TABLE IF EXISTS `$productsTable`");
            $pdo->exec("DROP TABLE IF EXISTS `$addonsTable`");
        } catch (Exception $e) {
            // Silent fail - tables might not exist
        }
    }
    
    // Delete category from database
    $pdo->prepare("DELETE FROM shop_categories WHERE id = ?")->execute([$id]);
    header("Location: add_shop_category.php?msg=deleted");
    exit;
}

/* =============================
   TOGGLE STATUS - Quick Active/Inactive Toggle
============================= */
if (isset($_GET['toggle_status'])) {
    $id = (int)$_GET['toggle_status'];
    
    // Get current status
    $stmt = $pdo->prepare("SELECT status FROM shop_categories WHERE id = ?");
    $stmt->execute([$id]);
    $currentStatus = $stmt->fetchColumn();
    
    // Toggle status
    $newStatus = ($currentStatus === 'active') ? 'inactive' : 'active';
    
    $pdo->prepare("UPDATE shop_categories SET status = ? WHERE id = ?")->execute([$newStatus, $id]);
    
    header("Location: add_shop_category.php?msg=status_updated");
    exit;
}

/* =============================
   ADD CATEGORY (POST)
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {

    $cname = trim($_POST['category_name'] ?? '');
    $margin = isset($_POST['margin_percent']) ? (float)$_POST['margin_percent'] : 0;
    $expenses = isset($_POST['expenses_percent']) ? (float)$_POST['expenses_percent'] : 0;
    $status = isset($_POST['status']) ? $_POST['status'] : 'active';
    $displayOrder = isset($_POST['display_order']) ? (int)$_POST['display_order'] : 0;

    if ($cname === '') {
        $error = "Category name is required.";
    } else {

        $stmt = $pdo->prepare("SELECT id FROM shop_categories WHERE category_name = ?");
        $stmt->execute([$cname]);
        $exists = $stmt->fetch();

        if ($exists) {
            $error = "Category already exists.";
        } else {
            // IMAGE UPLOAD (NEW)
            $imagePath = null;
            if (!empty($_FILES['category_image']['name'])) {
                $dir = __DIR__ . "/../location/uploads/shop_categories/";
                if (!is_dir($dir)) {
                    mkdir($dir, 0777, true);
                }
                $ext = pathinfo($_FILES['category_image']['name'], PATHINFO_EXTENSION);
                $file = uniqid("cat_") . "." . $ext;
                $imagePath = "location/uploads/shop_categories/" . $file;
                move_uploaded_file($_FILES['category_image']['tmp_name'], $dir . $file);
            }
            
            // Insert category with status and display_order
            $pdo->prepare("
                INSERT INTO shop_categories (category_name, image_path, margin_percent, expenses_percent, status, display_order)
                VALUES (?, ?, ?, ?, ?, ?)
            ")->execute([$cname, $imagePath, $margin, $expenses, $status, $displayOrder]);
            
            /* =============================
               AUTO-CREATE BASE TABLES
            ============================= */
            // Create table-safe slug from category name
            $categorySlug = preg_replace('/[^a-z0-9_]/', '_', strtolower(preg_replace('/\s+/', '_', trim($cname))));
            
            $productsTable = $categorySlug . '_products';
            $variantsTable = $categorySlug . '_variants';
            $addonsTable = $categorySlug . '_addons';
            
            try {
                // Create products base table
                $pdo->exec("CREATE TABLE IF NOT EXISTS `$productsTable` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `shop_id` INT(11) NOT NULL,
                    `shop_name` VARCHAR(255) DEFAULT NULL,
                    `name` VARCHAR(200) NOT NULL,
                    `brand` VARCHAR(150) DEFAULT NULL,
                    `product_type` VARCHAR(20) NOT NULL DEFAULT 'normal',
                    `unit_type` VARCHAR(20) NOT NULL DEFAULT 'piece',
                    `whole_weight` DECIMAL(12,3) NOT NULL DEFAULT 0,
                    `whole_weight_unit` VARCHAR(10) NOT NULL DEFAULT '',
                    `whole_weight_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
                    `expiry_type` ENUM('auto','manual') NOT NULL DEFAULT 'manual',
                    `best_before_months` INT(11) DEFAULT NULL,
                    `total_packed_weight` DECIMAL(12,3) DEFAULT 0.000,
                    `remaining_weight` DECIMAL(12,3) DEFAULT 0.000,
                    `has_existing_barcode` TINYINT(1) DEFAULT 0,
                    `category_name` VARCHAR(255) DEFAULT NULL,
                    `sub_category_name` VARCHAR(255) DEFAULT NULL,
                    `product_master_id` INT(11) DEFAULT NULL,
                    `is_featured` TINYINT(1) DEFAULT 0,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
                
                // Create variants base table
                $pdo->exec("CREATE TABLE IF NOT EXISTS `$variantsTable` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    `product_id` INT(11) NOT NULL,
                    `variant_weight` DECIMAL(12,3) NOT NULL DEFAULT 0,
                    `variant_name` VARCHAR(100) DEFAULT NULL,
                    `purchase_price` DECIMAL(12,2) DEFAULT 0.00,
                    `selling_price` DECIMAL(12,2) DEFAULT 0.00,
                    `mrp` DECIMAL(10,2) DEFAULT 0.00,
                    `quantity` DECIMAL(12,3) DEFAULT 0.000,
                    `original_quantity` DECIMAL(12,3) DEFAULT 0.000,
                    `barcode` VARCHAR(120) NOT NULL DEFAULT '',
                    `batch_no` VARCHAR(80) NOT NULL DEFAULT '',
                    `auto_generated` TINYINT(1) DEFAULT 1,
                    `billing_profit` DECIMAL(10,2) DEFAULT 0.00,
                    `unit_type` VARCHAR(20) DEFAULT 'piece',
                    `unit_value` DECIMAL(10,2) DEFAULT 1.00,
                    `shop_id` INT(11) DEFAULT NULL,
                    `shop_name` VARCHAR(255) DEFAULT NULL,
                    `is_deleted` TINYINT(1) DEFAULT 0,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `expense_percent` DECIMAL(5,2) DEFAULT 0.00,
                    `margin_percent` DECIMAL(5,2) DEFAULT 0.00,
                    `offer_price` DECIMAL(10,2) DEFAULT 0.00,
                    `offer_percent` DECIMAL(5,2) DEFAULT 0.00,
                    `rate` DECIMAL(10,2) DEFAULT 0.00,
                    `expense_amt` DECIMAL(10,2) DEFAULT 0.00,
                    `margin_amt` DECIMAL(10,2) DEFAULT 0.00,
                    `gst_amt` DECIMAL(10,2) DEFAULT 0.00,
                    `final_selling_price` DECIMAL(10,2) DEFAULT 0.00,
                    `gst_percent` DECIMAL(10,2) DEFAULT 0.00,
                    `mfd` DATE DEFAULT NULL,
                    `exp` DATE DEFAULT NULL,
                    INDEX `product_id` (`product_id`),
                    INDEX `variant_name` (`variant_name`),
                    INDEX `batch_no` (`batch_no`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
                
                // Create add-ons table ONLY for hotel/snacks category
                $catLower = strtolower($cname);
                if (
                    strpos($catLower, 'hotel') !== false ||
                    strpos($catLower, 'hotels') !== false ||
                    strpos($catLower, 'snack') !== false ||
                    strpos($catLower, 'snacks') !== false
                ) {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS `$addonsTable` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `product_id` INT NOT NULL,
                        `variant_id` INT DEFAULT NULL,
                        `addon_name` VARCHAR(255) NOT NULL,
                        `addon_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        FOREIGN KEY (`product_id`) REFERENCES `$productsTable`(`id`) ON DELETE CASCADE,
                        FOREIGN KEY (`variant_id`) REFERENCES `$variantsTable`(`id`) ON DELETE SET NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
                }
                $success = "Category '$cname' added and base tables created successfully!";
            } catch (Exception $e) {
                $success = "Category '$cname' added but base table creation failed: " . $e->getMessage();
            }
        }
    }
}
/* =============================
   UPDATE CATEGORY (POST)
============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_category'])) {

    $id = (int)$_POST['id'];
    $cname = trim($_POST['category_name']);
    $margin = isset($_POST['margin_percent']) ? (float)$_POST['margin_percent'] : 0;
    $expenses = isset($_POST['expenses_percent']) ? (float)$_POST['expenses_percent'] : 0;
    $status = isset($_POST['status']) ? $_POST['status'] : 'active';
    $displayOrder = isset($_POST['display_order']) ? (int)$_POST['display_order'] : 0;

    if ($cname === '') {
        $error = "Category name cannot be empty.";
    } else {

        $sqlImg = "";
        $params = [$cname];

        // IMAGE UPDATE (NEW)
        if (!empty($_FILES['edit_image']['name'])) {

            $dir = __DIR__ . "/../location/uploads/shop_categories/";
            if (!is_dir($dir)) {
                mkdir($dir, 0777, true);
            }

            $ext = pathinfo($_FILES['edit_image']['name'], PATHINFO_EXTENSION);
            $file = uniqid("cat_") . "." . $ext;
            $path = "location/uploads/shop_categories/" . $file;

            move_uploaded_file($_FILES['edit_image']['tmp_name'], $dir . $file);

            $sqlImg = ", image_path = ?";
            $params[] = $path;
        }

        $params[] = $margin;
        $params[] = $expenses;
        $params[] = $status;
        $params[] = $displayOrder;
        $params[] = $id;
        $stmt = $pdo->prepare("
            UPDATE shop_categories
            SET category_name = ? $sqlImg, margin_percent = ?, expenses_percent = ?, status = ?, display_order = ?
            WHERE id = ?
        ");
        $stmt->execute($params);
        $success = "Category updated successfully.";
    }
}

// Now include header after all processing
require_once __DIR__ . '/../location/header.php';

/* =============================
   FETCH CATEGORY LIST
============================= */
$cats = $pdo->query("SELECT * FROM shop_categories ORDER BY display_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Shop Categories - Mahinzo</title>

<style>
body {
    font-family: "Times New Roman", serif;
    background:#eef2f7;
}

/* Wrapper */
.page-wrapper {
    max-width: 1300px;
    margin:20px auto;
    padding:20px;
}

/* Title */
.page-title {
    background: linear-gradient(135deg, #670a6eff, #530862db);
    color:white;
    padding:14px 20px;
    border-radius:8px;
    font-size:22px;
    font-weight:700;
    margin-bottom:18px;
    max-width: 300px;
    margin-left: auto;
    margin-right: auto;
    text-align: center;
}

/* Card */
.card {
    background:white;
    padding:20px;
    border-radius:10px;
    border:1px solid #53086233;
    box-shadow:0 6px 25px rgba(0,0,0,0.08);
}

/* Add Form */
.category-form {
    display:flex;
    gap:20px;
    align-items:flex-end;
    flex-wrap:wrap;
}

.category-form .form-group {
    display:flex;
    flex-direction:column;
}

.category-form label {
    font-weight:600;
    color:#530862;
    margin-bottom:4px;
}

.category-form input {
    padding:8px;
    width:240px;
    border:1px solid #aaa;
    border-radius:6px;
}

.category-form button {
    padding:10px 18px;
    background: linear-gradient(135deg,#670a6eff,#530862db);
    border:none;
    border-radius:6px;
    color:white;
    font-weight:bold;
    cursor:pointer;
}

/* Table */
table {
    width:100%;
    border-collapse:collapse;
}

th {
    background:linear-gradient(135deg,#670a6eff,#530862db);
    color:white;
    padding:10px;
}

td {
    padding:10px;
    background:white;
    border-bottom:1px solid #e3d1ff;
}

img.cat-img {
    height:45px;
    border-radius:6px;
}

/* Buttons */
.action-btn {
    padding:6px 10px;
    border:none;
    border-radius:6px;
    cursor:pointer;
    color:white;
    font-size:12px;
}

.edit-btn { background:#670a6e; }
.delete-btn { background:#d9534f; }
/* =========================
   EDIT MODAL – IMPROVED UI
========================= */

.modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.55);
    display: none;
    justify-content: center;
    align-items: center;
    z-index: 9999;
}

.modal-box {
    width: 420px;
    background: #fff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 15px 40px rgba(0,0,0,0.3);
    animation: fadeIn 0.25s ease-in-out;
}

.modal-header {
    background: linear-gradient(135deg,#670a6e,#530862);
    color: #fff;
    padding: 14px 18px;
    font-size: 18px;
    font-weight: bold;
}

.modal-body {
    padding: 20px;
}

.modal-body .form-group {
    display: flex;
    flex-direction: column;
    margin-bottom: 14px;
}

.modal-body label {
    font-weight: 600;
    color: #530862;
    margin-bottom: 4px;
}

.modal-body input[type="text"],
.modal-body input[type="file"] {
    padding: 8px;
    border-radius: 6px;
    border: 1px solid #bbb;
}

.modal-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin-top: 20px;
}

.btn-cancel {
    background: #6c757d;
    color: #fff;
    border: none;
    padding: 8px 14px;
    border-radius: 6px;
    cursor: pointer;
}

.btn-save {
    background: linear-gradient(135deg,#670a6e,#530862);
    color: #fff;
    border: none;
    padding: 8px 18px;
    border-radius: 6px;
    font-weight: bold;
    cursor: pointer;
}

.btn-save:hover {
    background: #530862;
}

@keyframes fadeIn {
    from { transform: scale(0.95); opacity: 0; }
    to   { transform: scale(1); opacity: 1; }
}

</style>

</head>

<body>

<div class="page-wrapper">

<div class="page-title">Manage Shop Categories</div>

<div class="card">

<?php if ($success): ?>
<div style="background:#f5eaff;color:#530862;padding:10px;margin-bottom:12px;">
<?= $success ?>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div style="background:#ffe8e8;color:#b50000;padding:10px;margin-bottom:12px;">
<?= $error ?>
</div>
<?php endif; ?>

<!-- ADD CATEGORY SECTION -->
<div class="card" style="margin-bottom:20px;">
<form method="post" class="category-form" enctype="multipart/form-data">
<input type="hidden" name="add_category" value="1">


<div class="form-group">
<label>Category Name</label>
<input type="text" name="category_name" required>
</div>
<div class="form-group">

<label>Margin %</label>
<input type="number" step="0.01" name="margin_percent" placeholder="e.g. 12.5" min="0" max="100">
</div>
<div class="form-group">

<label>Expenses %</label>
<input type="number" step="0.01" name="expenses_percent" placeholder="e.g. 3.5" min="0" max="100">
</div>
<div class="form-group">
<label>Status</label>
<select name="status" required style="padding:10px;border:1px solid #ddd;border-radius:6px;width:100%;font-size:14px;">
<option value="active">Active (Show on Frontend)</option>
<option value="inactive">Inactive (Hide from Frontend)</option>
</select>
</div>
<div class="form-group">
<label>Display Order <small style="color:#666;">(Lower number = Shows first)</small></label>
<input type="number" name="display_order" placeholder="e.g. 10, 20, 30..." min="0" value="0" style="padding:10px;border:1px solid #ddd;border-radius:6px;width:100%;font-size:14px;">
<small style="display:block;margin-top:4px;color:#666;">💡 Smaller numbers appear first on frontend (0, 10, 20...)</small>
</div>
<div class="form-group">
<label>Category Image</label>
<input type="file" name="category_image" accept="image/*">
</div>

<button type="submit" style="padding:10px 18px;background:linear-gradient(135deg,#670a6eff,#530862db);color:white;border:none;border-radius:6px;font-weight:bold;cursor:pointer;height:42px;min-width:150px;">Add Category</button>

<a href="shop_management_dashboard.php"
style="padding:10px 18px;background:#6c757d;color:white;text-decoration:none;border-radius:6px;display:inline-block;height:42px;min-width:100px;box-sizing:border-box;line-height:22px;">
⬅ Back
</a>

</form>
</div>

<!-- EXISTING CATEGORIES SECTION -->
<div class="card">
<h3 style="margin-top:0;border-bottom:3px solid rgb(13, 10, 13);padding-bottom:8px;display:inline-block;">Existing Categories</h3>

<table>
<tr>
<th>Order</th>
<th>ID</th>
<th>Category</th>
<th>Margin %</th>
<th>Expenses %</th>
<th>Status</th>
<th>Image</th>
<th>Actions</th>
</tr>

<?php foreach ($cats as $c): ?>
<tr>
<td><span style="background:#6c757d;color:white;padding:4px 10px;border-radius:4px;font-weight:bold;"><?= isset($c['display_order']) ? $c['display_order'] : 0 ?></span></td>
<td><?= $c['id'] ?></td>
<td><?= htmlspecialchars($c['category_name']) ?></td>
<td><?= isset($c['margin_percent']) ? htmlspecialchars($c['margin_percent']) : '' ?></td>
<td><?= isset($c['expenses_percent']) ? htmlspecialchars($c['expenses_percent']) : '' ?></td>
<td>
<?php 
$status = $c['status'] ?? 'active'; 
$statusColor = ($status === 'active') ? '#28a745' : '#dc3545';
$statusText = ($status === 'active') ? '✓ Active' : '✕ Inactive';
?>
<span style="background:<?= $statusColor ?>;color:white;padding:4px 10px;border-radius:4px;font-size:12px;font-weight:bold;">
<?= $statusText ?>
</span>
</td>
<td>
<?php if ($c['image_path']): ?>
<img src="../<?= $c['image_path'] ?>" class="cat-img">
<?php else: ?> — <?php endif; ?>
</td>
<td>
<button class="action-btn edit-btn"
onclick="openEdit(<?= $c['id'] ?>,'<?= htmlspecialchars($c['category_name']) ?>', <?= isset($c['margin_percent']) ? htmlspecialchars(json_encode($c['margin_percent'])) : '0' ?>, <?= isset($c['expenses_percent']) ? htmlspecialchars(json_encode($c['expenses_percent'])) : '0' ?>, '<?= htmlspecialchars($status) ?>', <?= isset($c['display_order']) ? (int)$c['display_order'] : 0 ?>)">
Edit
</button>

<a href="?toggle_status=<?= $c['id'] ?>" class="action-btn" 
style="background:<?= ($status === 'active') ? '#ffc107' : '#28a745' ?>;text-decoration:none;display:inline-block;padding:6px 12px;"
onclick="return confirm('Change status to <?= ($status === 'active') ? 'Inactive' : 'Active' ?>?')">
<?= ($status === 'active') ? '⊗ Deactivate' : '✓ Activate' ?>
</a>

<a href="?delete=<?= $c['id'] ?>" class="action-btn delete-btn"
onclick="return confirm('Delete this category?')">
Delete
</a>
</td>
</tr>
<?php endforeach; ?>

</table>
</div>

</div>
</div>

<!-- EDIT MODAL -->
<div id="editModal" class="modal-overlay">
    <div class="modal-box">

        <div class="modal-header">
            Edit Category
        </div>

        <div class="modal-body">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="update_category" value="1">
                <input type="hidden" name="id" id="edit_id">


                <div class="form-group">
                    <label>Category Name</label>
                    <input type="text" name="category_name" id="edit_name" required>
                </div>
                <div class="form-group">
                    <label>Margin Amount</label>
                    <label>Margin %</label>
                    <input type="number" step="0.01" name="margin_percent" id="edit_margin" placeholder="e.g. 12.5" min="0" max="100">
                </div>
                <div class="form-group">
                    <label>Expenses</label>
                    <label>Expenses %</label>
                    <input type="number" step="0.01" name="expenses_percent" id="edit_expenses" placeholder="e.g. 3.5" min="0" max="100">
                </div>
                <div class="form-group">
                    <label>Status</label>
                    <select name="status" id="edit_status" required style="padding:10px;border:1px solid #ddd;border-radius:6px;width:100%;font-size:14px;">
                    <option value="active">Active (Show on Frontend)</option>
                    <option value="inactive">Inactive (Hide from Frontend)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Display Order <small style="color:#666;">(Lower number = Shows first)</small></label>
                    <input type="number" name="display_order" id="edit_display_order" placeholder="e.g. 10, 20, 30..." min="0" style="padding:10px;border:1px solid #ddd;border-radius:6px;width:100%;font-size:14px;">
                    <small style="display:block;margin-top:4px;color:#666;">💡 Smaller numbers appear first on frontend</small>
                </div>
                <div class="form-group">
                    <label>Change Image</label>
                    <input type="file" name="edit_image" accept="image/*">
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeEdit()">Cancel</button>
                    <button type="submit" class="btn-save">Save Changes</button>
                </div>
            </form>
        </div>

    </div>
</div>


<script>
function openEdit(id,name,margin,expenses,status,displayOrder){
    document.getElementById('edit_id').value=id;
    document.getElementById('edit_name').value=name;
    document.getElementById('edit_margin').value=margin||'';
    document.getElementById('edit_expenses').value=expenses||'';
    document.getElementById('edit_status').value=status||'active';
    document.getElementById('edit_display_order').value=displayOrder||0;
    document.getElementById('editModal').style.display='flex';
}
function closeEdit(){
document.getElementById('editModal').style.display='none';
}
</script>

<?php include __DIR__ . '/../location/footer.php'; ?>