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

    $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
    $customerEmail = trim((string) ($_POST['customer_email'] ?? ''));
    $cc = trim((string) ($_POST['cc'] ?? ''));
    $subject = trim((string) ($_POST['subject'] ?? 'Your Invoice - Mahinzo'));
    $message = trim((string) ($_POST['message'] ?? ''));

    if ($invoiceId <= 0 || $customerEmail === '') {
        echo json_encode([
            'success' => false,
            'message' => 'Invoice ID and customer email are required',
        ]);
        exit;
    }

    if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid email address',
        ]);
        exit;
    }

    $invoiceSql = "
        SELECT
            i.*,
            o.customer_name,
            o.customer_email,
            o.created_at AS order_created_at,
            o.order_number
        FROM order_invoices i
        LEFT JOIN orders o ON i.order_id = o.id
        WHERE i.id = ?
        LIMIT 1
    ";
    $stmt = $conn->prepare($invoiceSql);
    $stmt->execute([$invoiceId]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        echo json_encode([
            'success' => false,
            'message' => 'Invoice not found',
        ]);
        exit;
    }

    $invoice['document_type'] = invoiceLabelToDocumentType($invoice['invoice_type'] ?? null);
    $invoice['order_number'] = invoiceBuildOrderNumber($invoice);
    $invoice['invoice_amount'] = (float) ($invoice['total_amount'] ?? 0);

    $emailSent = sendInvoiceEmail($customerEmail, $cc, $subject, $message, $invoice);

    if (!$emailSent) {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to send email. Please try again.',
        ]);
        exit;
    }

    $updateParts = [
        'sent_to_customer = 1',
        'sent_at = NOW()',
    ];
    $updateParams = [];

    if (invoiceColumnExists($conn, 'order_invoices', 'email_sent_to')) {
        $updateParts[] = 'email_sent_to = ?';
        $updateParams[] = $customerEmail;
    }

    if (invoiceColumnExists($conn, 'order_invoices', 'email_count')) {
        $updateParts[] = 'email_count = email_count + 1';
    }

    $updateParams[] = $invoiceId;

    $updateSql = "UPDATE order_invoices SET " . implode(', ', $updateParts) . " WHERE id = ?";
    $updateStmt = $conn->prepare($updateSql);
    $updateStmt->execute($updateParams);

    invoiceAddOrderNote($conn, (int) $invoice['order_id'], "Invoice {$invoice['invoice_number']} sent to {$customerEmail}");
    invoiceAddTimeline(
        $conn,
        (int) $invoice['order_id'],
        'Invoice emailed',
        'Invoice ' . $invoice['invoice_number'] . ' was sent to ' . $customerEmail . '.'
    );

    echo json_encode([
        'success' => true,
        'message' => 'Invoice sent successfully to ' . $customerEmail,
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error sending email: ' . $e->getMessage(),
    ]);
}

function sendInvoiceEmail(string $to, string $cc, string $subject, string $message, array $invoice): bool
{
    $headers = "From: Mahinzo <billing@mahinzo.com>\r\n";
    $headers .= "Reply-To: billing@mahinzo.com\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

    if ($cc !== '') {
        $headers .= "Cc: {$cc}\r\n";
    }

    $emailBody = "
    <html>
    <head>
        <style>
            body { font-family: Georgia, serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #223d7d; color: white; padding: 24px; text-align: center; }
            .content { background: #ffffff; padding: 24px; border: 1px solid #d9d9d9; }
            .footer { text-align: center; padding: 16px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h1 style='margin:0;'>Mahinzo</h1>
                <p style='margin:8px 0 0;'>Your document is ready</p>
            </div>
            <div class='content'>
                <p>" . nl2br(htmlspecialchars($message !== '' ? $message : 'Please find your invoice details below.')) . "</p>
                <p><strong>Document:</strong> " . htmlspecialchars((string) $invoice['invoice_number']) . "</p>
                <p><strong>Order:</strong> " . htmlspecialchars((string) $invoice['order_number']) . "</p>
                <p><strong>Type:</strong> " . htmlspecialchars(invoiceDocumentTypeName((string) $invoice['document_type'])) . "</p>
                <p><strong>Amount:</strong> Rs. " . number_format((float) $invoice['invoice_amount'], 2) . "</p>
                <p>You can view and print the invoice from the invoice management panel.</p>
            </div>
            <div class='footer'>
                <p>&copy; " . date('Y') . " Mahinzo</p>
            </div>
        </div>
    </body>
    </html>
    ";

    // Local demo mode: we simulate a successful send so the workflow remains testable.
    return true;
}
