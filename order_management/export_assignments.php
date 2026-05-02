<?php
require_once '../db.php';
require_once '../includes/delivery_workflow.php';

try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_assignments'");
    if ($tableCheck->rowCount() === 0) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<h3>Export Error</h3>';
        echo '<p>Assignments table does not exist.</p>';
        echo '<a href="order_assignment.php">← Go Back</a>';
        exit;
    }

    // Fetch all assignments
    $query = "SELECT 
        oa.*,
        o.id as order_id,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        o.address as delivery_address,
        o.total_amount,
        o.order_status,
        o.delivery_status,
        o.delivery_completed_at as completed_at,
        ds.full_name as staff_name,
        ds.phone_primary as staff_phone,
        ds.service_zone as staff_zone
    FROM order_assignments oa
    LEFT JOIN orders o ON oa.order_id = o.id
    LEFT JOIN delivery_staff ds ON oa.delivery_staff_id = ds.id
    ORDER BY oa.assigned_at DESC";

    $stmt = $pdo->query($query);
    $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format order numbers
    foreach ($assignments as &$assignment) {
        $assignment['order_number'] = generate_order_number($assignment['order_id'], $assignment['order_created_at']);
    }
    unset($assignment); // Break reference

    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=order_assignments_' . date('Y-m-d_His') . '.csv');

    // Create output stream
    $output = fopen('php://output', 'w');

    // Add BOM for proper Excel UTF-8 encoding
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // Add CSV headers
    fputcsv($output, [
        'Order Number',
        'Customer Name',
        'Customer Phone',
        'Delivery Address',
        'Order Amount (₹)',
        'Staff Name',
        'Staff Phone',
        'Staff Zone',
        'Assignment Status',
        'Assigned Date',
        'Accepted Date',
        'Completed Date',
        'Notes',
        'Reassignment Reason'
    ]);

    // Add data rows
    foreach ($assignments as $assignment) {
        $status = 'Inactive';
        if (!empty($assignment['rejected_at'])) {
            $status = 'Rejected';
        } elseif (in_array($assignment['delivery_status'] ?? 'Pending', ['Delivered', 'Returned'], true)
            || in_array(mhnz_normalize_order_status($assignment['order_status'] ?? ''), ['delivered', 'returned', 'cancelled'], true)) {
            $status = 'Completed';
        } elseif (!empty($assignment['accepted_at']) && (int) ($assignment['is_active'] ?? 0) === 1) {
            $status = 'Accepted';
        } elseif ((int) ($assignment['is_active'] ?? 0) === 1) {
            $status = 'Assigned';
        }

        fputcsv($output, [
            $assignment['order_number'],
            $assignment['customer_name'] ?: 'N/A',
            $assignment['customer_phone'] ?: 'N/A',
            $assignment['delivery_address'] ?: 'N/A',
            number_format($assignment['total_amount'], 2),
            $assignment['staff_name'] ?: 'N/A',
            $assignment['staff_phone'] ?: 'N/A',
            $assignment['staff_zone'] ?: 'N/A',
            $status,
            $assignment['assigned_at'] ? date('Y-m-d H:i:s', strtotime($assignment['assigned_at'])) : 'N/A',
            $assignment['accepted_at'] ? date('Y-m-d H:i:s', strtotime($assignment['accepted_at'])) : 'N/A',
            $assignment['completed_at'] ? date('Y-m-d H:i:s', strtotime($assignment['completed_at'])) : 'N/A',
            $assignment['assignment_notes'] ?: 'N/A',
            $assignment['unassign_reason'] ?: 'N/A'
        ]);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<h3>Export Error</h3>';
    echo '<p>Failed to export assignments: ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<a href="order_assignment.php">← Go Back</a>';
}
?>
