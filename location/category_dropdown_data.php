<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

// Fetch all category_name and shop_type from default_shop_categories

$statusCondition = defaultShopCategoryStatusCondition($pdo);
$rows = $pdo->query("
    SELECT LOWER(shop_type) as shop_type, category_name
    FROM default_shop_categories
    WHERE $statusCondition
    ORDER BY shop_type, sort_order, category_name
")->fetchAll(PDO::FETCH_ASSOC);

$shopTypes = [];
$groupedCategories = [];
foreach ($rows as $row) {
    $shopTypes[$row['shop_type']] = true;
    $groupedCategories[$row['shop_type']][] = $row['category_name'];
}

// Flatten grouped categories with headings
$categoryNamesGrouped = [];
foreach ($groupedCategories as $type => $names) {
    $categoryNamesGrouped[] = strtoupper($type); // heading
    foreach ($names as $cat) {
        $categoryNamesGrouped[] = $cat;
    }
}

// Output as arrays
return [
    'shop_types' => array_keys($shopTypes),
    'category_names' => $categoryNamesGrouped
];
