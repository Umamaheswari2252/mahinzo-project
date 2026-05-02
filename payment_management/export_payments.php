<?php
require_once '../db.php';

try {
    // Fetch all orders with payment information
    $query = "SELECT 
        id,
        order_number,
        customer_name,
        customer_phone,
        customer_email,
        total_amount,
        payment_method,
        payment_status,
        order_status,
        created_at,
        razorpay_payment_id,
        razorpay_order_id,
        is_cod,
        cod_collected,
        cod_collected_at
    FROM orders
    ORDER BY created_at DESC";

    $stmt = $pdo->query($query);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=payments_' . date('Y-m-d_His') . '.csv');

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
        'Amount (₹)',
        'Payment Method',
        'Payment Status',
        'Order Status',
        'COD Collected',
        'COD Collection Date',
        'Transaction ID',
        'Order Date'
    ]);

    // Add data rows
    foreach ($payments as $payment) {
        $displayOrderNumber = generate_order_number(
            (int) ($payment['id'] ?? 0),
            $payment['created_at'] ?? null
        );

        fputcsv($output, [
            $displayOrderNumber,
            $payment['customer_name'] ?: 'N/A',
            $payment['customer_phone'] ?: 'N/A',
            $payment['customer_email'] ?: 'N/A',
            number_format($payment['total_amount'], 2),
            $payment['payment_method'],
            $payment['payment_status'],
            $payment['order_status'],
            $payment['payment_method'] === 'COD' ? ($payment['cod_collected'] ? 'Yes' : 'No') : 'N/A',
            $payment['cod_collected_at'] ?: 'N/A',
            $payment['razorpay_payment_id'] ?: 'N/A',
            date('Y-m-d H:i:s', strtotime($payment['created_at']))
        ]);
    }

    fclose($output);
    exit;

} catch (PDOException $e) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<h3>Export Error</h3>';
    echo '<p>Failed to export payments: ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<a href="payment_management.php">← Go Back</a>';
}
?>
