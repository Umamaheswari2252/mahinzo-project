<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
// Location Management Dashboard
require_once __DIR__ . '/../db.php';
include __DIR__ . '/header.php';
?>

<style>

/* ===============================
   PAGE STYLE
   =============================== */

body {
    font-family: 'Times New Roman', serif;
    background: #eef1f5;
    margin: 0;
}

/* ===============================
   MAIN WRAPPER
   =============================== */

.container-full {
    width: 95%;
    max-width: 1200px;
    margin: 40px auto;
    min-height: calc(100vh - 260px);
}

/* ===============================
   TITLE BOX
   =============================== */

.dashboard-title {
    background: linear-gradient(135deg, #7b1fa2, #4b0d73);
    color: #fff;
    font-size: 26px;
    font-weight: 700;
    text-align: center;
    padding: 14px 25px;
    border-radius: 12px;
    width: fit-content;
    margin: 0 auto 35px auto;
}

/* ===============================
   WHITE PANEL
   =============================== */

.dashboard-panel {
    background: #f6f6f8;
    border-radius: 14px;
    padding: 35px;
    box-shadow: 0 6px 20px rgba(0,0,0,0.1);
}

/* ===============================
   CARD GRID
   =============================== */

.quick-links {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 25px;
}

/* ===============================
   CARDS
   =============================== */

.quick-links a {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;

    background: linear-gradient(135deg, #7b1fa2, #4b0d73);
    border-radius: 14px;
    padding: 28px 18px;
    text-decoration: none;
    color: #fff;

    box-shadow: 0 8px 20px rgba(0,0,0,0.15);
    transition: 0.3s;

    min-height: 140px;
    text-align: center;
}

/* Hover */

.quick-links a:hover {
    transform: translateY(-6px);
    box-shadow: 0 12px 28px rgba(0,0,0,0.2);
}

/* Icon */

.icon {
    font-size: 38px;
    margin-bottom: 10px;
}

/* Title */

.quick-links h3 {
    margin: 6px 0;
    font-size: 18px;
    font-weight: 700;
}

/* Description */

.quick-links p {
    margin: 0;
    font-size: 14px;
    opacity: 0.95;
}

/* ===============================
   RESPONSIVE
   =============================== */

@media(max-width:1100px){
    .quick-links {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width:600px){
    .quick-links {
        grid-template-columns: 1fr;
    }

    .dashboard-title {
        font-size: 22px;
    }
}

</style>

<div class="container-full">

    <div class="mhz-page-actions">
        <a href="<?php echo BASE_PATH; ?>location/dashboard.php" class="back-btn">← Back to Main Dashboard</a>
    </div>

    <div class="dashboard-title">
        📍 Location Management Dashboard
    </div>

    <div class="dashboard-panel">

        <div class="quick-links">

            <a href="mahinzo_locations.php">
                <div class="icon">🏢</div>
                <h3>Mahinzo Branches</h3>
                <p>Manage all branches</p>
            </a>
            
            <a href="location_list.php">
                <div class="icon">📍</div>
                <h3>Branch Status</h3>
                <p>View branch information</p>
            </a>
            
            <a href="location_hierarchy.php">
                <div class="icon">📋</div>
                <h3>Location Hierarchy</h3>
                <p>View detailed location structure</p>
            </a>

            <a href="godown_location.php">
                <div class="icon">🏬</div>
                <h3>Godown Locations</h3>
                <p>Add and map godown to service boundary</p>
            </a>

            <a href="pincode_management.php">
                <div class="icon">📮</div>
                <h3>Pincode Management</h3>
                <p>Manage delivery pincodes - Zepto Style</p>
            </a>

        </div>

    </div>

</div>

<?php include __DIR__ . '/footer.php'; ?>
