<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../location/header.php';
require_once __DIR__ . '/../functions.php';

$success = $error = "";
ensureDefaultShopCategoriesStatusColumn($pdo);

/*************************************************
 * SMALL HELPER – CHECK IF CATEGORY ALREADY EXISTS
 * (avoid duplicate (shop_id, name) / unique_shop_category)
 *************************************************/
function shopCategoryExists(PDO $pdo, int $shopId, string $name): bool {
    $stmt = $pdo->prepare("
        SELECT id 
        FROM categories
        WHERE shop_id = :sid
          AND name    = :name
        LIMIT 1
    ");
    $stmt->execute([
        ':sid'  => $shopId,
        ':name' => $name,
    ]);
    return (bool)$stmt->fetchColumn();
}

/*************************************************
 * 1) WHICH SHOP IS SELECTED?
 *************************************************/
$shopId = 0;

// from GET (main navigation)
if (isset($_GET['shop_id']) && $_GET['shop_id'] !== '') {
    $shopId = (int)$_GET['shop_id'];
}

// if POST form also sends shop_id (add/save)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shop_id']) && $_POST['shop_id'] !== '') {
    $shopId = (int)$_POST['shop_id'];
}

/*************************************************
 * 2) LOAD ALL SHOPS FOR DROPDOWN
 *************************************************/
$allShops = $pdo->query("
    SELECT id, shop_name
    FROM shops
    ORDER BY shop_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/*************************************************
 * 3) IF A SHOP IS CHOSEN, LOAD ITS GLOBAL TYPES
 *    (Hotel, Grocery, Bakery...) via shop_category_link
 *************************************************/
$shopGlobalTypes = [];
if ($shopId > 0) {
    $stmt = $pdo->prepare("
        SELECT sc.id, sc.category_name
        FROM shop_category_link scl
        JOIN shop_categories sc ON sc.id = scl.category_id
        WHERE scl.shop_id = :sid
        ORDER BY sc.category_name ASC
    ");
    $stmt->execute([':sid' => $shopId]);
    $shopGlobalTypes = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/*************************************************
 * 4) HANDLE ADD / UPDATE / DELETE (manual actions)
 *************************************************/
if ($shopId > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    /***********************
     * ADD NEW INTERNAL CATEGORY
     ***********************/
    if ($action === 'add_cat') {

        $name         = trim($_POST['name'] ?? '');
        $shopTypeKey  = trim($_POST['shop_type_key'] ?? '');   // hotel, grocery, bakery...
        $shopTypeId   = (int)($_POST['shop_type_id'] ?? 0);    // id from shop_categories
        $codePrefix   = strtoupper(trim($_POST['code_prefix'] ?? ''));
        $sortOrder    = (int)($_POST['sort_order'] ?? 0);

        if ($name === '' || $shopTypeKey === '' || !$shopTypeId) {
            $error = "Category name and shop type are required.";
        } elseif (shopCategoryExists($pdo, $shopId, $name)) {
            $error = "Category '$name' already exists for this shop.";
        } else {

            if ($codePrefix === '') {
                $codePrefix = generateCategoryPrefix($name, 3); // your helper
            }

            // Option A: PREFIX + typeId + "-" + shopId
            $code    = $codePrefix . $shopTypeId . '-' . $shopId;
            $barcode = $code . "-000";

            // auto sort if needed
            if ($sortOrder <= 0) {
                $stmt = $pdo->prepare("
                    SELECT COALESCE(MAX(sort_order), 0) + 1
                    FROM categories
                    WHERE shop_id   = :sid
                      AND shop_type = :stype
                ");
                $stmt->execute([
                    ':sid'   => $shopId,
                    ':stype' => $shopTypeKey,
                ]);
                $sortOrder = (int)$stmt->fetchColumn();
            }

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO categories
                        (shop_id, shop_type, parent_id, name, code, base_barcode, sort_order)
                    VALUES
                        (:sid, :stype, NULL, :name, :code, :base, :sort)
                ");
                $stmt->execute([
                    ':sid'   => $shopId,
                    ':stype' => $shopTypeKey,
                    ':name'  => $name,
                    ':code'  => $code,
                    ':base'  => $barcode,
                    ':sort'  => $sortOrder,
                ]);

                $success = "Category '$name' added under '$shopTypeKey'.";
            } catch (PDOException $ex) {
                if (strpos($ex->getMessage(), '1062') !== false) {
                    $error = "Cannot add. Duplicate category or barcode for this shop.";
                } else {
                    throw $ex;
                }
            }
        }
    }

    /***********************
     * UPDATE INTERNAL CATEGORY
     ***********************/
    if ($action === 'update_cat') {

        $catId       = (int)($_POST['cat_id'] ?? 0);
        $name        = trim($_POST['name'] ?? '');
        $shopTypeKey = trim($_POST['shop_type_key'] ?? '');
        $shopTypeId  = (int)($_POST['shop_type_id'] ?? 0);
        $codePrefix  = strtoupper(trim($_POST['code_prefix'] ?? ''));
        $sortOrder   = (int)($_POST['sort_order'] ?? 0);

        if (!$catId || $name === '' || !$shopTypeId || $shopTypeKey === '') {
            $error = "Name and shop type are required for update.";
        } else {

            if ($codePrefix === '') {
                $codePrefix = generateCategoryPrefix($name, 3);
            }

            // Option A (again)
            $code    = $codePrefix . $shopTypeId . '-' . $shopId;
            $barcode = $code . "-000";

            try {
                $stmt = $pdo->prepare("
                    UPDATE categories
                    SET name        = :name,
                        shop_type   = :stype,
                        code        = :code,
                        base_barcode = :base,
                        sort_order  = :sort
                    WHERE id = :id AND shop_id = :sid
                ");
                $stmt->execute([
                    ':name' => $name,
                    ':stype'=> $shopTypeKey,
                    ':code' => $code,
                    ':base' => $barcode,
                    ':sort' => $sortOrder,
                    ':id'   => $catId,
                    ':sid'  => $shopId,
                ]);

                $success = "Category updated successfully.";
            } catch (PDOException $ex) {
                if (strpos($ex->getMessage(), '1062') !== false) {
                    $error = "Cannot update. Duplicate category or barcode for this shop.";
                } else {
                    throw $ex;
                }
            }
        }
    }
}

/*************************************************
 * 5) HANDLE DELETE (GET)
 *************************************************/
if ($shopId > 0 && isset($_GET['delete_cat'])) {
    $delId = (int)$_GET['delete_cat'];

    $stmt = $pdo->prepare("DELETE FROM categories WHERE id = :id AND shop_id = :sid");
    try {
        $stmt->execute([
            ':id'  => $delId,
            ':sid' => $shopId,
        ]);
        $success = "Category deleted.";
    } catch (PDOException $ex) {
        if (strpos($ex->getMessage(), '1451') !== false) {
            $error = "Cannot delete. Category is used in products.";
        } else {
            throw $ex;
        }
    }
}

/*************************************************
 * 6) AUTO-SYNC DEFAULT CATEGORIES FOR THIS SHOP
 *    For every global type linked to this shop:
 *    → read default_shop_categories
 *    → if name not present in categories for this shop
 *      → insert with correct code & barcode
 *************************************************/
if ($shopId > 0 && !empty($shopGlobalTypes)) {

    foreach ($shopGlobalTypes as $gType) {

        $typeId    = (int)$gType['id'];                 // e.g. 4 for Bakery
        $typeName  = $gType['category_name'];           // e.g. "Bakery"
        $typeKey   = strtolower($typeName);             // e.g. "bakery"
        $statusCondition = defaultShopCategoryStatusCondition($pdo);

        // fetch defaults for this shop_type key
        $stmt = $pdo->prepare("
            SELECT *
            FROM default_shop_categories
            WHERE shop_type = :stype
              AND $statusCondition
            ORDER BY sort_order, category_name
        ");
        $stmt->execute([':stype' => $typeKey]);
        $defaults = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($defaults as $d) {

            $defName   = $d['category_name'];
            $prefix    = $d['code_prefix'];
            $sortOrder = (int)$d['sort_order'];
            $imagePath = $d['image_path'] ?? null;

            // avoid duplicate (shop_id, name)
           // check if exists
$stmt = $pdo->prepare("
    SELECT id, image_path
    FROM categories
    WHERE shop_id = :sid
      AND name = :name
    LIMIT 1
");
$stmt->execute([
    ':sid'  => $shopId,
    ':name' => $defName
]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existing) {
    // update image if missing
    if (empty($existing['image_path']) && !empty($imagePath)) {
        $upd = $pdo->prepare("
            UPDATE categories
            SET image_path = :img
            WHERE id = :id
        ");
        $upd->execute([
            ':img' => $imagePath,
            ':id'  => $existing['id']
        ]);
    }
    continue;
}


            if ($prefix === '' || $prefix === null) {
                $prefix = generateCategoryPrefix($defName, 3);
            }

            $code    = $prefix . $typeId . '-' . $shopId;
            $barcode = $code . "-000";

            try {
                $ins = $pdo->prepare("
                    INSERT INTO categories
    (shop_id, shop_type, parent_id, name, image_path, code, base_barcode, sort_order)
VALUES
    (:sid, :stype, NULL, :name, :img, :code, :base, :sort)

                ");
                $ins->execute([
    ':sid'   => $shopId,
    ':stype' => $typeKey,
    ':name'  => $defName,
    ':img'   => $imagePath,
    ':code'  => $code,
    ':base'  => $barcode,
    ':sort'  => $sortOrder,
]);

            } catch (PDOException $ex) {
                // If duplicate for code or unique key appears from some manual change, skip it
                if (strpos($ex->getMessage(), '1062') !== false) {
                    continue;
                } else {
                    throw $ex;
                }
            }
        }
    }
}

/*************************************************
 * 7) FETCH SELECTED SHOP (for heading)
 *************************************************/
$currentShop = null;
if ($shopId > 0) {
    $stmt = $pdo->prepare("
        SELECT s.*
        FROM shops s
        WHERE s.id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $shopId]);
    $currentShop = $stmt->fetch(PDO::FETCH_ASSOC);
}

/*************************************************
 * 8) FETCH ALL CATEGORIES FOR THIS SHOP (group by shop_type)
 *************************************************/
$groupedCats = [];
if ($shopId > 0) {
    // Show only categories linked to active default subcategories.
    // Manual shop-only categories (not present in default_shop_categories)
    // should remain visible.
    $stmt = $pdo->prepare("
        SELECT c.*
        FROM categories c
        WHERE c.shop_id = :sid
          AND NOT EXISTS (
                SELECT 1
                FROM default_shop_categories dsc
                WHERE LOWER(dsc.shop_type) = LOWER(c.shop_type)
                  AND LOWER(dsc.category_name) = LOWER(c.name)
                  AND dsc.status = 'inactive'
          )
        ORDER BY c.shop_type ASC, c.sort_order ASC, c.name ASC
    ");
    $stmt->execute([':sid' => $shopId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $key = $row['shop_type'] ?: 'other';
        if (!isset($groupedCats[$key])) {
            $groupedCats[$key] = [];
        }
        $groupedCats[$key][] = $row;
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Manage Shop Categories - Mahinzo</title>
    <style>
        body {
            font-family: "Times New Roman", serif;
            background:#eef2f7;
            margin:0;
        }
        .page-wrapper {
            max-width: 1200px;
            margin:20px auto;
            padding:20px;
        }
        .page-title {
            background: linear-gradient(135deg, #670a6eff, #530862db);
            color:white;
            padding:12px 18px;
            border-radius:8px;
            font-size:26px;
            font-weight:bold;
            margin:0 auto 15px auto;
            max-width: 300px;
            text-align: center;
        }
        .card {
            background:white;
            padding:18px;
            border-radius:10px;
            border:1px solid #53086233;
            box-shadow:0 4px 20px rgba(0,0,0,0.08);
        }

        label {
            font-weight:600;
            color:#530862;
            font-size:13px;
            display:block;
            margin-bottom:3px;
        }
        select, input[type=text], input[type=number] {
            width:100%;
            padding:7px;
            border-radius:6px;
            border:1px solid #aaa;
            font-size:13px;
            box-sizing:border-box;
        }
        .form-row {
            display:flex;
            gap:10px;
            flex-wrap:wrap;
            margin-bottom:8px;
        }
        .form-group {
            flex:1;
            min-width:170px;
        }

        .btn {
            padding:7px 14px;
            border:none;
            border-radius:6px;
            cursor:pointer;
            font-size:13px;
            font-weight:bold;
            color:white;
            background: linear-gradient(135deg, #670a6eff, #530862db);
        }
        .btn:hover {
            background:#530862;
        }
        .btn-danger {
            background:#d32f2f;
        }
        .btn-small {
            padding:4px 8px;
            font-size:12px;
        }

        .msg {
            padding:8px 10px;
            border-radius:6px;
            margin-bottom:10px;
            font-size:14px;
        }
        .msg.success {
            background:#f5eaff;
            color:#530862;
            border-left:4px solid #530862;
        }
        .msg.error {
            background:#ffe8e8;
            color:#b50000;
            border-left:4px solid #d9534f;
        }

        table {
            width:100%;
            border-collapse:collapse;
            margin-top:10px;
            margin-bottom:30px;
        }
        table, th, td {
            border:1px solid #530862;
        }
        th {
            background: linear-gradient(135deg, #670a6eff, #530862db);
            color:white;
            padding:8px;
            font-size:13px;
            text-align:center;
        }
        td {
            padding:6px 8px;
            background:white;
            font-size:13px;
            text-align:center;
        }

        .small-note {
            font-size:12px;
            color:#555;
            margin-top:4px;
        }

        h4.shop-type-title {
            margin-top:20px;
            margin-bottom:6px;
            font-size:16px;
            color:#530862;
        }
        .type-badge {
            display:inline-block;
            padding:2px 8px;
            border-radius:12px;
            background:#f5eaff;
            border:1px solid #53086244;
            font-size:11px;
            color:#530862;
        }
    </style>
</head>
<body>
<div class="page-wrapper">
    <div class="page-title">Manage Categories for a Shop</div>

    <div class="card">

        <?php if ($success): ?>
            <div class="msg success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="msg error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <!-- SELECT SHOP -->
        <form method="get" style="margin-bottom:15px;">
            <div class="form-row" style="justify-content:center;">
                <div class="form-group" style="max-width:320px;">
                    <label style="font-size:24px; font-weight:bold;">Shop Search:</label>

<div style="position: relative;">
    <input type="text" 
           id="shopSearch"
           placeholder="Type shop name..."
           autocomplete="off"
           style="
                width:100%;
                padding:10px;
                border-radius:8px;
                border:1px solid #53086255;
                font-size:14px;
                box-shadow:0 2px 8px rgba(0,0,0,0.1);
           ">

    <div id="shopList"
         style="
                position:absolute;
                top:45px;
                left:0;
                width:100%;
                background:white;
                border-radius:8px;
                border:1px solid #53086233;
                box-shadow:0 4px 18px rgba(0,0,0,0.12);
                max-height:180px;
                overflow-y:auto;
                display:none;
                z-index:9999;
         ">
         
    </div>
    
</div>

<input type="hidden" name="shop_id" id="shopIdHidden">
<?php if ($shopId > 0 && $currentShop): ?>
<script>
document.getElementById("shopSearch").value = "<?= htmlspecialchars($currentShop['shop_name']) ?>";
</script>
<?php endif; ?>

<p class="small-note" style="text-align:center;">   (Start typing to search shops — it will auto-suggest.)</p>

                </div>
            </div>
        </form>

        <?php if ($shopId > 0 && $currentShop): ?>

            <h3 style="margin-top:0;">
                Shop Name: <?= htmlspecialchars($currentShop['shop_name']) ?>
            </h3>

            <?php if (empty($shopGlobalTypes)): ?>
                <p class="small-note">
                    This shop has no global types assigned yet. Please assign shop categories in <b>add_shops.php</b>.
                </p>
            <?php else: ?>

                <?php foreach ($shopGlobalTypes as $gType): ?>
                    <?php
                        $typeId   = (int)$gType['id'];
                        $typeName = $gType['category_name'];
                        $typeKey  = strtolower($typeName);
                        $rows     = $groupedCats[$typeKey] ?? [];
                    ?>

                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:15px;">
                        <h4 class="shop-type-title" style="margin:0;">
                            Category Name: <?= htmlspecialchars($typeName) ?>
                            <span class="type-badge">Shop Type ID: <?= $typeId ?></span>
                        </h4>

                        <!-- ADD NEW INTERNAL CATEGORY FOR THIS TYPE -->
                        <div style="background:white; padding:10px 15px; border-radius:8px; border:1px solid #53086233; box-shadow:0 2px 8px rgba(0,0,0,0.05); max-width:550px;">
                            <form method="post" style="margin-bottom:0;">
                                <input type="hidden" name="action" value="add_cat">
                                <input type="hidden" name="shop_id" value="<?= $shopId ?>">
                                <input type="hidden" name="shop_type_key" value="<?= htmlspecialchars($typeKey) ?>">
                                <input type="hidden" name="shop_type_id" value="<?= $typeId ?>">

                                <div class="form-row">
                                    <div class="form-group" style="max-width:350px;">
                                        <label>Add New Category Name</label>
                                        <input type="text" name="name" placeholder="e.g. Breakfast, Rice, Spices" required>
                                    </div>
                                    <div class="form-group" style="max-width:120px; display:flex; align-items:flex-end;">
                                        <button type="submit" class="btn">+ Add</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- EXISTING INTERNAL CATEGORIES TABLE -->
                    <table>
                        <tr>
                            <th style="width:60px;">ID</th>
                            <th style="width:240px;">Name</th>
                            <th style="width:80px;">Image</th>
                            <th>Barcode No</th>
                            <th>Code Prefix</th>
                            <th style="width:80px;">Sort</th>
                            <th style="width:130px;">Actions</th>
                        </tr>

                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="6" style="text-align:center; font-size:12px;">
                                    No categories for this shop type yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $c): ?>
                                <?php
                                    // Extract prefix from code: remove "typeId-shopId" part at end
                                    // e.g. BRK4-9 → prefix BRK
                                    $code       = $c['code'];
                                    $suffixPart = $typeId . '-' . $shopId;
                                    $prefix     = $code;

                                    if (substr($code, -strlen($suffixPart)) === $suffixPart) {
                                        $prefix = substr($code, 0, -strlen($suffixPart));
                                    }
                                ?>
                                <tr>
                                    <form method="post">
                                        <input type="hidden" name="action" value="update_cat">
                                        <input type="hidden" name="shop_id" value="<?= $shopId ?>">
                                        <input type="hidden" name="shop_type_key" value="<?= htmlspecialchars($typeKey) ?>">
                                        <input type="hidden" name="shop_type_id" value="<?= $typeId ?>">
                                        <input type="hidden" name="cat_id" value="<?= $c['id'] ?>">

                                        <td><?= $c['id'] ?></td>

                                        <td>
                                            <input type="text"
                                                   name="name"
                                                   class="edit-input"
                                                   value="<?= htmlspecialchars($c['name']) ?>"
                                                   style="width:100%; font-size:13px;"
                                                   readonly>
                                        </td>
                                        <td>
    <?php if (!empty($c['image_path'])): ?>
        <img src="<?= htmlspecialchars($c['image_path']) ?>"
             style="height:40px; border-radius:6px;">
    <?php else: ?>
        —
    <?php endif; ?>
</td>


                                        <td>
                                            <b><?= htmlspecialchars($c['base_barcode']) ?></b>
                                        </td>

                                        <td>
                                            <input type="text"
                                                   name="code_prefix"
                                                   class="edit-input"
                                                   value="<?= htmlspecialchars($prefix) ?>"
                                                   style="width:80px; font-size:13px;"
                                                   readonly>
                                        </td>

                                        <td>
                                            <input type="number"
                                                   name="sort_order"
                                                   class="edit-input"
                                                   value="<?= (int)$c['sort_order'] ?>"
                                                   style="width:60px; font-size:13px;"
                                                   readonly>
                                        </td>

                                        <td>
                                            <button type="button" class="btn btn-small edit-btn" onclick="enableEdit(this)">Edit</button>
                                            <button type="submit" class="btn btn-small save-btn" style="display:none;">Save</button>
                                            <a href="manage_shop_categories.php?shop_id=<?= $shopId ?>&delete_cat=<?= $c['id'] ?>"
                                               onclick="return confirm('Delete this category?');">
                                                <button type="button" class="btn btn-small btn-danger">Delete</button>
                                            </a>
                                        </td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </table>

                <?php endforeach; ?>

                <p class="small-note" style="margin-top:15px;">
                    Note: Default sub-categories (Breakfast, Lunch, Rice, Oil, etc.) are taken from
                    <b>manage_default_categories.php</b> based on the shop's type (Hotel, Grocery, etc.).
                    You can add extra ones or edit/delete them per shop here.
                </p>

            <?php endif; ?>

        <?php else: ?>

            <p class="small-note" style="text-align:center;">
            Select a shop above to see and manage its internal categories.
            </p>

        <?php endif; ?>

    </div>
</div>
<script>
let shops = <?php echo json_encode($allShops); ?>;

const input = document.getElementById("shopSearch");
const listBox = document.getElementById("shopList");
const hiddenShopId = document.getElementById("shopIdHidden");

input.addEventListener("keyup", function() {

    let keyword = this.value.toLowerCase();
    listBox.innerHTML = "";
    listBox.style.display = "none";

    if (keyword.length === 0) return;

    let filtered = shops.filter(s => 
        s.shop_name.toLowerCase().includes(keyword)
    );

    filtered.forEach(s => {
        let div = document.createElement("div");
        div.style.padding = "10px 14px";
        div.style.cursor = "pointer";
        div.style.borderBottom = "1px solid #f0e6f7";
        div.style.fontSize = "14px";
        div.style.transition = "0.2s";

        div.innerHTML = `
            <span style="color:#530862; font-weight:600;">
                ${s.shop_name}
            </span>
        `;

        // Hover effect
        div.onmouseover = function() {
            this.style.background = "#f5eaff";
        };
        div.onmouseout = function() {
            this.style.background = "white";
        };

        // Click to choose shop
        div.onclick = function() {
            input.value = s.shop_name;
            hiddenShopId.value = s.id;

            // Auto submit form
            input.form.submit();

            listBox.style.display = "none";
        };

        listBox.appendChild(div);
    });

    if (filtered.length > 0) listBox.style.display = "block";
});

// Edit functionality
function enableEdit(btn) {
    const row = btn.closest('tr');
    const inputs = row.querySelectorAll('.edit-input');
    const editBtn = row.querySelector('.edit-btn');
    const saveBtn = row.querySelector('.save-btn');
    
    // Enable all input fields
    inputs.forEach(input => {
        input.removeAttribute('readonly');
        input.style.background = '#ffffcc';
    });
    
    // Hide Edit button, show Save button
    editBtn.style.display = 'none';
    saveBtn.style.display = 'inline-block';
}
</script>

<?php include __DIR__ . '/../location/footer.php'; ?>
</html>
