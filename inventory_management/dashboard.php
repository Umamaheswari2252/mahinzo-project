<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
// Inventory Management
include __DIR__ . '/../includes/header.php';
?>

<style>
/* Use Times New Roman */
body {
    font-family: 'Times New Roman', Times, serif;
    background: #f4f6f9;
    margin: 0;
}

/* Container */
.container-full {
    width: 95%;
    max-width: 1200px;
    margin: 30px auto;
    padding: 20px;
    box-sizing: border-box;
}

/* Heading */
h2 {
    text-align: center;
    margin-bottom: 40px;
    color: #2c1468;
    font-size: 30px;
    font-weight: 700;
}

/* Quick Links Grid */
.quick-links {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 25px;
}

/* Dashboard Cards */
.quick-links a {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #670a6eff 0%, #530862db 100%);
    border-radius: 14px;
    padding: 30px 20px;
    text-decoration: none;
    color: #fff;
    box-shadow: 0 6px 18px rgba(0,0,0,0.12);
    transition: transform 0.3s, box-shadow 0.3s, background 0.3s;
    min-height: 150px;
    text-align: center;
}

/* Hover */
.quick-links a:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.18);
    background: linear-gradient(135deg, #3a07709c 0%, #4a0e5eff 100%);
}


/* Titles */
.quick-links a h3 {
    margin: 12px 0 5px 0;
    font-size: 20px;
    font-weight: 600;
}

/* Descriptions */
.quick-links a p {
    margin: 0;
    font-size: 14px;
    color: rgba(255,255,255,0.95);
}

/* Icons */
.quick-links a .icon {
    font-size: 36px;
    margin-bottom: 10px;
}

/* Responsive */
@media(max-width:1024px){
    h2 { font-size: 26px; }
    .quick-links a { padding: 25px 15px; }
    .quick-links a h3 { font-size: 18px; }
    .quick-links a p { font-size: 13px; }
}

@media(max-width:768px){
    h2 { font-size: 22px; margin-bottom: 25px; }
    .quick-links { gap: 18px; }
    .quick-links a { padding: 20px 12px; min-height: 130px; }
    .quick-links a h3 { font-size: 16px; }
    .quick-links a p { font-size: 12px; }
}
</style>

<div class="container-full">

    <h2>
        <?php
        if (!empty($_GET['location_id'])) {
            // Fetch location name from DB
            require_once __DIR__ . '/../db.php';
            $stmt = $pdo->prepare("SELECT location_name FROM locations WHERE location_id = ? LIMIT 1");
            $stmt->execute([$_GET['location_id']]);
            $locName = $stmt->fetchColumn();
            if ($locName) {
                echo htmlspecialchars($locName) . ' — Inventory Management';
            } else {
                echo 'Inventory Management';
            }
        } else {
            echo 'Inventory Management';
        }
        ?>
    </h2>
    <div class="quick-links">
        <a href="inventory_dashboard.php">
            <span class="icon">📊</span>
            <h3>Inventory Management Dashboard</h3>
            <p>View stock & items</p>
        </a>
        <a href="print_barcodes.php">
            <span class="icon">🎫</span>
            <h3>Print Barcode</h3>
            <p>Print auto generated labels</p>
        </a>
        <a href="scanner_test.php">
            <span class="icon">📷</span>
            <h3>Scanner Test</h3>
            <p>Test barcode scanning</p>
        </a>
    
    </div>


    <?php if (!empty($_GET['location_id'])): ?>
    <div style="text-align:center; margin: 18px 0 0 0;">
        <a href="<?php echo BASE_PATH; ?>location/mahinzo_locations.php" class="btn btn-outline" style="font-weight:600;padding:10px 22px;border-radius:8px;background:#fff;color:#5b2bb4;border:2px solid #5b2bb4;text-decoration:none;">
            &larr; Back to Locations
        </a>
    </div>
    <?php endif; ?>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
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
