<?php
require_once '../db.php';
require_once '../includes/delivery_workflow.php';

header('Content-Type: application/json');

try {
    mhnz_reconcile_delivery_assignments($pdo);

    // Check if order_assignments table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_assignments'");
    $tableExists = $tableCheck->rowCount() > 0;

    if (!$tableExists) {
        echo json_encode([
            'success' => true,
            'assignments' => [],
            'stats' => [
                'unassigned_count' => 0,
                'assigned_count' => 0,
                'accepted_count' => 0,
                'rejected_count' => 0,
                'total_count' => 0
            ]
        ]);
        exit;
    }

    // Fetch all assignments
    $query = "SELECT 
        oa.*,
        o.id as order_id,
        o.customer_name,
        o.customer_phone,
        o.order_status,
        o.delivery_status,
        o.delivery_completed_at as completed_at,
        ds.full_name as staff_name,
        ds.phone_primary as staff_phone,
        ds.service_zone as staff_zone,
        CASE
            WHEN oa.rejected_at IS NOT NULL THEN 'Rejected'
            WHEN COALESCE(o.delivery_status, 'Pending') IN ('Delivered', 'Returned')
              OR LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) IN ('delivered', 'returned', 'cancelled')
              THEN 'Completed'
            WHEN oa.accepted_at IS NOT NULL AND oa.is_active = 1 THEN 'Accepted'
            WHEN oa.is_active = 1 THEN 'Assigned'
            ELSE 'Inactive'
        END as status
    FROM order_assignments oa
    LEFT JOIN orders o ON oa.order_id = o.id
    LEFT JOIN delivery_staff ds ON oa.delivery_staff_id = ds.id
    ORDER BY oa.assigned_at DESC";

    $stmt = $pdo->query($query);
    $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Calculate statistics
    $stats = [
        'unassigned_count' => 0,
        'assigned_count' => 0,
        'accepted_count' => 0,
        'rejected_count' => 0,
        'total_count' => count($assignments)
    ];

    // Count unassigned orders
    $unassignedQuery = "SELECT COUNT(*) as count FROM orders o
        LEFT JOIN order_assignments oa ON o.id = oa.order_id AND oa.is_active = 1
        WHERE LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) IN ('packed', 'ready_for_delivery', 'assigned_for_delivery')
          AND COALESCE(o.delivery_status, 'Pending') NOT IN ('Delivered', 'Returned')
          AND oa.id IS NULL";
    $unassignedStmt = $pdo->query($unassignedQuery);
    $unassignedResult = $unassignedStmt->fetch(PDO::FETCH_ASSOC);
    $stats['unassigned_count'] = $unassignedResult['count'];

    foreach ($assignments as $assignment) {
        $status = strtolower($assignment['status']);
        if ($status === 'assigned') {
            $stats['assigned_count']++;
        } elseif ($status === 'accepted') {
            $stats['accepted_count']++;
        } elseif ($status === 'rejected') {
            $stats['rejected_count']++;
        }
    }

    echo json_encode([
        'success' => true,
        'assignments' => $assignments,
        'stats' => $stats
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
