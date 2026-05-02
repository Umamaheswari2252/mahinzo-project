<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/order_access.php';
require_once __DIR__ . '/includes/order_bill_pdf_helper.php';
require_once __DIR__ . '/includes/order_bill_email_helper.php';

$orderId = (int) ($_GET['order_id'] ?? 0);
$secureToken = trim((string) ($_GET['token'] ?? ''));
if ($orderId <= 0) {
    http_response_code(400);
    exit('Invalid order.');
}

$orderStmt = $pdo->prepare("
    SELECT *
    FROM orders
    WHERE id = ?
    LIMIT 1
");
$orderStmt->execute([$orderId]);
$order = $orderStmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

$hasSecureTokenAccess = $secureToken !== '' && mhnz_is_valid_order_bill_download_token($order, $secureToken);

if (!$hasSecureTokenAccess && !mhnz_can_current_user_access_order($order)) {
    http_response_code(403);
    exit('You do not have access to this bill.');
}

if ($hasSecureTokenAccess) {
    mhnz_grant_order_access($orderId);
}

$itemsStmt = $pdo->prepare("
    SELECT *,
           COALESCE(total_amount, qty * price) AS line_total
    FROM order_items
    WHERE order_id = ?
    ORDER BY id ASC
");
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

$pdfData = mhnz_order_bill_pdf_build($order, $items);

$orderNumber = mhnz_resolve_order_number((int) $order['id'], $order['created_at'] ?? null, $order['order_number'] ?? null);

$safeOrderNumber = preg_replace('/[^A-Za-z0-9_-]+/', '-', $orderNumber) ?: ('order-' . $orderId);
$fileName = 'Mahinzo-Bill-' . $safeOrderNumber . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . strlen($pdfData));
header('Cache-Control: private, max-age=0, must-revalidate');

echo $pdfData;
exit;