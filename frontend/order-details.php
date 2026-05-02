<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/cancel_policy.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$order_id = $_GET['order_id'] ?? 0;
$is_embed = (isset($_GET['embed']) && $_GET['embed'] === '1')
    || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe');
$embed_query = $is_embed ? '&embed=1' : '';
$embed_first_query = $is_embed ? '?embed=1' : '';

if (!$order_id) {
    header('Location: orders.php' . $embed_first_query);
    exit;
}

if (!function_exists('mhnz_resolve_order_item_images')) {
    function mhnz_resolve_order_item_images(PDO $pdo, array $items): array
    {
        $variantIds = [];
        foreach ($items as $item) {
            $variantId = (int) ($item['variant_id'] ?? 0);
            if ($variantId > 0) {
                $variantIds[$variantId] = $variantId;
            }
        }

        if (empty($variantIds)) {
            return $items;
        }

        $imageMap = [];
        $tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
        $variantTables = array_map(static fn($row) => $row[0], $tablesResult);

        foreach ($variantTables as $tableName) {
            $resolvedIds = array_map('intval', array_keys($imageMap));
            $remainingIds = array_values(array_diff(array_values($variantIds), $resolvedIds));

            if (empty($remainingIds)) {
                break;
            }

            try {
                $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
                $hasProductId = in_array('product_id', $columns, true);
                $hasProductMasterId = in_array('product_master_id', $columns, true);

                if (!$hasProductId && !$hasProductMasterId) {
                    continue;
                }

                $productsTableName = preg_replace('/_variants$/', '_products', $tableName);
                $productsTableExists = false;
                $productsColumns = [];

                try {
                    $productsCheck = $pdo->query("SHOW TABLES LIKE '$productsTableName'");
                    if ($productsCheck && $productsCheck->rowCount() > 0) {
                        $productsTableExists = true;
                        $productsColumns = $pdo->query("SHOW COLUMNS FROM `$productsTableName`")->fetchAll(PDO::FETCH_COLUMN);
                    }
                } catch (Exception $e) {
                    $productsTableExists = false;
                }

                $pmJoinKey = 'NULL';
                if ($productsTableExists && $hasProductId && in_array('product_master_id', $productsColumns, true)) {
                    $pmJoinKey = 'p.product_master_id';
                } elseif ($hasProductMasterId) {
                    $pmJoinKey = 'v.product_master_id';
                }

                if ($pmJoinKey === 'NULL') {
                    continue;
                }

                $placeholders = implode(',', array_fill(0, count($remainingIds), '?'));
                $query = "
                    SELECT
                        v.id AS variant_id,
                        pm.image_path
                    FROM `$tableName` v
                    " . ($productsTableExists && $hasProductId ? "LEFT JOIN `$productsTableName` p ON p.id = v.product_id" : "") . "
                    LEFT JOIN product_master pm ON pm.id = {$pmJoinKey}
                    WHERE v.id IN ($placeholders)
                ";

                $stmt = $pdo->prepare($query);
                $stmt->execute($remainingIds);

                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $imageMap[(int) $row['variant_id']] = (string) ($row['image_path'] ?? '');
                }
            } catch (Exception $e) {
                continue;
            }
        }

        foreach ($items as &$item) {
            $variantId = (int) ($item['variant_id'] ?? 0);
            $imagePath = $imageMap[$variantId] ?? '';
            $item['product_image_url'] = $imagePath !== ''
                ? image_url($imagePath)
                : asset('images/no-image.png');
        }
        unset($item);

        return $items;
    }
}

// Fetch order details
try {
    $stmt = $pdo->prepare("
        SELECT * FROM orders 
        WHERE id = ? AND user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$order_id, $user_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        header('Location: orders.php' . $embed_first_query);
        exit;
    }

    mhnz_reconcile_delivery_assignments($pdo, null, (int) $order['id']);
    $order = mhnz_fetch_order($pdo, $order['id']);
    
    // Fetch order items
    $stmtItems = $pdo->prepare("
        SELECT * FROM order_items 
        WHERE order_id = ?
    ");
    $stmtItems->execute([$order_id]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    $items = mhnz_resolve_order_item_images($pdo, $items);
    
} catch (PDOException $e) {
    header('Location: orders.php' . $embed_first_query);
    exit;
}

$statusMeta = mhnz_get_customer_facing_order_status($order);
$status = $statusMeta['tracking_stage'];
$rawOrderStatus = $statusMeta['raw_order_status'];
$displayStatus = $statusMeta['display_stage'];
$statusLabel = $statusMeta['label'];
$deliveryStatusLabel = $statusMeta['delivery_status_label'];
$statusColor = $statusMeta['color'];
$activeItemCount = 0;
foreach ($items as $item) {
    if ((int) ($item['is_cancelled'] ?? 0) === 0) {
        $activeItemCount++;
    }
}

// Check if delivery staff has ACCEPTED (not just assigned) the order
$hasDeliveryStaffAccepted = false;
try {
    $assignStmt = $pdo->prepare("
        SELECT accepted_at, is_active 
        FROM order_assignments 
        WHERE order_id = ? 
        AND is_active = 1 
        AND accepted_at IS NOT NULL
        LIMIT 1
    ");
    $assignStmt->execute([$order_id]);
    $assignment = $assignStmt->fetch(PDO::FETCH_ASSOC);
    $hasDeliveryStaffAccepted = !empty($assignment);
} catch (Exception $e) {
    // If query fails, allow cancellation
    $hasDeliveryStaffAccepted = false;
}

$cancelPolicy = mhnz_get_cancel_eligibility($pdo, (int) $user_id, $order);
$cancelLimitReached = empty($cancelPolicy['can_cancel'])
    && (($cancelPolicy['reason_code'] ?? '') === 'cancel_limit_exceeded');

// Cancel not allowed if: processing/packed/beyond OR delivery staff accepted the assignment
$canCancelItems = !in_array($rawOrderStatus, ['processing', 'packed', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'returned'], true)
    && !$hasDeliveryStaffAccepted
    && !empty($cancelPolicy['can_cancel']);
$canCancelOrder = $canCancelItems && $activeItemCount > 0;

$flashType = '';
$flashMessage = '';
$successKey = trim((string) ($_GET['success'] ?? ''));
$errorKey = trim((string) ($_GET['error'] ?? ''));

$successMessages = [
    'order_cancelled' => 'Your order has been cancelled successfully.',
    'order_cancelled_instant_refund' => 'Your order has been cancelled. Refund completed instantly.',
    'order_cancelled_delayed_refund' => 'Your order has been cancelled. Refund will be processed within 1 to 24 hours.',
    'item_cancelled' => 'Selected product has been cancelled successfully.',
];

$errorMessages = [
    'invalid_request' => 'Invalid cancellation request.',
    'not_found' => 'Order details could not be found.',
    'item_not_found' => 'Selected item could not be found.',
    'not_allowed' => 'This order cannot be cancelled. It is already packed or delivery staff has accepted it.',
    'already_cancelled' => 'This order is already cancelled.',
    'item_already_cancelled' => 'This product is already cancelled.',
    'cancel_limit_exceeded' => 'Cancel limit reached for this month. You can place new orders, but cancellation is temporarily disabled.',
    'failed' => 'Unable to cancel right now. Please try again.',
];

if ($errorKey === 'already_cancelled') {
    $paymentStatus = strtolower(trim((string) ($order['payment_status'] ?? '')));
    $isCancelledOrder = in_array($rawOrderStatus, ['cancelled', 'returned'], true) || $status === 'cancelled';

    if ($isCancelledOrder && $paymentStatus !== 'refunded') {
        $errorMessages['already_cancelled'] = 'This order is already cancelled. Refund will be processed within 1 to 24 hours.';
    } elseif ($isCancelledOrder && $paymentStatus === 'refunded') {
        $errorMessages['already_cancelled'] = 'This order is already cancelled. Refund has already been completed.';
    }
}

if (isset($successMessages[$successKey])) {
    $flashType = 'success';
    $flashMessage = $successMessages[$successKey];
} elseif (isset($errorMessages[$errorKey])) {
    $flashType = 'error';
    $flashMessage = $errorMessages[$errorKey];
}

if (!$is_embed) {
    require_once __DIR__ . '/includes/header.php';
} else {
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">';
    echo '<script src="' . asset_version('js/config.js') . '"></script>';
}
?>

<style>
.order-details-container {
    max-width: 1000px;
    margin: 40px auto;
    padding: 0 20px;
}

.order-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 30px;
    border-radius: 12px;
    margin-bottom: 30px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

.order-header__content {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.order-header__title {
    margin: 0 0 10px 0;
    font-size: 28px;
}

.order-header__date {
    margin: 0;
    opacity: 0.9;
    font-size: 14px;
}

.order-card {
    background: white;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.order-card h3 {
    margin: 0 0 20px 0;
    color: #333;
    font-size: 20px;
    border-bottom: 2px solid #f0f0f0;
    padding-bottom: 10px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    padding: 12px 0;
    border-bottom: 1px solid #f5f5f5;
}

.info-row:last-child {
    border-bottom: none;
}

.info-label {
    color: #666;
    font-weight: 500;
}

.info-value {
    color: #333;
    font-weight: 600;
}

.item-card {
    display: flex;
    gap: 15px;
    align-items: center;
    padding: 15px;
    background: #f9f9f9;
    border-radius: 8px;
    margin-bottom: 10px;
    border: 1px solid #ececec;
}

.item-image {
    flex: 0 0 80px;
    width: 80px;
    height: 80px;
    border-radius: 10px;
    overflow: hidden;
    background: #fff;
    border: 1px solid #ececec;
}

.item-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.item-details {
    flex: 1;
    min-width: 0;
}

.item-name {
    font-weight: 600;
    color: #333;
    margin-bottom: 5px;
    line-height: 1.3;
    overflow-wrap: anywhere;
}

.item-variant {
    color: #666;
    font-size: 14px;
    overflow-wrap: anywhere;
}

.item-content {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
}

.item-summary {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
    flex-shrink: 0;
}

.item-actions {
    display: flex;
    justify-content: flex-end;
    width: 100%;
}

.item-meta-row {
    margin-top: 8px;
    color: #666;
    font-size: 14px;
    line-height: 1.5;
}

.item-price {
    color: #4CAF50;
    font-weight: 700;
    font-size: 18px;
}

.status-badge {
    display: inline-block;
    padding: 8px 20px;
    border-radius: 20px;
    font-weight: bold;
    text-transform: uppercase;
    font-size: 14px;
}

.back-btn {
    display: inline-block;
    padding: 12px 30px;
    background: #666;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: bold;
    margin-bottom: 20px;
    transition: all 0.3s;
}

.back-btn:hover {
    background: #555;
    transform: translateY(-2px);
}

.total-section {
    background: #f0f7ff;
    padding: 20px;
    border-radius: 8px;
    margin-top: 15px;
}

.total-row {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    font-size: 16px;
}

.total-row.grand-total {
    border-top: 2px solid #ddd;
    margin-top: 10px;
    padding-top: 15px;
    font-size: 20px;
    font-weight: bold;
    color: #4CAF50;
}

.order-flash {
    padding: 14px 18px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-weight: 600;
}

.order-flash--success {
    background: #ecfdf3;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.order-flash--error {
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #fecaca;
}

.item-card--cancelled {
    opacity: 1;
    background: #fff1f2;
    border-color: #fecaca;
}

.item-price--cancelled {
    color: #b91c1c;
}

.cancel-item-btn,
.cancel-order-btn,
.cancel-modal__confirm,
.cancel-modal__secondary {
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    transition: transform 0.2s ease, opacity 0.2s ease;
}

.cancel-item-btn:hover,
.cancel-order-btn:hover,
.cancel-modal__confirm:hover,
.cancel-modal__secondary:hover {
    transform: translateY(-1px);
}

.cancel-item-btn {
    margin-top: 10px;
    padding: 8px 14px;
    background: #f44336;
    color: white;
    font-size: 13px;
}

.item-cancelled-label {
    display: inline-block;
    margin-top: 10px;
    padding: 7px 12px;
    border-radius: 999px;
    background: #fee2e2;
    color: #b91c1c;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
}

.cancel-order-btn {
    flex: 1;
    min-width: 200px;
    text-align: center;
    padding: 15px 30px;
    background: #f44336;
    color: white;
    font-size: 16px;
}

.cancel-modal[hidden] {
    display: none;
}

.cancel-modal {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(15, 23, 42, 0.55);
}

.cancel-modal__dialog {
    width: 100%;
    max-width: 420px;
    background: white;
    border-radius: 18px;
    padding: 28px;
    box-shadow: 0 25px 50px rgba(15, 23, 42, 0.28);
}

.cancel-modal__icon {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #fef3c7;
    color: #d97706;
    font-size: 24px;
    margin-bottom: 18px;
}

.cancel-modal__title {
    margin: 0 0 10px 0;
    color: #1f2937;
    font-size: 24px;
}

.cancel-modal__text {
    margin: 0;
    color: #6b7280;
    line-height: 1.6;
}

.cancel-modal__actions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
}

.cancel-modal__secondary,
.cancel-modal__confirm {
    flex: 1;
    padding: 12px 16px;
    font-size: 14px;
}

.cancel-modal__secondary {
    background: #e5e7eb;
    color: #374151;
}

.cancel-modal__confirm {
    background: #f44336;
    color: white;
}

body.modal-open {
    overflow: hidden;
}

.order-actions {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    margin-top: 30px;
}

.order-action-btn,
.cancel-order-btn {
    flex: 1;
    min-width: 200px;
    text-align: center;
    padding: 15px 30px;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-weight: bold;
    font-size: 16px;
}

.order-action-btn--track {
    background: #4CAF50;
}

.order-action-btn--review {
    background: #FF9800;
}

.order-action-btn--help {
    background: #2196F3;
}
@media (min-width: 300px) and (max-width: 400px) {
    .page-content {
    flex: 1;
    padding: 0px;
}
    .order-header__title {
        font-size: 18px;
        line-height: 1.25;
        margin-bottom: 6px;
    }
    .order-details-container {
        margin: 4px auto 18px;
        padding: 0;
    }

    .back-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin: 0 12px 14px;
        padding: 6px 5px;
        border-radius: 12px;
        background: #ffffff;
        color: #4c1d95;
        border: 1px solid rgba(124, 58, 237, 0.12);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    }

    .order-header,
    .order-card {
        margin: 0 12px 16px;
        border-radius: 16px;
    }

    .order-header {
        padding: 12px 16px;
    }

    .order-header__content {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }

    .order-header__title {
        font-size: 18px;
        line-height: 1.25;
        margin-bottom: 6px;
    }

    .order-header__date {
        font-size: 13px;
    }

    .status-badge {
        padding: 7px 14px;
        font-size: 11px;
    }

    .order-card {
        padding: 18px 16px;
    }

    .order-card h3 {
        margin-bottom: 16px;
        font-size: 18px;
    }

    .item-card {
        align-items: flex-start;
        gap: 12px;
        padding: 14px;
        border-radius: 16px;
    }

    .item-image {
        flex: 0 0 92px;
        width: 92px;
        height: 92px;
        border-radius: 12px;
        box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08);
    }

    .item-content {
        flex-direction: column;
        gap: 10px;
        width: 100%;
    }

    .item-details {
        width: 100%;
    }

    .item-name {
        font-size: 16px;
        margin-bottom: 6px;
    }

    .item-variant {
        font-size: 13px;
    }

    .item-meta-row {
        font-size: 14px;
        margin-top: 8px;
    }

    .item-summary {
        width: 100%;
        align-items: flex-start;
        gap: 8px;
        padding-top: 10px;
        border-top: 1px solid rgba(239, 68, 68, 0.12);
    }

    .item-price {
        font-size: 16px;
        line-height: 1.2;
    }

    .item-actions {
        justify-content: flex-end;
    }

    .cancel-item-btn {
        margin-top: 0;
        padding: 8px 12px;
        font-size: 12px;
    }

    .item-cancelled-label {
        margin-top: 0;
        padding: 8px 14px;
        font-size: 11px;
    }

    .total-section {
        padding: 16px;
        border-radius: 14px;
    }

    .total-row {
        font-size: 15px;
    }

    .total-row.grand-total {
        font-size: 18px;
    }

    .info-row {
        flex-direction: column;
        align-items: flex-start;
        gap: 6px;
        padding: 10px 0;
    }

    .info-value {
        width: 100%;
        text-align: left !important;
        max-width: none !important;
        font-size: 14px;
    }

    .order-actions {
        margin: 0 12px;
        gap: 12px;
    }

    .order-action-btn, 
    .cancel-order-btn {
        min-width: 0;
        width: 100%;
        padding: 13px 16px;
        font-size: 12px;
    }

    .cancel-modal {
        padding: 16px;
    }

    .cancel-modal__dialog {
        padding: 22px 18px;
        border-radius: 16px;
    }

    .cancel-modal__actions {
        flex-direction: column;
    }

}
@media (min-width: 401px) and (max-width: 600px) {
    .order-details-container {
        margin: 4px auto 18px;
        padding: 0;
    }

    .back-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin: 0 12px 14px;
        padding: 10px 16px;
        border-radius: 12px;
        background: #ffffff;
        color: #4c1d95;
        border: 1px solid rgba(124, 58, 237, 0.12);
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
    }

    .order-header,
    .order-card {
        margin: 0 12px 16px;
        border-radius: 16px;
    }

    .order-header {
        padding: 18px 16px;
    }

    .order-header__content {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }

    .order-header__title {
        font-size: 22px;
        line-height: 1.25;
        margin-bottom: 6px;
    }

    .order-header__date {
        font-size: 13px;
    }

    .status-badge {
        padding: 7px 14px;
        font-size: 11px;
    }

    .order-card {
        padding: 18px 16px;
    }

    .order-card h3 {
        margin-bottom: 16px;
        font-size: 18px;
    }

    .item-card {
        align-items: flex-start;
        gap: 12px;
        padding: 14px;
        border-radius: 16px;
    }

    .item-image {
        flex: 0 0 92px;
        width: 92px;
        height: 92px;
        border-radius: 12px;
        box-shadow: 0 6px 16px rgba(15, 23, 42, 0.08);
    }

    .item-content {
        flex-direction: column;
        gap: 10px;
        width: 100%;
    }

    .item-details {
        width: 100%;
    }

    .item-name {
        font-size: 16px;
        margin-bottom: 6px;
    }

    .item-variant {
        font-size: 13px;
    }

    .item-meta-row {
        font-size: 14px;
        margin-top: 8px;
    }

    .item-summary {
        width: 100%;
        align-items: flex-start;
        gap: 8px;
        padding-top: 10px;
        border-top: 1px solid rgba(239, 68, 68, 0.12);
    }

    .item-price {
        font-size: 18px;
        line-height: 1.2;
    }

    .item-actions {
        justify-content: flex-end;
    }

    .cancel-item-btn {
        margin-top: 0;
        padding: 8px 12px;
        font-size: 12px;
    }

    .item-cancelled-label {
        margin-top: 0;
        padding: 8px 14px;
        font-size: 11px;
    }

    .total-section {
        padding: 16px;
        border-radius: 14px;
    }

    .total-row {
        font-size: 15px;
    }

    .total-row.grand-total {
        font-size: 18px;
    }

    .info-row {
        flex-direction: column;
        align-items: flex-start;
        gap: 6px;
        padding: 10px 0;
    }

    .info-value {
        width: 100%;
        text-align: left !important;
        max-width: none !important;
        font-size: 14px;
    }

    .order-actions {
        margin: 0 12px;
        gap: 12px;
    }

    .order-action-btn,
    .cancel-order-btn {
        min-width: 0;
        width: 100%;
        padding: 13px 16px;
        font-size: 15px;
    }

    .cancel-modal {
        padding: 16px;
    }

    .cancel-modal__dialog {
        padding: 22px 18px;
        border-radius: 16px;
    }

    .cancel-modal__actions {
        flex-direction: column;
    }
}

@media (max-width: 380px) {
    .item-card {
        padding: 12px;
        gap: 10px;
    }

    .item-image {
        flex-basis: 82px;
        width: 82px;
        height: 82px;
    }

    .item-name {
        font-size: 15px;
    }

    .item-summary {
        gap: 6px;
    }
}
</style>

<div class="order-details-container">
    <a href="orders.php<?= $embed_first_query ?>" class="back-btn">
        <i class="fa-solid fa-arrow-left"></i> Back to My Orders
    </a>

    <?php if ($flashMessage !== ''): ?>
    <div class="order-flash order-flash--<?= htmlspecialchars($flashType) ?>">
        <?= htmlspecialchars($flashMessage) ?>
    </div>
    <?php endif; ?>

    <div class="order-header">
        <div class="order-header__content">
            <div>
                <h1 class="order-header__title">Order <?= generate_order_number($order['id'], $order['created_at'] ?? null) ?></h1>
                <p class="order-header__date">
                    Placed on <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?>
                </p>
            </div>
            <div class="order-header__status">
                <span class="status-badge" style="background: <?= $statusColor ?>; color: white;" data-delivery-accepted="<?= $hasDeliveryStaffAccepted ? '1' : '0' ?>">
                    <?= htmlspecialchars($statusLabel) ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Order Items -->
    <div class="order-card">
        <h3><i class="fa-solid fa-box"></i> Order Items</h3>
        
        <?php if (empty($items)): ?>
            <p style="color: #999; text-align: center; padding: 20px;">No items found</p>
        <?php else: ?>
            <?php foreach ($items as $item): ?>
            <?php $isItemCancelled = (int) ($item['is_cancelled'] ?? 0) === 1; ?>
            <div class="item-card<?= $isItemCancelled ? ' item-card--cancelled' : '' ?>">
                <div class="item-image">
                    <img
                        src="<?= htmlspecialchars($item['product_image_url'] ?? asset('images/no-image.png')) ?>"
                        alt="<?= htmlspecialchars($item['product_name'] ?? 'Product image') ?>">
                </div>
                <div class="item-content">
                    <div class="item-details">
                        <div class="item-name"><?= htmlspecialchars($item['product_name']) ?></div>
                        <div class="item-variant"><?= htmlspecialchars($item['variant_name']) ?></div>
                        <div class="item-meta-row">
                            Quantity: <?= (int)$item['qty'] ?> × ₹<?= number_format($item['price'], 2) ?>
                        </div>
                    </div>
                    <div class="item-summary">
                        <div class="item-price<?= $isItemCancelled ? ' item-price--cancelled' : '' ?>">
                            ₹<?= number_format($item['price'] * $item['qty'], 2) ?>
                        </div>

                        <?php if ($isItemCancelled): ?>
                        <div class="item-actions">
                            <div class="item-cancelled-label">Cancelled</div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <div class="total-section">
                <div class="total-row grand-total">
                    <span>Total Amount</span>
                    <span>₹<?= number_format($order['total_amount'], 2) ?></span>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Delivery Details -->
    <div class="order-card">
        <h3><i class="fa-solid fa-location-dot"></i> Delivery Details</h3>
        
        <div class="info-row">
            <span class="info-label">Customer Name</span>
            <span class="info-value"><?= htmlspecialchars($order['customer_name']) ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Phone Number</span>
            <span class="info-value"><?= htmlspecialchars($order['customer_phone']) ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Delivery Address</span>
            <span class="info-value" style="text-align: right; max-width: 60%;">
                <?= nl2br(htmlspecialchars($order['address'])) ?>
            </span>
        </div>

        <div class="info-row">
            <span class="info-label">Delivery Progress</span>
            <span class="info-value"><?= htmlspecialchars($deliveryStatusLabel) ?></span>
        </div>
    </div>

    <!-- Payment Details -->
    <div class="order-card">
        <h3><i class="fa-solid fa-credit-card"></i> Payment Details</h3>
        
        <div class="info-row">
            <span class="info-label">Payment Method</span>
            <span class="info-value"><?= htmlspecialchars($order['payment_method'] ?? 'COD') ?></span>
        </div>
        
        <div class="info-row">
            <span class="info-label">Payment Status</span>
            <span class="info-value" style="color: <?= ($order['payment_status'] === 'paid') ? '#4CAF50' : '#FF9800' ?>;">
                <?= ucfirst($order['payment_status'] ?? 'pending') ?>
            </span>
        </div>
        
        <?php if (!empty($order['razorpay_payment_id'])): ?>
        <div class="info-row">
            <span class="info-label">Transaction ID</span>
            <span class="info-value"><?= htmlspecialchars($order['razorpay_payment_id']) ?></span>
        </div>
        <?php endif; ?>
        
        <div class="info-row">
            <span class="info-label">Total Amount</span>
            <span class="info-value" style="color: #4CAF50; font-size: 20px;">
                ₹<?= number_format($order['total_amount'], 2) ?>
            </span>
        </div>
    </div>

    <!-- Action Buttons -->
    <div class="order-actions">
        <a href="track-order.php?order_id=<?= $order['id'] ?><?= $embed_query ?>" 
           class="order-action-btn order-action-btn--track">
            <i class="fa-solid fa-location-dot"></i> Track Order
        </a>
        
        <?php if ($canCancelOrder): ?>
        <button
            type="button"
            class="cancel-order-btn"
            onclick='openCancelModal("order", <?= (int) $order["id"] ?>)'>
            <i class="fa-solid fa-xmark"></i> Cancel All Order
        </button>
        <?php elseif ($cancelLimitReached): ?>
        <button type="button" class="cancel-order-btn" disabled style="background: #ccc; cursor: not-allowed; opacity: 0.6;" title="You have reached the monthly cancel limit">
            <i class="fa-solid fa-xmark"></i> Cancel Not Available
        </button>
        <?php elseif ($hasDeliveryStaffAccepted): ?>
        <button type="button" class="cancel-order-btn" disabled style="background: #ccc; cursor: not-allowed; opacity: 0.6;" title="Cannot cancel orders after delivery staff has accepted">
            <i class="fa-solid fa-xmark"></i> Cancel Not Available
        </button>
        <?php elseif (in_array($status, ['processing', 'packed', 'out_for_delivery', 'delivered', 'cancelled', 'returned'], true)): ?>
        <button type="button" class="cancel-order-btn" disabled style="background: #ccc; cursor: not-allowed; opacity: 0.6;" title="Cannot cancel orders that are in processing or later stages">
            <i class="fa-solid fa-xmark"></i> Cancel Not Available
        </button>
        <?php endif; ?>
        
        <?php if ($status === 'delivered'): ?>
        <a href="track-order.php?order_id=<?= (int) $order['id'] ?><?= $embed_query ?>" 
           class="order-action-btn order-action-btn--review">
            <i class="fa-solid fa-star"></i> Rate & Review
        </a>
        <?php endif; ?>
        
        <a href="contact.php<?= $embed_first_query ?>" 
           class="order-action-btn order-action-btn--help">
            <i class="fa-solid fa-headset"></i> Need Help?
        </a>
    </div>
</div>

<div class="cancel-modal" id="cancelConfirmModal" hidden>
    <div class="cancel-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="cancelModalTitle">
        <div class="cancel-modal__icon">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h3 class="cancel-modal__title" id="cancelModalTitle">Cancel order?</h3>
        <p class="cancel-modal__text" id="cancelModalText">
            This will cancel all active items in your order.
        </p>

        <form id="cancelConfirmForm" method="post" action="cancel-order.php<?= $embed_first_query ?>">
            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
            <input type="hidden" name="item_id" id="cancelItemId" value="">

            <div class="cancel-modal__actions">
                <button type="button" class="cancel-modal__secondary" onclick="closeCancelModal()">
                    Keep Order
                </button>
                <button type="submit" class="cancel-modal__confirm" id="cancelModalSubmit">
                    Yes, Cancel
                </button>
            </div>
        </form>
    </div>
</div>
<script>
const cancelModal = document.getElementById('cancelConfirmModal');
const cancelForm = document.getElementById('cancelConfirmForm');
const cancelItemIdInput = document.getElementById('cancelItemId');
const cancelModalTitle = document.getElementById('cancelModalTitle');
const cancelModalText = document.getElementById('cancelModalText');
const cancelModalSubmit = document.getElementById('cancelModalSubmit');

function openCancelModal(type, entityId, itemName) {
    if (!cancelModal || !cancelForm) {
        return;
    }

    if (type === 'item') {
        cancelForm.action = 'cancel-order-item.php<?= $embed_first_query ?>';
        cancelItemIdInput.value = entityId;
        cancelModalTitle.textContent = 'Cancel this product?';
        cancelModalText.textContent = 'Only ' + (itemName || 'this item') + ' will be cancelled. Other products in this order will stay active.';
        cancelModalSubmit.textContent = 'Cancel Product';
    } else {
        cancelForm.action = 'cancel-order.php<?= $embed_first_query ?>';
        cancelItemIdInput.value = '';
        cancelModalTitle.textContent = 'Cancel full order?';
        cancelModalText.textContent = 'All active items in this order will be cancelled.';
        cancelModalSubmit.textContent = 'Cancel Order';
    }

    cancelModal.hidden = false;
    document.body.classList.add('modal-open');
}

function closeCancelModal() {
    if (!cancelModal) {
        return;
    }

    cancelModal.hidden = true;
    document.body.classList.remove('modal-open');
}

cancelModal?.addEventListener('click', function (event) {
    if (event.target === cancelModal) {
        closeCancelModal();
    }
});

document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && cancelModal && !cancelModal.hidden) {
        closeCancelModal();
    }
});

// Monitor for status updates and hide cancel buttons when order is packed or beyond or delivery staff accepts
function updateCancelButtonVisibility() {
    const statusBadges = document.querySelectorAll('.status-badge');
    if (statusBadges.length === 0) return;

    const statusBadge = statusBadges[0];
    const statusText = statusBadge.textContent.toLowerCase().trim();
    const deliveryAccepted = parseInt(statusBadge.getAttribute('data-delivery-accepted') || '0', 10);
    
    const nonCancellableStages = ['processing', 'packed', 'order packed', 'out for delivery', 'delivered', 'cancelled', 'returned'];
    const isNonCancellableStage = nonCancellableStages.some(stage => statusText.includes(stage));
    const isDeliveryStaffAccepted = deliveryAccepted === 1;

    // Cancel is blocked if: stage is non-cancellable OR delivery staff accepted
    const isCancelBlocked = isNonCancellableStage || isDeliveryStaffAccepted;

    // Get all cancel buttons
    const cancelOrderBtn = document.querySelector('.cancel-order-btn:not([disabled])');
    const cancelItemBtns = document.querySelectorAll('.cancel-item-btn');

    if (isCancelBlocked) {
        // Hide cancel order button if visible
        if (cancelOrderBtn) {
            cancelOrderBtn.hidden = true;
        }

        // Hide all item cancel buttons
        cancelItemBtns.forEach(btn => {
            btn.hidden = true;
        });

        // Show disabled message if not already showing
        const disabledBtn = document.querySelector('.cancel-order-btn[disabled]');
        if (disabledBtn) {
            disabledBtn.hidden = false;
        }
    }
}

// Initial check on page load
document.addEventListener('DOMContentLoaded', updateCancelButtonVisibility);

// Monitor for status changes (e.g., from AJAX updates or page reloads)
setInterval(updateCancelButtonVisibility, 2000); // Check every 2 seconds

// Also listen for the 'orderStatusUpdated' custom event (if your app uses it)
document.addEventListener('orderStatusUpdated', updateCancelButtonVisibility);

</script>

<?php if (!$is_embed) {
    require_once __DIR__ . '/includes/footer.php';
} ?><!--
  

/* 🔵 IMAGE */

/* 🟢 DETAILS */


--><
