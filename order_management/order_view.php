<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';

function normalizeOrderStatusValue($status)
{
    return mhnz_normalize_order_status($status);
}

function redirectToOrderView($id, array $params = [], $fragment = '')
{
    $query = http_build_query(array_merge(['id' => $id], $params));
    $location = 'order_view.php' . ($query ? '?' . $query : '');

    if ($fragment !== '') {
        $location .= '#' . $fragment;
    }

    header('Location: ' . $location);
    exit;
}

function applyOrderStatusUpdate(PDO $pdo, $orderId, $newStatus, $note = '', $oldStatus = null)
{
    return mhnz_update_order_status($pdo, $orderId, $newStatus, $note, 'Admin', 1, 'Admin');
}

/* =========================================================
   GET ORDER ID
========================================================= */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$order = null;
$items = [];

/* =========================================================
   FETCH ORDER + ITEMS
========================================================= */
if ($id > 0) {
    mhnz_reconcile_delivery_assignments($pdo, null, $id);

    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($order) {
        $itemStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $itemStmt->execute([$id]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Fetch assigned delivery staff from order_assignments table
        try {
            $assignmentStmt = $pdo->prepare(
                "SELECT oa.delivery_staff_id, oa.delivery_staff_name, ds.phone_primary 
                FROM order_assignments oa
                LEFT JOIN delivery_staff ds ON ds.id = oa.delivery_staff_id
                WHERE oa.order_id = ? AND oa.is_active = 1 
                ORDER BY oa.assigned_at DESC LIMIT 1"
            );
            $assignmentStmt->execute([$id]);
            $assignment = $assignmentStmt->fetch(PDO::FETCH_ASSOC);
            if ($assignment) {
                $order['delivery_staff'] = $assignment['delivery_staff_id'];
                $order['delivery_staff_name'] = $assignment['delivery_staff_name'];
                $order['delivery_staff_phone'] = $assignment['phone_primary'];
            }
        } catch (PDOException $e) {
            // If table doesn't exist, skip
        }
        
        // Fetch shipment info if exists
        try {
            $shipmentStmt = $pdo->prepare("SELECT * FROM order_shipments WHERE order_id = ? ORDER BY created_at DESC LIMIT 1");
            $shipmentStmt->execute([$id]);
            $shipment = $shipmentStmt->fetch(PDO::FETCH_ASSOC);
            if ($shipment) {
                $order['shipment'] = $shipment;
            }
        } catch (PDOException $e) {
            // If table doesn't exist, skip
        }
    }
}

/* =========================================================
   HANDLE POST ACTIONS (BEFORE HEADER)
========================================================= */

/* Address update */
if (isset($_POST['update_address']) && $order) {
    $stmt = $pdo->prepare("UPDATE orders SET address=? WHERE id=?");
    $stmt->execute([$_POST['address'], $id]);
    header("Location: order_view.php?id=$id&msg=Address updated");
    exit;
}

/* Cancel order */
if (isset($_POST['cancel_order']) && $order) {
    $result = applyOrderStatusUpdate($pdo, $id, 'cancelled', 'Order cancelled from order view', $order['order_status'] ?? null);
    redirectToOrderView(
        $id,
        [$result['success'] ? 'msg' : 'error' => $result['message'] ?? 'Unable to cancel order'],
        'delivery-assignment'
    );
}

/* Assign delivery */
if (isset($_POST['assign_delivery']) && $order) {
    $staffId = (int)$_POST['delivery_staff'];

    if ($staffId <= 0) {
        redirectToOrderView($id, ['error' => 'Please select a delivery staff'], 'delivery-assignment');
    }

    $result = mhnz_assign_order_to_staff($pdo, $id, $staffId, '', 1, 'Admin');
    redirectToOrderView(
        $id,
        [$result['success'] ? 'msg' : 'error' => $result['message'] ?? 'Unable to assign delivery staff'],
        'delivery-assignment'
    );
}

/* Payment status update */
if (isset($_POST['update_payment_status']) && $order) {
    $stmt = $pdo->prepare(
        "UPDATE orders SET payment_status=? WHERE id=?"
    );
    $stmt->execute([$_POST['payment_status'], $id]);
    header("Location: order_view.php?id=$id&msg=Payment status updated");
    exit;
}

/* Return/Refund update - DISABLED (columns don't exist in orders table) */
// if (isset($_POST['update_return']) && $order) {
//     $stmt = $pdo->prepare(
//         "UPDATE orders SET return_status=?, refund_status=? WHERE id=?"
//     );
//     $stmt->execute([
//         $_POST['return_status'],
//         $_POST['refund_status'],
//         $id
//     ]);
//     header("Location: order_view.php?id=$id&msg=Return/refund status updated");
//     exit;
// }

/* Edit order items */
if (isset($_POST['edit_items']) && $order && !empty($_POST['item_id'])) {

    foreach ($_POST['item_id'] as $idx => $itemId) {

        $qty = max(0, (int)$_POST['qty'][$idx]);

        if ($qty === 0) {
            $pdo->prepare(
                "DELETE FROM order_items WHERE id=? AND order_id=?"
            )->execute([$itemId, $id]);
        } else {
            $pdo->prepare(
                "UPDATE order_items SET qty=? WHERE id=? AND order_id=?"
            )->execute([$qty, $itemId, $id]);
        }
    }

    header("Location: order_view.php?id=$id&msg=Order items updated");
    exit;
}

/* Fetch delivery staff from database */
$deliveryStaff = [];
try {
    $staffStmt = $pdo->prepare("SELECT id, full_name as name, phone_primary as phone, status FROM delivery_staff WHERE status IN ('Active', 'On Delivery') ORDER BY full_name ASC");
    $staffStmt->execute();
    $deliveryStaff = $staffStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // If table doesn't exist, use empty array
    $deliveryStaff = [];
}

function formatDisplayLabel($value)
{
    $normalized = strtolower(trim((string) $value));
    $normalized = str_replace(['_', '-'], ' ', $normalized);

    return ucwords($normalized);
}

function formatOrderStageLabel($value)
{
    $normalized = normalizeOrderStatusValue($value);

    if (in_array($normalized, ['shipped', 'out_for_delivery'], true)) {
        return 'Shipped';
    }

    return formatDisplayLabel($normalized);
}

function orderStatusBadgeClass($status)
{
    $status = normalizeOrderStatusValue($status);

    $map = [
        'pending' => 'badge-warning',
        'confirmed' => 'badge-info',
        'processing' => 'badge-primary',
        'packed' => 'badge-accent',
        'shipped' => 'badge-teal',
        'out_for_delivery' => 'badge-brand',
        'delivered' => 'badge-success',
        'cancelled' => 'badge-danger',
        'returned' => 'badge-muted',
    ];

    return $map[$status] ?? 'badge-muted';
}

function paymentStatusBadgeClass($status)
{
    $status = strtolower(trim((string) $status));

    $map = [
        'paid' => 'badge-success',
        'pending' => 'badge-warning',
        'unpaid' => 'badge-danger',
        'failed' => 'badge-danger',
        'refunded' => 'badge-muted',
    ];

    return $map[$status] ?? 'badge-muted';
}

function shipmentStatusBadgeClass($status)
{
    $status = strtolower(trim((string) $status));
    $status = str_replace([' ', '-'], '_', $status);

    $map = [
        'pending' => 'badge-warning',
        'confirmed' => 'badge-info',
        'picked_up' => 'badge-primary',
        'in_transit' => 'badge-teal',
        'out_for_delivery' => 'badge-brand',
        'delivered' => 'badge-success',
        'failed' => 'badge-danger',
        'returned' => 'badge-muted',
    ];

    return $map[$status] ?? 'badge-muted';
}

function formatCurrencyValue($amount)
{
    return 'Rs. ' . number_format((float) $amount, 2);
}

$paymentStatusOptions = ['Pending', 'Paid', 'Unpaid', 'Failed', 'Refunded'];

$orderNumber = mhnz_resolve_order_number((int) $id, $order['created_at'] ?? null, $order['order_number'] ?? null);
$orderStatusValue = normalizeOrderStatusValue($order['order_status'] ?? 'pending');
$orderStatusLabel = formatOrderStageLabel($orderStatusValue);
$paymentStatusValue = strtolower(trim((string) ($order['payment_status'] ?? 'pending')));
$paymentStatusLabel = formatDisplayLabel($paymentStatusValue);
$paymentMethodLabel = trim((string) ($order['payment_method'] ?? '')) ?: 'Not set';
$invoiceNumber = trim((string) ($order['invoice_number'] ?? ''));
$shipmentData = $order['shipment'] ?? null;
$customerName = trim((string) ($order['customer_name'] ?? 'Customer'));
$customerPhone = trim((string) ($order['customer_phone'] ?? ''));
$customerEmail = trim((string) ($order['customer_email'] ?? ''));
$assignedStaffName = trim((string) ($order['delivery_staff_name'] ?? ''));
$assignedStaffPhone = trim((string) ($order['delivery_staff_phone'] ?? ''));
$createdAtLabel = !empty($order['created_at']) ? date('d M Y, h:i A', strtotime($order['created_at'])) : 'Not available';
$updatedAtLabel = !empty($order['updated_at']) ? date('d M Y, h:i A', strtotime($order['updated_at'])) : $createdAtLabel;
$addressText = trim((string) ($order['address'] ?? ''));

$itemCount = count($items);
$totalUnits = 0;
$itemsSubtotal = 0.0;
foreach ($items as $itemRow) {
    $itemQty = (int) ($itemRow['qty'] ?? 0);
    $itemPrice = (float) ($itemRow['price'] ?? 0);

    $totalUnits += $itemQty;
    $itemsSubtotal += $itemQty * $itemPrice;
}

$orderSubtotal = (float) ($order['subtotal'] ?? 0);
if ($orderSubtotal <= 0) {
    $orderSubtotal = $itemsSubtotal > 0 ? $itemsSubtotal : (float) ($order['total_amount'] ?? 0);
}

$taxAmount = (float) ($order['tax_amount'] ?? 0);
$discountAmount = (float) ($order['discount_amount'] ?? 0);
$grandTotal = (float) ($order['total_amount'] ?? 0);
if ($grandTotal <= 0) {
    $grandTotal = max(0, $orderSubtotal + $taxAmount - $discountAmount);
}

$balanceAmount = in_array($paymentStatusValue, ['paid', 'refunded'], true) ? 0.0 : $grandTotal;
$invoiceSummaryText = $invoiceNumber !== '' ? $invoiceNumber : 'Invoice pending';
$shipmentStatusValue = $shipmentData ? strtolower(str_replace([' ', '-'], '_', trim((string) ($shipmentData['shipment_status'] ?? 'pending')))) : 'pending';
$shipmentStatusLabel = $shipmentData ? formatDisplayLabel($shipmentData['shipment_status'] ?? 'pending') : 'Shipment pending';
$trackingReference = trim((string) ($shipmentData['tracking_number'] ?? ''));
if ($trackingReference === '') {
    $trackingReference = trim((string) ($shipmentData['awb_number'] ?? ''));
}
$trackingSummaryText = $trackingReference !== '' ? $trackingReference : ($shipmentData ? 'Tracking pending' : 'No shipment yet');
$shipmentEtaLabel = !empty($shipmentData['expected_delivery_date']) ? date('d M Y', strtotime($shipmentData['expected_delivery_date'])) : 'Not scheduled';
$shipmentShippedAtLabel = !empty($shipmentData['shipped_at']) ? date('d M Y, h:i A', strtotime($shipmentData['shipped_at'])) : 'Not shipped yet';
$shipmentDeliveredAtLabel = !empty($shipmentData['delivered_at']) ? date('d M Y, h:i A', strtotime($shipmentData['delivered_at'])) : 'Pending delivery';
$shipmentCourierLabel = trim((string) ($shipmentData['courier_partner'] ?? '')) ?: 'Not assigned';
$shipmentAwbLabel = trim((string) ($shipmentData['awb_number'] ?? '')) ?: 'Not available';
$shipmentDeskUrl = BASE_PATH . 'order_management/shipment_management.php?order_id=' . $id . '&search=' . rawurlencode((string) $id);
$shipmentActionLabel = $shipmentData ? 'Open Shipment Management' : 'Create in Shipment Management';
$customerInitial = strtoupper(substr($customerName !== '' ? $customerName : 'C', 0, 1));
$addressPreview = $addressText !== '' ? $addressText : 'Address not available';
$deliverySummaryLabel = $assignedStaffName !== '' ? $assignedStaffName : 'Delivery not assigned';
$deliverySummaryMeta = $assignedStaffPhone !== '' ? $assignedStaffPhone : ($shipmentData ? $trackingSummaryText : 'Assign a rider when ready');
$paymentCollectionLabel = $balanceAmount > 0 ? formatCurrencyValue($balanceAmount) . ' pending' : 'Paid in full';
$shipmentSummaryLabel = $shipmentData ? $shipmentStatusLabel : 'Shipment pending';
$shipmentSummaryMeta = $shipmentData
    ? $shipmentCourierLabel . ' | ' . $trackingSummaryText
    : 'Open shipment desk when the order is ready';

$orderFlowStages = [
    'confirmed' => 'Confirmed',
    'processing' => 'Processing',
    'shipped' => 'Shipped',
    'delivered' => 'Delivered',
];
$orderFlowStatusValue = $orderStatusValue;
if (in_array($orderFlowStatusValue, ['pending', 'confirmed'], true)) {
    $orderFlowStatusValue = 'confirmed';
} elseif (in_array($orderFlowStatusValue, ['processing', 'packed'], true)) {
    $orderFlowStatusValue = 'processing';
} elseif (in_array($orderFlowStatusValue, ['shipped', 'out_for_delivery'], true)) {
    $orderFlowStatusValue = 'shipped';
}
$orderFlowKeys = array_keys($orderFlowStages);
$orderFlowIndex = array_search($orderFlowStatusValue, $orderFlowKeys, true);
$isExceptionStatus = in_array($orderStatusValue, ['cancelled', 'returned'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Details #<?= $id ?> - Mahinzo</title>
<style>
:root {
    --bg-start: #eef4f8;
    --bg-end: #f7efe2;
    --surface: rgba(255, 255, 255, 0.88);
    --surface-strong: #ffffff;
    --surface-muted: #f8fbfd;
    --border: #d6e1e8;
    --border-strong: #c4d4df;
    --text: #20384a;
    --text-soft: #6d8192;
    --heading: #13293d;
    --brand: #1f5d80;
    --brand-deep: #16344d;
    --teal: #2b7a78;
    --accent: #bf8330;
    --success: #23714b;
    --danger: #a34535;
    --warning: #9a6b1d;
    --shadow: 0 28px 60px rgba(19, 41, 61, 0.12);
    --shadow-soft: 0 16px 32px rgba(19, 41, 61, 0.08);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Times New Roman', Times, serif;
    color: var(--text);
    background:
        radial-gradient(circle at top left, rgba(31, 93, 128, 0.12), transparent 26%),
        radial-gradient(circle at bottom right, rgba(191, 131, 48, 0.14), transparent 22%),
        linear-gradient(135deg, var(--bg-start) 0%, #f3f8fb 48%, var(--bg-end) 100%);
    min-height: 100vh;
    padding: 24px;
}

.container-admin {
    max-width: 1480px;
    margin: 0 auto;
    background: var(--surface);
    border: 1px solid rgba(255, 255, 255, 0.66);
    border-radius: 28px;
    box-shadow: var(--shadow);
    overflow: hidden;
    backdrop-filter: blur(18px);
}

.page-header {
    position: relative;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 30px 34px;
    color: #ffffff;
    background: linear-gradient(135deg, #17344d 0%, #1f5d80 58%, #2f7d74 100%);
}

.page-header::after {
    content: '';
    position: absolute;
    inset: 0;
    background:
        linear-gradient(90deg, rgba(255, 255, 255, 0.08) 1px, transparent 1px),
        linear-gradient(rgba(255, 255, 255, 0.08) 1px, transparent 1px);
    background-size: 22px 22px;
    opacity: 0.14;
    pointer-events: none;
}

.page-title-wrap,
.header-actions {
    position: relative;
    z-index: 1;
}

.eyebrow {
    display: inline-flex;
    align-items: center;
    padding: 6px 12px;
    margin-bottom: 10px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.18);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.16em;
    text-transform: uppercase;
}

.page-header h1 {
    font-size: 34px;
    line-height: 1.05;
    color: #ffffff;
}

.page-header p {
    max-width: 720px;
    margin-top: 10px;
    color: rgba(255, 255, 255, 0.88);
    font-size: 16px;
    line-height: 1.5;
}

.header-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: flex-end;
}

.content {
    padding: 30px 34px 36px;
}

.hero-board {
    margin-bottom: 24px;
}

.hero-panel {
    padding: 28px;
    border-radius: 26px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.98) 0%, rgba(245, 250, 252, 0.94) 100%);
    box-shadow: var(--shadow-soft);
}

.breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 14px;
    font-size: 13px;
    color: var(--text-soft);
}

.breadcrumb a {
    color: var(--brand);
    text-decoration: none;
    font-weight: 700;
}

.hero-topline {
    display: flex;
    justify-content: space-between;
    gap: 24px;
    align-items: flex-start;
    margin-bottom: 22px;
}

.hero-heading h2 {
    font-size: 42px;
    line-height: 0.95;
    color: var(--heading);
}

.hero-heading p {
    margin-top: 10px;
    color: var(--text-soft);
    line-height: 1.55;
    font-size: 15px;
}

.contact-strip {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 16px;
}

.contact-chip {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid var(--border);
    background: #f6fafc;
    color: var(--heading);
    font-size: 13px;
    font-weight: 700;
}

.hero-badges {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: flex-end;
}

.hero-meta {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
}

.hero-meta-card {
    padding: 18px;
    border-radius: 20px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, #fcfdff 0%, #f4f9fc 100%);
}

.hero-meta-label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--text-soft);
}

.hero-meta-value {
    display: block;
    margin-top: 10px;
    font-size: 28px;
    line-height: 1.08;
    color: var(--heading);
}

.hero-meta-note {
    display: block;
    margin-top: 8px;
    font-size: 13px;
    line-height: 1.45;
    color: var(--text-soft);
}

.hero-anchor-nav {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 22px;
    padding-top: 20px;
    border-top: 1px solid #e6eef3;
}

.hero-anchor-nav a {
    display: inline-flex;
    align-items: center;
    padding: 10px 16px;
    border-radius: 14px;
    border: 1px solid var(--border);
    background: #f6fafc;
    color: var(--heading);
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
}

.hero-anchor-nav a:hover {
    border-color: var(--brand);
    color: var(--brand);
    background: #ffffff;
}

.progress-board {
    margin-bottom: 24px;
    padding: 20px 22px;
    border-radius: 24px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.96) 0%, rgba(245, 250, 252, 0.92) 100%);
    box-shadow: var(--shadow-soft);
}

.progress-title-row {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    align-items: center;
    margin-bottom: 18px;
}

.progress-title-row h3 {
    font-size: 24px;
    color: var(--heading);
}

.progress-title-row p {
    color: var(--text-soft);
    font-size: 14px;
}

.progress-strip {
    display: grid;
    grid-template-columns: repeat(7, minmax(100px, 1fr));
    gap: 14px;
}

.progress-step {
    position: relative;
    padding: 14px 12px 12px;
    border-radius: 18px;
    border: 1px solid var(--border);
    background: #fbfdfe;
}

.progress-step::after {
    content: '';
    position: absolute;
    top: 26px;
    right: -14px;
    width: 14px;
    height: 2px;
    background: var(--border);
}

.progress-step:last-child::after {
    display: none;
}

.progress-step strong {
    display: block;
    margin-top: 10px;
    font-size: 15px;
    color: var(--heading);
}

.progress-step span {
    display: block;
    margin-top: 6px;
    font-size: 12px;
    color: var(--text-soft);
    line-height: 1.4;
}

.progress-dot {
    width: 22px;
    height: 22px;
    border-radius: 999px;
    border: 2px solid var(--border-strong);
    background: #ffffff;
}

.progress-step.is-complete {
    background: rgba(35, 113, 75, 0.07);
    border-color: rgba(35, 113, 75, 0.18);
}

.progress-step.is-complete .progress-dot {
    background: var(--success);
    border-color: var(--success);
}

.progress-step.is-complete::after {
    background: rgba(35, 113, 75, 0.32);
}

.progress-step.is-current {
    background: rgba(31, 93, 128, 0.08);
    border-color: rgba(31, 93, 128, 0.22);
    box-shadow: inset 0 0 0 1px rgba(31, 93, 128, 0.08);
}

.progress-step.is-current .progress-dot {
    background: var(--brand);
    border-color: var(--brand);
    box-shadow: 0 0 0 6px rgba(31, 93, 128, 0.12);
}

.exception-banner {
    margin-top: 18px;
    padding: 16px 18px;
    border-radius: 18px;
    background: rgba(163, 69, 53, 0.08);
    border: 1px solid rgba(163, 69, 53, 0.18);
    color: #8b3427;
    line-height: 1.55;
}

.btn {
    border: none;
    border-radius: 12px;
    cursor: pointer;
    padding: 12px 18px;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: transform 0.22s ease, box-shadow 0.22s ease, background 0.22s ease;
    font-family: 'Times New Roman', Times, serif;
}

.btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 14px 28px rgba(19, 41, 61, 0.12);
}

.btn-primary {
    background: linear-gradient(135deg, var(--brand-deep) 0%, var(--brand) 100%);
    color: #ffffff;
}

.btn-secondary {
    background: #edf3f7;
    color: var(--heading);
    border: 1px solid var(--border);
}

.btn-success {
    background: linear-gradient(135deg, #1d7a51 0%, #2f9a69 100%);
    color: #ffffff;
}

.btn-danger {
    background: linear-gradient(135deg, #a34535 0%, #bf5744 100%);
    color: #ffffff;
}

.btn-back,
.btn-ghost {
    color: #ffffff;
    background: rgba(255, 255, 255, 0.12);
    border: 1px solid rgba(255, 255, 255, 0.24);
}

.btn-back:hover,
.btn-ghost:hover {
    background: rgba(255, 255, 255, 0.22);
}

.btn-sm {
    padding: 8px 12px;
    font-size: 12px;
    border-radius: 10px;
}

.alert-success,
.alert-danger {
    padding: 16px 18px;
    margin-bottom: 20px;
    border-radius: 16px;
    font-weight: 700;
    border: 1px solid transparent;
}

.alert-success {
    background: linear-gradient(135deg, rgba(35, 113, 75, 0.14) 0%, rgba(71, 166, 109, 0.14) 100%);
    color: #0d5b35;
    border-color: rgba(35, 113, 75, 0.18);
}

.alert-danger {
    background: linear-gradient(135deg, rgba(163, 69, 53, 0.14) 0%, rgba(215, 99, 86, 0.14) 100%);
    color: #84251d;
    border-color: rgba(163, 69, 53, 0.18);
}

.status-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 12px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    border: 1px solid transparent;
}

.badge-brand {
    background: rgba(31, 93, 128, 0.12);
    color: var(--brand);
    border-color: rgba(31, 93, 128, 0.18);
}

.badge-primary,
.badge-info {
    background: rgba(58, 123, 196, 0.12);
    color: #21527d;
    border-color: rgba(58, 123, 196, 0.18);
}

.badge-teal {
    background: rgba(43, 122, 120, 0.12);
    color: var(--teal);
    border-color: rgba(43, 122, 120, 0.18);
}

.badge-success {
    background: rgba(35, 113, 75, 0.12);
    color: var(--success);
    border-color: rgba(35, 113, 75, 0.18);
}

.badge-warning,
.badge-accent {
    background: rgba(191, 131, 48, 0.12);
    color: var(--warning);
    border-color: rgba(191, 131, 48, 0.18);
}

.badge-danger {
    background: rgba(163, 69, 53, 0.12);
    color: var(--danger);
    border-color: rgba(163, 69, 53, 0.18);
}

.badge-muted {
    background: rgba(109, 129, 146, 0.12);
    color: #5c6d7d;
    border-color: rgba(109, 129, 146, 0.18);
}

.workspace-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.6fr) minmax(320px, 0.95fr);
    gap: 22px;
    align-items: start;
}

.main-column,
.side-column {
    display: grid;
    gap: 22px;
}

.operation-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.section-card {
    border-radius: 24px;
    border: 1px solid var(--border);
    background: var(--surface-strong);
    padding: 24px;
    box-shadow: var(--shadow-soft);
}

.section-head {
    margin-bottom: 18px;
}

.section-kicker {
    display: inline-block;
    margin-bottom: 8px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--text-soft);
}

.section-title {
    font-size: 30px;
    line-height: 1.08;
    color: var(--heading);
}

.section-note {
    margin-top: 10px;
    font-size: 15px;
    line-height: 1.55;
    color: var(--text-soft);
}

.customer-profile {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 18px;
    padding: 18px;
    border-radius: 18px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, #fbfdff 0%, #f3f8fb 100%);
}

.customer-avatar {
    width: 56px;
    height: 56px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 18px;
    background: linear-gradient(135deg, var(--brand-deep) 0%, var(--brand) 100%);
    color: #ffffff;
    font-size: 24px;
    font-weight: 700;
    flex-shrink: 0;
}

.customer-profile-copy strong {
    display: block;
    font-size: 20px;
    color: var(--heading);
}

.customer-profile-copy span {
    display: block;
    margin-top: 6px;
    color: var(--text-soft);
    line-height: 1.5;
}

.edit-form {
    padding: 20px;
    border-radius: 18px;
    background: linear-gradient(180deg, #fbfdfe 0%, #f2f7fa 100%);
    border: 1px solid var(--border);
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
}

.full-span {
    grid-column: 1 / -1;
}

.form-group {
    margin-bottom: 16px;
}

.form-group:last-child {
    margin-bottom: 0;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: var(--text-soft);
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    border: 1px solid var(--border-strong);
    border-radius: 14px;
    padding: 13px 14px;
    background: #ffffff;
    color: var(--text);
    font-size: 15px;
    font-family: 'Times New Roman', Times, serif;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    outline: none;
    border-color: var(--brand);
    box-shadow: 0 0 0 4px rgba(31, 93, 128, 0.10);
}

.readonly-field {
    background: #f3f7fa !important;
    color: var(--heading) !important;
}

.inline-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 18px;
}

.notice-card {
    padding: 18px;
    border-radius: 18px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, #fbfdff 0%, #f4f8fb 100%);
}

.notice-card.warning {
    background: linear-gradient(180deg, rgba(191, 131, 48, 0.12) 0%, rgba(191, 131, 48, 0.06) 100%);
    border-color: rgba(191, 131, 48, 0.18);
}

.notice-card.success {
    background: linear-gradient(180deg, rgba(35, 113, 75, 0.10) 0%, rgba(35, 113, 75, 0.06) 100%);
    border-color: rgba(35, 113, 75, 0.18);
}

.notice-card p {
    font-size: 15px;
    line-height: 1.55;
    color: var(--text);
}

.shipment-details {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 14px;
    margin-top: 18px;
}

.shipment-detail {
    padding: 16px;
    border-radius: 16px;
    background: #f9fbfc;
    border: 1px solid var(--border);
}

.shipment-detail span {
    display: block;
    margin-bottom: 8px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: var(--text-soft);
}

.shipment-detail strong {
    color: var(--heading);
    font-size: 16px;
    line-height: 1.4;
}

.detail-list {
    display: grid;
    gap: 12px;
}

.detail-row {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid #edf3f6;
    font-size: 15px;
}

.detail-row:last-child {
    padding-bottom: 0;
    border-bottom: none;
}

.detail-row span {
    color: var(--text-soft);
}

.detail-row strong {
    text-align: right;
    color: var(--heading);
}

.address-copy {
    margin-bottom: 18px;
    padding: 16px 18px;
    border-radius: 16px;
    background: #f9fbfc;
    border: 1px solid var(--border);
    color: var(--text);
    line-height: 1.65;
    white-space: pre-line;
}

.helper-text {
    margin-top: 10px;
    font-size: 14px;
    color: var(--text-soft);
}

.items-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(280px, 320px);
    gap: 18px;
    align-items: start;
}

.items-table-shell {
    overflow-x: auto;
    border-radius: 20px;
    border: 1px solid var(--border);
    background: #ffffff;
}

.items-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 760px;
}

.items-table thead {
    background: linear-gradient(135deg, var(--brand-deep) 0%, var(--brand) 100%);
}

.items-table th {
    padding: 16px 14px;
    color: #ffffff;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    text-align: left;
}

.items-table td {
    padding: 16px 14px;
    border-bottom: 1px solid #edf3f6;
    font-size: 15px;
    color: var(--text);
    vertical-align: middle;
}

.items-table tbody tr:nth-child(even) {
    background: #fbfdfe;
}

.items-table tbody tr:hover {
    background: #f3f8fb;
}

.qty-input {
    width: 90px !important;
}

.table-total-row td {
    background: linear-gradient(180deg, rgba(31, 93, 128, 0.08) 0%, rgba(31, 93, 128, 0.02) 100%);
    font-weight: 700;
    color: var(--heading);
}

.empty-items {
    padding: 28px;
    border-radius: 18px;
    background: #f9fbfc;
    border: 1px dashed var(--border-strong);
    text-align: center;
    color: var(--text-soft);
    font-size: 15px;
}

.totals-card {
    padding: 22px;
    border-radius: 20px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, #fcfdff 0%, #f3f8fb 100%);
}

.totals-heading {
    margin-bottom: 16px;
}

.totals-heading h3 {
    font-size: 22px;
    color: var(--heading);
}

.totals-heading p {
    margin-top: 6px;
    font-size: 14px;
    color: var(--text-soft);
    line-height: 1.5;
}

.totals-list {
    display: grid;
    gap: 14px;
}

.totals-row {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    align-items: center;
    font-size: 15px;
}

.totals-row span {
    color: var(--text-soft);
}

.totals-row strong {
    color: var(--heading);
    text-align: right;
}

.totals-row.total-grand {
    padding-top: 14px;
    border-top: 1px solid var(--border);
    font-size: 18px;
}

.totals-caption {
    margin-top: 16px;
    font-size: 13px;
    color: var(--text-soft);
    line-height: 1.5;
}

.danger-card {
    border-color: rgba(163, 69, 53, 0.18);
    background: linear-gradient(180deg, rgba(255, 247, 246, 0.96) 0%, rgba(255, 252, 251, 0.96) 100%);
}

.danger-text {
    margin-bottom: 18px;
    color: #824137;
    line-height: 1.55;
}

.empty-state {
    text-align: center;
    padding: 76px 24px;
}

.empty-state h2 {
    font-size: 34px;
    color: var(--heading);
    margin-bottom: 12px;
}

.empty-state p {
    max-width: 520px;
    margin: 0 auto 28px;
    color: var(--text-soft);
    line-height: 1.6;
}

.quick-shell {
    display: grid;
    gap: 22px;
}

.quick-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    padding: 26px 28px;
    border-radius: 24px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.99) 0%, rgba(244, 249, 252, 0.96) 100%);
    box-shadow: var(--shadow-soft);
}

.quick-head-main {
    display: grid;
    gap: 10px;
}

.quick-head-main h2 {
    font-size: 38px;
    line-height: 1;
    color: var(--heading);
}

.quick-order-line {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.quick-order-line span {
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--text-soft);
}

.quick-order-line strong {
    color: var(--brand);
    font-size: 14px;
}

.quick-head-main p {
    max-width: 780px;
    color: var(--text-soft);
    line-height: 1.6;
    font-size: 15px;
}

.quick-side {
    display: grid;
    gap: 14px;
    justify-items: end;
    min-width: 280px;
}

.quick-info {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
}

.quick-amount {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 16px;
    border-radius: 14px;
    background: rgba(35, 113, 75, 0.12);
    color: var(--success);
    font-size: 17px;
    font-weight: 700;
    border: 1px solid rgba(35, 113, 75, 0.16);
}

.quick-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: flex-end;
}

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
}

.quick-card {
    padding: 20px;
    border-radius: 22px;
    border: 1px solid var(--border);
    background: var(--surface-strong);
    box-shadow: var(--shadow-soft);
}

.quick-card h3 {
    margin-bottom: 8px;
    color: var(--heading);
    font-size: 22px;
}

.quick-card p {
    color: var(--text-soft);
    line-height: 1.55;
    font-size: 14px;
}

.quick-card .card-label {
    display: inline-block;
    margin-bottom: 10px;
    color: var(--text-soft);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.quick-card .card-value {
    display: block;
    color: var(--heading);
    font-size: 22px;
    font-weight: 700;
    line-height: 1.25;
}

.quick-card .card-meta {
    display: block;
    margin-top: 8px;
    color: var(--text-soft);
    line-height: 1.55;
    font-size: 14px;
    white-space: pre-line;
}

.timeline-card {
    padding: 22px 24px;
}

.timeline-strip {
    display: grid;
    grid-template-columns: repeat(7, minmax(90px, 1fr));
    gap: 12px;
    margin-top: 18px;
}

.timeline-stage {
    position: relative;
    padding: 14px 12px;
    border-radius: 18px;
    border: 1px solid var(--border);
    background: #fbfdfe;
}

.timeline-stage::after {
    content: '';
    position: absolute;
    top: 26px;
    right: -12px;
    width: 12px;
    height: 2px;
    background: var(--border);
}

.timeline-stage:last-child::after {
    display: none;
}

.timeline-stage strong {
    display: block;
    margin-top: 10px;
    color: var(--heading);
    font-size: 15px;
}

.timeline-stage span {
    display: block;
    margin-top: 6px;
    color: var(--text-soft);
    font-size: 12px;
    line-height: 1.45;
}

.timeline-stage .progress-dot {
    width: 18px;
    height: 18px;
}

.timeline-stage.is-complete {
    background: rgba(35, 113, 75, 0.07);
    border-color: rgba(35, 113, 75, 0.18);
}

.timeline-stage.is-complete .progress-dot {
    background: var(--success);
    border-color: var(--success);
}

.timeline-stage.is-complete::after {
    background: rgba(35, 113, 75, 0.32);
}

.timeline-stage.is-current {
    background: rgba(31, 93, 128, 0.08);
    border-color: rgba(31, 93, 128, 0.22);
}

.timeline-stage.is-current .progress-dot {
    background: var(--brand);
    border-color: var(--brand);
    box-shadow: 0 0 0 5px rgba(31, 93, 128, 0.10);
}

.quick-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(310px, 0.95fr);
    gap: 22px;
    align-items: start;
}

.primary-stack,
.action-sidebar,
.details-grid {
    display: grid;
    gap: 22px;
}

.action-sidebar {
    position: sticky;
    top: 24px;
}

.action-box {
    padding: 22px;
}

.action-box .section-head {
    margin-bottom: 14px;
}

.action-box .section-title {
    font-size: 24px;
}

.action-box .section-note {
    margin-top: 8px;
    font-size: 14px;
}

.action-box .edit-form {
    padding: 18px;
}

.action-box .inline-actions .btn {
    width: 100%;
}

.items-card .section-note {
    margin-top: 8px;
}

.simple-table-shell {
    overflow-x: auto;
    border-radius: 18px;
    border: 1px solid var(--border);
    background: #ffffff;
}

.simple-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 640px;
}

.simple-table thead {
    background: #eff5f8;
}

.simple-table th {
    padding: 14px 16px;
    color: var(--heading);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    text-align: left;
    border-bottom: 1px solid var(--border);
}

.simple-table td {
    padding: 16px;
    border-bottom: 1px solid #edf3f6;
    color: var(--text);
    vertical-align: middle;
}

.simple-table tbody tr:last-child td {
    border-bottom: none;
}

.simple-table tbody tr:nth-child(even) {
    background: #fbfdfe;
}

.item-main {
    display: grid;
    gap: 4px;
}

.item-main strong {
    color: var(--heading);
    font-size: 16px;
}

.item-main span {
    color: var(--text-soft);
    font-size: 13px;
}

.item-qty-input {
    width: 74px !important;
    text-align: center;
}

.items-footer {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-top: 18px;
}

.footer-metric {
    padding: 16px;
    border-radius: 18px;
    border: 1px solid var(--border);
    background: linear-gradient(180deg, #fbfdff 0%, #f4f8fb 100%);
}

.footer-metric span {
    display: block;
    margin-bottom: 8px;
    color: var(--text-soft);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
}

.footer-metric strong {
    color: var(--heading);
    font-size: 20px;
}

.details-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.details-panel {
    border: 1px solid var(--border);
    border-radius: 24px;
    background: linear-gradient(180deg, #fbfdff 0%, #f3f8fb 100%);
    box-shadow: var(--shadow-soft);
    overflow: hidden;
}

.details-panel summary {
    list-style: none;
    display: grid;
    gap: 6px;
    padding: 20px 22px;
    cursor: pointer;
    position: relative;
}

.details-panel summary::-webkit-details-marker {
    display: none;
}

.details-panel summary::after {
    content: 'Expand';
    position: absolute;
    top: 50%;
    right: 22px;
    transform: translateY(-50%);
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid rgba(31, 93, 128, 0.14);
    background: rgba(255, 255, 255, 0.85);
    color: var(--brand);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.details-panel[open] summary {
    border-bottom: 1px solid var(--border);
}

.details-panel[open] summary::after {
    content: 'Collapse';
}

.details-panel summary strong {
    display: block;
    max-width: calc(100% - 120px);
    color: var(--heading);
    font-size: 20px;
}

.details-panel summary small {
    display: block;
    max-width: calc(100% - 120px);
    color: var(--text-soft);
    font-size: 13px;
    line-height: 1.55;
}

.details-panel-kicker {
    color: var(--text-soft);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
}

.details-panel-body {
    padding: 22px;
}

.mini-list {
    display: grid;
    gap: 12px;
}

.mini-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding-bottom: 12px;
    border-bottom: 1px solid #edf3f6;
}

.mini-row:last-child {
    padding-bottom: 0;
    border-bottom: none;
}

.mini-row span {
    color: var(--text-soft);
    font-size: 14px;
}

.mini-row strong {
    color: var(--heading);
    font-size: 15px;
    text-align: right;
}

.compact-address {
    margin-bottom: 16px;
    padding: 14px 16px;
    border-radius: 16px;
    border: 1px solid var(--border);
    background: #f9fbfc;
    color: var(--text);
    line-height: 1.65;
    white-space: pre-line;
}

@media print {
    body {
        background: #ffffff;
        padding: 0;
    }

    .container-admin {
        border: none;
        border-radius: 0;
        box-shadow: none;
        background: #ffffff;
    }

    .page-header,
    .header-actions,
    .btn,
    .danger-card,
    .edit-form,
    .hero-anchor-nav,
    .quick-actions {
        display: none !important;
    }

    .content {
        padding: 0;
    }

    .quick-header,
    .summary-grid,
    .quick-layout,
    .details-grid,
    .details-panel-body,
    .workspace-grid,
    .operation-grid,
    .hero-meta,
    .items-layout {
        display: block;
    }

    .section-card {
        box-shadow: none;
        border-radius: 0;
        border: none;
        page-break-inside: avoid;
    }

    .details-panel summary {
        display: none;
    }
}

@media (max-width: 1100px) {
    .summary-grid,
    .details-grid,
    .hero-board,
    .workspace-grid,
    .operation-grid {
        grid-template-columns: 1fr;
    }

    .quick-layout {
        grid-template-columns: 1fr;
    }

    .action-sidebar {
        position: static;
    }

    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .hero-meta,
    .items-layout {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .progress-strip,
    .timeline-strip {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}

@media (max-width: 760px) {
    body {
        padding: 14px;
    }

    .page-header,
    .content {
        padding: 22px 18px;
    }

    .page-header {
        flex-direction: column;
        align-items: flex-start;
    }

    .header-actions {
        width: 100%;
        justify-content: flex-start;
    }

    .page-header h1 {
        font-size: 28px;
    }

    .quick-header,
    .hero-topline,
    .progress-title-row {
        flex-direction: column;
        align-items: flex-start;
    }

    .quick-side,
    .quick-info,
    .quick-actions {
        justify-items: flex-start;
        justify-content: flex-start;
        width: 100%;
    }

    .quick-head-main h2 {
        font-size: 30px;
    }

    .hero-badges {
        justify-content: flex-start;
    }

    .summary-grid,
    .details-grid,
    .quick-layout,
    .hero-meta,
    .progress-strip,
    .items-layout {
        grid-template-columns: 1fr;
    }

    .timeline-strip {
        grid-template-columns: 1fr;
    }

    .progress-step::after {
        display: none;
    }

    .timeline-stage::after {
        display: none;
    }

    .section-title {
        font-size: 26px;
    }

    .mini-row,
    .detail-row {
        flex-direction: column;
        align-items: flex-start;
    }

    .mini-row strong,
    .detail-row strong {
        text-align: left;
    }

    .customer-profile {
        align-items: flex-start;
    }

    .simple-table {
        min-width: 560px;
    }

    .items-footer {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .details-panel summary {
        padding-right: 18px;
    }

    .details-panel summary::after {
        position: static;
        transform: none;
        justify-self: start;
        margin-top: 6px;
    }

    .details-panel summary strong,
    .details-panel summary small {
        max-width: 100%;
    }

    .items-table {
        min-width: 640px;
    }
}
</style>
</head>
<body>

<div class="container-admin">
    <div class="page-header">
        <div class="page-title-wrap">
            <span class="eyebrow">Order Operations</span>
            <h1>Order Details</h1>
            <p>
                <?php if ($order): ?>
                    Manage fulfillment, payment, shipping, and invoice actions for <?= htmlspecialchars($orderNumber) ?> from one place.
                <?php else: ?>
                    Review order information, delivery flow, and billing handoff from a single control page.
                <?php endif; ?>
            </p>
        </div>
        <div class="header-actions">
            <a href="<?php echo BASE_PATH; ?>order_management/order_master_list.php" class="btn btn-back">Back to Orders</a>
            <?php if ($order): ?>
                <a class="btn btn-ghost" href="<?php echo BASE_PATH; ?>order_management/order_print_preview.php?order_id=<?= $id ?>">Print Bill</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="content">

<?php if ($order): ?>

    <?php if (isset($_GET['msg'])): ?>
        <div class="alert-success">
            <?= htmlspecialchars($_GET['msg']) ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <div class="alert-danger">
            <?= htmlspecialchars($_GET['error']) ?>
        </div>
    <?php endif; ?>

    <div class="quick-shell">
        <section class="quick-header">
            <div class="quick-head-main">
                <div class="quick-order-line">
                    <span>Order Quick View</span>
                    <strong><?= htmlspecialchars($orderNumber) ?></strong>
                </div>
                <h2><?= htmlspecialchars($orderNumber) ?></h2>
                <p>Placed on <?= htmlspecialchars($createdAtLabel) ?> by <?= htmlspecialchars($customerName !== '' ? $customerName : 'Customer') ?>. Important details stay above fold so you can decide fast without scanning every section first.</p>
            </div>
            <div class="quick-side">
                <div class="quick-info">
                    <span class="status-badge <?= orderStatusBadgeClass($orderStatusValue) ?>"><?= htmlspecialchars($orderStatusLabel) ?></span>
                    <span class="status-badge <?= paymentStatusBadgeClass($paymentStatusValue) ?>"><?= htmlspecialchars($paymentStatusLabel) ?></span>
                    <span class="quick-amount"><?= htmlspecialchars(formatCurrencyValue($grandTotal)) ?></span>
                </div>
                <div class="quick-actions">
                    <a href="#delivery-assignment" class="btn btn-secondary btn-sm">Open Actions</a>
                    <a href="<?= htmlspecialchars($shipmentDeskUrl) ?>" class="btn btn-secondary btn-sm"><?= htmlspecialchars($shipmentActionLabel) ?></a>
                </div>
            </div>
        </section>

        <section class="summary-grid">
            <article class="quick-card">
                <span class="card-label">Customer</span>
                <span class="card-value"><?= htmlspecialchars($customerName !== '' ? $customerName : 'Customer') ?></span>
                <span class="card-meta"><?= htmlspecialchars($customerPhone !== '' ? $customerPhone : 'Phone number not available') ?><?= $customerEmail !== '' ? "\n" . htmlspecialchars($customerEmail) : '' ?></span>
            </article>

            <article class="quick-card">
                <span class="card-label">Delivery</span>
                <span class="card-value"><?= htmlspecialchars($deliverySummaryLabel) ?></span>
                <span class="card-meta"><?= htmlspecialchars($deliverySummaryMeta) ?></span>
            </article>

            <article class="quick-card">
                <span class="card-label">Payment</span>
                <span class="card-value"><?= htmlspecialchars($paymentMethodLabel) ?></span>
                <span class="card-meta"><?= htmlspecialchars($paymentCollectionLabel) . "\nInvoice: " . htmlspecialchars($invoiceSummaryText) ?></span>
            </article>

            <article class="quick-card">
                <span class="card-label">Address</span>
                <span class="card-value"><?= htmlspecialchars($shipmentSummaryLabel) ?></span>
                <span class="card-meta"><?= htmlspecialchars($addressPreview) ?></span>
            </article>
        </section>

        <section class="section-card timeline-card">
            <div class="section-head">
                <span class="section-kicker">Timeline</span>
                <h2 class="section-title">Order Journey</h2>
                <p class="section-note">Confirmed to delivered flow in one clean line.</p>
            </div>

            <div class="timeline-strip">
                <?php foreach ($orderFlowStages as $stageKey => $stageLabel): ?>
                    <?php
                    $stageIndex = array_search($stageKey, $orderFlowKeys, true);
                    $stepClass = '';
                    if (!$isExceptionStatus && $orderFlowIndex !== false) {
                        if ($stageIndex < $orderFlowIndex) {
                            $stepClass = 'is-complete';
                        } elseif ($stageIndex === $orderFlowIndex) {
                            $stepClass = 'is-current';
                        }
                    }
                    ?>
                    <div class="timeline-stage <?= $stepClass ?>">
                        <div class="progress-dot"></div>
                        <strong><?= htmlspecialchars($stageLabel) ?></strong>
                        <span><?= $stageKey === 'confirmed' ? 'Order approved' : ($stageKey === 'processing' ? 'Work in progress' : ($stageKey === 'shipped' ? 'Handed to shipping' : 'Final handoff')) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($isExceptionStatus): ?>
                <div class="exception-banner">
                    This order is currently marked as <strong><?= htmlspecialchars($orderStatusLabel) ?></strong>. Regular fulfillment flow is paused until the exception is resolved.
                </div>
            <?php endif; ?>
        </section>

        <div class="quick-layout">
            <div class="primary-stack">
            <section class="section-card items-card" id="order-items">
                <div class="section-head">
                    <span class="section-kicker">Items</span>
                    <h2 class="section-title">Order Items</h2>
                    <p class="section-note">Simple product view first. Change quantity only if you really need to edit the order.</p>
                </div>

                <?php if (!empty($items)): ?>
                    <form method="post" class="edit-form">
                        <input type="hidden" name="edit_items" value="1">

                        <div class="simple-table-shell">
                            <table class="simple-table">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Qty</th>
                                        <th>Price</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($items as $item): ?>
                                        <?php $lineSubtotal = ((float) ($item['price'] ?? 0)) * ((int) ($item['qty'] ?? 0)); ?>
                                        <tr>
                                            <td>
                                                <div class="item-main">
                                                    <strong><?= htmlspecialchars((string) ($item['product_name'] ?? 'Item')) ?></strong>
                                                    <span><?= htmlspecialchars((string) ($item['variant_name'] ?? 'Standard')) ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <input type="hidden" name="item_id[]" value="<?= $item['id'] ?>">
                                                <input class="item-qty-input" type="number" name="qty[]" value="<?= (int) ($item['qty'] ?? 0) ?>" min="0">
                                            </td>
                                            <td><?= htmlspecialchars(formatCurrencyValue($item['price'] ?? 0)) ?></td>
                                            <td><strong><?= htmlspecialchars(formatCurrencyValue($lineSubtotal)) ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="items-footer">
                            <div class="footer-metric">
                                <span>Item Lines</span>
                                <strong><?= $itemCount ?></strong>
                            </div>
                            <div class="footer-metric">
                                <span>Total Units</span>
                                <strong><?= $totalUnits ?></strong>
                            </div>
                            <div class="footer-metric">
                                <span>Items Subtotal</span>
                                <strong><?= htmlspecialchars(formatCurrencyValue($orderSubtotal)) ?></strong>
                            </div>
                            <div class="footer-metric">
                                <span>Grand Total</span>
                                <strong><?= htmlspecialchars(formatCurrencyValue($grandTotal)) ?></strong>
                            </div>
                        </div>

                        <div class="inline-actions">
                            <button class="btn btn-success" name="edit_items">Save Item Changes</button>
                        </div>
                        <p class="helper-text">Need to remove an item? Set quantity to 0 and save.</p>
                    </form>
                <?php else: ?>
                    <div class="empty-items">No order items are available for this order yet.</div>
                <?php endif; ?>
            </section>
            <details class="details-panel">
                <summary>
                    <span class="details-panel-kicker">More Details</span>
                    <strong>Customer, billing, shipment and address</strong>
                    <small>Open this only when you need the full record. The top area stays focused on quick decisions.</small>
                </summary>
                <div class="details-panel-body">
                    <div class="details-grid">
                        <section class="section-card" id="customer-summary">
                            <div class="section-head">
                                <span class="section-kicker">Customer</span>
                                <h2 class="section-title">Customer Snapshot</h2>
                                <p class="section-note">Basic contact and audit information only.</p>
                            </div>
                            <div class="customer-profile">
                                <span class="customer-avatar"><?= htmlspecialchars($customerInitial) ?></span>
                                <div class="customer-profile-copy">
                                    <strong><?= htmlspecialchars($customerName !== '' ? $customerName : 'Customer') ?></strong>
                                    <span><?= htmlspecialchars($customerPhone !== '' ? $customerPhone : 'Phone number not available') ?></span>
                                    <span><?= htmlspecialchars($customerEmail !== '' ? $customerEmail : 'Email address not available') ?></span>
                                </div>
                            </div>
                            <div class="mini-list">
                                <div class="mini-row">
                                    <span>Order Number</span>
                                    <strong><?= htmlspecialchars($orderNumber) ?></strong>
                                </div>
                                <div class="mini-row">
                                    <span>Placed At</span>
                                    <strong><?= htmlspecialchars($createdAtLabel) ?></strong>
                                </div>
                                <div class="mini-row">
                                    <span>Last Updated</span>
                                    <strong><?= htmlspecialchars($updatedAtLabel) ?></strong>
                                </div>
                                <div class="mini-row">
                                    <span>Current Status</span>
                                    <strong><span class="status-badge <?= orderStatusBadgeClass($orderStatusValue) ?>"><?= htmlspecialchars($orderStatusLabel) ?></span></strong>
                                </div>
                            </div>
                        </section>

                        <section class="section-card" id="billing-summary">
                            <div class="section-head">
                                <span class="section-kicker">Billing</span>
                                <h2 class="section-title">Payment Summary</h2>
                                <p class="section-note">Money view without extra noise.</p>
                            </div>
                            <div class="mini-list">
                                <div class="mini-row">
                                    <span>Payment Status</span>
                                    <strong><span class="status-badge <?= paymentStatusBadgeClass($paymentStatusValue) ?>"><?= htmlspecialchars($paymentStatusLabel) ?></span></strong>
                                </div>
                                <div class="mini-row">
                                    <span>Payment Method</span>
                                    <strong><?= htmlspecialchars($paymentMethodLabel) ?></strong>
                                </div>
                                <div class="mini-row">
                                    <span>Items Subtotal</span>
                                    <strong><?= htmlspecialchars(formatCurrencyValue($orderSubtotal)) ?></strong>
                                </div>
                                <?php if ($discountAmount > 0): ?>
                                    <div class="mini-row">
                                        <span>Discount</span>
                                        <strong>-<?= htmlspecialchars(formatCurrencyValue($discountAmount)) ?></strong>
                                    </div>
                                <?php endif; ?>
                                <?php if ($taxAmount > 0): ?>
                                    <div class="mini-row">
                                        <span>Tax</span>
                                        <strong><?= htmlspecialchars(formatCurrencyValue($taxAmount)) ?></strong>
                                    </div>
                                <?php endif; ?>
                                <div class="mini-row">
                                    <span>Grand Total</span>
                                    <strong><?= htmlspecialchars(formatCurrencyValue($grandTotal)) ?></strong>
                                </div>
                                <div class="mini-row">
                                    <span>Collection</span>
                                    <strong><?= htmlspecialchars($balanceAmount > 0 ? formatCurrencyValue($balanceAmount) : 'Paid in full') ?></strong>
                                </div>
                            </div>
                        </section>

                        <section class="section-card" id="shipment-management">
                            <div class="section-head">
                                <span class="section-kicker">Shipment</span>
                                <h2 class="section-title">Shipment Snapshot</h2>
                                <p class="section-note">Detailed tracking stays in shipment management. Here you only see the latest snapshot.</p>
                            </div>

                            <?php if ($shipmentData): ?>
                                <div class="mini-list">
                                    <div class="mini-row">
                                        <span>Status</span>
                                        <strong><span class="status-badge <?= shipmentStatusBadgeClass($shipmentStatusValue) ?>"><?= htmlspecialchars($shipmentStatusLabel) ?></span></strong>
                                    </div>
                                    <div class="mini-row">
                                        <span>Courier</span>
                                        <strong><?= htmlspecialchars($shipmentCourierLabel) ?></strong>
                                    </div>
                                    <div class="mini-row">
                                        <span>Tracking</span>
                                        <strong><?= htmlspecialchars($trackingSummaryText) ?></strong>
                                    </div>
                                    <div class="mini-row">
                                        <span>Expected Delivery</span>
                                        <strong><?= htmlspecialchars($shipmentEtaLabel) ?></strong>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="notice-card warning">
                                    <p>No shipment has been created yet for this order.</p>
                                </div>
                            <?php endif; ?>

                            <div class="inline-actions">
                                <a href="<?= htmlspecialchars($shipmentDeskUrl) ?>" class="btn btn-secondary"><?= htmlspecialchars($shipmentActionLabel) ?></a>
                            </div>
                        </section>

                        <section class="section-card">
                            <div class="section-head">
                                <span class="section-kicker">Address</span>
                                <h2 class="section-title">Delivery Address</h2>
                                <p class="section-note">Keep the saved address updated without letting it dominate the top of the page.</p>
                            </div>
                            <div class="compact-address"><?= htmlspecialchars($addressPreview) ?></div>
                            <form method="post" class="edit-form">
                                <div class="form-group">
                                    <label>Delivery Address</label>
                                    <textarea name="address" rows="4" placeholder="Enter complete delivery address"><?= htmlspecialchars($addressText) ?></textarea>
                                </div>
                                <div class="inline-actions">
                                    <button class="btn btn-primary" name="update_address">Update Address</button>
                                </div>
                            </form>
                        </section>
                    </div>
                </div>
            </details>
            </div>

            <aside class="action-sidebar">
                <section class="section-card action-box" id="payment-management">
                    <div class="section-head">
                        <span class="section-kicker">Actions</span>
                        <h2 class="section-title">Payment Status</h2>
                        <p class="section-note">Keep collection status aligned with the real payment state.</p>
                    </div>
                    <form method="post" class="edit-form">
                        <div class="form-group">
                            <label>Current Payment Status</label>
                            <input class="readonly-field" type="text" value="<?= htmlspecialchars($paymentStatusLabel) ?>" readonly>
                        </div>
                        <div class="form-group">
                            <label>Update Payment Status</label>
                            <select name="payment_status">
                                <?php foreach ($paymentStatusOptions as $paymentOption): ?>
                                    <option value="<?= $paymentOption ?>" <?= strtolower((string) ($order['payment_status'] ?? '')) === strtolower($paymentOption) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($paymentOption) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="inline-actions">
                            <button class="btn btn-success" name="update_payment_status">Update Payment Status</button>
                        </div>
                    </form>
                </section>

                <section class="section-card action-box" id="delivery-assignment">
                    <div class="section-head">
                        <span class="section-kicker">Actions</span>
                        <h2 class="section-title">Assign Delivery</h2>
                        <p class="section-note">Pick a rider quickly from the right side panel. Once assigned, the order status moves to Processing automatically.</p>
                    </div>

                    <?php if (empty($deliveryStaff)): ?>
                        <div class="notice-card warning">
                            <p>No active delivery staff are available right now.</p>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="edit-form">
                        <div class="form-group">
                            <label>Select Delivery Person</label>
                            <select name="delivery_staff" <?= empty($deliveryStaff) ? 'disabled' : '' ?>>
                                <option value="">Select staff</option>
                                <?php foreach ($deliveryStaff as $staffRow): ?>
                                    <option value="<?= $staffRow['id'] ?>" <?= (($order['delivery_staff'] ?? '') == $staffRow['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($staffRow['name']) ?><?= !empty($staffRow['phone']) ? ' - ' . htmlspecialchars($staffRow['phone']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="inline-actions">
                            <button class="btn btn-success" name="assign_delivery" <?= empty($deliveryStaff) ? 'disabled' : '' ?>>Assign Delivery Staff</button>
                        </div>
                    </form>
                    <p class="helper-text">Extra status click thevai illa. Delivery boy assign pannumbodhu order automatic-ah Processing aagum.</p>

                    <?php if (!empty($order['delivery_staff'])): ?>
                        <div class="notice-card success">
                            <p><strong>Current assignment:</strong> <?= htmlspecialchars($assignedStaffName !== '' ? $assignedStaffName : 'Staff ID ' . $order['delivery_staff']) ?><?= $assignedStaffPhone !== '' ? ' - ' . htmlspecialchars($assignedStaffPhone) : '' ?></p>
                        </div>
                    <?php else: ?>
                        <p class="helper-text">No delivery staff are assigned yet.</p>
                    <?php endif; ?>
                </section>

                <?php if ($orderStatusValue !== 'cancelled'): ?>
                    <section class="section-card danger-card action-box">
                        <div class="section-head">
                            <span class="section-kicker">Caution</span>
                            <h2 class="section-title">Cancel Order</h2>
                            <p class="section-note">Use this only when the order must stop completely.</p>
                        </div>
                        <p class="danger-text">Cancelling this order updates status immediately and may trigger refund handling in the next workflow.</p>
                        <form method="post" onsubmit="return confirm('Are you sure you want to cancel this order? This action cannot be undone.');">
                            <div class="inline-actions">
                                <button class="btn btn-danger" name="cancel_order">Cancel Order</button>
                            </div>
                        </form>
                    </section>
                <?php endif; ?>
            </aside>
        </div>

<?php else: ?>

    <div class="section-card empty-state">
        <h2>Order Not Found</h2>
        <p>
            The order you are looking for does not exist or has already been removed.
        </p>
        <a class="btn btn-primary" href="<?php echo BASE_PATH; ?>order_management/dashboard.php">Back to Dashboard</a>
    </div>

<?php endif; ?>

    </div>
</div>

</body>
</html>
