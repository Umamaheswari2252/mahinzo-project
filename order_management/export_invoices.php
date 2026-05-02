<?php
require_once '../db.php';
require_once __DIR__ . '/invoice_helpers.php';

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }

    $conn = $pdo;
    invoiceEnsureExtendedSchema($conn);

    $type = trim((string) ($_GET['type'] ?? ''));
    $emailStatus = trim((string) ($_GET['email'] ?? ''));
    $dateFrom = trim((string) ($_GET['date_from'] ?? ''));
    $dateTo = trim((string) ($_GET['date_to'] ?? ''));

    $selectParts = [
        'i.invoice_number',
        "CASE i.invoice_type
            WHEN 'Tax Invoice' THEN 'tax_invoice'
            WHEN 'Packing Slip' THEN 'packing_slip'
            WHEN 'Credit Note' THEN 'credit_note'
            WHEN 'Delivery Challan' THEN 'delivery_challan'
            WHEN 'Debit Note' THEN 'credit_note'
            ELSE 'tax_invoice'
         END AS document_type",
        'o.id AS order_id',
        'o.order_number',
        'o.created_at AS order_created_at',
        'o.customer_name',
        'o.customer_email',
        'o.customer_phone',
        'o.address AS delivery_address',
        'o.city AS delivery_city',
        'o.state AS delivery_state',
        'o.pincode AS delivery_pincode',
        'i.total_amount AS invoice_amount',
        'i.tax_amount',
        'i.discount_amount',
        'i.subtotal',
        'COALESCE(i.sent_to_customer, 0) AS email_sent',
        'i.sent_at AS email_sent_at',
        'i.created_at',
        'i.invoice_notes',
    ];

    $selectParts[] = invoiceColumnExists($conn, 'order_invoices', 'gstin')
        ? 'i.gstin'
        : 'NULL AS gstin';
    $selectParts[] = invoiceColumnExists($conn, 'order_invoices', 'email_sent_to')
        ? 'i.email_sent_to'
        : 'o.customer_email AS email_sent_to';
    $selectParts[] = invoiceColumnExists($conn, 'order_invoices', 'email_count')
        ? 'i.email_count'
        : 'CASE WHEN COALESCE(i.sent_to_customer, 0) = 1 THEN 1 ELSE 0 END AS email_count';
    $selectParts[] = invoiceColumnExists($conn, 'order_invoices', 'downloaded_count')
        ? 'i.downloaded_count'
        : '0 AS downloaded_count';

    $sql = "
        SELECT
            " . implode(",\n            ", $selectParts) . "
        FROM order_invoices i
        LEFT JOIN orders o ON i.order_id = o.id
        WHERE COALESCE(i.is_cancelled, 0) = 0
    ";

    $params = [];

    if ($type !== '') {
        $sql .= " AND CASE i.invoice_type
            WHEN 'Tax Invoice' THEN 'tax_invoice'
            WHEN 'Packing Slip' THEN 'packing_slip'
            WHEN 'Credit Note' THEN 'credit_note'
            WHEN 'Delivery Challan' THEN 'delivery_challan'
            WHEN 'Debit Note' THEN 'credit_note'
            ELSE 'tax_invoice'
         END = ?";
        $params[] = $type;
    }

    if ($emailStatus === 'sent') {
        $sql .= " AND COALESCE(i.sent_to_customer, 0) = 1";
    } elseif ($emailStatus === 'pending') {
        $sql .= " AND COALESCE(i.sent_to_customer, 0) = 0";
    }

    if ($dateFrom !== '') {
        $sql .= " AND DATE(i.created_at) >= ?";
        $params[] = $dateFrom;
    }

    if ($dateTo !== '') {
        $sql .= " AND DATE(i.created_at) <= ?";
        $params[] = $dateTo;
    }

    $sql .= " ORDER BY i.created_at DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($invoices as &$invoice) {
        $invoice['order_number'] = invoiceBuildOrderNumber($invoice);
    }
    unset($invoice);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="invoices_' . date('Y-m-d_His') . '.csv"');

    echo chr(0xEF) . chr(0xBB) . chr(0xBF);
    $output = fopen('php://output', 'w');

    fputcsv($output, [
        'Invoice Number',
        'Document Type',
        'Order Number',
        'Customer Name',
        'Email',
        'Phone',
        'Address',
        'City',
        'State',
        'Pincode',
        'Subtotal',
        'Tax Amount',
        'Discount',
        'Invoice Amount',
        'GSTIN',
        'Email Sent',
        'Email Sent At',
        'Email Sent To',
        'Email Count',
        'Downloads',
        'Created Date',
        'Notes',
    ]);

    foreach ($invoices as $invoice) {
        fputcsv($output, [
            $invoice['invoice_number'] ?? '',
            invoiceDocumentTypeName((string) $invoice['document_type']),
            $invoice['order_number'],
            $invoice['customer_name'] ?? '',
            $invoice['customer_email'] ?? '',
            $invoice['customer_phone'] ?? '',
            $invoice['delivery_address'] ?? '',
            $invoice['delivery_city'] ?? '',
            $invoice['delivery_state'] ?? '',
            $invoice['delivery_pincode'] ?? '',
            number_format((float) ($invoice['subtotal'] ?? 0), 2),
            number_format((float) ($invoice['tax_amount'] ?? 0), 2),
            number_format((float) ($invoice['discount_amount'] ?? 0), 2),
            number_format((float) ($invoice['invoice_amount'] ?? 0), 2),
            $invoice['gstin'] ?? '',
            !empty($invoice['email_sent']) ? 'Yes' : 'No',
            $invoice['email_sent_at'] ?? '',
            $invoice['email_sent_to'] ?? '',
            $invoice['email_count'] ?? 0,
            $invoice['downloaded_count'] ?? 0,
            !empty($invoice['created_at']) ? date('Y-m-d H:i:s', strtotime((string) $invoice['created_at'])) : '',
            $invoice['invoice_notes'] ?? '',
        ]);
    }

    fclose($output);
} catch (PDOException $e) {
    http_response_code(500);
    die('Error exporting invoices: ' . $e->getMessage());
}
