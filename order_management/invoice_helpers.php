<?php

function invoiceAssertSafeIdentifier(string $identifier): void
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
        throw new InvalidArgumentException('Unsafe SQL identifier provided');
    }
}

function invoiceTableExists(PDO $pdo, string $tableName): bool
{
    invoiceAssertSafeIdentifier($tableName);
    $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($tableName));

    return (bool) $stmt->fetchColumn();
}

function invoiceColumnExists(PDO $pdo, string $tableName, string $columnName): bool
{
    invoiceAssertSafeIdentifier($tableName);
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$tableName}` LIKE " . $pdo->quote($columnName));

    return (bool) $stmt->fetchColumn();
}

function invoiceEnsureExtendedSchema(PDO $pdo): void
{
    if (!invoiceTableExists($pdo, 'order_invoices')) {
        return;
    }

    $invoiceTypeColumn = $pdo->query("SHOW COLUMNS FROM order_invoices LIKE 'invoice_type'")->fetch(PDO::FETCH_ASSOC);
    $invoiceTypeDefinition = strtolower((string) ($invoiceTypeColumn['Type'] ?? ''));

    if ($invoiceTypeDefinition !== '' &&
        (strpos($invoiceTypeDefinition, 'packing slip') === false ||
         strpos($invoiceTypeDefinition, 'delivery challan') === false)) {
        $pdo->exec(
            "ALTER TABLE order_invoices
             MODIFY COLUMN invoice_type ENUM(
                'Tax Invoice',
                'Packing Slip',
                'Credit Note',
                'Delivery Challan',
                'Proforma',
                'Debit Note'
             ) DEFAULT 'Tax Invoice'"
        );
    }

    $optionalColumns = [
        'gstin' => "ALTER TABLE order_invoices ADD COLUMN gstin VARCHAR(30) DEFAULT NULL AFTER discount_amount",
        'email_sent_to' => "ALTER TABLE order_invoices ADD COLUMN email_sent_to VARCHAR(255) DEFAULT NULL AFTER sent_at",
        'email_count' => "ALTER TABLE order_invoices ADD COLUMN email_count INT(11) NOT NULL DEFAULT 0 AFTER email_sent_to",
        'downloaded_count' => "ALTER TABLE order_invoices ADD COLUMN downloaded_count INT(11) NOT NULL DEFAULT 0 AFTER email_count",
    ];

    foreach ($optionalColumns as $columnName => $sql) {
        if (!invoiceColumnExists($pdo, 'order_invoices', $columnName)) {
            $pdo->exec($sql);
        }
    }
}

function invoiceDocumentTypeToLabel(string $documentType): string
{
    $map = [
        'tax_invoice' => 'Tax Invoice',
        'packing_slip' => 'Packing Slip',
        'credit_note' => 'Credit Note',
        'delivery_challan' => 'Delivery Challan',
    ];

    return $map[$documentType] ?? 'Tax Invoice';
}

function invoiceLabelToDocumentType(?string $invoiceType): string
{
    $normalized = strtolower(trim((string) $invoiceType));
    $map = [
        'tax invoice' => 'tax_invoice',
        'packing slip' => 'packing_slip',
        'credit note' => 'credit_note',
        'delivery challan' => 'delivery_challan',
        'proforma' => 'tax_invoice',
        'debit note' => 'credit_note',
    ];

    return $map[$normalized] ?? 'tax_invoice';
}

function invoiceDocumentTypeName(string $documentType): string
{
    return invoiceDocumentTypeToLabel($documentType);
}

function invoiceDocumentPrefix(string $documentType): string
{
    $prefixes = [
        'tax_invoice' => 'INV',
        'packing_slip' => 'PKG',
        'credit_note' => 'CRN',
        'delivery_challan' => 'DCN',
    ];

    return $prefixes[$documentType] ?? 'INV';
}

function invoiceGenerateNumber(PDO $pdo, string $documentType): string
{
    $prefix = invoiceDocumentPrefix($documentType);
    $yearMonth = date('Ym');

    $stmt = $pdo->prepare(
        "SELECT MAX(CAST(RIGHT(invoice_number, 6) AS UNSIGNED)) AS max_num
         FROM order_invoices
         WHERE invoice_number LIKE ?"
    );
    $stmt->execute([$prefix . $yearMonth . '%']);

    $nextNumber = ((int) $stmt->fetchColumn()) + 1;

    return $prefix . $yearMonth . str_pad((string) $nextNumber, 6, '0', STR_PAD_LEFT);
}

function invoiceResolveSubtotal(array $order): float
{
    $subtotal = (float) ($order['subtotal'] ?? 0);
    $total = (float) ($order['total_amount'] ?? 0);
    $tax = (float) ($order['tax_amount'] ?? 0);
    $discount = (float) ($order['discount_amount'] ?? 0);

    if ($subtotal > 0) {
        return $subtotal;
    }

    $derivedSubtotal = $total - $tax + $discount;

    if ($derivedSubtotal > 0) {
        return $derivedSubtotal;
    }

    return $total;
}

function invoiceResolveTaxAmount(array $order): float
{
    return (float) ($order['tax_amount'] ?? 0);
}

function invoiceResolveDiscountAmount(array $order): float
{
    return (float) ($order['discount_amount'] ?? 0);
}

function invoiceDefaultTerms(string $documentType): string
{
    if ($documentType === 'credit_note') {
        return 'This credit note is issued against the original order and will be adjusted in the customer account.';
    }

    return 'This is a system-generated document. For any questions, contact Mahinzo support.';
}

function invoiceFetchOrderItems(PDO $pdo, int $orderId): array
{
    if (!invoiceTableExists($pdo, 'order_items')) {
        return [];
    }

    $stmt = $pdo->prepare(
        "SELECT
            product_name,
            variant_name,
            qty,
            price,
            COALESCE(total_amount, qty * price) AS line_total
         FROM order_items
         WHERE order_id = ?
         ORDER BY id ASC"
    );
    $stmt->execute([$orderId]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function invoiceBuildOrderNumber(array $row): string
{
    return mhnz_resolve_order_number(
        (int) ($row['order_id'] ?? 0),
        $row['order_created_at'] ?? ($row['created_at'] ?? null),
        $row['order_number'] ?? null
    );
}

function invoiceFetchExistingDocumentTypes(PDO $pdo, int $orderId): array
{
    if (!invoiceTableExists($pdo, 'order_invoices')) {
        return [];
    }

    $stmt = $pdo->prepare(
        "SELECT invoice_type
         FROM order_invoices
         WHERE order_id = ?
           AND COALESCE(is_cancelled, 0) = 0"
    );
    $stmt->execute([$orderId]);

    $types = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $invoiceType) {
        $types[] = invoiceLabelToDocumentType($invoiceType);
    }

    return array_values(array_unique($types));
}

function invoiceAddOrderNote(PDO $pdo, int $orderId, string $note): void
{
    if (!invoiceTableExists($pdo, 'order_notes')) {
        return;
    }

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO order_notes
             (order_id, note_type, note, created_by_name, is_customer_visible, created_at)
             VALUES (?, 'Internal', ?, 'System', 0, NOW())"
        );
        $stmt->execute([$orderId, $note]);
    } catch (PDOException $e) {
    }
}

function invoiceAddTimeline(PDO $pdo, int $orderId, string $title, string $description): void
{
    if (!invoiceTableExists($pdo, 'order_timeline')) {
        return;
    }

    try {
        $stmt = $pdo->prepare(
            "INSERT INTO order_timeline
             (order_id, event_type, title, description, created_by_name, is_customer_visible, created_at)
             VALUES (?, 'other', ?, ?, 'System', 1, NOW())"
        );
        $stmt->execute([$orderId, $title, $description]);
    } catch (PDOException $e) {
    }
}
