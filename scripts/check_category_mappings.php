<?php
// CLI helper: lists shop categories and checks which map to $BASE_TABLE_MAP
require_once __DIR__ . '/../db.php';

$BASE_TABLE_MAP = [
    'bakery' => ['bakery_products','bakery_variants'],
    'fruits' => ['fruits_items'],
    'grocery' => ['grocery_products','grocery_variants'],
    'hotel' => ['hotel_items'],
    'meats' => ['meat_products','meat_variants'],
    'snacks' => ['snacks_items'],
    'vegetable' => ['vegetable_items']
];

function findMatches(string $name, array $map): array {
    $nameLower = strtolower($name);
    $found = [];
    foreach ($map as $mk => $mv) {
        if (strpos($nameLower, $mk) !== false
            || strpos($nameLower, rtrim($mk, 's')) !== false
            || strpos($nameLower, $mk . 's') !== false) {
            $vals = is_array($mv) ? $mv : [$mv];
            foreach ($vals as $v) if (!in_array($v, $found)) $found[] = $v;
        }
    }
    return $found;
}

try {
    $rows = $pdo->query("SELECT id, category_name FROM shop_categories ORDER BY category_name")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo "Error fetching categories: " . $e->getMessage() . PHP_EOL;
    exit(1);
}

echo "Found " . count($rows) . " categories\n\n";

$unmapped = [];
foreach ($rows as $r) {
    $matches = findMatches($r['category_name'], $BASE_TABLE_MAP);
    if (empty($matches)) {
        $unmapped[] = $r;
        echo "UNMAPPED: [{$r['id']}] {$r['category_name']}\n";
    } else {
        echo "OK      : [{$r['id']}] {$r['category_name']} -> " . implode(', ', $matches) . "\n";
    }
}

if (!empty($unmapped)) {
    echo "\nSummary: " . count($unmapped) . " unmapped categories.\n";
    echo "You should add entries to \$BASE_TABLE_MAP in location/add_shops.php mapping these names to appropriate base tables.\n";
    echo "Example mapping line: 'mycategory' => ['grocery_products','grocery_variants'],\n";
} else {
    echo "\nAll categories mapped. You can safely drop the 'products' table if you want.\n";
}

exit(0);
