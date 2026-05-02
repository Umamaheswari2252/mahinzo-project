<?php
require_once '../db.php';

try {
    // Check if order_refunds table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_refunds'");
    if ($tableCheck->rowCount() === 0) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<h3>Export Error</h3>';
        echo '<p>Refunds table does not exist. Please run database upgrade script.</p>';
        echo '<a href="refund_management.php">← Go Back</a>';
        exit;
    }

    // Fetch all refunds with order information
    $query = "SELECT 
        r.refund_number,
        r.order_id,
        o.id as order_id,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        o.customer_email,
        r.refund_amount,
        r.refund_type,
        r.status,
        r.reason,
        r.customer_note,
        r.admin_notes,
        r.refund_method,
        r.transaction_reference,
        r.created_at,
        r.processed_at,
        r.completed_at,
        r.processed_by
    FROM order_refunds r
    LEFT JOIN orders o ON r.order_id = o.id
    ORDER BY r.created_at DESC";

    $stmt = $pdo->query($query);
    $refunds = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Generate order numbers
    foreach ($refunds as &$refund) {
        $refund['order_number'] = generate_order_number($refund['order_id'], $refund['order_created_at']);
    }
    unset($refund);

    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=refunds_' . date('Y-m-d_His') . '.csv');

    // Create output stream
    $output = fopen('php://output', 'w');

    // Add BOM for proper Excel UTF-8 encoding
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // Add CSV headers
    fputcsv($output, [
        'Refund Number',
        'Order Number',
        'Customer Name',
        'Customer Phone',
        'Customer Email',
        'Refund Amount (₹)',
        'Refund Type',
        'Status',
        'Reason',
        'Customer Note',
        'Refund Method',
        'Transaction Reference',
        'Request Date',
        'Processed Date',
        'Completed Date',
        'Processed By',
        'Admin Notes'
    ]);

    // Add data rows
    foreach ($refunds as $refund) {
        fputcsv($output, [
            $refund['refund_number'] ?: '#' . $refund['id'],
            $refund['order_number'] ?: '#' . $refund['order_id'],
            $refund['customer_name'] ?: 'N/A',
            $refund['customer_phone'] ?: 'N/A',
            $refund['customer_email'] ?: 'N/A',
            number_format($refund['refund_amount'], 2),
            ucfirst($refund['refund_type']),
            ucfirst($refund['status']),
            $refund['reason'] ?: 'N/A',
            $refund['customer_note'] ?: 'N/A',
            $refund['refund_method'] ?: 'N/A',
            $refund['transaction_reference'] ?: 'N/A',
            date('Y-m-d H:i:s', strtotime($refund['created_at'])),
            $refund['processed_at'] ? date('Y-m-d H:i:s', strtotime($refund['processed_at'])) : 'N/A',
            $refund['completed_at'] ? date('Y-m-d H:i:s', strtotime($refund['completed_at'])) : 'N/A',
            $refund['processed_by'] ?: 'N/A',
            $refund['admin_notes'] ?: 'N/A'
        ]);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<h3>Export Error</h3>';
    echo '<p>Failed to export refunds: ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<a href="refund_management.php">← Go Back</a>';
}
?>
