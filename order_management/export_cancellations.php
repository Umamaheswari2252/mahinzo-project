<?php
require_once '../db.php';

try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_cancellations'");
    if ($tableCheck->rowCount() === 0) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<h3>Export Error</h3>';
        echo '<p>Cancellations table does not exist. Please run database upgrade script.</p>';
        echo '<a href="cancellation_management.php">← Go Back</a>';
        exit;
    }

    // Get filter parameters
    $source = $_GET['source'] ?? '';
    $status = $_GET['status'] ?? '';
    $category = $_GET['category'] ?? '';
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';

    // Build query with filters
    $query = "SELECT 
        c.*,
        COALESCE(c.reason_category, c.cancellation_category) AS reason_category,
        COALESCE(c.reason, c.cancellation_reason) AS reason,
        COALESCE(c.status,
            CASE
                WHEN c.refund_completed = 1 THEN 'Refunded'
                WHEN c.refund_initiated = 1 THEN 'Approved'
                ELSE 'Pending'
            END
        ) AS status,
        COALESCE(c.refund_status,
            CASE
                WHEN c.refund_completed = 1 THEN 'completed'
                WHEN c.refund_initiated = 1 THEN 'initiated'
                ELSE 'pending'
            END
        ) AS refund_status,
        o.id as order_id,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        NULL as customer_email,
        o.total_amount
    FROM order_cancellations c
    LEFT JOIN orders o ON c.order_id = o.id
    WHERE 1=1";

    $params = [];

    if ($source) {
        $query .= " AND c.cancelled_by = ?";
        $params[] = $source;
    }

    if ($status) {
        $query .= " AND c.status = ?";
        $params[] = ucfirst($status);
    }

    if ($category) {
        $query .= " AND c.reason_category = ?";
        $params[] = $category;
    }

    if ($dateFrom) {
        $query .= " AND DATE(c.cancelled_at) >= ?";
        $params[] = $dateFrom;
    }

    if ($dateTo) {
        $query .= " AND DATE(c.cancelled_at) <= ?";
        $params[] = $dateTo;
    }

    $query .= " ORDER BY c.cancelled_at DESC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $cancellations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format order numbers
    foreach ($cancellations as &$cancellation) {
        $cancellation['order_number'] = generate_order_number($cancellation['order_id'], $cancellation['order_created_at']);
    }
    unset($cancellation); // Break reference

    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=cancellations_' . date('Y-m-d_His') . '.csv');

    // Create output stream
    $output = fopen('php://output', 'w');

    // Add BOM for proper Excel UTF-8 encoding
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // Add CSV headers
    fputcsv($output, [
        'Order Number',
        'Customer Name',
        'Customer Phone',
        'Customer Email',
        'Cancelled By',
        'Status',
        'Reason Category',
        'Detailed Reason',
        'Order Amount (₹)',
        'Refund Amount (₹)',
        'Refund Status',
        'Cancelled Date',
        'Approved Date',
        'Admin Notes',
        'Rejection Reason'
    ]);

    // Add data rows
    foreach ($cancellations as $cancellation) {
        fputcsv($output, [
            $cancellation['order_number'],
            $cancellation['customer_name'] ?: 'N/A',
            $cancellation['customer_phone'] ?: 'N/A',
            $cancellation['customer_email'] ?: 'N/A',
            ucfirst($cancellation['cancelled_by']),
            $cancellation['status'],
            $cancellation['reason_category'] ?: 'N/A',
            $cancellation['reason'] ?: 'N/A',
            number_format($cancellation['total_amount'], 2),
            number_format($cancellation['refund_amount'], 2),
            $cancellation['refund_status'] ?: 'N/A',
            $cancellation['cancelled_at'] ? date('Y-m-d H:i:s', strtotime($cancellation['cancelled_at'])) : 'N/A',
            $cancellation['approved_at'] ? date('Y-m-d H:i:s', strtotime($cancellation['approved_at'])) : 'N/A',
            $cancellation['admin_notes'] ?: 'N/A',
            $cancellation['rejection_reason'] ?: 'N/A'
        ]);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<h3>Export Error</h3>';
    echo '<p>Failed to export cancellations: ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<a href="cancellation_management.php">← Go Back</a>';
}
?>
