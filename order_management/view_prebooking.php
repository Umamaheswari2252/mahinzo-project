<?php
/**
 * View Pre-Booking Details
 */

session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

// Check if user is logged in and is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../frontend/login.php');
    exit;
}

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    header('Location: prebooking_orders.php');
    exit;
}

// Fetch prebooking details
$query = "
    SELECT 
        p.*,
        pm.display_name as product_display_name,
        pm.tamil_name as product_tamil_name,
        pm.image_path as product_image_path,
        s.shop_name,
        s.shop_phone,
        s.area,
        s.city
    FROM prebookings p
    LEFT JOIN product_master pm ON pm.id = p.product_master_id
    LEFT JOIN shops s ON s.id = p.shop_id
    WHERE p.id = ?
";

$stmt = $pdo->prepare($query);
$stmt->execute([$id]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    header('Location: prebooking_orders.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Pre-Booking #<?= $booking['id'] ?> - Mahinzo</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            font-size: 28px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .back-btn {
            background: white;
            color: #667eea;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }

        .content {
            padding: 30px;
        }

        .status-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 12px;
        }

        .booking-id {
            font-size: 24px;
            font-weight: bold;
            color: #333;
        }

        .status-badge {
            padding: 8px 20px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-pending {
            background: #ffc107;
            color: #000;
        }

        .status-confirmed {
            background: #28a745;
            color: white;
        }

        .status-cancelled {
            background: #dc3545;
            color: white;
        }

        .status-completed {
            background: #6c757d;
            color: white;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .detail-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            border-left: 4px solid #667eea;
        }

        .detail-card h3 {
            font-size: 16px;
            color: #667eea;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e0e0e0;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .detail-label {
            font-weight: 600;
            color: #666;
        }

        .detail-value {
            color: #333;
            text-align: right;
        }

        .product-section {
            background: #fff;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 30px;
        }

        .product-display {
            display: flex;
            gap: 20px;
            align-items: start;
        }

        .product-image {
            width: 150px;
            height: 150px;
            border-radius: 12px;
            object-fit: cover;
        }

        .product-info h2 {
            font-size: 22px;
            margin-bottom: 8px;
            color: #333;
        }

        .tamil-name {
            font-size: 16px;
            color: #666;
            margin-bottom: 12px;
        }

        .product-meta {
            display: flex;
            gap: 20px;
            margin-top: 15px;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            background: #f8f9fa;
            border-radius: 8px;
            font-weight: 600;
        }

        .meta-item i {
            color: #667eea;
        }

        .action-buttons {
            display: flex;
            gap: 12px;
            margin-top: 30px;
            padding-top: 30px;
            border-top: 2px solid #e0e0e0;
        }

        .btn {
            flex: 1;
            padding: 14px 24px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-confirm {
            background: #28a745;
            color: white;
        }

        .btn-confirm:hover {
            background: #218838;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.3);
        }

        .btn-reject {
            background: #dc3545;
            color: white;
        }

        .btn-reject:hover {
            background: #c82333;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.3);
        }

        @media (max-width: 768px) {
            .details-grid {
                grid-template-columns: 1fr;
            }

            .product-display {
                flex-direction: column;
            }

            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fa fa-calendar-check"></i> Pre-Booking Details</h1>
            <a href="prebooking_orders.php" class="back-btn">← Back to List</a>
        </div>

        <div class="content">
            <div class="status-header">
                <div class="booking-id">#PB<?= str_pad($booking['id'], 6, '0', STR_PAD_LEFT) ?></div>
                <div class="status-badge status-<?= $booking['status'] ?>">
                    <?= strtoupper($booking['status']) ?>
                </div>
            </div>

            <div class="product-section">
                <h3 style="margin-bottom: 20px; color: #667eea;"><i class="fa fa-box"></i> Product Details</h3>
                <div class="product-display">
                    <img src="<?= htmlspecialchars(image_url($booking['product_image'] ?? $booking['product_image_path'] ?? '')) ?>" 
                         alt="<?= htmlspecialchars($booking['product_name']) ?>"
                         class="product-image"
                         onerror="this.src='/assets/images/no-image.png'">
                    <div class="product-info">
                        <h2><?= htmlspecialchars($booking['product_name']) ?></h2>
                        <?php if ($booking['product_tamil_name']): ?>
                            <div class="tamil-name"><?= htmlspecialchars($booking['product_tamil_name']) ?></div>
                        <?php endif; ?>
                        <div class="product-meta">
                            <div class="meta-item">
                                <i class="fa fa-weight"></i>
                                <?= number_format($booking['quantity'], 2) ?> kg
                            </div>
                            <div class="meta-item">
                                <i class="fa fa-tag"></i>
                                ₹<?= number_format($booking['unit_price'], 2) ?>/kg
                            </div>
                            <div class="meta-item">
                                <i class="fa fa-rupee-sign"></i>
                                Total: ₹<?= number_format($booking['total_amount'], 2) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="details-grid">
                <div class="detail-card">
                    <h3><i class="fa fa-user"></i> Customer Information</h3>
                    <div class="detail-row">
                        <span class="detail-label">Name:</span>
                        <span class="detail-value"><?= htmlspecialchars($booking['customer_name']) ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Phone:</span>
                        <span class="detail-value"><?= htmlspecialchars($booking['customer_phone']) ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Email:</span>
                        <span class="detail-value"><?= htmlspecialchars($booking['customer_email'] ?? 'N/A') ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Address:</span>
                        <span class="detail-value"><?= htmlspecialchars($booking['customer_address'] ?? 'N/A') ?></span>
                    </div>
                </div>

                <div class="detail-card">
                    <h3><i class="fa fa-calendar"></i> Booking Information</h3>
                    <div class="detail-row">
                        <span class="detail-label">Booking Date:</span>
                        <span class="detail-value"><?= date('d M Y, h:i A', strtotime($booking['created_at'])) ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Delivery Date:</span>
                        <span class="detail-value"><?= date('d M Y', strtotime($booking['delivery_date'])) ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Location:</span>
                        <span class="detail-value"><?= htmlspecialchars($booking['location']) ?></span>
                    </div>
                    <?php if ($booking['shop_name']): ?>
                    <div class="detail-row">
                        <span class="detail-label">Shop:</span>
                        <span class="detail-value"><?= htmlspecialchars($booking['shop_name']) ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($booking['special_instructions']): ?>
            <div class="detail-card" style="grid-column: 1 / -1;">
                <h3><i class="fa fa-comment"></i> Special Instructions</h3>
                <p style="margin-top: 10px; color: #333;"><?= htmlspecialchars($booking['special_instructions']) ?></p>
            </div>
            <?php endif; ?>

            <?php if ($booking['status'] === 'pending'): ?>
            <div class="action-buttons">
                <button class="btn btn-confirm" onclick="confirmBooking(<?= $booking['id'] ?>)">
                    <i class="fa fa-check-circle"></i> Confirm Pre-Booking
                </button>
                <button class="btn btn-reject" onclick="rejectBooking(<?= $booking['id'] ?>)">
                    <i class="fa fa-times-circle"></i> Reject Pre-Booking
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function confirmBooking(id) {
            if (!confirm('Are you sure you want to confirm this pre-booking?')) {
                return;
            }

            fetch('ajax_update_prebooking_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    id: id,
                    status: 'confirmed'
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('✅ Pre-booking confirmed successfully!');
                    window.location.href = 'prebooking_orders.php';
                } else {
                    alert('❌ ' + (data.message || 'Failed to confirm pre-booking'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('❌ An error occurred. Please try again.');
            });
        }

        function rejectBooking(id) {
            const reason = prompt('Enter reason for rejection (optional):');
            if (reason === null) return;

            fetch('ajax_update_prebooking_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    id: id,
                    status: 'cancelled',
                    reason: reason
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('✅ Pre-booking rejected successfully!');
                    window.location.href = 'prebooking_orders.php';
                } else {
                    alert('❌ ' + (data.message || 'Failed to reject pre-booking'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('❌ An error occurred. Please try again.');
            });
        }
    </script>
</body>
</html>
