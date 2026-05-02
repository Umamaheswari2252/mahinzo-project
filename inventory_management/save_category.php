<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: add_category.php");
    exit;
}

$name = trim($_POST['name'] ?? '');

if ($name === '') {
    header("Location: add_category.php?error=Category name is required");
    exit;
}

// Check if exists
$existing = getCategoryByName($pdo, $name);

if ($existing) {
    header("Location: add_category.php?error=Category already exists");
    exit;
}

try {
    // New prefix system (match your new logic)
    $prefix = generateCategoryPrefix($name, 3);
    $base_barcode = $prefix . "000";

    $stmt = $pdo->prepare("
        INSERT INTO categories (name, code, base_barcode)
        VALUES (:name, :code, :base)
    ");

    $stmt->execute([
        ':name' => $name,
        ':code' => $prefix,
        ':base' => $base_barcode
    ]);

    $newId = $pdo->lastInsertId();

    // ⭐ AUDIT LOG ⭐
    log_action($pdo, "category", "add", $newId, [
        "name" => $name,
        "prefix" => $prefix,
        "base_barcode" => $base_barcode
    ]);

    header("Location: add_category.php?success=Category Added Successfully");
    exit;

} catch (Exception $e) {
    $msg = urlencode("Error: " . $e->getMessage());
    header("Location: add_category.php?error=$msg");
    exit;
}
