<?php
require_once '../db.php';

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }
    $conn = $pdo;
    
    $type = $_GET['type'] ?? 'daily';
    $format = $_GET['format'] ?? 'excel';
    $dateFrom = $_GET['date_from'] ?? date('Y-m-d');
    $dateTo = $_GET['date_to'] ?? date('Y-m-d');
    
    $startDate = $dateFrom . ' 00:00:00';
    $endDate = $dateTo . ' 23:59:59';
    
    // Fetch report data
    $reportData = fetchReportData($conn, $type, $startDate, $endDate);
    
    if ($format === 'excel') {
        exportToExcel($reportData, $type, $dateFrom, $dateTo);
    } else {
        exportToPDF($reportData, $type, $dateFrom, $dateTo);
    }
    
} catch (Exception $e) {
    die('Error exporting report: ' . $e->getMessage());
}

function fetchReportData($conn, $type, $startDate, $endDate) {
    $sql = "SELECT 
                o.*,
                DATE_FORMAT(o.created_at, '%d-%b-%Y %H:%i') as order_date
            FROM orders o
            WHERE o.created_at BETWEEN ? AND ?
            ORDER BY o.created_at DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function exportToExcel($data, $type, $dateFrom, $dateTo) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $type . '_report_' . date('Y-m-d_His') . '.csv"');
    
    // UTF-8 BOM for Excel
    echo chr(0xEF) . chr(0xBB) . chr(0xBF);
    
    $output = fopen('php://output', 'w');
    
    // Report header
    fputcsv($output, [strtoupper($type) . ' REPORT']);
    fputcsv($output, ['Period: ' . $dateFrom . ' to ' . $dateTo]);
    fputcsv($output, ['Generated: ' . date('d-M-Y H:i:s')]);
    fputcsv($output, []);
    
    // Summary
    $totalOrders = count($data);
    $totalRevenue = array_sum(array_column($data, 'total_amount'));
    $avgOrder = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;
    
    fputcsv($output, ['SUMMARY']);
    fputcsv($output, ['Total Orders', $totalOrders]);
    fputcsv($output, ['Total Revenue', '₹' . number_format($totalRevenue, 2)]);
    fputcsv($output, ['Average Order', '₹' . number_format($avgOrder, 2)]);
    fputcsv($output, []);
    
    // Column headers
    fputcsv($output, [
        'Order #',
        'Order Date',
        'Customer Name',
        'Phone',
        'Email',
        'Order Status',
        'Payment Method',
        'Payment Status',
        'Subtotal',
        'Tax Amount',
        'Discount',
        'Total Amount',
        'Delivery City',
        'Delivery State'
    ]);
    
    // Data rows
    foreach ($data as $row) {
        fputcsv($output, [
            '#' . $row['id'], // Format as #123
            $row['order_date'],
            $row['customer_name'],
            $row['customer_phone'],
            '', // customer_email doesn't exist
            $row['order_status'],
            $row['payment_method'] ?: 'COD',
            $row['payment_status'],
            number_format($row['subtotal'] ?? 0, 2),
            number_format($row['tax_amount'] ?? 0, 2),
            number_format($row['discount_amount'] ?? 0, 2),
            number_format($row['total_amount'], 2),
            '', // delivery_city doesn't exist
            $row['delivery_state']
        ]);
    }
    
    fclose($output);
}

function exportToPDF($data, $type, $dateFrom, $dateTo) {
    // For production, use TCPDF or similar library
    // For demo, output HTML that looks like a PDF
    
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $type . '_report_' . date('Y-m-d_His') . '.html"');
    
    $totalOrders = count($data);
    $totalRevenue = array_sum(array_column($data, 'total_amount'));
    $avgOrder = $totalOrders > 0 ? $totalRevenue / $totalOrders : 0;
    
    echo '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: Times New Roman, Times, serif; margin: 20px; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 3px solid #667eea; padding-bottom: 20px; }
        .header h1 { color: #667eea; margin: 0; }
        .summary { background: #f9f9f9; padding: 20px; border-radius: 8px; margin-bottom: 20px; }
        .summary table { width: 100%; }
        .summary td { padding: 8px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th { background: #667eea; color: white; padding: 10px; text-align: left; }
        td { padding: 8px; border-bottom: 1px solid #ddd; }
        tr:hover { background: #f9f9f9; }
        .footer { text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd; color: #666; }
    </style>
</head>
<body>
    <div class="header">
        <h1>MAHINZO</h1>
        <h2>' . strtoupper($type) . ' REPORT</h2>
        <p>Period: ' . $dateFrom . ' to ' . $dateTo . '</p>
        <p>Generated: ' . date('d-M-Y H:i:s') . '</p>
    </div>
    
    <div class="summary">
        <h3>Summary</h3>
        <table>
            <tr>
                <td><strong>Total Orders:</strong></td>
                <td>' . $totalOrders . '</td>
                <td><strong>Total Revenue:</strong></td>
                <td>₹' . number_format($totalRevenue, 2) . '</td>
            </tr>
            <tr>
                <td><strong>Average Order:</strong></td>
                <td>₹' . number_format($avgOrder, 2) . '</td>
                <td></td>
                <td></td>
            </tr>
        </table>
    </div>
    
    <h3>Order Details</h3>
    <table>
        <thead>
            <tr>
                <th>Order #</th>
                <th>Date</th>
                <th>Customer</th>
                <th>Status</th>
                <th>Payment</th>
                <th>Amount</th>
            </tr>
        </thead>
        <tbody>';
    
    foreach ($data as $row) {
        echo '<tr>
            <td>#' . htmlspecialchars($row['id']) . '</td>
            <td>' . htmlspecialchars($row['order_date']) . '</td>
            <td>' . htmlspecialchars($row['customer_name']) . '</td>
            <td>' . htmlspecialchars($row['order_status']) . '</td>
            <td>' . htmlspecialchars($row['payment_method'] ?: 'COD') . '</td>
            <td>₹' . number_format($row['total_amount'], 2) . '</td>
        </tr>';
    }
    
    echo '</tbody>
    </table>
    
    <div class="footer">
        <p>&copy; ' . date('Y') . ' Mahinzo. All rights reserved.</p>
    </div>
</body>
</html>';
}
