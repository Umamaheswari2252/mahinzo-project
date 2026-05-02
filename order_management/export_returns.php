<?php
require_once '../db.php';

try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_returns'");
    if ($tableCheck->rowCount() === 0) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<h3>Export Error</h3>';
        echo '<p>Returns table does not exist. Please run database upgrade script.</p>';
        echo '<a href="return_management.php">← Go Back</a>';
        exit;
    }

    // Fetch all returns with order information
    $query = "SELECT 
        r.return_number,
        r.order_id,
        o.id as order_id_ref,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        NULL as customer_email,
        r.return_type,
        r.return_status,
        r.return_reason,
        r.return_reason_category,
        r.customer_notes,
        r.admin_notes,
        r.refund_amount,
        r.inspection_status,
        r.inspection_notes,
        r.requested_at,
        r.approved_at,
        r.picked_up_at,
        r.received_at,
        r.inspected_at,
        r.completed_at,
        r.rejection_reason
    FROM order_returns r
    LEFT JOIN orders o ON r.order_id = o.id
    ORDER BY r.requested_at DESC";

    $stmt = $pdo->query($query);
    $returns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format order numbers
    foreach ($returns as &$return) {
        $return['order_number'] = generate_order_number($return['order_id'], $return['order_created_at']);
    }
    unset($return); // Break reference

    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=returns_' . date('Y-m-d_His') . '.csv');

    // Create output stream
    $output = fopen('php://output', 'w');

    // Add BOM for proper Excel UTF-8 encoding
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // Add CSV headers
    fputcsv($output, [
        'Return Number',
        'Order Number',
        'Customer Name',
        'Customer Phone',
        'Customer Email',
        'Return Type',
        'Return Status',
        'Reason',
        'Reason Category',
        'Refund Amount (₹)',
        'Inspection Status',
        'Inspection Notes',
        'Requested Date',
        'Approved Date',
        'Picked Up Date',
        'Received Date',
        'Inspected Date',
        'Completed Date',
        'Customer Notes',
        'Admin Notes',
        'Rejection Reason'
    ]);

    // Add data rows
    foreach ($returns as $return) {
        fputcsv($output, [
            $return['return_number'] ?: 'N/A',
            $return['order_number'],
            $return['customer_name'] ?: 'N/A',
            $return['customer_phone'] ?: 'N/A',
            $return['customer_email'] ?: 'N/A',
            $return['return_type'],
            $return['return_status'],
            $return['return_reason'] ?: 'N/A',
            $return['return_reason_category'] ?: 'N/A',
            number_format($return['refund_amount'], 2),
            $return['inspection_status'] ?: 'N/A',
            $return['inspection_notes'] ?: 'N/A',
            $return['requested_at'] ? date('Y-m-d H:i:s', strtotime($return['requested_at'])) : 'N/A',
            $return['approved_at'] ? date('Y-m-d H:i:s', strtotime($return['approved_at'])) : 'N/A',
            $return['picked_up_at'] ? date('Y-m-d H:i:s', strtotime($return['picked_up_at'])) : 'N/A',
            $return['received_at'] ? date('Y-m-d H:i:s', strtotime($return['received_at'])) : 'N/A',
            $return['inspected_at'] ? date('Y-m-d H:i:s', strtotime($return['inspected_at'])) : 'N/A',
            $return['completed_at'] ? date('Y-m-d H:i:s', strtotime($return['completed_at'])) : 'N/A',
            $return['customer_notes'] ?: 'N/A',
            $return['admin_notes'] ?: 'N/A',
            $return['rejection_reason'] ?: 'N/A'
        ]);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<h3>Export Error</h3>';
    echo '<p>Failed to export returns: ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<a href="return_management.php">← Go Back</a>';
}
?>
