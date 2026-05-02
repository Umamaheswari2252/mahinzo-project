<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

echo "<h2>Syncing Default Categories for Existing Shops...</h2>";


// 1️⃣ Fetch all shops
$shops = $pdo->query("
    SELECT id, shop_category_id
    FROM shops
")->fetchAll(PDO::FETCH_ASSOC);


// 2️⃣ Loop through each shop
foreach ($shops as $shop) {

    $shopId = (int)$shop['id'];
    $shopCategoryId = (int)$shop['shop_category_id'];

    if (!$shopCategoryId) continue;

    // Get shop type name (hotel, bakery, snacks, meat…)
    $stmt = $pdo->prepare("SELECT LOWER(category_name) FROM shop_categories WHERE id = :id");
    $stmt->execute([':id' => $shopCategoryId]);
    $shopType = trim($stmt->fetchColumn() ?? '');

    if ($shopType === '') continue;

    echo "<br><b>Shop ID $shopId</b> (Type: $shopType)<br>";

    // 3️⃣ Get all default categories for this shop type
    $statusCondition = defaultShopCategoryStatusCondition($pdo);
    $stmt = $pdo->prepare("
        SELECT category_name, code_prefix, sort_order
        FROM default_shop_categories
        WHERE shop_type = :stype
          AND $statusCondition
        ORDER BY sort_order ASC
    ");
    $stmt->execute([':stype' => $shopType]);

    $defaults = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$defaults) {
        echo " - No defaults found.<br>";
        continue;
    }

    // 4️⃣ For each default category, check existence & insert if missing
    foreach ($defaults as $row) {

        $name = $row['category_name'];
        $prefix = $row['code_prefix'];
        $sort = $row['sort_order'];

        // Check if this category already exists for this shop
        $chk = $pdo->prepare("
            SELECT id FROM categories 
            WHERE shop_id = :sid AND LOWER(name) = LOWER(:name)
            LIMIT 1
        ");
        $chk->execute([
            ':sid' => $shopId,
            ':name' => $name
        ]);

        if ($chk->fetch()) {
            echo " - Already Exists: $name<br>";
            continue; // skip
        }

        // Insert category
        $code = $prefix . $shopId;
        $base = $code . "-000";

        $ins = $pdo->prepare("
            INSERT INTO categories (shop_id, parent_id, name, code, base_barcode, sort_order)
            VALUES (:sid, NULL, :name, :code, :base, :sort)
        ");
        $ins->execute([
            ':sid' => $shopId,
            ':name' => $name,
            ':code' => $code,
            ':base' => $base,
            ':sort' => $sort
        ]);

        echo " + Added: $name<br>";
    }
}

echo "<br><br><b>Sync Completed Successfully ✔</b>";
?>
