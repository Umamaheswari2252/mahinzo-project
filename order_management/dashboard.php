<?php
require_once __DIR__ . '/../staff_management/staff_auth.php';
staff_require_login();

// Check access permission (only managers with orders_view permission)
if (!staff_has_permission('orders_view') && !staff_is_owner()) {
    header('Location: ' . BASE_PATH . 'staff_management/admin_login.php?error=' . urlencode('Access denied'));
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../location/header.php';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Order Management Dashboard - Mahinzo</title>
<style>
body {
    font-family: 'Times New Roman', Times, serif;
    background: #f5f5f5;
    margin: 0;
    padding: 0;
}
.page-wrapper {
    max-width: 1400px;
    margin: 20px auto;
    padding: 20px;
}
.page-title {
    background: white;
    color: #333;
    padding: 25px 30px;
    border-radius: 15px;
    font-size: 32px;
    font-weight: 700;
    margin-bottom: 30px;
    text-align: center;
    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
}
.section-title {
    color: #333;
    font-size: 20px;
    font-weight: 600;
    margin: 30px 0 15px 0;
    padding-left: 10px;
    border-left: 4px solid #667eea;
}
.dashboard-box {
    background: white;
    padding: 30px;
    border-radius: 15px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
    margin-bottom: 20px;
}
.button-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 20px;
    margin-top: 10px;
}
.menu-btn {
    background: linear-gradient(135deg, #7b1fa2 0%, #4b0d73 100%);
    color: white;
    padding: 25px 20px;
    border: none;
    border-radius: 12px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s;
    text-align: left;
    text-decoration: none;
    display: block;
    position: relative;
    overflow: hidden;
}
.menu-btn:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(75, 13, 115, 0.4);
}
.menu-btn h3 {
    margin: 0 0 8px 0;
    font-size: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.menu-btn p {
    margin: 0;
    font-size: 13px;
    opacity: 0.9;
    font-weight: 400;
}
</style>
</head>
<body>
<div class="page-wrapper">
    <div class="page-title">📦 Order Management Dashboard</div>
    
    <!-- Quick Stats -->
    <div class="dashboard-box" style="margin-top: 30px;">
        <h3 style="margin: 0 0 20px 0; color: #333; font-size: 22px;">📊 Quick Overview</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
            <?php
            try {
                // Get order counts
                $stmt = $pdo->query("SELECT 
                    COUNT(*) as total_orders,
                    SUM(CASE WHEN order_status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
                    SUM(CASE WHEN order_status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
                    SUM(CASE WHEN payment_status = 'pending' THEN 1 ELSE 0 END) as pending_payments,
                    SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today_orders
                FROM orders");
                $stats = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Get prebooking counts
                try {
                    $prebookingStmt = $pdo->query("SELECT 
                        COUNT(*) as total_prebookings,
                        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_prebookings
                    FROM prebookings");
                    $prebookingStats = $prebookingStmt->fetch(PDO::FETCH_ASSOC);
                } catch (PDOException $e) {
                    // Table might not exist yet
                    $prebookingStats = ['total_prebookings' => 0, 'pending_prebookings' => 0];
                }
            ?>
                <div style="background: linear-gradient(135deg, #667eea, #764ba2); color: white; padding: 20px; border-radius: 10px; text-align: center;">
                    <div style="font-size: 32px; font-weight: 700;"><?php echo $stats['total_orders'] ?: 0; ?></div>
                    <div style="font-size: 14px; opacity: 0.9;">Total Orders</div>
                </div>
                <div style="background: linear-gradient(135deg, #ffc107, #ff9800); color: white; padding: 20px; border-radius: 10px; text-align: center;">
                    <div style="font-size: 32px; font-weight: 700;"><?php echo $stats['pending_orders'] ?: 0; ?></div>
                    <div style="font-size: 14px; opacity: 0.9;">Pending Orders</div>
                </div>
                <div style="background: linear-gradient(135deg, #28a745, #20c997); color: white; padding: 20px; border-radius: 10px; text-align: center;">
                    <div style="font-size: 32px; font-weight: 700;"><?php echo $stats['delivered_orders'] ?: 0; ?></div>
                    <div style="font-size: 14px; opacity: 0.9;">Delivered</div>
                </div>
                <div style="background: linear-gradient(135deg, #17a2b8, #0dcaf0); color: white; padding: 20px; border-radius: 10px; text-align: center;">
                    <div style="font-size: 32px; font-weight: 700;"><?php echo $stats['today_orders'] ?: 0; ?></div>
                    <div style="font-size: 14px; opacity: 0.9;">Today's Orders</div>
                </div>
                <div style="background: linear-gradient(135deg, #ff6600, #ff8833); color: white; padding: 20px; border-radius: 10px; text-align: center;">
                    <div style="font-size: 32px; font-weight: 700;"><?php echo $prebookingStats['pending_prebookings'] ?: 0; ?></div>
                    <div style="font-size: 14px; opacity: 0.9;">Pending Pre-Bookings</div>
                </div>
            <?php
            } catch (PDOException $e) {
                echo '<div style="padding: 20px; color: #dc3545;">Unable to load statistics</div>';
            }
            ?>
        </div>
    
    <!-- Order Management Section -->
    <h2 class="section-title">🎯 Order Management</h2>
    <div class="dashboard-box">
        <div class="button-grid">
            <a href="order_master_list.php" class="menu-btn">
                <h3>📋 Order Master List</h3>
                <p>Unified order control center - list, details, status updates, filters and bulk actions</p>
            </a>
            
            <a href="prebooking_orders.php" class="menu-btn" style="background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);">
                <h3>📅 Pre-Booking Orders</h3>
                <p>Manage customer pre-booking requests - Confirm, reject & track delivery dates</p>
            </a>
        </div>
        <p style="margin-top: 16px; color: #6c757d; font-size: 14px;">
            Use the master list to open each order, update status, and manage the full order workflow from one place.
        </p>
    </div>

    <!-- Operations & Logistics Section -->
    <h2 class="section-title">📦 Operations & Logistics</h2>
    <div class="dashboard-box">
        <div class="button-grid">
            <a href="return_management.php" class="menu-btn">
                <h3>↩️ Return Management</h3>
                <p>RMA workflow - Returns, inspection, refund processing</p>
            </a>
            
            <a href="cancellation_management.php" class="menu-btn">
                <h3>❌ Cancellation Management</h3>
                <p>Order cancellations - Customer, system & admin requests</p>
            </a>
            
        
          

            
            <a href="order_assignment.php" class="menu-btn">
                <h3>👷 Order Assignment</h3>
                <p>Assign orders to delivery staff - Workload management</p>
            </a>
            
            <a href="shipment_management.php" class="menu-btn">
                <h3>📦 Shipment & Tracking</h3>
                <p>Courier integration - AWB, tracking, POD management</p>
            </a>

            <a href="godown_scan.php" class="menu-btn">
                <h3>🏬 Godown Bill Scan</h3>
                <p>Scan godown bill barcode and automatically mark order status as shipped</p>
            </a>
            
            <a href="bulk_operations.php" class="menu-btn">
                <h3>📦 Bulk Operations</h3>
                <p>Mass actions - Bulk status update, print, export, assign</p>
            </a>
        </div>
    </div>

    <!-- Analytics & Reports Section -->
    <h2 class="section-title">📊 Analytics & Reports</h2>
    <div class="dashboard-box">
        <div class="button-grid">
                       
            <a href="reports_generation.php" class="menu-btn">
                <h3>📈 Reports Generation</h3>
                <p>Daily/monthly sales reports, GST tax reports, CSV/PDF export</p>
            </a>
            
            <a href="sla_monitoring.php" class="menu-btn">
                <h3>⏰ SLA Monitoring</h3>
                <p>Late orders, delivery delays, performance tracking & alerts</p>
            </a>
        </div>
    </div>

    <!-- Customer Experience Section -->
    <h2 class="section-title">👥 Customer Experience</h2>
    <div class="dashboard-box">
        <div class="button-grid">
            <a href="customer_track_order.php" class="menu-btn">
                <h3>📦 Order Tracking Portal</h3>
                <p>Public order tracking page - Customer self-service tracking</p>
            </a>
            
            <a href="reviews_feedback.php" class="menu-btn">
                <h3>⭐ Reviews & Feedback</h3>
                <p>Customer ratings, reviews management & moderation</p>
            </a>
            
            <a href="notifications_management.php" class="menu-btn">
                <h3>🔔 Notifications System</h3>
                <p>Email, SMS & WhatsApp notifications - Templates & logs</p>
            </a>
            
            <a href="customer_interaction_hub.php" class="menu-btn">
                <h3>📞 Customer Interaction Hub</h3>
                <p>Direct communication - Call, WhatsApp, email, history tracking</p>
            </a>
        </div>
    </div>

    <!-- Security & Risk Management Section -->
    <h2 class="section-title">🛡️ Security & Risk Management</h2>
    <div class="dashboard-box">
        <div class="button-grid">
            <a href="fraud_detection.php" class="menu-btn">
                <h3>🛡️ Fraud Detection</h3>
                <p>Risk analysis - Suspicious orders, high-value flagging, pattern detection</p>
            </a>
        </div>
    </div>

    </div>
</div>
</body>
</html>
