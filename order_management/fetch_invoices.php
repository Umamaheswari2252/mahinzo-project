<?php
header('Content-Type: application/json');

require_once '../db.php';
require_once __DIR__ . '/invoice_helpers.php';

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }

    $conn = $pdo;
    invoiceEnsureExtendedSchema($conn);

    if (!invoiceTableExists($conn, 'order_invoices')) {
        echo json_encode([
            'success' => true,
            'invoices' => [],
            'stats' => [
                'invoice_count' => 0,
                'packing_count' => 0,
                'credit_count' => 0,
                'sent_count' => 0,
                'pending_count' => 0,
                'total_value' => 0,
            ],
        ]);
        exit;
    }

    $selectParts = [
        'i.id',
        'i.invoice_number',
        'i.order_id',
        "CASE i.invoice_type
            WHEN 'Tax Invoice' THEN 'tax_invoice'
            WHEN 'Packing Slip' THEN 'packing_slip'
            WHEN 'Credit Note' THEN 'credit_note'
            WHEN 'Delivery Challan' THEN 'delivery_challan'
            WHEN 'Debit Note' THEN 'credit_note'
            ELSE 'tax_invoice'
         END AS document_type",
        'i.total_amount AS invoice_amount',
        'i.tax_amount',
        'i.discount_amount',
        'i.subtotal',
        'i.invoice_notes',
        'i.created_at',
        'COALESCE(i.sent_to_customer, 0) AS email_sent',
        'i.sent_at AS email_sent_at',
        'o.order_number',
        'o.created_at AS order_created_at',
        'o.customer_name',
        'o.customer_email',
        'o.customer_phone',
        'o.address AS delivery_address',
        'o.city AS delivery_city',
        'o.state AS delivery_state',
        'o.pincode AS delivery_pincode',
        'o.total_amount',
        'o.order_status',
        'COALESCE(i.is_cancelled, 0) AS is_cancelled',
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

    $invoiceSql = "
        SELECT
            " . implode(",\n            ", $selectParts) . "
        FROM order_invoices i
        LEFT JOIN orders o ON i.order_id = o.id
        WHERE COALESCE(i.is_cancelled, 0) = 0
        ORDER BY i.created_at DESC
    ";

    $invoiceRows = $conn->query($invoiceSql)->fetchAll(PDO::FETCH_ASSOC);

    $documentTypesByOrder = [];
    foreach ($invoiceRows as $invoiceRow) {
        $documentTypesByOrder[(int) $invoiceRow['order_id']][] = $invoiceRow['document_type'];
    }

    foreach ($invoiceRows as &$invoiceRow) {
        $invoiceRow['order_number'] = invoiceBuildOrderNumber($invoiceRow);
        $invoiceRow['existing_document_types'] = array_values(array_unique($documentTypesByOrder[(int) $invoiceRow['order_id']] ?? []));
        $invoiceRow['row_kind'] = 'document';
    }
    unset($invoiceRow);

    $pendingSql = "
        SELECT
            o.id AS order_id,
            o.order_number,
            o.created_at AS order_created_at,
            o.customer_name,
            o.customer_email,
            o.customer_phone,
            o.address AS delivery_address,
            o.city AS delivery_city,
            o.state AS delivery_state,
            o.pincode AS delivery_pincode,
            o.total_amount,
            o.order_status
        FROM orders o
        WHERE NOT EXISTS (
            SELECT 1
            FROM order_invoices i
            WHERE i.order_id = o.id
              AND COALESCE(i.is_cancelled, 0) = 0
              AND i.invoice_type = 'Tax Invoice'
        )
          AND LOWER(COALESCE(o.order_status, '')) NOT IN ('cancelled', 'returned')
        ORDER BY o.created_at DESC
    ";

    $pendingRows = $conn->query($pendingSql)->fetchAll(PDO::FETCH_ASSOC);
    $pendingInvoices = [];

    foreach ($pendingRows as $pendingRow) {
        $orderId = (int) $pendingRow['order_id'];
        $existingTypes = $documentTypesByOrder[$orderId] ?? [];

        $pendingInvoices[] = [
            'id' => null,
            'invoice_number' => null,
            'order_id' => $orderId,
            'document_type' => 'tax_invoice',
            'invoice_amount' => (float) ($pendingRow['total_amount'] ?? 0),
            'tax_amount' => 0,
            'discount_amount' => 0,
            'subtotal' => (float) ($pendingRow['total_amount'] ?? 0),
            'invoice_notes' => null,
            'created_at' => $pendingRow['order_created_at'],
            'email_sent' => 0,
            'email_sent_at' => null,
            'order_number' => invoiceBuildOrderNumber($pendingRow),
            'order_created_at' => $pendingRow['order_created_at'],
            'customer_name' => $pendingRow['customer_name'],
            'customer_email' => $pendingRow['customer_email'],
            'customer_phone' => $pendingRow['customer_phone'],
            'delivery_address' => $pendingRow['delivery_address'],
            'delivery_city' => $pendingRow['delivery_city'],
            'delivery_state' => $pendingRow['delivery_state'],
            'delivery_pincode' => $pendingRow['delivery_pincode'],
            'total_amount' => (float) ($pendingRow['total_amount'] ?? 0),
            'order_status' => $pendingRow['order_status'],
            'gstin' => null,
            'email_sent_to' => $pendingRow['customer_email'],
            'email_count' => 0,
            'downloaded_count' => 0,
            'existing_document_types' => array_values(array_unique($existingTypes)),
            'row_kind' => 'pending',
        ];
    }

    $invoices = array_merge($pendingInvoices, $invoiceRows);

    usort($invoices, static function (array $left, array $right): int {
        return strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''));
    });

    $stats = [
        'invoice_count' => 0,
        'packing_count' => 0,
        'credit_count' => 0,
        'sent_count' => 0,
        'pending_count' => count($pendingInvoices),
        'total_value' => 0,
    ];

    foreach ($invoiceRows as $invoice) {
        if ($invoice['document_type'] === 'tax_invoice') {
            $stats['invoice_count']++;
        } elseif ($invoice['document_type'] === 'packing_slip') {
            $stats['packing_count']++;
        } elseif ($invoice['document_type'] === 'credit_note') {
            $stats['credit_count']++;
        }

        if (!empty($invoice['email_sent'])) {
            $stats['sent_count']++;
        }

        if ($invoice['document_type'] === 'tax_invoice' && (float) $invoice['invoice_amount'] > 0) {
            $stats['total_value'] += (float) $invoice['invoice_amount'];
        }
    }

    echo json_encode([
        'success' => true,
        'invoices' => $invoices,
        'stats' => $stats,
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage(),
    ]);
}
