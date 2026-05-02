<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/cart_totals.php';

// Ensure session is started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/header.php';

function cart_load_variant_pricing_rows(PDO $pdo, string $tableName, array $variantIds): array
{
    if ($tableName === '' || $variantIds === [] || !preg_match('/^[A-Za-z0-9_]+$/', $tableName)) {
        return [];
    }

    $columns = $pdo->query("SHOW COLUMNS FROM `$tableName`")->fetchAll(PDO::FETCH_COLUMN);
    $hasFinalPrice = in_array('final_selling_price', $columns, true);
    $hasSellingPrice = in_array('selling_price', $columns, true);
    $hasMrp = in_array('mrp', $columns, true);

    if (!$hasFinalPrice && !$hasSellingPrice) {
        return [];
    }

    $priceExpr = $hasFinalPrice
        ? 'COALESCE(final_selling_price, ' . ($hasSellingPrice ? 'selling_price' : '0') . ')'
        : 'selling_price';
    $mrpExpr = $hasMrp ? 'COALESCE(mrp, ' . $priceExpr . ')' : $priceExpr;
    $placeholders = implode(',', array_fill(0, count($variantIds), '?'));

    $stmt = $pdo->prepare("
        SELECT
            id AS variant_id,
            {$priceExpr} AS selling_price,
            {$mrpExpr} AS mrp
        FROM `$tableName`
        WHERE id IN ($placeholders)
    ");
    $stmt->execute(array_values($variantIds));

    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[(string) ((int) ($row['variant_id'] ?? 0))] = $row;
    }

    return $rows;
}

function cart_hydrate_items_with_pricing(PDO $pdo, array $cart): array
{
    if ($cart === []) {
        return [];
    }

    $variantIdsByTable = [];
    $unresolvedVariantIds = [];

    foreach ($cart as $key => $item) {
        $variantId = (int) ($item['variant_id'] ?? 0);
        if ($variantId <= 0) {
            continue;
        }

        $tableName = trim((string) ($item['table_name'] ?? ''));
        if ($tableName !== '' && preg_match('/^[A-Za-z0-9_]+$/', $tableName)) {
            $variantIdsByTable[$tableName][(string) $key] = $variantId;
            continue;
        }

        $unresolvedVariantIds[(string) $key] = $variantId;
    }

    foreach ($variantIdsByTable as $tableName => $variantIdsByKey) {
        try {
            $rows = cart_load_variant_pricing_rows($pdo, $tableName, array_values(array_unique($variantIdsByKey)));
            foreach ($variantIdsByKey as $cartKey => $variantId) {
                if (!isset($cart[$cartKey])) {
                    continue;
                }

                $row = $rows[(string) $variantId] ?? null;
                if (!$row) {
                    continue;
                }

                $dbPrice = (float) ($row['selling_price'] ?? 0);
                if ((float) ($cart[$cartKey]['price'] ?? 0) <= 0 && $dbPrice > 0) {
                    $cart[$cartKey]['price'] = $dbPrice;
                }

                $cart[$cartKey]['mrp'] = max(
                    (float) ($row['mrp'] ?? 0),
                    (float) ($cart[$cartKey]['price'] ?? $dbPrice),
                    $dbPrice
                );
                $cart[$cartKey]['table_name'] = $tableName;
                unset($unresolvedVariantIds[$cartKey]);
            }
        } catch (Throwable $e) {
            continue;
        }
    }

    if ($unresolvedVariantIds !== []) {
        try {
            $tablesResult = $pdo->query("SHOW TABLES LIKE '%_variants'")->fetchAll(PDO::FETCH_NUM);
            $variantsTables = array_map(static fn($row) => $row[0], $tablesResult);

            foreach ($variantsTables as $tableName) {
                if ($unresolvedVariantIds === []) {
                    break;
                }

                try {
                    $rows = cart_load_variant_pricing_rows($pdo, $tableName, array_values($unresolvedVariantIds));
                    foreach ($unresolvedVariantIds as $cartKey => $variantId) {
                        if (!isset($cart[$cartKey])) {
                            unset($unresolvedVariantIds[$cartKey]);
                            continue;
                        }

                        $row = $rows[(string) $variantId] ?? null;
                        if (!$row) {
                            continue;
                        }

                        $dbPrice = (float) ($row['selling_price'] ?? 0);
                        if ((float) ($cart[$cartKey]['price'] ?? 0) <= 0 && $dbPrice > 0) {
                            $cart[$cartKey]['price'] = $dbPrice;
                        }

                        $cart[$cartKey]['mrp'] = max(
                            (float) ($row['mrp'] ?? 0),
                            (float) ($cart[$cartKey]['price'] ?? $dbPrice),
                            $dbPrice
                        );
                        $cart[$cartKey]['table_name'] = $tableName;
                        unset($unresolvedVariantIds[$cartKey]);
                    }
                } catch (Throwable $e) {
                    continue;
                }
            }
        } catch (Throwable $e) {
            // Keep existing cart payload when pricing refresh is unavailable.
        }
    }

    foreach ($cart as $key => $item) {
        $price = (float) ($item['price'] ?? 0);
        $cart[$key]['price'] = $price;
        $cart[$key]['mrp'] = max((float) ($item['mrp'] ?? 0), $price);
    }

    return $cart;
}

// Load cart and validate items
$cart = $_SESSION['cart'] ?? [];
$cartCleanedMessage = '';

// Validate and clean cart - remove items that are no longer available
if (!empty($cart)) {
    $removedItems = mhnz_validate_and_clean_cart($pdo, $cart);
    if (!empty($removedItems)) {
        $_SESSION['cart'] = $cart;
        $cartCleanedMessage = 'The following items were removed from your cart as they are no longer available: ' . implode(', ', $removedItems);
    }
}

$cart = cart_hydrate_items_with_pricing($pdo, $cart);
$_SESSION['cart'] = $cart;
$cartTotals = mhnz_calculate_cart_totals($cart);
$cart_item_count = (int) $cartTotals['item_count'];
$totalAmount = (float) $cartTotals['subtotal'];
$totalMrpAmount = (float) $cartTotals['total_mrp'];

foreach ($cart as $variantKey => $cartItem) {
    $itemQty = max(1, (int) ($cartItem['qty'] ?? 0));
    $itemPrice = (float) ($cartItem['price'] ?? 0);
    $itemMrp = max((float) ($cartItem['mrp'] ?? 0), $itemPrice);

    $cart[$variantKey]['qty'] = $itemQty;
    $cart[$variantKey]['price'] = $itemPrice;
    $cart[$variantKey]['mrp'] = $itemMrp;
}

$_SESSION['cart'] = $cart;
$grandTotal = $totalAmount;
$grandMrpTotal = $totalMrpAmount;
$checkout_url = !empty($_SESSION['user_id'])
    ? 'checkout.php'
    : 'login.php?redirect=' . rawurlencode('checkout.php') . '&from=cart_checkout';
?>
<div style="width:90%; max-width:1400px; margin:0px auto 10px;">
    <a href="javascript:history.back()" class="back-btn">
        <i class="fa fa-arrow-left"></i> Back 
    </a>
</div>
<h2 class="section-title">My Cart</h2>

<?php if ($cartCleanedMessage !== ''): ?>
    <div class="alert alert-warning" style="width:90%; max-width:1400px; margin:20px auto; padding:15px; background-color:#fff3cd; border:1px solid #ffc107; border-radius:5px; color:#856404;">
        <?= htmlspecialchars($cartCleanedMessage) ?>
    </div>
<?php endif; ?>

<?php if (empty($cart)): ?>

    <div style="width:90%; max-width:1400px; margin:40px auto; text-align:center;">
        <p style="font-size:18px; margin-bottom:20px;">Your cart is empty.</p>
        <a href="index.php" class="btn-primary">Continue Shopping</a>
    </div>

<?php else: ?>

<div class="cart-layout<?= $cart_item_count <= 2 ? ' cart-layout--few' : '' ?>" style="width:90%; max-width:1400px; margin:0 auto;">

    <!-- ================= LEFT: CART ITEMS ================= -->
    <div class="cart-items-column<?= $cart_item_count === 1 ? ' cart-items-column--single' : '' ?>" style="flex:2;">

        <?php foreach ($cart as $itemKey => $item):
            $lineTotal = $item['price'] * $item['qty'];
            $cartDomId = function_exists('mhnz_cart_item_dom_id')
                ? mhnz_cart_item_dom_id((string) $itemKey)
                : preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $itemKey);
            $itemVariantId = (int) ($item['variant_id'] ?? 0);
            $itemTableName = (string) ($item['table_name'] ?? '');
        ?>
       <div class="cart-item-card"
       id="cart-item-<?= htmlspecialchars($cartDomId) ?>"
       data-item-key="<?= htmlspecialchars((string) $itemKey) ?>"
       data-variant-id="<?= $itemVariantId ?>"
       data-table-name="<?= htmlspecialchars($itemTableName) ?>"
       <?php if (isset($item['product_master_id']) && $item['product_master_id'] > 0): ?>onclick="goToProduct(<?= (int)$item['product_master_id'] ?>)"<?php endif; ?>>
        

    <!-- PRODUCT IMAGE -->
    <div class="cart-item-image">
        <img src="<?= !empty($item['image_path'])
            ? htmlspecialchars(image_url($item['image_path']))
            : asset('images/no-image.png') ?>"
            alt="<?= htmlspecialchars($item['product_name']) ?>">
    </div>

    <!-- PRODUCT DETAILS -->
    <div class="cart-item-info">
        <div class="cart-item-name">
            <?= htmlspecialchars($item['product_name']) ?>
        </div>

        <?php if (!empty($item['variant_name'])): ?>
    <div class="cart-variant-box">
        📦 <?= htmlspecialchars($item['variant_name']) ?>
    </div>
<?php endif; ?>

        <div class="cart-item-price">
            ₹<?= number_format($item['price'], 2) ?>
        </div>
        <?php if (!empty($item['shop_name'])): ?>
        <div class="cart-item-shop">
    🏪  <?= htmlspecialchars($item['shop_name']) ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ACTIONS -->
    <div class="cart-item-actions">
        <div class="cart-qty-control">
            <button class="cart-qty-btn" onclick="event.stopPropagation();changeQty(<?= (int)$item['variant_id'] ?>, -1)">−</button>
            <span class="cart-qty-display" id="qty-<?= (int)$item['variant_id'] ?>"><?= (int)$item['qty'] ?></span>
            <button class="cart-qty-btn" onclick="event.stopPropagation();changeQty(<?= (int)$item['variant_id'] ?>, 1)">+</button>
        </div>

        <div class="cart-item-total" id="line-total-<?= (int)$item['variant_id'] ?>">
            ₹<?= number_format($lineTotal, 2) ?>
        </div>
        <button class="cart-remove-btn"
                onclick="event.stopPropagation(); removeItem(<?= (int)$item['variant_id'] ?>)">
            Remove
        </button>

        
    </div>

</div>

        <?php endforeach; ?>

    </div>

    <!-- ================= RIGHT: SUMMARY ================= -->
    <div class="cart-summary-column">
    <div class="cart-summary">

        <h3>Bill Summary</h3>

        <div class="summary-row">
            <span>Total Items</span>
            <span id="cart-summary-count"><?= $cart_item_count ?></span>
        </div>

        <div class="summary-row">
            <span>Total Amount</span>
            <span class="summary-value-group">
                <span class="summary-old-amount" id="cart-summary-total-mrp"<?= $totalMrpAmount > $totalAmount ? '' : ' style="display:none"' ?>>&#8377;<?= number_format($totalMrpAmount, 2) ?></span>
                <span class="summary-current-amount" id="cart-summary-subtotal">&#8377;<?= number_format($totalAmount, 2) ?></span>
            </span>
        </div>

        <hr>

        <div class="summary-total">
            <span>To Pay</span>
            <span class="summary-value-group">
                <span class="summary-old-amount" id="cart-summary-grand-mrp">&#8377;<?= number_format($grandMrpTotal, 2) ?></span>
                <span class="summary-current-amount" id="cart-summary-grand-total">&#8377;<?= number_format($grandTotal, 2) ?></span>
            </span>
        </div>

        <a href="<?= htmlspecialchars($checkout_url) ?>" class="btn-primary checkout-btn">
            Proceed to Checkout
        </a>

        <?php if (empty($_SESSION['user_id'])): ?>
            <p class="checkout-login-note"></p>
        <?php endif; ?>

    </div>
    </div>

</div>

<?php endif; ?>

<!-- ================= CART SCRIPT ================= -->
<script>
    function goToProduct(productMasterId){
    window.location.href = "product_view.php?pmid=" + productMasterId;
}
const cartCurrencyFormatter = new Intl.NumberFormat('en-IN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
});

function formatCartMoney(amount) {
    return `\u20B9${cartCurrencyFormatter.format(Number(amount || 0))}`;
}

function resolveCartCard(primaryArg, variantId = 0, tableName = '') {
    if (typeof primaryArg === 'string' && primaryArg !== '') {
        const exactCard = document.getElementById(`cart-item-${primaryArg}`);
        if (exactCard) {
            return exactCard;
        }
    }

    const eventCard = window.event && window.event.currentTarget
        ? window.event.currentTarget.closest('.cart-item-card')
        : (document.activeElement ? document.activeElement.closest('.cart-item-card') : null);
    if (eventCard) {
        return eventCard;
    }

    const resolvedVariantId = parseInt(variantId || primaryArg || '0', 10) || 0;
    const resolvedTableName = String(tableName || '').trim().toLowerCase();
    let fallbackCard = null;

    for (const card of document.querySelectorAll('.cart-item-card')) {
        const cardVariantId = parseInt(card.dataset.variantId || '0', 10) || 0;
        if (cardVariantId !== resolvedVariantId) {
            continue;
        }

        if (!fallbackCard) {
            fallbackCard = card;
        }

        const cardTableName = String(card.dataset.tableName || '').trim().toLowerCase();
        if (resolvedTableName !== '' && cardTableName === resolvedTableName) {
            return card;
        }
    }

    return fallbackCard;
}

function getCartDomId(card) {
    return card && card.id ? card.id.replace(/^cart-item-/, '') : '';
}

function setCartItemBusy(primaryArg, busy, variantId = 0, tableName = '') {
    const card = resolveCartCard(primaryArg, variantId, tableName);
    if (!card) {
        return;
    }

    card.classList.toggle('is-updating', busy);
    card.querySelectorAll('button').forEach((button) => {
        button.disabled = busy;
    });
}

function updateCartSummary(summary) {
    if (!summary) {
        return;
    }

    const subtotal = Number(summary.subtotal || 0);
    const totalMrp = Number(summary.total_mrp || 0);
    const cartPageGrandTotal = subtotal;
    const cartPageGrandMrpTotal = totalMrp;

    const itemCountEl = document.getElementById('cart-summary-count');
    const subtotalEl = document.getElementById('cart-summary-subtotal');
    const totalMrpEl = document.getElementById('cart-summary-total-mrp');
    const grandMrpEl = document.getElementById('cart-summary-grand-mrp');
    const grandTotalEl = document.getElementById('cart-summary-grand-total');

    if (itemCountEl) {
        itemCountEl.innerText = summary.item_count ?? 0;
    }

    if (subtotalEl) {
        subtotalEl.innerText = formatCartMoney(subtotal);
    }

    if (totalMrpEl) {
        totalMrpEl.innerText = formatCartMoney(totalMrp);
        totalMrpEl.style.display = totalMrp > subtotal ? '' : 'none';
    }

    if (grandMrpEl) {
        grandMrpEl.innerText = formatCartMoney(cartPageGrandMrpTotal);
        grandMrpEl.style.display = cartPageGrandMrpTotal > cartPageGrandTotal ? '' : 'none';
    }

    if (grandTotalEl) {
        grandTotalEl.innerText = formatCartMoney(cartPageGrandTotal);
    }
}

function applyCartItemUpdate(primaryArg, item) {
    if (!item) {
        return;
    }

    const card = resolveCartCard(primaryArg, item.variant_id || 0, item.table_name || '');
    if (!card) {
        return;
    }

    const qtyDisplay = card.querySelector('.cart-qty-display');
    const lineTotalEl = card.querySelector('.cart-item-total');

    if (qtyDisplay) {
        qtyDisplay.innerText = item.qty;
    }

    if (lineTotalEl) {
        lineTotalEl.innerText = formatCartMoney(item.line_total);
    }
}
/* UPDATE QUANTITY */
function updateQty(cartDomId, variantId, tableName, qty) {
    setCartItemBusy(cartDomId, true, variantId, tableName);

    fetch(BASE_CONFIG.ajax('cart_actions.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=update&variant_id=${variantId}&table_name=${encodeURIComponent(tableName || '')}&qty=${qty}`
    })
    .then(res => res.json())
    .then(data => {
        if (!data.ok) {
            showCartToast(data.error || 'Update failed', 'error');
            return;
        }

        applyCartItemUpdate(cartDomId, data.item);
        updateCartSummary(data.summary);

        if (typeof window.updateCartCount === 'function' && data.count !== undefined) {
            window.updateCartCount(data.count);
        }

        showCartToast('Cart updated');
    })
    .catch(() => {
        showCartToast('Network error. Please try again.', 'error');
    })
    .finally(() => {
        setCartItemBusy(cartDomId, false, variantId, tableName);
        syncDesktopCartLayoutHeight();
    });

}

/* CHANGE QTY BY DELTA (for +/- buttons) */
function changeQty(primaryArg, secondArg, thirdArg, fourthArg) {
    const hasExplicitCardArgs = typeof fourthArg !== 'undefined';
    const cartDomId = hasExplicitCardArgs ? String(primaryArg || '') : '';
    const variantId = hasExplicitCardArgs
        ? (parseInt(secondArg || '0', 10) || 0)
        : (parseInt(primaryArg || '0', 10) || 0);
    const tableName = hasExplicitCardArgs ? String(thirdArg || '') : '';
    const delta = hasExplicitCardArgs
        ? (parseInt(fourthArg || '0', 10) || 0)
        : (parseInt(secondArg || '0', 10) || 0);
    const card = resolveCartCard(cartDomId || variantId, variantId, tableName);

    if (!card) {
        return;
    }

    const resolvedDomId = getCartDomId(card);
    const resolvedTableName = String(card.dataset.tableName || tableName || '');
    const qtyDisplay = card.querySelector('.cart-qty-display');
    const currentQty = parseInt(qtyDisplay?.innerText || '1', 10) || 1;

    const newQty = Math.max(1, currentQty + delta);

    // 🔒 MAX LIMIT
    if (newQty > 6) {
        showCartToast('Maximum 6 items allowed', 'error');
        return;
    }

    if (newQty !== currentQty) {
        updateQty(resolvedDomId, variantId, resolvedTableName, newQty);
    }
}

/* REMOVE ITEM */
function removeItem(primaryArg, variantIdArg, tableNameArg) {
    const hasExplicitCardArgs = typeof tableNameArg !== 'undefined';
    const cartDomId = hasExplicitCardArgs ? String(primaryArg || '') : '';
    const variantId = hasExplicitCardArgs
        ? (parseInt(variantIdArg || '0', 10) || 0)
        : (parseInt(primaryArg || '0', 10) || 0);
    const tableName = hasExplicitCardArgs ? String(tableNameArg || '') : '';
    const card = resolveCartCard(cartDomId || variantId, variantId, tableName);

    if (!card) {
        return;
    }

    const resolvedDomId = getCartDomId(card);
    const resolvedTableName = String(card.dataset.tableName || tableName || '');

    setCartItemBusy(resolvedDomId, true, variantId, resolvedTableName);

    fetch(BASE_CONFIG.ajax('cart_actions.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=remove&variant_id=${variantId}&table_name=${encodeURIComponent(resolvedTableName)}`
    })
    .then(res => res.json())
    .then(data => {
        if (!data.ok) {
            if (window.showCartToast) {
                showCartToast(data.error || 'Remove failed', 'error');
            }
            return;
        }

        document.getElementById(`cart-item-${resolvedDomId}`)?.remove();
        updateCartSummary(data.summary);

        if (typeof window.updateCartCount === 'function' && data.count !== undefined) {
            window.updateCartCount(data.count);
        }

        if (data.count <= 0) {
            location.reload();
            return;
        }

        if (window.showCartToast) {
            showCartToast('Item removed');
        }

        syncDesktopCartLayoutHeight();
    })
    .catch(() => {
        if (window.showCartToast) {
            showCartToast('Network error. Please try again.', 'error');
        }
    })
    .finally(() => {
        setCartItemBusy(resolvedDomId, false, variantId, resolvedTableName);
    });
}

function syncDesktopCartLayoutHeight() {
    const layout = document.querySelector('.cart-layout');
    const itemsColumn = document.querySelector('.cart-items-column');

    if (!layout || !itemsColumn) {
        return;
    }

    const cardCount = itemsColumn.querySelectorAll('.cart-item-card').length;

    if (window.innerWidth <= 1024 || cardCount <= 2) {
        layout.style.removeProperty('height');
        return;
    }

    const layoutTop = layout.getBoundingClientRect().top;
    const viewportGap = 24;
    const availableHeight = Math.max(360, window.innerHeight - layoutTop - viewportGap);

    layout.style.height = `${availableHeight}px`;
}

window.addEventListener('load', syncDesktopCartLayoutHeight);
window.addEventListener('resize', syncDesktopCartLayoutHeight);
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
<style>
    /* ================= TABLET ================= */

.cart-item-card.is-updating{
opacity:0.6;
pointer-events:none;
transition:opacity 0.2s ease;
}

.cart-item-card.is-updating .cart-qty-btn,
.cart-item-card.is-updating .cart-remove-btn{
cursor:not-allowed;
}

@media (max-width:64rem){

.cart-layout{
flex-direction:column;
gap:1.5rem;
}

.cart-item-card{
display: flex;
    gap: 10px;
    align-items: flex-start;
}
.cart-item-card {
    width: 100%;
    padding: 12px;
    border-radius: 14px;
}

.cart-item-image img{
width: 80px;
    height: 80px;
    object-fit: contain;
}

.cart-item-info{
flex:1;
}

.cart-item-name{
font-size:1rem;
}

.cart-item-variant{
font-size:0.85rem;
}

.cart-item-price{
font-size:0.9rem;
}

.cart-item-actions{
display:flex;
flex-direction:column;
align-items:flex-end;
gap:6px;
}

.cart-qty-control{
display:flex;
gap:0.4rem;
}

.cart-summary{
width:100%;
}
.cart-variant-box{
    display:inline-flex;
    align-items:center;
    gap:6px;

    background:#f1f3f6;
    border:1px solid #e0e0e0;

    padding:6px 8px;
    border-radius:10px;

    font-size:13px;
    font-weight:600;
    color:#444;

    width:fit-content;
    margin-top:6px;
}
        }
        
/* ================= MOBILE ================= */

@media (max-width:30rem){

.cart-item-card{
flex-direction:column;
align-items:center;   /* center align */
gap:12px;
margin-left:-12px;
}
.cart-item-image{
margin-left:0;        /* remove left shift */
display:flex;
justify-content:center;
width:100%;
}

.cart-item-image img{
width:8rem;
height:8rem;
object-fit:contain;
padding-left:0px;
padding-top:10px;
padding-bottom:20px;
}


.cart-item-name{
font-size:0.95rem;
}

.cart-item-variant{
font-size:0.8rem;
}

.cart-item-price{
font-size:0.9rem;
}

.cart-item-actions{
flex-direction:row;
align-items:center;
gap:0.8rem;
flex-wrap:wrap;
}

.cart-qty-btn{
width:1.8rem;
height:1.8rem;
}

.cart-remove-btn{
font-size:0.75rem;
}

.cart-summary{
width:100%;
padding: 14px;
}

.checkout-btn{
width:108%;
text-align:center;
}

.checkout-login-note{
margin-top:12px;
font-size:13px;
line-height:1.5;
color:#6b7280;
text-align:center;
}
.btn-primary {
  
   
    padding: 12px 19px;
  
  
    font-size: 14px;
    
}
.cart-variant-box{
    display:inline-flex;
    align-items:center;
    gap:6px;

    background:#f1f3f6;
    border:1px solid #e0e0e0;

    padding:6px 6px;
    border-radius:10px;

    font-size:13px;
    font-weight:600;
    color:#444;

    width:fit-content;
    margin-top:0px;
}

}
/* ========== BACK BUTTON ========== */
.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 24px;
    padding: 10px 20px;
    background: white;
    color: #670a6e;
    text-decoration: none;
    font-size: 15px;
    font-weight: 600;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
    box-shadow: 0 4px 16px rgba(103, 10, 110, 0.25);
}


/* ========== BACK BUTTON ========== */
.back-btn {
    display: inline-flex;
    
    gap: 8px;
    margin-bottom: 24px;
    padding: 10px 20px;
    background: white;
    color: #670a6e;
    text-decoration: none;
    font-size: 15px;
    font-weight: 600;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
}

.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
    box-shadow: 0 4px 16px rgba(103, 10, 110, 0.25);
}


</style>
<style>
.cart-layout{
    display:flex;
    gap:24px;
    align-items:flex-start;
}

.cart-items-column{
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr)); /* ✅ 2 per row */
    gap: 16px;
    align-items:start;
    align-content:start;
    grid-auto-rows:max-content;
}

.cart-summary-column{
    flex:0 0 32%;
    max-width:420px;
    width:100%;
    align-self:flex-start;
}

.summary-value-group{
    display:inline-flex;
    align-items:center;
    justify-content:flex-end;
    gap:8px;
    flex-wrap:wrap;
    text-align:right;
}

.summary-old-amount{
    color:#9ca3af;
    font-size:0.95em;
    text-decoration:line-through;
}

.summary-current-amount{
    color:inherit;
    font-weight:700;
}

.summary-free-amount{
    color:#16a34a;
    font-weight:700;
}

.cart-variant-box{
    display:inline-flex;
    align-items:center;
    gap:6px;
    background:#f1f3f6;
    border:1px solid #e0e0e0;
    padding:6px 8px;
    border-radius:10px;
    font-size:14px;
    font-weight:600;
    color:#444;
    width:fit-content;
    margin-top:0px;
}

@media (min-width:64.01rem){
    .cart-layout:not(.cart-layout--few){
        align-items:stretch;
        overflow:hidden;
        min-height:0;
    }

    .cart-layout:not(.cart-layout--few) .cart-items-column{
        min-height:0;
        height:100%;
        overflow-y:auto;
        overflow-x:hidden;
        overscroll-behavior:contain;
        padding-right:8px;
        scrollbar-gutter:stable;
    }

    .cart-layout:not(.cart-layout--few) .cart-summary-column{
        display:flex;
        flex-direction:column;
        justify-content:flex-start;
        min-height:0;
    }

    .cart-layout:not(.cart-layout--few) .cart-summary-column .cart-summary{
        position:static;
        top:auto;
    }

    .cart-layout--few{
        align-items:flex-start;
    }

    .cart-layout--few .cart-items-column{
        height:auto;
        overflow:visible;
        padding-right:0;
        scrollbar-gutter:auto;
    }

    .cart-items-column--single{
        grid-template-columns:minmax(0, 1fr);
    }

    .cart-items-column .cart-item-card{
        align-self:start;
    }
}

@media (min-width:1024.01px) and (max-width:1260px){
    .cart-layout{
        gap:14px;
    }

    .cart-items-column{
        grid-template-columns:repeat(2, minmax(0, 1fr));
        gap:12px;
        min-width:0;
        padding-right:6px;
    }

    .cart-summary-column{
        flex:0 0 clamp(250px, 26vw, 300px);
        max-width:300px;
        min-width:250px;
    }

    .cart-item-card{
        box-sizing:border-box;
        width:100%;
        min-width:0;
        padding:10px;
        gap:8px;
        border-radius:12px;
    }

    .cart-item-image{
        flex:0 0 70px;
        width:70px;
    }

    .cart-item-image img{
        width:70px;
        height:70px;
        padding:0;
    }

    .cart-item-info{
        flex:1 1 auto;
        min-width:0;
    }

    .cart-item-name{
        font-size:0.95rem;
        line-height:1.2;
        overflow-wrap:break-word;
        word-break:normal;
    }

    .cart-item-variant,
    .cart-item-shop{
        font-size:0.8rem;
        line-height:1.2;
        overflow-wrap:break-word;
        word-break:normal;
    }

    .cart-item-price,
    .cart-item-total{
        font-size:0.92rem;
    }

    .cart-item-actions{
        flex:0 0 86px;
        min-width:86px;
        gap:4px;
    }

    .cart-qty-control{
        display:inline-flex;
        align-items:center;
        width:max-content;
        max-width:none;
        gap:2px;
        padding:7px;
        border:none;
        overflow:visible;
        border-radius:8px;
    }

    .cart-qty-btn{
        width:24px;
        min-width:24px;
        height:24px;
        font-size:13px;
        border-radius:4px;
        flex:0 0 auto;
    }

    .cart-qty-display{
        min-width:16px;
        padding:0 2px;
        font-size:12px;
        border-left:none;
        border-right:none;
        line-height:1;
    }
    
}

@media (max-width:64rem){
    .cart-layout{
        flex-direction:column;
        gap:1.5rem;
    }

.cart-summary-column{
        flex:1 1 100%;
        max-width:none;
    }

    .cart-summary-column .cart-summary{
        position:static;
        top:auto;
    }
}

@media (min-width:600px) and (max-width:900px){
    .page-content{
        padding:0px;
    }
    .cart-items-column{
        grid-template-columns:repeat(2, minmax(0, 1fr));
        gap:12px;
    }

    .cart-item-card{
        box-sizing:border-box;
        width:100%;
        min-width:0;
        padding:10px;
        gap:8px;
        border-radius:12px;
    }

    .cart-item-image{
        flex:0 0 72px;
        width:72px;
    }

    .cart-item-image img{
        width:72px;
        height:72px;
        padding:0;
        margin-top:16px;
    }

    .cart-item-info{
        flex:1 1 auto;
        min-width:0;
    }

    .cart-item-name{
        font-size:0.95rem;
        line-height:1.25;
        overflow-wrap:anywhere;
    }

    .cart-item-variant,
    .cart-item-shop{
        font-size:0.8rem;
        overflow-wrap:anywhere;
    }

    .cart-item-price,
    .cart-item-total{
        font-size:0.95rem;
    }

    .cart-item-actions{
        flex:0 0 92px;
        min-width:92px;
        gap:6px;
    }

    .cart-qty-control{
        display:inline-flex;
        align-items:center;
        width:fit-content;
        max-width:100%;
        gap:clamp(3px, 0.7vw, 5px);
        padding:2px clamp(4px, 0.8vw, 6px);
        border-radius:8px;
    }

    .cart-qty-btn{
        width:clamp(24px, 3vw, 30px);
        min-width:clamp(24px, 3vw, 30px);
        height:clamp(24px, 3vw, 30px);
        font-size:clamp(13px, 1.5vw, 15px);
        border-radius:4px;
        flex:0 0 auto;
    }

    .cart-qty-display{
        min-width:clamp(20px, 2.6vw, 26px);
        padding:0 clamp(2px, 0.6vw, 5px);
        font-size:clamp(12px, 1.4vw, 14px);
        line-height:1;
    }
}

@media (max-width:600px){
    .cart-items-column{
        grid-template-columns:minmax(0, 1fr);
        gap:0px;
        padding-right:0;
    }

    .cart-item-card{
        display:flex;
        flex-direction:row;
        flex-wrap:nowrap;
        justify-content:flex-start;
        align-items:flex-start;
        gap:10px;
        width:100%;
        min-width:0;
        margin-left:0;
        padding:10px;
        box-sizing:border-box;
        border-radius:12px;
    }

    .cart-item-image{
        width:clamp(64px, 18vw, 82px);
        min-width:clamp(64px, 18vw, 82px);
        height:clamp(64px, 18vw, 82px);
        flex:0 0 clamp(64px, 18vw, 82px);
        justify-content:center;
        display:flex;
        align-items:flex-start;
        justify-content:center;
        margin-left:0;
        background:transparent;
        border:none;
        box-shadow:none;
        border-radius:0;
        overflow:visible;
    }

    .cart-item-image img{
        width:clamp(64px, 18vw, 82px);
        height:clamp(64px, 18vw, 82px);
        padding:0;
        margin:0;
        border:none;
        border-radius:0;
    }

    .cart-item-info{
        display:flex;
        flex-direction:column;
        align-items:flex-start;
        gap:3px;
        flex:1 1 auto;
        min-width:0;
    }

    .cart-item-name{
        font-size:clamp(0.78rem, 2.8vw, 0.9rem);
        line-height:1.25;
        overflow-wrap:break-word;
        word-break:normal;
    }

    .cart-item-variant,
    .cart-item-price,
    .cart-item-shop{
        font-size:clamp(0.68rem, 2.3vw, 0.76rem);
        line-height:1.2;
        overflow-wrap:break-word;
        word-break:normal;
    }

    .cart-item-actions{
        display:flex;
        flex-direction:column;
        flex-wrap:nowrap;
        align-items:flex-end;
        justify-content:flex-start;
        gap:4px;
        flex:0 0 clamp(54px, 18vw, 72px);
        min-width:clamp(54px, 18vw, 72px);
        width:auto;
        margin-left:auto;
    }

    .cart-qty-control{
        display:inline-flex;
        align-items:center;
        width:max-content;
        max-width:none;
        gap:2px;
        padding:7px;
        border:none;
        overflow:visible;
        white-space:nowrap;
        background: #e8eaf0;
    }

    .cart-qty-btn{
        width:clamp(18px, 5vw, 22px);
        min-width:clamp(18px, 5vw, 22px);
        height:clamp(18px, 5vw, 22px);
        font-size:clamp(10px, 2.5vw, 12px);
    }

    .cart-qty-display{
        min-width:clamp(10px, 3vw, 14px);
        padding:0 2px;
        font-size:clamp(10px, 2.3vw, 11px);
        border-left:none;
        border-right:none;
        line-height:1;
    }

    .cart-item-total{
        font-size:clamp(0.72rem, 2.4vw, 0.84rem);
    }

    .cart-remove-btn{
        font-size:clamp(0.64rem, 2.2vw, 0.72rem);
    }

    .cart-summary{
        width:100%;
        padding:14px;
    }

    .checkout-btn{
        width:100%;
        text-align:center;
    }
    .back-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-top:4px;
    margin-bottom: 6px;
    padding: 10px 20px;
    background: white;
    color: #670a6e;
    text-decoration: none;
    font-size: 15px;
    font-weight: 600;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    transition: all 0.3s ease;
    
}
.back-btn:hover {
    background: #670a6e;
    color: white;
    transform: translateX(-5px);
    box-shadow: 0 4px 16px rgba(103, 10, 110, 0.25);
    }
    
}

@media (max-width:1200px){
    .cart-item-price{
        display:none;
    }
}

@media (max-width:600px){
    .cart-layout{
        width:90% !important;
        margin:0 auto !important;
        align-items:stretch !important;
    }

    .cart-items-column,
    .cart-summary-column{
        width:100% !important;
        max-width:100% !important;
        min-width:0 !important;
        align-self:stretch !important;
    }

    .cart-item-card,
    .cart-summary{
        width:100% !important;
        max-width:100% !important;
        box-sizing:border-box !important;
        margin-left:0 !important;
        margin-right:0 !important;
    }

    .cart-items-column{
        gap:12px !important;
    }

    .cart-item-card{
        margin-bottom:0 !important;
    }

    .cart-summary-column{
        margin-top:0 !important;
    }

    .cart-summary{
        padding:14px 12px !important;
    }
}

</style>
