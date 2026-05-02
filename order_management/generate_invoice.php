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

    $orderId = (int) ($_POST['order_id'] ?? 0);
    $documentTypes = json_decode($_POST['document_types'] ?? '[]', true);
    $gstin = trim((string) ($_POST['gstin'] ?? ''));
    $sendEmail = $_POST['send_email'] ?? 'no';
    $notes = trim((string) ($_POST['notes'] ?? ''));

    $allowedDocumentTypes = ['tax_invoice', 'packing_slip', 'credit_note', 'delivery_challan'];
    $documentTypes = array_values(array_unique(array_filter((array) $documentTypes, static function ($documentType) use ($allowedDocumentTypes) {
        return in_array($documentType, $allowedDocumentTypes, true);
    })));

    if ($orderId <= 0 || $documentTypes === []) {
        echo json_encode([
            'success' => false,
            'message' => 'Order ID and at least one valid document type are required',
        ]);
        exit;
    }

    if (!invoiceTableExists($conn, 'order_invoices')) {
        echo json_encode([
            'success' => false,
            'message' => 'Invoice table not found. Please run the order management migration.',
        ]);
        exit;
    }

    $orderStmt = $conn->prepare("SELECT * FROM orders WHERE id = ?");
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        echo json_encode([
            'success' => false,
            'message' => 'Order not found',
        ]);
        exit;
    }

    $subtotal = invoiceResolveSubtotal($order);
    $taxAmount = invoiceResolveTaxAmount($order);
    $discountAmount = invoiceResolveDiscountAmount($order);
    $totalAmount = (float) ($order['total_amount'] ?? 0);
    $generatedInvoices = [];
    $skippedDocuments = [];

    $conn->beginTransaction();

    foreach ($documentTypes as $documentType) {
        $invoiceTypeLabel = invoiceDocumentTypeToLabel($documentType);

        $existingStmt = $conn->prepare(
            "SELECT id, invoice_number
             FROM order_invoices
             WHERE order_id = ?
               AND invoice_type = ?
               AND COALESCE(is_cancelled, 0) = 0
             ORDER BY id DESC
             LIMIT 1"
        );
        $existingStmt->execute([$orderId, $invoiceTypeLabel]);
        $existingInvoice = $existingStmt->fetch(PDO::FETCH_ASSOC);

        if ($existingInvoice) {
            $skippedDocuments[] = invoiceDocumentTypeName($documentType);
            continue;
        }

        $invoiceNumber = invoiceGenerateNumber($conn, $documentType);
        $lineSubtotal = $subtotal;
        $lineTax = $taxAmount;
        $lineDiscount = $discountAmount;
        $lineTotal = $totalAmount;

        if ($documentType === 'credit_note') {
            $lineSubtotal *= -1;
            $lineTax *= -1;
            $lineDiscount *= -1;
            $lineTotal *= -1;
        }

        $insertColumns = [
            'invoice_number',
            'order_id',
            'invoice_type',
            'invoice_date',
            'due_date',
            'subtotal',
            'tax_amount',
            'discount_amount',
            'total_amount',
            'invoice_notes',
            'terms_and_conditions',
            'generated_at',
            'sent_to_customer',
        ];

        $insertValues = [
            $invoiceNumber,
            $orderId,
            $invoiceTypeLabel,
            date('Y-m-d'),
            null,
            $lineSubtotal,
            $lineTax,
            $lineDiscount,
            $lineTotal,
            $notes !== '' ? $notes : null,
            invoiceDefaultTerms($documentType),
            date('Y-m-d H:i:s'),
            0,
        ];

        if (invoiceColumnExists($conn, 'order_invoices', 'gstin')) {
            $insertColumns[] = 'gstin';
            $insertValues[] = $gstin !== '' ? $gstin : null;
        }

        if (invoiceColumnExists($conn, 'order_invoices', 'email_sent_to')) {
            $insertColumns[] = 'email_sent_to';
            $insertValues[] = null;
        }

        if (invoiceColumnExists($conn, 'order_invoices', 'email_count')) {
            $insertColumns[] = 'email_count';
            $insertValues[] = 0;
        }

        if (invoiceColumnExists($conn, 'order_invoices', 'downloaded_count')) {
            $insertColumns[] = 'downloaded_count';
            $insertValues[] = 0;
        }

        $placeholders = implode(', ', array_fill(0, count($insertColumns), '?'));
        $sql = sprintf(
            "INSERT INTO order_invoices (%s) VALUES (%s)",
            implode(', ', $insertColumns),
            $placeholders
        );

        $insertStmt = $conn->prepare($sql);
        $insertStmt->execute($insertValues);

        $invoiceId = (int) $conn->lastInsertId();

        $generatedInvoices[] = [
            'invoice_id' => $invoiceId,
            'invoice_number' => $invoiceNumber,
            'document_type' => $documentType,
        ];

        invoiceAddOrderNote($conn, $orderId, "Generated " . invoiceDocumentTypeName($documentType) . ": " . $invoiceNumber);
        invoiceAddTimeline(
            $conn,
            $orderId,
            invoiceDocumentTypeName($documentType) . ' generated',
            invoiceDocumentTypeName($documentType) . ' ' . $invoiceNumber . ' was generated from invoice management.'
        );
    }

    if ($generatedInvoices === []) {
        $conn->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'Selected document types already exist for this order: ' . implode(', ', $skippedDocuments),
        ]);
        exit;
    }

    $autoEmailMessage = '';
    $customerEmail = trim((string) ($order['customer_email'] ?? ''));

    if ($sendEmail === 'yes') {
        if ($customerEmail === '') {
            $autoEmailMessage = ' Documents were generated, but auto email was skipped because customer email is empty.';
        } else {
            $generatedIds = array_column($generatedInvoices, 'invoice_id');
            $placeholders = implode(', ', array_fill(0, count($generatedIds), '?'));

            $updateParts = [
                'sent_to_customer = 1',
                'sent_at = NOW()',
            ];

            if (invoiceColumnExists($conn, 'order_invoices', 'email_sent_to')) {
                $updateParts[] = 'email_sent_to = ?';
            }

            if (invoiceColumnExists($conn, 'order_invoices', 'email_count')) {
                $updateParts[] = 'email_count = email_count + 1';
            }

            $updateParams = [];
            if (invoiceColumnExists($conn, 'order_invoices', 'email_sent_to')) {
                $updateParams[] = $customerEmail;
            }
            $updateParams = array_merge($updateParams, $generatedIds);

            $emailUpdateSql = "UPDATE order_invoices SET " . implode(', ', $updateParts) . " WHERE id IN ($placeholders)";
            $emailUpdateStmt = $conn->prepare($emailUpdateSql);
            $emailUpdateStmt->execute($updateParams);

            invoiceAddOrderNote($conn, $orderId, 'Generated documents were auto-marked as emailed to ' . $customerEmail);
            $autoEmailMessage = ' Auto email was marked as sent to ' . $customerEmail . '.';
        }
    }

    $conn->commit();

    $message = count($generatedInvoices) . ' document(s) generated successfully.';
    if ($skippedDocuments !== []) {
        $message .= ' Skipped existing: ' . implode(', ', $skippedDocuments) . '.';
    }
    $message .= $autoEmailMessage;

    echo json_encode([
        'success' => true,
        'message' => trim($message),
        'invoices' => $generatedInvoices,
    ]);
} catch (PDOException $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }

    echo json_encode([
        'success' => false,
        'message' => 'Error generating invoice: ' . $e->getMessage(),
    ]);
}
