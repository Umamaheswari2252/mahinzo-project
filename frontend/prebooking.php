<?php
require_once __DIR__ . '/includes/config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$prebookings = [];

try {
    $stmt = $pdo->prepare("
        SELECT
            pb.*,
            pm.image_path AS master_image_path
        FROM prebookings pb
        LEFT JOIN product_master pm ON pm.id = pb.product_master_id
        WHERE pb.customer_id = ?
        ORDER BY pb.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $prebookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $prebookings = [];
}

$is_embed = (isset($_GET['embed']) && $_GET['embed'] === '1')
    || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe');
$embed_first_query = $is_embed ? '?embed=1' : '';

$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

if (!$is_embed) {
    require_once __DIR__ . '/includes/header.php';
} else {
    echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">';
    echo '<script src="' . asset_version('js/config.js') . '"></script>';
}
?>

<style>
body,
body input,
body textarea,
body select,
body button {
    font-family: "Times New Roman", Times, serif;
}

.prebooking-page-container {
    max-width: 1200px;
    margin: 40px auto;
    padding: 0 20px;
}

.prebooking-back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 20px;
    padding: 10px 18px;
    border-radius: 12px;
    background: #ffffff;
    color: #c2410c;
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    border: 1px solid rgba(249, 115, 22, 0.18);
    box-shadow: 0 8px 18px rgba(15, 23, 42, 0.06);
}

.prebooking-page-header {
    margin-bottom: 26px;
}

.prebooking-page-header h1 {
    font-size: 32px;
    margin: 0 0 8px;
    color: #1f2937;
    font-weight: 700;
}

.prebooking-page-header p {
    color: #6b7280;
    font-size: 16px;
    margin: 0;
}

.prebooking-alert {
    padding: 14px 18px;
    border-radius: 12px;
    margin-bottom: 18px;
    font-weight: 700;
}

.prebooking-alert--success {
    color: #047857;
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
}

.prebooking-alert--error {
    color: #b91c1c;
    background: #fef2f2;
    border: 1px solid #fecaca;
}

.prebooking-list {
    display: grid;
    gap: 24px;
}

.prebooking-card {
    background: #ffffff;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.prebooking-card-header {
    background: linear-gradient(135deg, #f97316 0%, #fb923c 100%);
    color: #ffffff;
    padding: 20px 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.prebooking-card-header h3 {
    margin: 0 0 5px;
    font-size: 18px;
    font-weight: 700;
}

.prebooking-card-header p {
    margin: 0;
    opacity: 0.92;
    font-size: 13px;
}

.prebooking-status {
    display: inline-block;
    padding: 8px 18px;
    background: rgba(255, 255, 255, 0.22);
    border: 1px solid rgba(255, 255, 255, 0.35);
    border-radius: 20px;
    font-size: 12px;
    font-weight: 800;
    text-transform: uppercase;
}

.prebooking-product {
    display: flex;
    gap: 15px;
    align-items: center;
    margin: 20px 25px;
    padding: 15px;
    background: #fff7ed;
    border: 2px solid #fed7aa;
    border-radius: 10px;
}

.prebooking-product-image {
    flex: 0 0 90px;
    width: 90px;
    height: 90px;
    border-radius: 10px;
    overflow: hidden;
    background: #ffffff;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.prebooking-product-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.prebooking-product-details {
    flex: 1;
    min-width: 0;
}

.prebooking-product-title {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-bottom: 8px;
}

.prebooking-product-title h4 {
    margin: 0;
    color: #1f2937;
    font-size: 16px;
    font-weight: 700;
    flex: 1;
}

.prebooking-badge {
    background: #f97316;
    color: #ffffff;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}

.prebooking-meta {
    display: flex;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    color: #6b7280;
    font-size: 14px;
}

.prebooking-meta strong,
.prebooking-price {
    color: #c2410c;
    font-weight: 800;
}

.prebooking-summary {
    padding: 20px 25px;
    background: #f9fafb;
    border-top: 2px solid #e5e7eb;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}

.prebooking-total-label {
    margin: 0 0 5px;
    color: #6b7280;
    font-size: 13px;
}

.prebooking-total {
    font-size: 28px;
    font-weight: 800;
    color: #c2410c;
}

.prebooking-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.prebooking-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 44px;
    padding: 12px 18px;
    border: 0;
    border-radius: 10px;
    color: #ffffff;
    text-decoration: none;
    font-weight: 800;
    cursor: pointer;
}

.prebooking-action-btn:disabled {
    cursor: not-allowed;
    opacity: 0.86;
}

.prebooking-empty {
    text-align: center;
    padding: 80px 20px;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
}

.prebooking-empty-icon {
    font-size: 88px;
    margin-bottom: 20px;
    opacity: 0.6;
}

.prebooking-empty h2 {
    color: #374151;
    font-size: 28px;
    margin: 0 0 15px;
}

.prebooking-empty p {
    color: #6b7280;
    margin: 0 0 32px;
}

.prebooking-shop-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: linear-gradient(135deg, #f97316 0%, #ea580c 100%);
    color: #ffffff;
    padding: 14px 36px;
    border-radius: 999px;
    text-decoration: none;
    font-weight: 800;
}
@media (max-width: 400px) {
    .prebooking-page-container {
        margin: 11px auto !important;
        padding: 0 0px !important;
    }
    .prebooking-product {
    gap: 15px;
    padding: 9px;
    margin: 9px !important;
    }
}


@media (max-width: 640px) {
    .prebooking-page-container {
        margin: 24px auto;
        padding: 0 12px;
    }

    .prebooking-card-header,
    .prebooking-summary {
        padding: 18px;
    }

    .prebooking-product {
        margin: 18px;
        align-items: flex-start;
    }

    .prebooking-product-image {
        flex-basis: 74px;
        width: 74px;
        height: 74px;
    }

    .prebooking-actions,
    .prebooking-action-btn {
        width: 100%;
    }
}
</style>

<div class="prebooking-page-container">
    <?php if (!$is_embed): ?>
        <a href="javascript:history.back()" class="prebooking-back-btn">
            <i class="fa fa-arrow-left"></i>
            <span>Back</span>
        </a>
        <div class="prebooking-page-header">
            <h1>My Pre-Bookings</h1>
            <p>Track pre-booking requests, shop confirmation, and checkout status here.</p>
        </div>
    <?php endif; ?>

    <?php if ($success_message): ?>
        <div class="prebooking-alert prebooking-alert--success">
            <i class="fa fa-circle-check"></i>
            <?= htmlspecialchars($success_message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error_message): ?>
        <div class="prebooking-alert prebooking-alert--error">
            <i class="fa fa-circle-exclamation"></i>
            <?= htmlspecialchars($error_message) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($prebookings)): ?>
        <div class="prebooking-empty">
            <div class="prebooking-empty-icon"><i class="fa fa-calendar-check"></i></div>
            <h2>No Pre-Bookings Yet</h2>
            <p>Pre-booking products you request will appear on this page.</p>
            <a href="products.php<?= $embed_first_query ?>" class="prebooking-shop-link">
                <i class="fa fa-bag-shopping"></i>
                <span>Browse Products</span>
            </a>
        </div>
    <?php else: ?>
        <div class="prebooking-list">
            <?php foreach ($prebookings as $prebooking): ?>
                <?php
                $status = $prebooking['status'] ?? 'pending';
                $statusLabels = [
                    'pending' => 'Pending Confirmation',
                    'confirmed' => 'Confirmed',
                    'completed' => 'Completed',
                    'cancelled' => 'Cancelled',
                ];
                $statusLabel = $statusLabels[$status] ?? ucfirst(str_replace('_', ' ', $status));
                $savedImagePath = trim((string) ($prebooking['product_image'] ?? ''));
                $masterImagePath = trim((string) ($prebooking['master_image_path'] ?? ''));
                $imagePath = $savedImagePath !== '' ? $savedImagePath : $masterImagePath;
                $imageUrl = $imagePath !== '' ? image_url($imagePath) : asset('images/no-image.png');
                ?>
                <article class="prebooking-card">
                    <div class="prebooking-card-header">
                        <div>
                            <h3><i class="fa fa-calendar-check"></i> Pre-Booking #<?= (int) $prebooking['id'] ?></h3>
                            <p><i class="fa fa-calendar"></i> <?= date('d M Y, h:i A', strtotime($prebooking['created_at'] ?? 'now')) ?></p>
                            <?php if (!empty($prebooking['delivery_date'])): ?>
                                <p><i class="fa fa-truck"></i> Delivery: <?= date('d M Y', strtotime($prebooking['delivery_date'])) ?></p>
                            <?php endif; ?>
                        </div>
                        <span class="prebooking-status"><?= htmlspecialchars($statusLabel) ?></span>
                    </div>

                    <div class="prebooking-product">
                        <div class="prebooking-product-image">
                            <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= htmlspecialchars($prebooking['product_name'] ?? 'Product') ?>">
                        </div>
                        <div class="prebooking-product-details">
                            <div class="prebooking-product-title">
                                <h4><?= htmlspecialchars($prebooking['product_name'] ?? 'Product') ?></h4>
                                <span class="prebooking-badge">PRE-BOOKING</span>
                            </div>
                            <?php if (!empty($prebooking['shop_name'])): ?>
                                <p style="margin: 0 0 8px; color: #6b7280; font-size: 13px;">
                                    <i class="fa fa-store"></i> <?= htmlspecialchars($prebooking['shop_name']) ?>
                                </p>
                            <?php endif; ?>
                            <div class="prebooking-meta">
                                <span class="prebooking-price">&#8377;<?= number_format((float) ($prebooking['unit_price'] ?? 0), 2) ?> / kg</span>
                                <span>Qty: <strong><?= number_format((float) ($prebooking['quantity'] ?? 0), 2) ?> kg</strong></span>
                                <span>Total: <strong>&#8377;<?= number_format((float) ($prebooking['total_amount'] ?? 0), 2) ?></strong></span>
                            </div>
                            <?php if (!empty($prebooking['special_instructions'])): ?>
                                <p style="margin: 10px 0 0; color: #6b7280; font-size: 13px; font-style: italic;">
                                    <i class="fa fa-note-sticky"></i> <?= htmlspecialchars($prebooking['special_instructions']) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="prebooking-summary">
                        <div>
                            <p class="prebooking-total-label">Total Amount</p>
                            <div class="prebooking-total">&#8377;<?= number_format((float) ($prebooking['total_amount'] ?? 0), 2) ?></div>
                        </div>
                        <div class="prebooking-actions">
                            <?php if ($status === 'pending'): ?>
                                <button disabled class="prebooking-action-btn" style="background: #6b7280;">
                                    <i class="fa fa-clock"></i>
                                    <span>Awaiting Shop Confirmation</span>
                                </button>
                                <button
                                    type="button"
                                    onclick="if(confirm('Are you sure you want to cancel this pre-booking?')) window.location.href='ajax/cancel_prebooking.php?id=<?= (int) $prebooking['id'] ?>'"
                                    class="prebooking-action-btn"
                                    style="background: #ef4444;"
                                >
                                    <i class="fa fa-times"></i>
                                    <span>Cancel</span>
                                </button>
                            <?php elseif ($status === 'confirmed'): ?>
                                <a href="checkout.php?prebooking_id=<?= (int) $prebooking['id'] ?>" class="prebooking-action-btn" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                                    <i class="fa fa-shopping-cart"></i>
                                    <span>Proceed to Checkout</span>
                                </a>
                            <?php elseif ($status === 'completed'): ?>
                                <button disabled class="prebooking-action-btn" style="background: #10b981;">
                                    <i class="fa fa-check-circle"></i>
                                    <span>Order Completed</span>
                                </button>
                            <?php elseif ($status === 'cancelled'): ?>
                                <button disabled class="prebooking-action-btn" style="background: #ef4444;">
                                    <i class="fa fa-times-circle"></i>
                                    <span>Cancelled</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if (!$is_embed) {
    require_once __DIR__ . '/includes/footer.php';
} ?>

<style>
    @media(max-width: 480px) {
    .page-content {
    flex: 1;
    padding: 0px;
}
.prebooking-back-btn {
    margin-top:-10px;
        
    }
    .prebooking-page-header h1 {
    font-size: 25px;
    }
    .prebooking-badge {
    background: #f97316;
    color: #ffffff;
    padding: 4px 5px;
    border-radius: 5px;
    font-size: 9px;
    }
    .prebooking-total {
    font-size: 23px;
    }
    .prebooking-card-header, .prebooking-summary {
        padding: 15px;
    }
    .prebooking-card-header {
    gap: 11px;
    }
    .prebooking-card-header h3 {
    font-size: 16px;
    }
    .prebooking-status {
    padding: 4px 8px;
    font-size: 11px;
    }
}
@media(max-width: 315px) {
    .prebooking-product-title h4 {
    margin: 0;
    color: #1f2937;
    font-size: 13px;
    }
    .prebooking-badge {
        background: #f97316;
        color: #ffffff;
        padding: 4px 3px;
        }
}
</style>
