<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/order_access.php';
require_once __DIR__ . '/includes/header.php';

/* -------------------------------------------------
   VALIDATE ORDER ID
------------------------------------------------- */
$order_id = (int) ($_GET['order_id'] ?? 0);
if ($order_id <= 0) {
    echo "<p>Invalid order.</p>";
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

/* -------------------------------------------------
   LOAD ORDER
------------------------------------------------- */
$stmt = $pdo->prepare("
    SELECT *
    FROM orders
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    echo "<p>Order not found.</p>";
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if (!mhnz_can_current_user_access_order($order)) {
    echo "<p>Order not available for this session.</p>";
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$display_order_number = mhnz_resolve_order_number((int) $order['id'], $order['created_at'] ?? null, $order['order_number'] ?? null);
$payment_method = strtoupper((string) ($order['payment_method'] ?? ''));
$payment_method_label = $payment_method === 'COD' ? 'Cash on Delivery' : 'Online Payment';
?>

<section class="order-success-shell">
    <article class="order-success-card">
        <span class="order-success-badge">Order Confirmed</span>

        <h1 class="order-success-title">Order Placed Successfully</h1>

        <p class="order-success-copy">
            Thank you, <strong><?= htmlspecialchars($order['customer_name']) ?></strong>. Your order has been received and is now being processed.
        </p>

        <div class="order-success-summary">
            <div class="order-success-summary__item">
                <span class="order-success-summary__label">Order ID</span>
                <strong class="order-success-summary__value"><?= htmlspecialchars($display_order_number) ?></strong>
            </div>

            <div class="order-success-summary__item">
                <span class="order-success-summary__label">Order Total</span>
                <strong class="order-success-summary__value">&#8377;<?= number_format((float) $order['total_amount'], 2) ?></strong>
            </div>

            <div class="order-success-summary__item">
                <span class="order-success-summary__label">Payment Method</span>
                <strong class="order-success-summary__value"><?= htmlspecialchars($payment_method_label) ?></strong>
            </div>
        </div>

        <p class="order-success-note">
            We will keep you updated as your order moves forward.
        </p>

        <div class="order-success-actions">
            <a href="download_bill.php?order_id=<?= urlencode((string) $order['id']) ?>" class="order-success-button order-success-button--secondary" download>Download Bill</a>
            <a href="index.php" class="order-success-button">Continue Shopping</a>
        </div>
    </article>
</section>

<style>
.order-success-shell {
    max-width: 920px;
    margin: 48px auto 72px;
    padding: 0 15px;
}

.order-success-card {
    text-align: center;
    background:
        radial-gradient(circle at top, rgba(247, 148, 29, 0.12), transparent 28%),
        linear-gradient(180deg, #ffffff 0%, #fffaf3 100%);
    border: 1px solid rgba(247, 148, 29, 0.16);
    border-radius: 28px;
    padding: 44px 32px;
    box-shadow: 0 24px 60px rgba(15, 23, 42, 0.08);
}

.order-success-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 9px 16px;
    border-radius: 999px;
    background: #ecfdf3;
    color: #166534;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.order-success-title {
    margin: 18px 0 12px;
    color: #2d1b69;
    font-size: clamp(22px, 4vw, 42px);
    line-height: 1.1;
}

.order-success-copy {
    max-width: 620px;
    margin: 0 auto;
    color: #5b6475;
    font-size: 17px;
    line-height: 1.7;
}

.order-success-copy strong {
    color: #111827;
}

.order-success-summary {
    margin: 30px auto 0;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}

.order-success-summary__item {
    padding: 20px 18px;
    border-radius: 22px;
    background: #ffffff;
    border: 1px solid #ece8df;
    box-shadow: 0 14px 28px rgba(15, 23, 42, 0.04);
}

.order-success-summary__label {
    display: block;
    margin-bottom: 8px;
    color: #7c8595;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.order-success-summary__value {
    display: block;
    color: #111827;
    font-size: 22px;
    line-height: 1.4;
}

.order-success-note {
    margin: 26px 0 0;
    color: #6b7280;
    font-size: 15px;
}

.order-success-actions {
    margin-top: 28px;
    display: flex;
    justify-content: center;
    gap: 16px;
    flex-wrap: wrap;
}

.order-success-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 220px;
    padding: 15px 28px;
    border-radius: 16px;
    background: linear-gradient(135deg, #5a2ca0 0%, #6d43b8 100%);
    color: #ffffff;
    font-size: 16px;
    font-weight: 700;
    text-decoration: none;
    box-shadow: 0 18px 32px rgba(90, 44, 160, 0.22);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}

.order-success-button--secondary {
    background: #f8fafc;
    color: #334155;
    box-shadow: 0 14px 26px rgba(15, 23, 42, 0.08);
    border: 1px solid #cbd5e1;
}

.order-success-button:hover {
    transform: translateY(-1px);
    box-shadow: 0 22px 36px rgba(90, 44, 160, 0.28);
}

@media (max-width: 720px) {
    .order-success-card {
        padding: 34px 22px;
        border-radius: 24px;
    }

    .order-success-summary {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    .order-success-summary__item {
        min-width: 0;
        padding: 10px 8px;
    }

    .order-success-summary__label {
        font-size: 11px;
    }

    .order-success-summary__value {
        font-size: 15px;
        overflow-wrap: anywhere;
    }
    .order-success-shell {
    max-width: 920px;
    margin: 15px auto 72px;
   
}
}
@media (max-width: 400px){
    .order-success-shell {
        max-width: 920px;
        margin: -12px auto 72px;
        padding: 0;
    }

    .order-success-card {
        padding: 28px 14px;
    }

    .order-success-summary {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }

    .order-success-summary__item {
        min-width: 0;
        padding: 7px 8px;
        border-radius: 18px;
    }

    .order-success-summary__label {
        margin-bottom: 6px;
        font-size: 10px;
        letter-spacing: 0.05em;
    }
    .order-success-summary {
    margin: 12px auto 0;
}

    .order-success-summary__value {
        font-size: 13px;
        line-height: 1.3;
        overflow-wrap: anywhere;
    }
}
</style>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
