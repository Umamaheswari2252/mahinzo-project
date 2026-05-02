<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../location/header.php';
require_once __DIR__ . '/../functions.php';

$success = $error = "";
ensureDefaultShopCategoriesStatusColumn($pdo);

/* =============================
   FETCH SHOP TYPES FROM shop_categories
   ============================= */
$shopTypes = $pdo->query("
    SELECT DISTINCT LOWER(category_name) AS stype, category_name
    FROM shop_categories
    ORDER BY category_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Current selected type (for filter)
$currentType = strtolower(trim($_GET['shop_type'] ?? ($shopTypes[0]['stype'] ?? '')));

function defaultCategoryImageUploadDir(): string
{
    return __DIR__ . '/../location/uploads/default_categories/';
}

function defaultCategoryImageDbPath(string $fileName): string
{
    return 'location/uploads/default_categories/' . $fileName;
}

function saveDefaultCategoryImage(array $file, ?string &$uploadError = null): ?string
{
    if (empty($file['name']) || empty($file['tmp_name'])) {
        return null;
    }

    $dir = defaultCategoryImageUploadDir();
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        $uploadError = 'Unable to create the default category image folder.';
        return null;
    }

    $ext = strtolower((string)pathinfo($file['name'], PATHINFO_EXTENSION));
    $fileName = uniqid('defcat_') . ($ext !== '' ? '.' . $ext : '');
    $targetPath = $dir . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        $uploadError = 'Unable to save the uploaded image.';
        return null;
    }

    return defaultCategoryImageDbPath($fileName);
}


function defaultCategoryImageUrl(?string $path): string
{
    if (empty($path)) {
        return '';
    }

    $normalizedPath = ltrim(str_replace('\\', '/', $path), '/');

    if (strpos($normalizedPath, 'location/uploads/default_categories/') === 0) {
        $expectedPath = dirname(__DIR__) . '/' . $normalizedPath;
        $legacyPath = __DIR__ . '/uploads/default_categories/' . basename($normalizedPath);

        if (!is_file($expectedPath) && is_file($legacyPath)) {
            $targetDir = dirname($expectedPath);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0777, true);
            }

            if (!@rename($legacyPath, $expectedPath) && !is_file($expectedPath)) {
                @copy($legacyPath, $expectedPath);
            }
        }
    }

    if (strpos($normalizedPath, 'mahinzo/') === 0) {
        return '/' . $normalizedPath;
    }

    if (strpos($normalizedPath, 'location/') === 0) {
        return '../' . $normalizedPath;
    }

    return $normalizedPath;
}

/* =============================
   ADD / UPDATE DEFAULT CATEGORY
   ============================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action'] ?? '';
    $shop_type   = strtolower(trim($_POST['shop_type'] ?? ''));
    $cat_name    = trim($_POST['category_name'] ?? '');
    $code_prefix = strtoupper(trim($_POST['code_prefix'] ?? ''));
    $sort_order  = (int)($_POST['sort_order'] ?? 0);
    $status      = strtolower(trim($_POST['status'] ?? 'active'));
    $id          = (int)($_POST['id'] ?? 0);

    if (!in_array($status, ['active', 'inactive'], true)) {
        $status = 'active';
    }

    // ADD
    if ($action === 'add') {
        // IMAGE UPLOAD (ADD)
$imagePath = null;
$uploadError = null;

if (!empty($_FILES['category_image']['name'])) {
    $imagePath = saveDefaultCategoryImage($_FILES['category_image'], $uploadError);
}


        if ($uploadError !== null) {
            $error = $uploadError;
        } elseif ($shop_type === '' || $cat_name === '') {
            $error = "Shop type and category name are required.";
        } else {

            // If code prefix not manually given, auto-generate like add_category.php
            if ($code_prefix === '') {
                $code_prefix = generateCategoryPrefix($cat_name, 3);
            }

            // Auto sort order if 0
            if ($sort_order <= 0) {
                $stmt = $pdo->prepare("
                    SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_sort
                    FROM default_shop_categories
                    WHERE shop_type = :stype
                ");
                $stmt->execute([':stype' => $shop_type]);
                $sort_order = (int)$stmt->fetchColumn();
            }

            // Insert default category
            $stmt = $pdo->prepare("
    INSERT INTO default_shop_categories
    (shop_type, category_name, image_path, code_prefix, sort_order, status)
    VALUES (:stype, :cname, :img, :cprefix, :sorder, :status)
");

           $stmt->execute([
    ':stype'   => $shop_type,
    ':cname'   => $cat_name,
    ':img'     => $imagePath,
    ':cprefix' => $code_prefix,
    ':sorder'  => $sort_order,
    ':status'  => $status
]);


            $success = "Default category '$cat_name' added for type '$shop_type'.";
            $currentType = $shop_type;
        }
    }

    // UPDATE
    elseif ($action === 'update' && $id > 0) {
        $imgSql = "";
$params = [];
$uploadError = null;

// IMAGE UPLOAD (UPDATE)
if (!empty($_FILES['category_image']['name'])) {
    $path = saveDefaultCategoryImage($_FILES['category_image'], $uploadError);
    if ($path !== null) {
        $imgSql = ", image_path = :img";
        $params[':img'] = $path;
    }
}


        if ($uploadError !== null) {
            $error = $uploadError;
        } elseif ($cat_name === '') {
            $error = "Category name is required for update.";
        } else {
            if ($code_prefix === '') {
                $code_prefix = generateCategoryPrefix($cat_name, 3);
            }

           $stmt = $pdo->prepare("
    UPDATE default_shop_categories
    SET category_name = :cname,
        code_prefix   = :cprefix,
        sort_order    = :sorder,
        status        = :status
        $imgSql
    WHERE id = :id
");

           $params = array_merge($params, [
    ':cname'   => $cat_name,
    ':cprefix' => $code_prefix,
    ':sorder'  => $sort_order,
    ':status'  => $status,
    ':id'      => $id
]);

$stmt->execute($params);

            $success = "Default category updated.";
        }
    }
}

/* =============================
   TOGGLE STATUS
   ============================= */
if (isset($_GET['toggle_status'])) {
    $toggleId = (int)$_GET['toggle_status'];
    if ($toggleId > 0) {
        $stmt = $pdo->prepare("SELECT status FROM default_shop_categories WHERE id = ?");
        $stmt->execute([$toggleId]);
        $currentStatus = strtolower((string)$stmt->fetchColumn());

        if ($currentStatus === '') {
            $currentStatus = 'active';
        }

        $newStatus = $currentStatus === 'active' ? 'inactive' : 'active';
        $pdo->prepare("UPDATE default_shop_categories SET status = ? WHERE id = ?")->execute([$newStatus, $toggleId]);
        $success = "Default category status updated.";
    }
}

/* =============================
   DELETE DEFAULT CATEGORY
   ============================= */
if (isset($_GET['delete_id'])) {
    $delId = (int)$_GET['delete_id'];
    $pdo->prepare("DELETE FROM default_shop_categories WHERE id = ?")->execute([$delId]);
    $success = "Default category deleted.";
}

/* =============================
   FIND shop_categories.id FOR CURRENT TYPE
   (used for barcode middle number)
   ============================= */
$currentShopCatId = null;
$currentShopCatName = null;

if ($currentType !== '') {
    $stmt = $pdo->prepare("
        SELECT id, category_name
        FROM shop_categories
        WHERE LOWER(category_name) = :ctype
        LIMIT 1
    ");
    $stmt->execute([':ctype' => $currentType]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $currentShopCatId   = (int)$row['id'];          // e.g. 8 for Hotel
        $currentShopCatName = $row['category_name'];    // e.g. Hotel
    }
}

/* =============================
   FETCH DEFAULTS FOR CURRENT TYPE
   ============================= */
$defaults = [];
if ($currentType !== '') {
    $stmt = $pdo->prepare("
        SELECT *
        FROM default_shop_categories
        WHERE shop_type = :stype
        ORDER BY sort_order, category_name
    ");
    $stmt->execute([':stype' => $currentType]);
    $defaults = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Manage Default Categories - Mahinzo</title>
    <style>
        /* Global page styling - from add_category.php */
        body {
            font-family: "Times New Roman", serif;
            background: #eef2f7;
            margin: 0;
        }

        .page-wrapper {
            max-width: 12000px;
            margin: 20px auto;
            padding: 20px;
        }

        /* Page Title – Gradient Theme */
        .page-title {
            background: linear-gradient(135deg, #670a6eff, #530862db);
            color: white;
            padding: 12px 20px;
            border-radius: 8px;
            margin: 0 auto 18px auto;
            font-size: 22px;
            font-weight: 600;
            max-width: 500px;
            text-align: center;
        }

        /* Card */
        .card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            border: 1px solid #53086233;
            box-shadow: 0 6px 25px rgba(0,0,0,0.08);
        }

        /* Labels & Inputs */
        label {
            font-size: 15px;
            font-weight: bold;
            color: #530862;
            display:block;
            margin-bottom:4px;
        }

        input[type=text],
        input[type=number],
        input[type=file],
        select {
            padding: 8px;
            font-size: 14px;
            border: 1px solid #aaa;
            border-radius: 6px;
            margin-top: 2px;
            width: 90%;
            box-sizing:border-box;
        }

        /* Buttons – Gradient Violet */
        .btn {
            padding: 8px 14px;
            background: linear-gradient(135deg, #670a6eff, #530862db);
            color: #fff;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            margin-top: 10px;
            font-weight: bold;
        }

        .btn:hover {
            background: #530862;
        }

        .btn-small {
            padding: 4px 8px;
            font-size: 12px;
        }

        /* Messages */
        .msg { padding: 10px; border-radius: 6px; margin-bottom: 12px; }

        .msg.success { background:#f5eaff; border-left:4px solid #530862; color:#530862; }
        .msg.error { background:#ffe8e8; border-left:4px solid #d32f2f; color:#b50000; }

        /* Layout rows */
        .form-row { display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px; }
        .form-group { flex:1; min-width:180px; }

        /* ==========================
           TABLE
        ========================== */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        table, th, td {
            border: 1px solid #530862;
        }

        /* Table Header – Gradient */
        th {
            background: linear-gradient(135deg, #670a6eff, #530862db);
            color: white;
            padding: 8px;
            font-size: 14px;
            text-align:center;
        }

        /* Table cells */
        td {
            padding: 8px;
            background: white;
            text-align: center;
            font-size: 13px;
        }

        /* Barcode */
        img.barcode { height: 30px; }

        /* Action links */
        .action-links a {
            margin-left: 6px;
            text-decoration: none;
            font-size: 12px;
            color:#b50000;
        }

        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-active {
            background: #e8ffe8;
            color: #207520;
        }

        .status-inactive {
            background: #fff4d6;
            color: #8a6d00;
        }

        .action-btn-link {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 6px;
            text-decoration: none !important;
            font-size: 12px;
            font-weight: 700;
            color: #fff !important;
            margin-top: 6px;
        }

        .toggle-active {
            background: #28a745;
        }

        .toggle-inactive {
            background: #ffc107;
            color: #4a3400 !important;
        }

        .small-note { font-size: 12px; color:#555; margin-top:4px; }
    </style>
</head>
<body>
<div class="page-wrapper">
    <div class="page-title">Add Default Sub Categories </div>

    <?php if ($success): ?>
        <div class="msg success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="msg error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- FIRST SECTION: Shop Type Filter & Add Form -->
    <div class="card" style="margin-bottom:20px; padding:30px;">

        <!-- FILTER BY SHOP TYPE -->
        <form method="get" style="margin-bottom:20px;">
            <div class="form-row">
                <div class="form-group" style="max-width:300px;">
                    <label>Shop Type</label>
                    <select name="shop_type" onchange="this.form.submit()">
                        <?php foreach ($shopTypes as $st): ?>
                            <?php $val = strtolower($st['stype']); ?>
                            <option value="<?= htmlspecialchars($val) ?>" <?= $val === $currentType ? 'selected' : '' ?>>
                                <?= htmlspecialchars($st['category_name']) ?> (<?= htmlspecialchars($val) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="small-note">
                        This controls for which SHOP TYPE (Hotel, Grocery, Bakery...) you setup internal defaults.
                    </div>
                </div>
            </div>
        </form>

        <!-- ADD NEW DEFAULT CATEGORY (like add_category page) -->
        <h3>Add New Default Category</h3>

        <form method="post" enctype="multipart/form-data">

            <input type="hidden" name="action" value="add">
            <div class="form-row">
                <div class="form-group" style="flex:0 0 220px;">
                    <label>Shop Type (lowercase key)</label>
                    <input type="text" name="shop_type"
                           value="<?= htmlspecialchars($currentType) ?>"
                           placeholder="e.g. hotel, grocery, bakery" required>
                    <div class="small-note">
                        Must match <b>lowercase</b> of <code>shop_categories.category_name</code>.
                    </div>
                </div>
                <div class="form-group" style="flex:0 0 220px;">
                    <label>Category Name</label>
                    <input type="text" name="category_name" placeholder="e.g. Breakfast, Rice, Spices" required>
                </div>
                <div class="form-group" style="flex:0 0 220px;">
    <label>Category Image</label>
    <input type="file" name="category_image" accept="image/*">
    <div class="small-note">Default image for this category</div>
</div>

                <div class="form-group" style="flex:0 0 220px;">
                    <label>Code Prefix (optional)</label>
                    <input type="text" name="code_prefix" placeholder="auto if blank">
                    <div class="small-note">
                        If empty, system will auto-generate like <b>BRK</b> from Breakfast.
                    </div>
                </div>
                <div class="form-group" style="flex:0 0 220px;">
                    <label>Sort Order</label>
                    <input type="number" name="sort_order" placeholder="0 = auto">
                </div>
                <div class="form-group" style="flex:0 0 220px;">
                    <label>Status</label>
                    <select name="status">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <div class="small-note">
                        Inactive defaults will stay hidden from sync/dropdowns.
                    </div>
                </div>
            </div>
            <div style="display:flex; gap:15px; margin-top:20px;">

    <button type="submit" class="btn" style="padding:10px 20px; font-size:15px;">+ Add Default Category</button>

    <a href="shop_management_dashboard.php"
       class="btn"
       style="text-decoration:none; background:#777; padding:10px 20px; font-size:15px;">
        ← Back
    </a>

</div>

        </form>

    </div>
     <div class="page-title">Manage Default Categories (per Shop Type)</div>

    <!-- SECOND SECTION: Existing Defaults Table -->
    <div class="card">

        <!-- EXISTING DEFAULTS TABLE -->
        <h3 style="margin-top:20px;">
            Existing Defaults for:
            <span style="color:#530862;">
                <?= htmlspecialchars($currentShopCatName ?: $currentType ?: 'N/A') ?>
            </span>
        </h3>

        <?php if (!$defaults): ?>
            <p style="font-size:13px;">No default categories found for this shop type yet.</p>
        <?php else: ?>
            <table>
                <tr>
                    <th>ID</th>
                    <th>Category</th>
                    <th>Image</th>
                    <th>Barcode No</th>
                    <th>Barcode Preview</th>
                    <th>Code Prefix</th>
                    <th>Sort</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>

                <?php foreach ($defaults as $d): ?>
                    <?php
                        // Build full barcode like your example: BRK8-000, RIC11-000
                        if ($currentShopCatId) {
                            $fullBarcode = $d['code_prefix'] . $currentShopCatId . "-000";
                        } else {
                            // Fallback if shop_categories mismatch – no middle id
                            $fullBarcode = $d['code_prefix'] . "000";
                        }
                    ?>
                    <tr>
                        <td><?= $d['id'] ?></td>

                        <td>
                            <form method="post" style="margin:0;">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="id" value="<?= $d['id'] ?>">
                                <input type="hidden" name="shop_type" value="<?= htmlspecialchars($currentType) ?>">

                                <input type="text" name="category_name"
                                       value="<?= htmlspecialchars($d['category_name']) ?>"
                                       style="width:100%; font-size:13px;">
                        </td>
                        <td>
<?php $imageUrl = defaultCategoryImageUrl($d['image_path'] ?? ''); ?>
<?php if ($imageUrl !== ''): ?>
    <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= htmlspecialchars($d['category_name']) ?>" style="height:40px;border-radius:6px;">
<?php else: ?>
    —
<?php endif; ?>
</td>


                        <td><b><?= htmlspecialchars($fullBarcode) ?></b></td>

                        <td>
                            <img class="barcode"
                                 src="../inventory_management/barcode_image.php?code=<?= urlencode($fullBarcode) ?>"
                                 alt="barcode">
                        </td>

                        <td>
                                <input type="text" name="code_prefix"
                                       value="<?= htmlspecialchars($d['code_prefix']) ?>"
                                       style="width:80px; font-size:13px;">
                        </td>

                        <td>
                                <input type="number" name="sort_order"
                                       value="<?= (int)$d['sort_order'] ?>"
                                       style="width:60px; font-size:13px;">
                        </td>

                        <td>
                            <?php $rowStatus = strtolower($d['status'] ?? 'active'); ?>
                            <span class="status-badge <?= $rowStatus === 'active' ? 'status-active' : 'status-inactive' ?>">
                                <?= $rowStatus === 'active' ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>

                       <td class="action-links">

    <button type="button" class="btn btn-small"
            onclick="openEditModal(
                <?= $d['id'] ?>,
                '<?= htmlspecialchars($d['category_name'], ENT_QUOTES) ?>',
                '<?= htmlspecialchars($d['code_prefix'], ENT_QUOTES) ?>',
                <?= (int)$d['sort_order'] ?>,
                '<?= htmlspecialchars($rowStatus, ENT_QUOTES) ?>'
            )">
        Edit
    </button>

    <br>
    <a href="manage_default_categories.php?shop_type=<?= urlencode($currentType) ?>&toggle_status=<?= $d['id'] ?>"
       class="action-btn-link <?= $rowStatus === 'active' ? 'toggle-inactive' : 'toggle-active' ?>"
       onclick="return confirm('Change status to <?= $rowStatus === 'active' ? 'Inactive' : 'Active' ?>?');">
        <?= $rowStatus === 'active' ? 'Deactivate' : 'Activate' ?>
    </a>

    <a href="manage_default_categories.php?shop_type=<?= urlencode($currentType) ?>&delete_id=<?= $d['id'] ?>"
       onclick="return confirm('Delete this default category?');">
        Delete
    </a>

</td>

                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <p class="small-note" style="margin-top:15px;">
            Tip: When you add a new shop with type like <b>Hotel</b> or <b>Grocery</b>, 
            your function <code>createDefaultCategoriesForShop()</code> can read these defaults
            and auto-create internal categories (Breakfast, Rice, Spices, etc.) with these barcodes.
        </p>
    </div>
</div>
<!-- ================================
       EDIT MODAL POPUP
================================ -->
<div id="editModal" style="
     position:fixed; left:0; top:0; right:0; bottom:0;
     background:rgba(0,0,0,0.5);
     display:none; justify-content:center; align-items:center; z-index:9999;">
    
    <div style="
         background:white; padding:20px; width:420px;
         border-radius:10px; box-shadow:0 5px 25px rgba(0,0,0,0.3);
         border:1px solid #53086244;">
         
        <h3 style="margin-top:0; color:#530862;">Edit Default Category</h3>

        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">
            <input type="hidden" name="shop_type" value="<?= $currentType ?>">

            <label>Category Name</label>
            <input type="text" name="category_name" id="edit_name" required>
            <label>Change Image</label>
<input type="file" name="category_image" accept="image/*">


            <label>Code Prefix</label>
            <input type="text" name="code_prefix" id="edit_prefix">

            <label>Sort Order</label>
            <input type="number" name="sort_order" id="edit_sort">

            <label>Status</label>
            <select name="status" id="edit_status">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>

            <div style="margin-top:15px; text-align:right;">
                <button type="button" onclick="closeEditModal()" style="background:#777; padding:6px 12px;">Cancel</button>
                <button type="submit" style="background:#530862; padding:6px 12px; color:white;">Save</button>
            </div>
        </form>

    </div>

</div>
<script>
function openEditModal(id, name, prefix, sort, status) {
    document.getElementById("edit_id").value = id;
    document.getElementById("edit_name").value = name;
    document.getElementById("edit_prefix").value = prefix;
    document.getElementById("edit_sort").value = sort;
    document.getElementById("edit_status").value = status || 'active';
    document.getElementById("editModal").style.display = "flex";
}

function closeEditModal() {
    document.getElementById("editModal").style.display = "none";
}
</script>

<?php include __DIR__ . '/../location/footer.php'; ?>
</html>
