<?php
require_once __DIR__ . '/../includes/header.php';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Inventory Dashboard - Mahinzo</title>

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
}

.dashboard-box {
    background:white;
    padding:25px;
    border-radius:12px;
    border:1px solid #53086233;
    box-shadow:0 8px 25px rgba(0,0,0,0.08);
    margin-bottom:20px;
}

.section-title {
    font-size:18px;
    font-weight:700;
    margin-bottom:10px;
    color:#530862;
}

.button-grid {
    display:grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap:18px;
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

    <div class="page-title">
        <?php
        $locationName = '';
        if (!empty($_GET['location_id'])) {
            require_once __DIR__ . '/../db.php';
            $stmt = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
            $stmt->execute([$_GET['location_id']]);
            $locationName = $stmt->fetchColumn();
        }
        echo $locationName ? htmlspecialchars($locationName) . ' - Inventory Management Dashboard' : 'Inventory Management Dashboard';
        ?>
    </div>

    <!-- =========================
         ADD PRODUCT PAGES
    ========================== -->
    <div class="dashboard-box">

        <div class="section-title">Add Product Pages</div>

        <div class="button-grid">

            <a href="add_product.php" class="menu-btn">
                ➕ Add Product for Common Categories
            </a>

            <a href="add_hotel_item.php" class="menu-btn">
                🍽️ Add Hotel & Snacks Items
            </a>
            
            

        </div>

    </div>


    <!-- =========================
         INVENTORY OPERATIONS
    ========================== -->
    <div class="dashboard-box">

        <div class="section-title">Inventory Operations</div>

        <div class="button-grid">

         <a href="unified_inventory.php" class="menu-btn" style="background: linear-gradient(135deg, #7b1fa2, #4b0d73); font-weight: 700;">
                📦 Stock Detail Reports (All Categories)
            </a>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
<script>
// Update all navigation links to include location_id if present in URL
document.addEventListener('DOMContentLoaded', function() {
    function getLocationId() {
        var m = window.location.search.match(/[?&]location_id=(\d+)/);
        return m ? m[1] : null;
    }
    var locationId = getLocationId();
    if (!locationId) return;
    document.querySelectorAll('a').forEach(function(link) {
        var href = link.getAttribute('href');
        if (!href || href.startsWith('javascript:') || href.startsWith('#') || href.startsWith('mailto:')) return;
        if (href.indexOf('location_id=') !== -1) return;
        if (href.match(/^(http|https|\/)/) && !href.includes('mahinzo/')) return;
        if (href.endsWith('.php')) {
            link.setAttribute('href', href + (href.indexOf('?') === -1 ? '?' : '&') + 'location_id=' + locationId);
        }
    });
});
</script>
</body>
</html>
