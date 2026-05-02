<?php
require_once __DIR__ . '/../includes/config.php';

/* -------------------------------
   SESSION (OPTIONAL BUT SAFE)
-------------------------------- */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

/* -------------------------------
   INPUT
-------------------------------- */
$product_id = (int)($_POST['product_id'] ?? 0);

if ($product_id <= 0) {
    echo json_encode([
        'ok' => false,
        'error' => 'Invalid product'
    ]);
    exit;
}

/* ======================================================
   1️⃣ TRY SYSTEM VARIANT FIRST (HOTEL / MEAT)
====================================================== */
$stmt = $pdo->prepare("
    SELECT 
        id AS variant_id
    FROM variants
    WHERE product_id = ?
      AND is_system = 1
      AND is_deleted = 0
    ORDER BY id ASC
    LIMIT 1
");
$stmt->execute([$product_id]);
$variant_id = $stmt->fetchColumn();

/* ======================================================
   2️⃣ FALLBACK: CHEAPEST NORMAL VARIANT
====================================================== */
if (!$variant_id) {

    $stmt = $pdo->prepare("
        SELECT 
            id AS variant_id
        FROM variants
        WHERE product_id = ?
          AND is_system = 0
          AND is_deleted = 0
          AND quantity > 0
        ORDER BY selling_price ASC
        LIMIT 1
    ");
    $stmt->execute([$product_id]);
    $variant_id = $stmt->fetchColumn();
}

/* ======================================================
   3️⃣ FINAL RESPONSE
====================================================== */
if (!$variant_id) {
    echo json_encode([
        'ok' => false,
        'error' => 'No variant available'
    ]);
    exit;
}

echo json_encode([
    'ok' => true,
    'variant_id' => (int)$variant_id
]);
