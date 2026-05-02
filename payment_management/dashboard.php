<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
$page_title = 'Payment Management Dashboard';
require_once __DIR__ . '/../location/header.php';
?>

<style>
        body {
            background: none;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 25px;
            text-align: center;
        }

        .header h1 {
            font-size: 24px;
            margin-bottom: 5px;
            font-weight: bold;
        }

        .header p {
            font-size: 14px;
            opacity: 0.95;
        }

        .content {
            padding: 20px;
        }

        .section-title {
            font-size: 18px;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 12px;
            padding-bottom: 6px;
            border-bottom: 2px solid #667eea;
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .dashboard-card {
            background: linear-gradient(135deg, #7b1fa2 0%, #4b0d73 100%);
            border-radius: 8px;
            padding: 15px;
            text-decoration: none;
            color: white;
            transition: all 0.3s ease;
            box-shadow: 0 3px 10px rgba(75, 13, 115, 0.3);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .dashboard-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(75, 13, 115, 0.5);
        }

        .dashboard-card .icon {
            font-size: 32px;
            margin-bottom: 8px;
        }

        .dashboard-card h3 {
            font-size: 16px;
            margin-bottom: 6px;
            font-weight: bold;
        }

        .dashboard-card p {
            font-size: 12px;
            opacity: 0.95;
            line-height: 1.4;
        }

        .back-button {
            display: inline-block;
            background: linear-gradient(135deg, #7b1fa2 0%, #4b0d73 100%);
            color: white;
            padding: 8px 20px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            transition: all 0.3s ease;
            margin-bottom: 20px;
        }

        .back-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(75, 13, 115, 0.4);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            border-radius: 8px;
            padding: 12px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .stat-card .stat-icon {
            font-size: 24px;
            margin-bottom: 6px;
        }

        .stat-card .stat-label {
            font-size: 12px;
            color: #666;
            margin-bottom: 4px;
        }

        .stat-card .stat-value {
            font-size: 18px;
            font-weight: bold;
            color: #667eea;
        }

        @media (max-width: 768px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }

            .header h1 {
                font-size: 28px;
            }

            .content {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>💳 Payment Management Dashboard</h1>
            <p>Complete payment, refund, and financial tracking system</p>
        </div>

        <div class="content">
            <a href="<?php echo BASE_PATH; ?>location/dashboard.php" class="back-button">
                ← Back to Main Dashboard
            </a>

            <!-- Payment Statistics -->
            <div class="section-title">📊 Quick Stats</div>
            <div class="stats-grid">
                <?php
                try {
                    // Get payment statistics
                    $total_revenue = $pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE payment_status = 'completed'")->fetchColumn();
                    $pending_payments = $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'pending'")->fetchColumn();
                    $cod_orders = $pdo->query("SELECT COUNT(*) FROM orders WHERE is_cod = 1 AND cod_collected = 0")->fetchColumn();
                    $pending_refunds = $pdo->query("SELECT COUNT(*) FROM refunds WHERE refund_status = 'pending'")->fetchColumn();
                } catch (Exception $e) {
                    $total_revenue = 0;
                    $pending_payments = 0;
                    $cod_orders = 0;
                    $pending_refunds = 0;
                }
                ?>
                <div class="stat-card">
                    <div class="stat-icon">💰</div>
                    <div class="stat-label">Total Revenue</div>
                    <div class="stat-value">₹<?= number_format($total_revenue, 2) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">⏳</div>
                    <div class="stat-label">Pending Payments</div>
                    <div class="stat-value"><?= $pending_payments ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">📦</div>
                    <div class="stat-label">COD Pending</div>
                    <div class="stat-value"><?= $cod_orders ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">↩️</div>
                    <div class="stat-label">Refund Requests</div>
                    <div class="stat-value"><?= $pending_refunds ?></div>
                </div>
            </div>

            <!-- Payment Management Section -->
            <div class="section-title">💳 Payment Operations</div>
            <div class="dashboard-grid">
                <a href="payment_management.php" class="dashboard-card">
                    <div class="icon">💳</div>
                    <h3>Payment Management</h3>
                    <p>Track all payments, COD collection, payment methods, and financial reconciliation</p>
                </a>

                <a href="multi_payment_handler.php" class="dashboard-card">
                    <div class="icon">💰</div>
                    <h3>Multi-Payment Handler</h3>
                    <p>Manage split payments: Wallet+COD, Advance+Balance, Gift Card+Online</p>
                </a>

                <a href="refund_management.php" class="dashboard-card">
                    <div class="icon">↩️</div>
                    <h3>Refund Management</h3>
                    <p>Process refund requests, approval workflow, and refund tracking</p>
                </a>
            </div>

           

            <!-- Billing & Related Operations -->
            <div class="section-title">🧾 Billing Operations</div>
            <div class="dashboard-grid">
                <a href="<?php echo BASE_PATH; ?>billing_management/billing.php" class="dashboard-card">
                    <div class="icon">📝</div>
                    <h3>Create Bill</h3>
                    <p>Generate new bills and invoices with POS interface</p>
                </a>

                <a href="<?php echo BASE_PATH; ?>billing_management/bills.php" class="dashboard-card">
                    <div class="icon">📄</div>
                    <h3>Bill History</h3>
                    <p>View, search, and manage all saved bills</p>
                </a>
            </div>
        </div>
    </div>

<?php require_once __DIR__ . '/../location/footer.php'; ?>
