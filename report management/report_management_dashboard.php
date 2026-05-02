<?php
// Report Management Dashboard
require_once __DIR__ . '/../db.php';
$page_title = 'Report Management Dashboard';
require_once __DIR__ . '/../location/header.php';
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
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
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

  

    <div class="dashboard-title">
        📊 Report Management Dashboard
    </div>

    <div class="dashboard-panel">

        <div class="quick-links">

            <a href="reports.php">
                <div class="icon">📈</div>
                <h3>Sales Reports</h3>
                <p>View billing summaries, payment mix, and detailed bill analytics</p>
            </a>

            <a href="analytics_dashboard.php">
                <div class="icon">AR</div>
                <h3>Analytics Reports</h3>
                <p>Review order trends, revenue charts, status distribution, and top performers</p>
            </a>

            <a href="audit_log.php">
                <div class="icon">📝</div>
                <h3>Audit Log</h3>
                <p>Track create, edit, delete, and system activity records in one place</p>
            </a>

        </div>

    </div>

</div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
