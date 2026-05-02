<?php
require_once '../db.php';

try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_shipments'");
    if ($tableCheck->rowCount() === 0) {
        header('Content-Type: text/html; charset=utf-8');
        echo '<h3>Export Error</h3>';
        echo '<p>Shipments table does not exist.</p>';
        echo '<a href="shipment_management.php">← Go Back</a>';
        exit;
    }

    // Get filter parameters
    $courier = $_GET['courier'] ?? '';
    $status = $_GET['status'] ?? '';
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';

    // Build query with filters
    $query = "SELECT 
        s.*,
        o.id as order_id,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        NULL as customer_email,
        o.address as delivery_address,
        NULL as delivery_pincode,
        NULL as delivery_city
    FROM order_shipments s
    LEFT JOIN orders o ON s.order_id = o.id
    WHERE 1=1";

    $params = [];

    if ($courier) {
        $query .= " AND s.courier_partner = ?";
        $params[] = $courier;
    }

    if ($status) {
        $query .= " AND LOWER(s.shipment_status) = ?";
        $params[] = strtolower($status);
    }

    if ($dateFrom) {
        $query .= " AND DATE(s.created_at) >= ?";
        $params[] = $dateFrom;
    }

    if ($dateTo) {
        $query .= " AND DATE(s.created_at) <= ?";
        $params[] = $dateTo;
    }

    $query .= " ORDER BY s.created_at DESC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $shipments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format order numbers
    foreach ($shipments as &$shipment) {
        $shipment['order_number'] = generate_order_number($shipment['order_id'], $shipment['order_created_at']);
    }
    unset($shipment); // Break reference

    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=shipments_' . date('Y-m-d_His') . '.csv');

    // Create output stream
    $output = fopen('php://output', 'w');

    // Add BOM for proper Excel UTF-8 encoding
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // Add CSV headers
    fputcsv($output, [
        'AWB Number',
        'Tracking ID',
        'Order Number',
        'Customer Name',
        'Customer Phone',
        'Delivery Address',
        'City',
        'Pincode',
        'Courier Partner',
        'Shipping Method',
        'Weight (kg)',
        'Shipment Status',
        'Current Location',
        'Created Date',
        'Pickup Scheduled',
        'Estimated Delivery',
        'Delivered Date',
        'Shipment Notes'
    ]);

    // Add data rows
    foreach ($shipments as $shipment) {
        fputcsv($output, [
            $shipment['awb_number'] ?: 'N/A',
            $shipment['tracking_id'] ?: 'N/A',
            $shipment['order_number'],
            $shipment['customer_name'] ?: 'N/A',
            $shipment['customer_phone'] ?: 'N/A',
            $shipment['delivery_address'] ?: 'N/A',
            $shipment['delivery_city'] ?: 'N/A',
            $shipment['delivery_pincode'] ?: 'N/A',
            ucfirst($shipment['courier_partner']),
            ucfirst($shipment['shipping_method']),
            number_format($shipment['weight_kg'], 2),
            $shipment['shipment_status'],
            $shipment['current_location'] ?: 'N/A',
            $shipment['created_at'] ? date('Y-m-d H:i:s', strtotime($shipment['created_at'])) : 'N/A',
            $shipment['pickup_scheduled_at'] ? date('Y-m-d', strtotime($shipment['pickup_scheduled_at'])) : 'N/A',
            $shipment['estimated_delivery_date'] ? date('Y-m-d', strtotime($shipment['estimated_delivery_date'])) : 'N/A',
            $shipment['delivered_at'] ? date('Y-m-d H:i:s', strtotime($shipment['delivered_at'])) : 'N/A',
            $shipment['shipment_notes'] ?: 'N/A'
        ]);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<h3>Export Error</h3>';
    echo '<p>Failed to export shipments: ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<a href="shipment_management.php">← Go Back</a>';
}
?>
