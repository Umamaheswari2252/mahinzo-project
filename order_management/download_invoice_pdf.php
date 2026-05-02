<?php
require_once '../db.php';
require_once __DIR__ . '/invoice_helpers.php';

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }

    $conn = $pdo;
    invoiceEnsureExtendedSchema($conn);

    $invoiceId = (int) ($_GET['id'] ?? 0);

    if ($invoiceId <= 0) {
        http_response_code(400);
        die('Invoice ID is required');
    }

    $selectParts = [
        'i.*',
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
        'o.total_amount AS order_total_amount',
        'o.order_status',
        'o.created_at AS order_date',
    ];

    if (!invoiceColumnExists($conn, 'order_invoices', 'gstin')) {
        $selectParts[] = 'NULL AS gstin';
    }

    $sql = "
        SELECT
            " . implode(",\n            ", $selectParts) . "
        FROM order_invoices i
        LEFT JOIN orders o ON i.order_id = o.id
        WHERE i.id = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$invoiceId]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        http_response_code(404);
        die('Invoice not found');
    }

    $invoice['document_type'] = invoiceLabelToDocumentType($invoice['invoice_type'] ?? null);
    $invoice['document_name'] = invoiceDocumentTypeName($invoice['document_type']);
    $invoice['order_number'] = invoiceBuildOrderNumber($invoice);
    $invoice['invoice_amount'] = (float) ($invoice['total_amount'] ?? 0);
    $invoice['subtotal'] = (float) ($invoice['subtotal'] ?? 0);
    $invoice['tax_amount'] = (float) ($invoice['tax_amount'] ?? 0);
    $invoice['discount_amount'] = (float) ($invoice['discount_amount'] ?? 0);
    $invoice['items'] = invoiceFetchOrderItems($conn, (int) $invoice['order_id']);

    if (invoiceColumnExists($conn, 'order_invoices', 'downloaded_count')) {
        $updateStmt = $conn->prepare(
            "UPDATE order_invoices
             SET downloaded_count = downloaded_count + 1
             WHERE id = ?"
        );
        $updateStmt->execute([$invoiceId]);
    }

    header('Content-Type: text/html; charset=UTF-8');
    echo generateInvoicePrintHtml($invoice);
} catch (PDOException $e) {
    http_response_code(500);
    die('Error preparing invoice: ' . $e->getMessage());
}

function generateInvoicePrintHtml(array $invoice): string
{
    $addressParts = array_filter([
        $invoice['delivery_address'] ?? '',
        trim((string) (($invoice['delivery_city'] ?? '') . (isset($invoice['delivery_state']) && $invoice['delivery_state'] !== '' ? ', ' . $invoice['delivery_state'] : ''))),
        $invoice['delivery_pincode'] ?? '',
    ], static function ($value) {
        return trim((string) $value) !== '';
    });

    $addressHtml = htmlspecialchars(implode('<br>', []));
    if ($addressParts !== []) {
        $addressHtml = implode('<br>', array_map('htmlspecialchars', $addressParts));
    } else {
        $addressHtml = 'Address not available';
    }

    $itemsHtml = '';
    $serial = 1;
    foreach ($invoice['items'] as $item) {
        $description = trim((string) ($item['product_name'] ?? 'Item'));
        $variant = trim((string) ($item['variant_name'] ?? ''));
        if ($variant !== '') {
            $description .= ' (' . $variant . ')';
        }

        $qty = (float) ($item['qty'] ?? 0);
        $rate = (float) ($item['price'] ?? 0);
        $lineTotal = (float) ($item['line_total'] ?? ($qty * $rate));

        $itemsHtml .= '<tr>'
            . '<td>' . $serial++ . '</td>'
            . '<td>' . htmlspecialchars($description) . '</td>'
            . '<td>' . number_format($qty, 2) . '</td>'
            . '<td>Rs. ' . number_format($rate, 2) . '</td>'
            . '<td>Rs. ' . number_format($lineTotal, 2) . '</td>'
            . '</tr>';
    }

    if ($itemsHtml === '') {
        $itemsHtml = '<tr>'
            . '<td>1</td>'
            . '<td>Order items</td>'
            . '<td>1.00</td>'
            . '<td>Rs. ' . number_format((float) $invoice['subtotal'], 2) . '</td>'
            . '<td>Rs. ' . number_format((float) $invoice['subtotal'], 2) . '</td>'
            . '</tr>';
    }

    $cgst = abs((float) $invoice['tax_amount']) / 2;
    $sgst = abs((float) $invoice['tax_amount']) / 2;
    $notesHtml = '';

    if (!empty($invoice['invoice_notes'])) {
        $notesHtml = '<div class="notes">'
            . '<strong>Notes</strong>'
            . '<p>' . nl2br(htmlspecialchars((string) $invoice['invoice_notes'])) . '</p>'
            . '</div>';
    }

    $gstinHtml = '';
    if (!empty($invoice['gstin'])) {
        $gstinHtml = '<p><strong>GSTIN:</strong> ' . htmlspecialchars((string) $invoice['gstin']) . '</p>';
    }

    $documentTitle = strtoupper((string) $invoice['document_name']);
    $documentNumber = htmlspecialchars((string) $invoice['invoice_number']);
    $invoiceDate = !empty($invoice['invoice_date']) ? date('d M Y', strtotime((string) $invoice['invoice_date'])) : date('d M Y');
    $orderDate = !empty($invoice['order_date']) ? date('d M Y', strtotime((string) $invoice['order_date'])) : 'N/A';
    $customerName = htmlspecialchars((string) ($invoice['customer_name'] ?? 'Customer'));
    $customerPhone = htmlspecialchars((string) ($invoice['customer_phone'] ?? ''));
    $customerEmail = htmlspecialchars((string) ($invoice['customer_email'] ?? ''));

    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . $documentNumber . '</title>
    <style>
        body { font-family: Georgia, serif; margin: 0; background: #f4efe6; color: #202020; }
        .page { max-width: 900px; margin: 24px auto; background: #fffdf9; box-shadow: 0 12px 36px rgba(0,0,0,0.08); }
        .toolbar { display: flex; justify-content: space-between; align-items: center; padding: 18px 24px; background: #1f3a5f; color: white; }
        .toolbar button { border: none; background: #d9b26f; color: #1f2b3a; padding: 10px 18px; font-weight: 600; cursor: pointer; }
        .doc { padding: 28px 32px 40px; }
        .top { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid #d9b26f; padding-bottom: 20px; }
        .brand h1 { margin: 0; letter-spacing: 0.08em; }
        .brand p { margin: 6px 0; color: #555; }
        .meta { text-align: right; }
        .meta h2 { margin: 0 0 12px; color: #1f3a5f; letter-spacing: 0.06em; }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 24px; }
        .card { background: #f8f3ea; border: 1px solid #eadbc2; padding: 16px; }
        .card h3 { margin: 0 0 10px; color: #1f3a5f; font-size: 14px; letter-spacing: 0.05em; }
        .card p { margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 26px; }
        thead th { background: #1f3a5f; color: white; padding: 12px; font-size: 13px; text-align: left; }
        tbody td { padding: 12px; border-bottom: 1px solid #ebdfcf; }
        .totals { width: 320px; margin-left: auto; margin-top: 24px; }
        .totals td { padding: 8px 0; }
        .grand { border-top: 2px solid #1f3a5f; font-weight: 700; }
        .notes { margin-top: 24px; padding: 16px; background: #f8f3ea; border: 1px solid #eadbc2; }
        .foot { margin-top: 28px; padding-top: 18px; border-top: 1px dashed #c9b391; color: #555; font-size: 13px; }
        @media print {
            body { background: white; }
            .page { margin: 0; box-shadow: none; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
    <div class="page">
        <div class="toolbar">
            <div>Print-ready document preview</div>
            <button onclick="window.print()">Print / Save PDF</button>
        </div>
        <div class="doc">
            <div class="top">
                <div class="brand">
                    <h1>MAHINZO</h1>
                    <p>E-Commerce Solutions</p>
                    <p>Coimbatore, Tamil Nadu</p>
                    <p>billing@mahinzo.com</p>
                </div>
                <div class="meta">
                    <h2>' . $documentTitle . '</h2>
                    <p><strong>Document #:</strong> ' . $documentNumber . '</p>
                    <p><strong>Invoice Date:</strong> ' . $invoiceDate . '</p>
                    <p><strong>Order #:</strong> ' . htmlspecialchars((string) $invoice['order_number']) . '</p>
                    <p><strong>Order Date:</strong> ' . $orderDate . '</p>
                </div>
            </div>

            <div class="info-grid">
                <div class="card">
                    <h3>BILL TO</h3>
                    <p><strong>' . $customerName . '</strong></p>
                    <p>' . $addressHtml . '</p>
                    <p>' . $customerPhone . '</p>
                    <p>' . $customerEmail . '</p>
                    ' . $gstinHtml . '
                </div>
                <div class="card">
                    <h3>DOCUMENT SUMMARY</h3>
                    <p><strong>Status:</strong> ' . htmlspecialchars((string) ($invoice['order_status'] ?? 'N/A')) . '</p>
                    <p><strong>Subtotal:</strong> Rs. ' . number_format(abs((float) $invoice['subtotal']), 2) . '</p>
                    <p><strong>Tax:</strong> Rs. ' . number_format(abs((float) $invoice['tax_amount']), 2) . '</p>
                    <p><strong>Discount:</strong> Rs. ' . number_format(abs((float) $invoice['discount_amount']), 2) . '</p>
                    <p><strong>Total:</strong> Rs. ' . number_format(abs((float) $invoice['invoice_amount']), 2) . '</p>
                </div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Description</th>
                        <th>Qty</th>
                        <th>Rate</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    ' . $itemsHtml . '
                </tbody>
            </table>

            <table class="totals">
                <tr>
                    <td>Subtotal</td>
                    <td style="text-align:right;">Rs. ' . number_format(abs((float) $invoice['subtotal']), 2) . '</td>
                </tr>
                <tr>
                    <td>CGST</td>
                    <td style="text-align:right;">Rs. ' . number_format($cgst, 2) . '</td>
                </tr>
                <tr>
                    <td>SGST</td>
                    <td style="text-align:right;">Rs. ' . number_format($sgst, 2) . '</td>
                </tr>
                <tr>
                    <td>Discount</td>
                    <td style="text-align:right;">Rs. ' . number_format(abs((float) $invoice['discount_amount']), 2) . '</td>
                </tr>
                <tr class="grand">
                    <td>Total</td>
                    <td style="text-align:right;">Rs. ' . number_format(abs((float) $invoice['invoice_amount']), 2) . '</td>
                </tr>
            </table>

            ' . $notesHtml . '

            <div class="foot">
                <p>This is a system-generated ' . htmlspecialchars((string) $invoice['document_name']) . '. Print this page or use your browser&apos;s Save as PDF option.</p>
            </div>
        </div>
    </div>
</body>
</html>';
}
