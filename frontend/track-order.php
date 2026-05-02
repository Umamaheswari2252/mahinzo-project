<?php
require_once __DIR__ . '/includes/config.php';

// Check if order_id is provided and user is logged in
$order = null;
$order_items = [];
$order_id = $_GET['order_id'] ?? null;
$is_embed = (isset($_GET['embed']) && $_GET['embed'] === '1')
    || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe');
$embed_first_query = $is_embed ? '?embed=1' : '';

if (!function_exists('mhnz_track_redirect')) {
    function mhnz_track_redirect(array $params, bool $isEmbed): void
    {
        if ($isEmbed) {
            $params['embed'] = '1';
        }
        $query = http_build_query($params);
        header('Location: track-order.php' . ($query !== '' ? '?' . $query : ''));
        exit;
    }
}

// Handle tracking form submission (public tracking by order ID + phone)
if (isset($_GET['track']) && $_GET['track'] == '1') {
    $search_order_id = trim($_GET['order_id'] ?? '');
    $search_phone = trim($_GET['phone'] ?? '');
    
    if (empty($search_order_id) || empty($search_phone)) {
        mhnz_track_redirect([
            'error' => 'missing_fields',
            'search_order_id' => $search_order_id,
            'search_phone' => $search_phone,
        ], $is_embed);
    }
    
    try {
        // Search order by ID and phone number (anyone can track with these details)
        $stmt = $pdo->prepare("
            SELECT * FROM orders 
            WHERE id = ? AND customer_phone = ?
            LIMIT 1
        ");
        $stmt->execute([$search_order_id, $search_phone]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            mhnz_reconcile_delivery_assignments($pdo, null, (int) $order['id']);
            $order = mhnz_fetch_order($pdo, $order['id']);

            // Fetch order items
            $stmtItems = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
            $stmtItems->execute([$search_order_id]);
            $order_items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
            $order_id = $search_order_id;
        } else {
            mhnz_track_redirect([
                'error' => 'not_found',
                'search_order_id' => $search_order_id,
                'search_phone' => $search_phone,
            ], $is_embed);
        }
    } catch (PDOException $e) {
        mhnz_track_redirect(['error' => 'not_found'], $is_embed);
    }
}
// Handle logged-in user viewing their own order
elseif ($order_id && !empty($_SESSION['user_id'])) {
    try {
        // Fetch order details for logged-in user
        $stmt = $pdo->prepare("
            SELECT * FROM orders 
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$order_id, $_SESSION['user_id']]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            mhnz_reconcile_delivery_assignments($pdo, null, (int) $order['id']);
            $order = mhnz_fetch_order($pdo, $order['id']);

            // Fetch order items
            $stmtItems = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
            $stmtItems->execute([$order_id]);
            $order_items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        // Ignore errors
    }
}

if (!$is_embed) {
    require_once __DIR__ . '/includes/header.php';
} else {
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">';
    echo '<script src="' . asset_version('js/config.js') . '"></script>';
}
?>

<?php if ($order): ?>
<!-- Show Order Tracking -->
<style>
.tracking-container {
    max-width: 900px;
    margin: 40px auto;
    padding: 0 20px;
}

.tracking-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 30px;
    border-radius: 12px;
    margin-bottom: 30px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

.tracking-header__row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}

.tracking-status-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 18px;
    border-radius: 999px;
    color: white;
    font-size: 14px;
    font-weight: 700;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.2);
}

.tracking-timeline {
    background: white;
    border-radius: 12px;
    padding: 40px;
    margin-bottom: 30px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.timeline-item {
    display: flex;
    gap: 20px;
    margin-bottom: 40px;
    position: relative;
}

.timeline-item:last-child {
    margin-bottom: 0;
}

.timeline-icon {
    min-width: 60px;
    height: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 24px;
    flex-shrink: 0;
    z-index: 1;
}

.timeline-icon.active {
    box-shadow: 0 2px 12px rgba(76, 175, 80, 0.4);
}

.timeline-icon.completed {
    background: #4CAF50;
}

.timeline-icon.pending {
    background: #ddd;
    color: #999;
}

.timeline-icon.status-cancelled.completed,
.timeline-icon.status-cancelled.active {
    background: #ef4444;
}

.timeline-icon.status-returned.completed,
.timeline-icon.status-returned.active {
    background: #6b7280;
}

.timeline-icon.status-cancelled.active {
    box-shadow: 0 2px 12px rgba(239, 68, 68, 0.35);
}

.timeline-icon.status-returned.active {
    box-shadow: 0 2px 12px rgba(107, 114, 128, 0.35);
}

.timeline-connector.completed {
    background: #4CAF50;
}

.timeline-content {
    flex: 1;
    padding-top: 8px;
}

.timeline-title {
    margin: 0 0 8px 0;
    font-size: 18px;
    font-weight: 600;
}

.timeline-desc {
    margin: 0;
    color: #666;
    font-size: 14px;
}

.timeline-time {
    margin: 8px 0 0 0;
    color: #334155;
    font-size: 13px;
    font-weight: 600;
}

.timeline-connector {
    position: absolute;
    left: 30px;
    top: 60px;
    bottom: -40px;
    width: 2px;
    background: #ddd;
    z-index: 0;
}

.timeline-terminal {
    margin-top: 10px;
    border-radius: 18px;
    padding: 20px 22px;
    display: flex;
    gap: 18px;
    align-items: flex-start;
}

.timeline-terminal__icon {
    min-width: 52px;
    width: 52px;
    height: 52px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 20px;
}

.timeline-terminal__title {
    margin: 0 0 6px 0;
    font-size: 20px;
    font-weight: 700;
}

.timeline-terminal__desc {
    margin: 0;
    line-height: 1.6;
}

.timeline-terminal--danger {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
}

.timeline-terminal--danger .timeline-terminal__icon {
    background: #ef4444;
}

.timeline-terminal--warning {
    background: #fffbeb;
    border: 1px solid #fcd34d;
    color: #92400e;
}

.timeline-terminal--warning .timeline-terminal__icon {
    background: #f59e0b;
}

.timeline-terminal--neutral {
    background: #f3f4f6;
    border: 1px solid #d1d5db;
    color: #374151;
}

.timeline-terminal--neutral .timeline-terminal__icon {
    background: #6b7280;
}

.tracking-alert {
    margin-bottom: 25px;
    padding: 15px 18px;
    border-radius: 10px;
    border: 1px solid transparent;
}

.tracking-alert--info {
    background: #eff6ff;
    border-color: #93c5fd;
    color: #1d4ed8;
}

.order-item-row {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    align-items: flex-start;
    padding: 15px;
    background: #f9f9f9;
    border-radius: 8px;
    margin-bottom: 10px;
    border: 1px solid #edf2f7;
}

.order-item-row--cancelled {
    background: #fef2f2;
    border-color: #fecaca;
}

.order-item-meta {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.order-item-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    border-radius: 999px;
    background: #fee2e2;
    color: #b91c1c;
    font-size: 12px;
    font-weight: 700;
}

.order-info-card {
    background: white;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.review-modal {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.45);
    display: none;
    align-items: center;
    justify-content: center;
    padding: 16px;
    z-index: 1100;
}

.review-modal__box {
    width: 100%;
    max-width: 520px;
    background: #fff;
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25);
}

.review-modal__stars {
    display: flex;
    gap: 8px;
    margin: 10px 0 16px;
}

.review-star-btn {
    border: none;
    background: transparent;
    font-size: 30px;
    color: #cbd5e1;
    cursor: pointer;
    line-height: 1;
    padding: 0;
}

.review-star-btn.active {
    color: #f59e0b;
}

.review-modal__msg {
    margin-top: 10px;
    font-size: 13px;
}

@media (max-width: 640px) {
    .tracking-header__row {
        flex-direction: column;
    }

    .tracking-timeline {
        padding: 24px 18px;
    }

    .timeline-item,
    .timeline-terminal,
    .order-item-row {
        gap: 14px;
    }

    .order-item-row {
        flex-direction: column;
    }
}
</style>

<div class="tracking-container">
    <a href="orders.php<?= $embed_first_query ?>" style="display: inline-block; padding: 10px 20px; background: #666; color: white; text-decoration: none; border-radius: 8px; margin-bottom: 20px;">
        <i class="fa-solid fa-arrow-left"></i> Back to Orders
    </a>

    <?php
    $statusMeta = mhnz_get_customer_facing_order_status($order);
    $status = $statusMeta['tracking_stage'];
    $rawOrderStatus = $statusMeta['raw_order_status'];
    $displayStatus = $statusMeta['display_stage'];
    $deliveryStatus = $statusMeta['delivery_status_label'];
    $currentStatusLabel = $statusMeta['label'];
    $currentStatusColor = $statusMeta['color'];
    $displayOrderNumber = function_exists('mhnz_resolve_order_number')
        ? mhnz_resolve_order_number((int) $order['id'], $order['created_at'] ?? null, $order['order_number'] ?? null)
        : generate_order_number((int) $order['id'], $order['created_at'] ?? null);

    $shippedAtRaw = $order['out_for_delivery_at'] ?? ($order['shipped_at'] ?? ($order['assigned_at'] ?? null));
    $deliveredAtRaw = $order['delivered_at'] ?? ($order['delivery_completed_at'] ?? null);
    $statusTimeMap = [
        'confirmed' => $order['created_at'] ?? null,
        'processing' => $order['updated_at'] ?? ($order['created_at'] ?? null),
        'shipped' => $shippedAtRaw,
        'delivered' => $deliveredAtRaw,
    ];

    $reviewCustomerName = trim((string) ($order['customer_name'] ?? 'Customer'));
    $reviewCustomerEmail = trim((string) ($order['customer_email'] ?? ($order['email'] ?? '')));
    if ($reviewCustomerEmail === '') {
        $phoneSuffix = preg_replace('/[^0-9]/', '', (string) ($order['customer_phone'] ?? ''));
        $reviewCustomerEmail = 'phone_' . ($phoneSuffix !== '' ? $phoneSuffix : ((int) $order['id'])) . '@mahinzo.local';
    }
    ?>
    <div class="tracking-header">
        <div class="tracking-header__row">
            <div>
                <h1 style="margin: 0 0 10px 0; font-size: 28px;">Order <?= htmlspecialchars($displayOrderNumber) ?></h1>
                <p style="margin: 0; opacity: 0.9;">Placed on <?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></p>
            </div>
            <span class="tracking-status-badge" style="background: <?= htmlspecialchars($currentStatusColor) ?>;">
                <i class="fa-solid <?= $status === 'cancelled' ? 'fa-ban' : ($status === 'returned' ? 'fa-rotate-left' : ($displayStatus === 'delivered' ? 'fa-box-open' : ($displayStatus === 'shipped' ? 'fa-truck-fast' : ($displayStatus === 'processing' ? 'fa-gear' : 'fa-check')))) ?>"></i>
                <?= htmlspecialchars($currentStatusLabel) ?>
            </span>
        </div>
    </div>

    <!-- Order Timeline -->
    <div class="tracking-timeline">
        <h2 style="margin: 0 0 30px 0; color: #333;">Order Status Timeline</h2>
        
        <?php 
        $status = mhnz_get_tracking_stage($order);
        $rawOrderStatus = mhnz_normalize_order_status($order['order_status'] ?? ($order['status'] ?? 'pending'));
        $deliveryStatus = mhnz_normalize_delivery_status($order['delivery_status'] ?? 'Pending');
        $exceptionMessage = '';
        $timelineStatus = $status;
        
        // Map backend statuses to 4 customer-visible statuses
        $statusMapping = [
            'pending' => 'confirmed',
            'confirmed' => 'confirmed',
            'processing' => 'processing',
            'packed' => 'shipped',
            'out_for_delivery' => 'shipped',
            'shipped' => 'shipped',
            'delivered' => 'delivered'
        ];
        
        // Apply status mapping to determine what to show to customer
        if (in_array($rawOrderStatus, ['packed', 'shipped', 'out_for_delivery'], true)) {
            $timelineStatus = 'shipped';
        } elseif (isset($statusMapping[$status])) {
            $timelineStatus = $statusMapping[$status];
        }
        
        if ($status === 'cancelled') {
            $exceptionMessage = 'This order was cancelled before delivery.';
            $timelineStatus = 'cancelled';
        } elseif ($status === 'returned') {
            $exceptionMessage = 'This order was returned after delivery handling.';
            $timelineStatus = 'returned';
        } elseif ($deliveryStatus === 'Failed') {
            $exceptionMessage = 'A delivery attempt was unsuccessful. Our team will reschedule or contact you shortly.';
            $timelineStatus = 'shipped';
        }
        $statuses = [
            'confirmed' => ['icon' => '✓', 'title' => 'Confirmed', 'desc' => 'Order approved'],
            'processing' => ['icon' => '⚙️', 'title' => 'Processing', 'desc' => 'Work in progress'],
            'shipped' => ['icon' => '🚚', 'title' => 'Shipped', 'desc' => 'Handed to shipping'],
            'delivered' => ['icon' => '🎉', 'title' => 'Delivered', 'desc' => 'Final handoff']
        ];
        $statuses['out_for_delivery'] = $statuses['shipped'];
        $statuses['cancelled'] = ['icon' => '<i class="fa-solid fa-ban"></i>', 'title' => 'Cancelled', 'desc' => 'Order cancelled before dispatch'];
        $statuses['returned'] = ['icon' => '<i class="fa-solid fa-rotate-left"></i>', 'title' => 'Returned', 'desc' => 'Order returned after delivery handling'];
        
        $statusOrder = ['confirmed', 'processing', 'shipped', 'delivered'];
        if ($status === 'cancelled') {
            $statusOrder = ['confirmed', 'cancelled'];
        } elseif ($status === 'returned') {
            $statusOrder[] = 'returned';
        }
        $currentIndex = array_search($timelineStatus, $statusOrder, true);
        if ($currentIndex === false) {
            $currentIndex = 0;
        }
        
        ?>
        <?php if ($exceptionMessage !== ''): ?>
        <div style="margin-bottom: 25px; padding: 15px 18px; background: <?= $status === 'cancelled' ? '#fef2f2' : ($status === 'returned' ? '#f3f4f6' : '#fff7ed') ?>; border: 1px solid <?= $status === 'cancelled' ? '#fecaca' : ($status === 'returned' ? '#d1d5db' : '#fdba74') ?>; border-radius: 10px; color: <?= $status === 'cancelled' ? '#991b1b' : ($status === 'returned' ? '#374151' : '#9a3412') ?>;">
            <?= htmlspecialchars($exceptionMessage) ?>
        </div>
        <?php elseif ($deliveryStatus === 'Assigned'): ?>
        <div style="margin-bottom: 25px; padding: 15px 18px; background: #eff6ff; border: 1px solid #93c5fd; border-radius: 10px; color: #1d4ed8;">
            A delivery partner has been assigned and your order is queued for dispatch.
        </div>
        <?php endif; ?>
        <?php foreach ($statusOrder as $index => $statusKey):
            $st = $statuses[$statusKey];
            $isCompleted = $index <= $currentIndex;
            $isActive = $index === $currentIndex;
        ?>
        <div class="timeline-item">
            <?php if ($index < count($statusOrder) - 1): ?>
            <div class="timeline-connector <?= $index < $currentIndex ? 'completed' : '' ?>"></div>
            <?php endif; ?>
            
            <div class="timeline-icon status-<?= $statusKey ?> <?= $isCompleted ? 'completed' : 'pending' ?> <?= $isActive ? 'active' : '' ?>">
                <?= $st['icon'] ?>
            </div>
            <div class="timeline-content">
                <h3 class="timeline-title" style="color: <?= $isCompleted ? ($statusKey === 'cancelled' ? '#ef4444' : ($statusKey === 'returned' ? '#6b7280' : '#4CAF50')) : '#999' ?>;">
                    <?= $st['title'] ?>
                </h3>
                <p class="timeline-desc"><?= $st['desc'] ?></p>
                <?php if (isset($statusTimeMap[$statusKey]) && !empty($statusTimeMap[$statusKey]) && $isCompleted): ?>
                <p class="timeline-time">
                    <i class="fa-regular fa-clock"></i>
                    <?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $statusTimeMap[$statusKey]))) ?>
                </p>
                <?php endif; ?>
                <?php if ($isActive): ?>
                <p style="margin: 10px 0 0 0; color: <?= $statusKey === 'cancelled' ? '#ef4444' : ($statusKey === 'returned' ? '#6b7280' : '#4CAF50') ?>; font-weight: bold; font-size: 14px;">
                    <i class="fa-solid fa-circle-dot"></i> Current Status
                </p>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Order Items -->
    <div class="order-info-card">
        <h3 style="margin: 0 0 20px 0; color: #333;"><i class="fa-solid fa-box"></i> Order Items (<?= count($order_items) ?>)</h3>
        <?php foreach ($order_items as $item): ?>
        <?php $isItemCancelled = (int) ($item['is_cancelled'] ?? 0) === 1; ?>
        <div class="order-item-row<?= $isItemCancelled ? ' order-item-row--cancelled' : '' ?>">
            <div>
                <div style="font-weight: 600; margin-bottom: 5px;"><?= htmlspecialchars($item['product_name']) ?></div>
                <?php if ($isItemCancelled): ?>
                <div class="order-item-badge" style="margin-bottom: 8px;"><i class="fa-solid fa-ban"></i> Cancelled</div>
                <?php endif; ?>
                <div style="color: #666; font-size: 14px;"><?= htmlspecialchars($item['variant_name']) ?> × <?= $item['qty'] ?></div>
            </div>
            <div style="font-weight: 700; color: #4CAF50;">₹<?= number_format($item['price'] * $item['qty'], 2) ?></div>
        </div>
        <?php endforeach; ?>
        <?php if ($status === 'cancelled'): ?>
        <div style="margin-top: 14px; color: #dc2626; font-size: 13px; font-weight: 600;">All items in this order are marked as cancelled.</div>
        <?php endif; ?>
        <div style="text-align: right; margin-top: 15px; padding-top: 15px; border-top: 2px solid #e0e0e0;">
            <span style="font-size: 20px; font-weight: bold; color: #4CAF50;">Total: ₹<?= number_format($order['total_amount'], 2) ?></span>
        </div>
    </div>

    <!-- Delivery Info -->
    <div class="order-info-card">
        <h3 style="margin: 0 0 20px 0; color: #333;"><i class="fa-solid fa-location-dot"></i> Delivery Information</h3>
        <div style="color: #666; line-height: 1.8;">
            <p style="margin: 5px 0;"><strong style="color: #333;">Name:</strong> <?= htmlspecialchars($order['customer_name']) ?></p>
            <p style="margin: 5px 0;"><strong style="color: #333;">Phone:</strong> <?= htmlspecialchars($order['customer_phone']) ?></p>
            <p style="margin: 5px 0;"><strong style="color: #333;">Address:</strong> <?= nl2br(htmlspecialchars($order['address'])) ?></p>
        </div>
    </div>

    <!-- Action Buttons -->
    <div style="display: flex; gap: 15px; flex-wrap: wrap;">
        <a href="order-details.php?order_id=<?= $order['id'] ?>" 
           style="flex: 1; min-width: 200px; text-align: center; padding: 15px; background: #2196F3; color: white; text-decoration: none; border-radius: 8px; font-weight: bold;">
            <i class="fa-solid fa-file-lines"></i> View Full Details
        </a>
        <?php if ($timelineStatus === 'delivered'): ?>
        <button type="button"
                id="openReviewBtn"
                style="flex: 1; min-width: 200px; text-align: center; padding: 15px; background: #f59e0b; color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer;">
            <i class="fa-solid fa-star"></i> Rate & Review
        </button>
        <?php endif; ?>
        <a href="contact.php" 
           style="flex: 1; min-width: 200px; text-align: center; padding: 15px; background: #4CAF50; color: white; text-decoration: none; border-radius: 8px; font-weight: bold;">
            <i class="fa-solid fa-headset"></i> Need Help?
        </a>
    </div>

    <?php if ($timelineStatus === 'delivered'): ?>
    <div id="reviewModal" class="review-modal" aria-hidden="true">
        <div class="review-modal__box" role="dialog" aria-modal="true" aria-labelledby="reviewModalTitle">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
                <h3 id="reviewModalTitle" style="margin:0;">Rate Your Order</h3>
                <button type="button" id="closeReviewBtn" style="border:none;background:#e2e8f0;color:#0f172a;border-radius:8px;padding:6px 10px;cursor:pointer;">Close</button>
            </div>
            <p style="margin:10px 0 0;color:#475569;font-size:14px;">Order <?= htmlspecialchars($displayOrderNumber) ?></p>
            <div class="review-modal__stars" id="reviewStars">
                <button type="button" class="review-star-btn" data-star="1" aria-label="1 star">★</button>
                <button type="button" class="review-star-btn" data-star="2" aria-label="2 stars">★</button>
                <button type="button" class="review-star-btn" data-star="3" aria-label="3 stars">★</button>
                <button type="button" class="review-star-btn" data-star="4" aria-label="4 stars">★</button>
                <button type="button" class="review-star-btn" data-star="5" aria-label="5 stars">★</button>
            </div>
            <textarea id="reviewText" placeholder="Write your review here..." style="width:100%;min-height:100px;border:1px solid #cbd5e1;border-radius:10px;padding:10px 12px;resize:vertical;"></textarea>
            <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:12px;">
                <button type="button" id="submitReviewBtn" style="border:none;background:#0f766e;color:#fff;border-radius:10px;padding:10px 16px;cursor:pointer;font-weight:700;">Submit Review</button>
            </div>
            <div id="reviewMessage" class="review-modal__msg"></div>
        </div>
    </div>
    <script>
    (function(){
        var openBtn = document.getElementById('openReviewBtn');
        var modal = document.getElementById('reviewModal');
        var closeBtn = document.getElementById('closeReviewBtn');
        var submitBtn = document.getElementById('submitReviewBtn');
        var messageBox = document.getElementById('reviewMessage');
        var reviewText = document.getElementById('reviewText');
        var stars = Array.prototype.slice.call(document.querySelectorAll('.review-star-btn'));
        var selectedRating = 0;

        function paintStars(rating){
            stars.forEach(function(star){
                var value = parseInt(star.getAttribute('data-star') || '0', 10);
                star.classList.toggle('active', value <= rating);
            });
        }

        function openModal(){
            if (!modal) { return; }
            modal.style.display = 'flex';
            modal.setAttribute('aria-hidden', 'false');
        }

        function closeModal(){
            if (!modal) { return; }
            modal.style.display = 'none';
            modal.setAttribute('aria-hidden', 'true');
        }

        stars.forEach(function(star){
            star.addEventListener('click', function(){
                selectedRating = parseInt(star.getAttribute('data-star') || '0', 10);
                paintStars(selectedRating);
            });
        });

        openBtn && openBtn.addEventListener('click', openModal);
        closeBtn && closeBtn.addEventListener('click', closeModal);
        modal && modal.addEventListener('click', function(ev){
            if (ev.target === modal) {
                closeModal();
            }
        });

        submitBtn && submitBtn.addEventListener('click', function(){
            if (selectedRating < 1 || selectedRating > 5) {
                messageBox.style.color = '#b91c1c';
                messageBox.textContent = 'Please select a rating first.';
                return;
            }

            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting...';
            messageBox.textContent = '';

            var formData = new FormData();
            formData.append('order_id', '<?= (int) $order['id'] ?>');
            formData.append('customer_name', '<?= htmlspecialchars($reviewCustomerName, ENT_QUOTES) ?>');
            formData.append('customer_email', '<?= htmlspecialchars($reviewCustomerEmail, ENT_QUOTES) ?>');
            formData.append('rating', String(selectedRating));
            formData.append('product_rating', String(selectedRating));
            formData.append('delivery_rating', String(selectedRating));
            formData.append('review_text', reviewText.value || '');

            fetch('../order_management/submit_review.php', {
                method: 'POST',
                body: formData
            }).then(function(res){
                return res.json();
            }).then(function(data){
                if (data && data.success) {
                    messageBox.style.color = '#166534';
                    messageBox.textContent = data.message || 'Review submitted successfully.';
                    submitBtn.textContent = 'Submitted';
                    setTimeout(closeModal, 900);
                } else {
                    messageBox.style.color = '#b91c1c';
                    messageBox.textContent = (data && data.message) ? data.message : 'Review submit failed.';
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit Review';
                }
            }).catch(function(){
                messageBox.style.color = '#b91c1c';
                messageBox.textContent = 'Network error while submitting review.';
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit Review';
            });
        });
    })();
    </script>
    <?php endif; ?>
</div>

<?php else: ?>
<!-- Show Tracking Form -->

<div style="max-width: 1200px; margin: 40px auto; padding: 0 20px;">
     <a href="javascript:history.back()" class="back-btn">
    <i class="fa fa-arrow-left"></i> Back to Products
</a>
    <h1 style="font-size: 32px; margin-bottom: 20px; color: #333;">Track Your Order</h1>
    <p style="color: #666; margin-bottom: 30px; font-size: 18px;"><em>Check your order status in real-time</em></p>

    <div style="background: #f9f9f9; padding: 0px; border-radius: 8px; line-height: 1.8;">
        
        <div style="background: linear-gradient(135deg, #4CAF50 0%, #45a049 100%); padding: 40px; border-radius: 12px; color: white; margin-bottom: 40px; text-align: center;">
            <h2 style="font-size: 28px; margin-top: 0; color: white; margin-bottom: 15px;">Track Your Mahinzo Order</h2>
            <p style="font-size: 16px; margin-bottom: 0;">Enter your order details below to see real-time tracking information</p>
        </div>

        <!-- Track Order Form -->
        <div style="background: white; padding: 40px; border-radius: 12px; margin-bottom: 40px; max-width: 600px; margin-left: auto; margin-right: auto; box-shadow: 0 4px 12px rgba(0,0,0,0.1);">
            <h3 style="margin-top: 0; color: #4CAF50; text-align: center; margin-bottom: 30px;">Enter Order Details</h3>
            
            <?php if (isset($_GET['error'])): ?>
                <div style="background: #ffebee; color: #c62828; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center;">
                    <?php 
                    if ($_GET['error'] === 'not_found') {
                        echo "⚠️ Order not found. Please check your Order ID and Phone Number.";
                    } elseif ($_GET['error'] === 'missing_fields') {
                        echo "⚠️ Please fill in all required fields.";
                    }
                    ?>
                </div>
            <?php endif; ?>
            
            <form method="GET" action="track-order.php<?= $embed_first_query ?>">
                <div style="margin-bottom: 25px;">
                    <label style="display: block; margin-bottom: 10px; color: #666; font-weight: bold;">Order ID / Tracking Number *</label>
                    <input type="text" name="order_id" required placeholder="e.g., 123" value="<?= htmlspecialchars($_GET['search_order_id'] ?? '') ?>" style="width: 100%; padding: 15px; border: 2px solid #ddd; border-radius: 8px; font-size: 16px; box-sizing: border-box;">
                    <p style="margin: 8px 0 0 0; font-size: 13px; color: #999;">Enter your numeric Order ID (e.g., 1, 2, 123)</p>
                </div>
                <div style="margin-bottom: 30px;">
                    <label style="display: block; margin-bottom: 10px; color: #666; font-weight: bold;">Phone Number *</label>
                    <input type="tel" name="phone" required placeholder="Enter your registered phone number" value="<?= htmlspecialchars($_GET['search_phone'] ?? '') ?>" style="width: 100%; padding: 15px; border: 2px solid #ddd; border-radius: 8px; font-size: 16px; box-sizing: border-box;">
                    <p style="margin: 8px 0 0 0; font-size: 13px; color: #999;">Enter the phone number you used while placing the order</p>
                </div>
                <input type="hidden" name="track" value="1">
                <?php if ($is_embed): ?>
                <input type="hidden" name="embed" value="1">
                <?php endif; ?>
                <button type="submit" style="width: 100%; padding: 15px; background: #4CAF50; color: white; border: none; border-radius: 8px; font-size: 18px; font-weight: bold; cursor: pointer;">🔍 Track Order</button>
            </form>
        </div>

        <!-- Alternative Tracking Methods -->
        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50; text-align: center;">Other Ways to Track Your Order</h2>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 25px; margin-bottom: 40px;">
            
            <div style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; border-top: 4px solid #4CAF50;">
                <div style="font-size: 48px; margin-bottom: 15px;">👤</div>
                <h3 style="color: #4CAF50; margin-bottom: 15px; font-size: 20px;">My Account</h3>
                <p style="color: #666; margin-bottom: 20px; font-size: 14px;">Login to your account and check order status under "My Orders" section</p>
                <a href="<?php echo BASE_PATH; ?>frontend/login.php" style="display: inline-block; background: #4CAF50; color: white; padding: 10px 25px; border-radius: 25px; text-decoration: none; font-weight: bold;">Go to My Orders</a>
            </div>

            <div style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; border-top: 4px solid #2196F3;">
                <div style="font-size: 48px; margin-bottom: 15px;">📱</div>
                <h3 style="color: #2196F3; margin-bottom: 15px; font-size: 20px;">SMS Tracking</h3>
                <p style="color: #666; margin-bottom: 20px; font-size: 14px;">Receive real-time SMS updates at every stage of your order</p>
                <div style="color: #2196F3; font-weight: bold;">Auto-enabled for all orders</div>
            </div>

            <div style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; border-top: 4px solid #25D366;">
                <div style="font-size: 48px; margin-bottom: 15px;">💬</div>
                <h3 style="color: #25D366; margin-bottom: 15px; font-size: 20px;">WhatsApp</h3>
                <p style="color: #666; margin-bottom: 20px; font-size: 14px;">Get instant updates and track orders through WhatsApp</p>
                <a href="https://wa.me/919962820101?text=Hi, I want to track my order" style="display: inline-block; background: #25D366; color: white; padding: 10px 25px; border-radius: 25px; text-decoration: none; font-weight: bold;">Track on WhatsApp</a>
            </div>

        </div>

        <!-- Order Status Timeline -->
        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Understanding Order Status</h2>
        
        <div style="background: white; padding: 40px; border-radius: 12px; margin-bottom: 40px;">
            <div style="position: relative;">
                
                <!-- Status 1 -->
                <div style="display: flex; gap: 20px; margin-bottom: 40px; position: relative;">
                    <div style="min-width: 60px; height: 60px; background: #4CAF50; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; flex-shrink: 0; box-shadow: 0 2px 8px rgba(76,175,80,0.3);">✓</div>
                    <div style="flex: 1; padding-top: 8px;">
                        <h3 style="margin: 0 0 8px 0; color: #4CAF50; font-size: 18px;">Order Placed</h3>
                        <p style="margin: 0; color: #666;">Your order has been received and confirmed. You'll receive a confirmation via SMS and email.</p>
                    </div>
                </div>

                <!-- Connector Line -->
                <div style="position: absolute; left: 30px; top: 60px; bottom: 0; width: 2px; background: #ddd; z-index: -1;"></div>

                <!-- Status 2 -->
                <div style="display: flex; gap: 20px; margin-bottom: 40px; position: relative;">
                    <div style="min-width: 60px; height: 60px; background: #2196F3; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; flex-shrink: 0; box-shadow: 0 2px 8px rgba(33,150,243,0.3);">📋</div>
                    <div style="flex: 1; padding-top: 8px;">
                        <h3 style="margin: 0 0 8px 0; color: #2196F3; font-size: 18px;">Order Accepted</h3>
                        <p style="margin: 0; color: #666;">The shop has accepted your order and started preparing your items.</p>
                    </div>
                </div>

                <!-- Status 3 -->
                <div style="display: flex; gap: 20px; margin-bottom: 40px; position: relative;">
                    <div style="min-width: 60px; height: 60px; background: #FF9800; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; flex-shrink: 0; box-shadow: 0 2px 8px rgba(255,152,0,0.3);">📦</div>
                    <div style="flex: 1; padding-top: 8px;">
                        <h3 style="margin: 0 0 8px 0; color: #FF9800; font-size: 18px;">Order Packed</h3>
                        <p style="margin: 0; color: #666;">Your items are quality-checked, packed securely, and ready for dispatch.</p>
                    </div>
                </div>

                <!-- Status 4 -->
                <div style="display: flex; gap: 20px; margin-bottom: 40px; position: relative;">
                    <div style="min-width: 60px; height: 60px; background: #9C27B0; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; flex-shrink: 0; box-shadow: 0 2px 8px rgba(156,39,176,0.3);">🚚</div>
                    <div style="flex: 1; padding-top: 8px;">
                        <h3 style="margin: 0 0 8px 0; color: #9C27B0; font-size: 18px;">Out for Delivery</h3>
                        <p style="margin: 0; color: #666;">Your order is on the way! Track real-time location and expect a call from delivery partner.</p>
                    </div>
                </div>

                <!-- Status 5 -->
                <div style="display: flex; gap: 20px; position: relative;">
                    <div style="min-width: 60px; height: 60px; background: #4CAF50; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; flex-shrink: 0; box-shadow: 0 2px 8px rgba(76,175,80,0.3);">🎉</div>
                    <div style="flex: 1; padding-top: 8px;">
                        <h3 style="margin: 0 0 8px 0; color: #4CAF50; font-size: 18px;">Delivered</h3>
                        <p style="margin: 0; color: #666;">Order successfully delivered! Enjoy your products and don't forget to rate your experience.</p>
                    </div>
                </div>

            </div>
        </div>

        <!-- Quick Help -->
        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Need Help with Your Order?</h2>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 40px;">
            
            <div style="background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                <h3 style="color: #4CAF50; margin-top: 0; font-size: 18px;">📞 Call Support</h3>
                <p style="color: #666; font-size: 14px; margin-bottom: 15px;">Speak directly with our customer service team</p>
                <a href="tel:+919962820101" style="color: #4CAF50; font-weight: bold; text-decoration: none;">9962 820 101</a><br>
                <a href="tel:+919629223169" style="color: #4CAF50; font-weight: bold; text-decoration: none;">9629 223 169</a>
            </div>

            <div style="background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                <h3 style="color: #2196F3; margin-top: 0; font-size: 18px;">✉️ Email Us</h3>
                <p style="color: #666; font-size: 14px; margin-bottom: 15px;">Send us your order concerns</p>
                <a href="mailto:mahinzo2026@gmail.com" style="color: #2196F3; font-weight: bold; text-decoration: none; word-break: break-all;">mahinzo2026@gmail.com</a>
            </div>

            <div style="background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                <h3 style="color: #25D366; margin-top: 0; font-size: 18px;">💬 WhatsApp</h3>
                <p style="color: #666; font-size: 14px; margin-bottom: 15px;">Quick chat support for order tracking</p>
                <a href="https://wa.me/919962820101" style="color: #25D366; font-weight: bold; text-decoration: none;">Chat with us →</a>
            </div>

            <div style="background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                <h3 style="color: #FF9800; margin-top: 0; font-size: 18px;">❓ FAQs</h3>
                <p style="color: #666; font-size: 14px; margin-bottom: 15px;">Find answers to common questions</p>
                <a href="<?php echo BASE_PATH; ?>frontend/faq.php" style="color: #FF9800; font-weight: bold; text-decoration: none;">Visit FAQ →</a>
            </div>

        </div>

        <!-- Common Issues -->
        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Common Order Issues</h2>
        
        <div style="background: white; padding: 30px; border-radius: 8px; margin-bottom: 30px;">
            
            <div style="margin-bottom: 25px; padding-bottom: 25px; border-bottom: 1px solid #eee;">
                <h3 style="color: #4CAF50; margin-top: 0; font-size: 18px;">❓ Order is delayed</h3>
                <p style="color: #666; margin: 0;">Delays can occur due to high order volume or weather conditions. Check tracking for latest updates or contact support for immediate assistance.</p>
            </div>

            <div style="margin-bottom: 25px; padding-bottom: 25px; border-bottom: 1px solid #eee;">
                <h3 style="color: #4CAF50; margin-top: 0; font-size: 18px;">❓ Can't find order ID</h3>
                <p style="color: #666; margin: 0;">Check your order confirmation email or SMS. Login to "My Orders" section to view all your orders and their tracking numbers.</p>
            </div>

            <div style="margin-bottom: 25px; padding-bottom: 25px; border-bottom: 1px solid #eee;">
                <h3 style="color: #4CAF50; margin-top: 0; font-size: 18px;">❓ Received wrong item</h3>
                <p style="color: #666; margin: 0;">Contact customer support immediately with your order ID and photos. We'll arrange a replacement or refund right away.</p>
            </div>

            <div>
                <h3 style="color: #4CAF50; margin-top: 0; font-size: 18px;">❓ Delivery address is wrong</h3>
                <p style="color: #666; margin: 0;">Call our support team immediately at 9962 820 101. We'll try to update the address if order hasn't been dispatched yet.</p>
            </div>

        </div>

        <div style="margin-top: 40px; padding: 30px; background: linear-gradient(135deg, #4CAF50 0%, #45a049 100%); border-radius: 12px; text-align: center; color: white;">
            <h2 style="font-size: 28px; margin-top: 0; color: white; margin-bottom: 15px;">Track Your Order Anytime, Anywhere</h2>
            <p style="font-size: 16px; margin-bottom: 20px;">Download the Mahinzo app for easier order tracking and exclusive deals!</p>
            <div style="display: flex; justify-content: center; gap: 15px; flex-wrap: wrap;">
                <a href="#" style="display: inline-block; background: white; color: #4CAF50; padding: 12px 30px; border-radius: 25px; text-decoration: none; font-weight: bold;">📱 Download App</a>
            </div>
        </div>

    </div>
</div>

<?php endif; ?>

<?php if (!$is_embed) {
    require_once __DIR__ . '/includes/footer.php';
} ?>

<style>
    /* ========== BACK BUTTON ========== */
.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: white;
    color: #670a6e;
    padding: 12px 24px;
    border-radius: 12px;
    text-decoration: none;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    transition: all 0.3s ease;
    margin-bottom: 20px;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(103, 10, 110, 0.3);
}

.back-btn i {
    font-size: 18px;
}
@media(max-width: 600px) {
    .back-btn {
        padding: 10px 20px;
        font-size: 14px;
    }
    .back-btn i {
        font-size: 16px;
    }
    .tracking-container {
    max-width: 900px;
    margin: 40px auto;
    padding: 0 3px;
}
}
@media(max-width: 400px){
    .tracking-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 15px;
    border-radius: 12px;
}
.tracking-header h1 {
        font-size: 17px !important;
        line-height: 1.3;
    }
                }

</style>
