<?php
require_once __DIR__ . '/../db.php';

$id = (int)($_GET['id'] ?? 0);
$shop_id = isset($_GET['shop_id']) ? (int)$_GET['shop_id'] : 0;

if ($id <= 0) {
    echo json_encode([]);
    exit;
}

// ✅ Fetch product with shop-customized fields
// Product Master = Base template (food_type, cuisine, brand, GST, etc.)
// Shop Products = Shop-specific overrides (prep_time, meal_type, spice_level, plate_type, serving_count, etc.)
$stmt = $pdo->prepare("
    SELECT 
        pm.*,
        COALESCE(sp.shop_display_name, pm.display_name) AS display_name,
        COALESCE(sp.shop_description, pm.description) AS description,
        sp.shop_notes,
        sp.hotel_prep_time,
        sp.hotel_meal_type,
        sp.hotel_spice_level,
        sp.hotel_kitchen_notes,
        sp.hotel_plate_type,
        sp.hotel_serving_count,
        sp.bakery_pack_type,
        sp.bakery_units_per_pack,
        sp.grocery_shelf_life_days,
        sp.meat_cleaning_option,
        sp.meat_pack_unit,
        sp.meat_cut_type,
        c.category_name AS sub_category_name,
        c.shop_type AS main_category_name,
        c.shop_type AS category_name
    FROM product_master pm
    LEFT JOIN default_shop_categories c ON c.id = pm.category_id
    LEFT JOIN shop_products sp ON sp.product_id = pm.id AND sp.shop_id = ?
    WHERE pm.id = ? 
    LIMIT 1
");
$stmt->execute([$shop_id, $id]);

$product = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode($product ?: []);
