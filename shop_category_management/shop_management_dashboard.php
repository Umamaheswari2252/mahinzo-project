<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
// This file is now inside /shop_category_management/
// So header + footer must load from location folder
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../location/header.php';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Shop Management Dashboard - Mahinzo</title>

<style>
body {
    font-family: "Times New Roman", serif;
    background:#eef2f7;
    
}

.page-wrapper {
    max-width: 1100px;
    margin:20px auto;
    padding:20px;
}

.page-title {
    background: linear-gradient(135deg, #670a6eff, #530862db);
    color:white;
    padding:16px 20px;
    border-radius:10px;
    font-size:24px;
    font-weight:700;
    margin-bottom:20px;
    text-align:center;
    max-width: 450px;
    margin-left: auto;
    margin-right: auto;
}

.dashboard-box {
    background:white;
    padding:30px;
    border-radius:12px;
    border:1px solid #53086233;
    box-shadow:0 8px 25px rgba(0,0,0,0.08);
}

.button-grid {
    display:grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap:20px;
    margin-top:10px;
}

.menu-btn {
    background: linear-gradient(135deg, #7b1fa2, #4b0d73);
    color:white;
    padding:16px;
    border:none;
    border-radius:10px;
    font-size:16px;
    font-weight:600;
    cursor:pointer;
    transition:0.2s;
    text-align:center;
    text-decoration:none;
    display:block;
}

.menu-btn:hover {
    background:#4b0d73;
}
</style>
</head>

<body>

<div class="page-wrapper">

    <div class="page-title">Shop & Category Management</div>

    <div class="dashboard-box">

        <div class="button-grid">

            <!-- INSIDE SHOP CATEGORY MANAGEMENT MODULE -->
 <a href="<?php echo BASE_PATH; ?>shop_category_management/add_shop_category.php" class="menu-btn">
                ➕ Add New Category
            </a>
            <a href="<?php echo BASE_PATH; ?>shop_category_management/add_shops.php" class="menu-btn">
                🛍 Add New Shops
            </a>

           
<a href="<?php echo BASE_PATH; ?>shop_category_management/manage_default_categories.php" class="menu-btn">
                ⚙ Add Sub Categories (Auto Assign)
            </a>
            <a href="<?php echo BASE_PATH; ?>shop_category_management/manage_shop_categories.php" class="menu-btn">
                📂 Manage Shop Categories
            </a>

<a href="<?php echo BASE_PATH; ?>shop_category_management/product_master.php" class="menu-btn">
            📦 Product Master
        </a>

        <a href="<?php echo BASE_PATH; ?>shop_category_management/shop_product_setup.php" class="menu-btn">
            🏪 Shop Product Setup
        </a>
        
        <a href="<?php echo BASE_PATH; ?>shop_category_management/manage_banners.php" class="menu-btn">
            🎨 Manage Banners
        </a>
        

        </div>

    </div>

</div>

<?php include __DIR__ . '/../location/footer.php'; ?>
</html>
