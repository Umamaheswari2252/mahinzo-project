<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

header('Content-Type: application/json; charset=utf-8');

$barcode = trim($_REQUEST['q'] ?? '');

if ($barcode === '') {
    echo json_encode([
        'status' => 'error',
        'message' => 'No barcode provided'
    ]);
    exit;
}

/* ------------------------------------------
   FIND VARIANT BY BARCODE
------------------------------------------- */
$stmt = $pdo->prepare("
    SELECT 
        v.*,
        p.name AS product_name,
        p.brand AS brand_name,
        c.name AS category_name
    FROM variants v
    JOIN products p ON p.id = v.product_id
    JOIN categories c ON c.id = p.category_id
    WHERE v.barcode = ?
    LIMIT 1
");

$stmt->execute([$barcode]);
$variant = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$variant) {

    /* 🔥 AUDIT LOG — BARCODE NOT FOUND */
    log_action($pdo, "barcode", "not_found", null, [
        "barcode" => $barcode
    ]);

    echo json_encode(['status' => 'not_found']);
    exit;
}

/* ------------------------------------------
   BUILD RESPONSE STRUCTURE
------------------------------------------- */
$response = [
    'status' => 'ok',
    'variant' => [
        'id'              => (int)$variant['id'],
        'product_id'      => (int)$variant['product_id'],

        'product_name'    => $variant['product_name'],
        'brand_name'      => $variant['brand_name'],
        'category_name'   => $variant['category_name'],

        'variant_name'    => $variant['variant_name'],
        'variant_weight'  => (float)$variant['variant_weight'],

        'quantity'        => (float)$variant['quantity'],
        'purchase_price'  => (float)$variant['purchase_price'],
        'selling_price'   => (float)$variant['selling_price'],

        'mfd'             => $variant['mfd'],
        'exp'             => $variant['exp'],

        'batch_no'        => $variant['batch_no'],
        'barcode'         => $variant['barcode'],
        'auto_generated'  => (int)$variant['auto_generated']
    ]
];

/* ------------------------------------------
   🔥 AUDIT LOG — BARCODE LOOKUP SUCCESS
------------------------------------------- */
log_action($pdo, "barcode", "lookup", $variant['id'], [
    "barcode"        => $barcode,
    "product_name"   => $variant['product_name'],
    "variant_name"   => $variant['variant_name'],
    "qty_available"  => $variant['quantity'],
    "selling_price"  => $variant['selling_price']
]);

/* ------------------------------------------
   SEND RESPONSE
------------------------------------------- */
echo json_encode($response);
exit;
?>
