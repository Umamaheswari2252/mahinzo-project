<?php
require_once __DIR__ . '/../db.php';

header('Content-Type: application/json');

$code = $_GET['code'] ?? '';

if (empty($code)) {
    echo json_encode(["status" => "error", "message" => "No barcode provided"]);
    exit;
}

// Auto-detect all variant tables - No manual mapping!
// Get all variant table names from database
$allTables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$variantTables = array_filter($allTables, function($table) {
    return strpos($table, '_variants') !== false;
});

$v = null;
$foundTable = null;

// Search in all variant tables
foreach ($variantTables as $variantsTable) {
    // Get corresponding products table
    $productsTable = str_replace('_variants', '_products', $variantsTable);
    
    // Check if products table exists
    if (!in_array($productsTable, $allTables)) {
        continue;
    }
    
    try {
        $stmt = $pdo->prepare("
            SELECT v.*, p.name AS product_name, p.brand AS company, p.category_name
            FROM `$variantsTable` v
            JOIN `$productsTable` p ON p.id = v.product_id
            WHERE v.barcode = ?
            LIMIT 1
        ");
        $stmt->execute([$code]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            $v = $result;
            $foundTable = $variantsTable;
            break;
        }
    } catch (Exception $e) {
        // Table structure mismatch or other error, continue to next table
        continue;
    }
}

if (!$v) {
    echo json_encode(["status" => "error", "message" => "Barcode not found in any inventory"]);
    exit;
}

echo json_encode([
    "status"   => "ok",
    "barcode"  => $v["barcode"],
    "company"  => $v["company"] ?? '',
    "product"  => $v["product_name"],
    "variant"  => $v["variant_name"] ?? '',
    "category" => $v["category_name"] ?? '',
    "batch_no" => $v["batch_no"] ?? '',
    "qty"      => $v["quantity"] ?? 0,
    "purchase" => $v["purchase_price"] ?? 0,
    "selling"  => $v["final_selling_price"] ?? $v["selling_price"] ?? 0,
    "mfg_date" => $v["mfd"] ?? '',
    "exp_date" => $v["exp"] ?? '',
    "table"    => $foundTable
]);
?>