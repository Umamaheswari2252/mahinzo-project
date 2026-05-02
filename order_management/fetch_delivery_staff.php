<?php
require_once '../db.php';

header('Content-Type: application/json');

try {
    $statusFilter = $_GET['status'] ?? '';

    // Check if delivery_staff table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'delivery_staff'");
    $tableExists = $tableCheck->rowCount() > 0;

    if (!$tableExists) {
        // Return mock data if table doesn't exist
        $mockStaff = [
            [
                'id' => 1,
                'name' => 'Rajesh Kumar',
                'phone' => '9876543210',
                'email' => 'rajesh@mahinzo.com',
                'zone' => 'North',
                'status' => 'active',
                'current_orders' => 3
            ],
            [
                'id' => 2,
                'name' => 'Priya Sharma',
                'phone' => '9876543211',
                'email' => 'priya@mahinzo.com',
                'zone' => 'South',
                'status' => 'active',
                'current_orders' => 5
            ],
            [
                'id' => 3,
                'name' => 'Amit Patel',
                'phone' => '9876543212',
                'email' => 'amit@mahinzo.com',
                'zone' => 'East',
                'status' => 'busy',
                'current_orders' => 8
            ]
        ];

        if ($statusFilter) {
            $mockStaff = array_filter($mockStaff, function($s) use ($statusFilter) {
                return $s['status'] === $statusFilter;
            });
        }

        echo json_encode([
            'success' => true,
            'staff' => array_values($mockStaff),
            'active_count' => count(array_filter($mockStaff, fn($s) => $s['status'] === 'active'))
        ]);
        exit;
    }

    // Build query with filter
    $query = "SELECT 
        ds.*,
        ds.service_zone as assigned_zone,
        COUNT(DISTINCT CASE
            WHEN oa.is_active = 1
             AND LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) NOT IN ('delivered', 'cancelled', 'returned')
             AND COALESCE(o.delivery_status, 'Pending') NOT IN ('Delivered', 'Returned')
            THEN oa.id
            ELSE NULL
        END) as current_orders
    FROM delivery_staff ds
    LEFT JOIN order_assignments oa ON ds.id = oa.delivery_staff_id
    LEFT JOIN orders o ON o.id = oa.order_id
    WHERE 1=1";

    $params = [];

    if ($statusFilter) {
        $query .= " AND LOWER(ds.status) = LOWER(?)";
        $params[] = $statusFilter;
    }

    $query .= " GROUP BY ds.id ORDER BY current_orders ASC, ds.full_name ASC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $staff = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $activeCount = 0;
    foreach ($staff as $s) {
        if (in_array(strtolower($s['status']), ['active', 'on delivery'], true)) {
            $activeCount++;
        }
    }

    echo json_encode([
        'success' => true,
        'staff' => $staff,
        'active_count' => $activeCount
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
