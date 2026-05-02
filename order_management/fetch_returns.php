<?php
require_once '../db.php';

header('Content-Type: application/json');

try {
    // Check if order_returns table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_returns'");
    $tableExists = $tableCheck->rowCount() > 0;

    if (!$tableExists) {
        echo json_encode([
            'success' => true,
            'returns' => [],
            'stats' => [
                'requested_count' => 0,
                'approved_count' => 0,
                'pickedup_count' => 0,
                'inspecting_count' => 0,
                'completed_count' => 0,
                'rejected_count' => 0
            ]
        ]);
        exit;
    }

    // Fetch all returns with order information
    $query = "SELECT 
        r.*,
        o.id as order_id,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        NULL as customer_email
    FROM order_returns r
    LEFT JOIN orders o ON r.order_id = o.id
    ORDER BY r.requested_at DESC";

    $stmt = $pdo->query($query);
    $returns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format order numbers
    foreach ($returns as &$return) {
        $return['order_number'] = generate_order_number($return['order_id'], $return['order_created_at']);
        $return['status_key'] = normalize_return_status($return['return_status'] ?? '');
    }
    unset($return); // Break reference

    // Calculate statistics
    $stats = [
        'requested_count' => 0,
        'approved_count' => 0,
        'pickedup_count' => 0,
        'inspecting_count' => 0,
        'completed_count' => 0,
        'rejected_count' => 0
    ];

    foreach ($returns as $return) {
        $status = $return['status_key'];
        
        switch ($status) {
            case 'requested':
                $stats['requested_count']++;
                break;
            case 'approved':
                $stats['approved_count']++;
                break;
            case 'picked_up':
                $stats['pickedup_count']++;
                break;
            case 'inspecting':
                $stats['inspecting_count']++;
                break;
            case 'refund_initiated':
            case 'completed':
            case 'accepted':
                $stats['completed_count']++;
                break;
            case 'rejected':
            case 'rejected_after_inspection':
                $stats['rejected_count']++;
                break;
        }
    }

    echo json_encode([
        'success' => true,
        'returns' => $returns,
        'stats' => $stats
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}

function normalize_return_status(string $status): string
{
    return str_replace([' ', '-'], '_', strtolower(trim($status)));
}
?>
