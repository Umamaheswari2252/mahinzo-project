<?php
require_once __DIR__ . '/includes/config.php';

// Check if we have pending order data in session (new flow for ONLINE payment)
$order_id = null;
$order = null;
$isPrebookingPayment = false;

if (!empty($_SESSION['pending_prebooking_data'])) {
    // Prebooking payment flow
    $isPrebookingPayment = true;
    $order = $_SESSION['pending_prebooking_data'];
    $amount = (float) $order['amount'];
    $deliveryFee = (float) ($order['delivery_fee'] ?? 0);
    $subtotal = (float) ($order['subtotal'] ?? $amount);
    if ($subtotal <= 0) {
        $subtotal = max(0, $amount - $deliveryFee);
    }
    $customerName = $order['customer_name'];
    $customerPhone = $order['customer_phone'];
    $customerEmail = trim((string) ($order['customer_email'] ?? ($_SESSION['user_email'] ?? '')));
    
    $tempOrderRef = 'PREBOOK_' . $order['prebooking_id'] . '_' . time();
    
} elseif (!empty($_SESSION['pending_order_data'])) {
    // New flow: Order not created yet, read from session
    $order = $_SESSION['pending_order_data'];
    $amount = (float) $order['total_amount'];
    $deliveryFee = (float) ($order['delivery_charges'] ?? 0);
    $subtotal = (float) ($order['subtotal'] ?? 0);
    if ($subtotal <= 0) {
        $subtotal = max(0, $amount - $deliveryFee);
    }
    $customerName = $order['customer_name'];
    $customerPhone = $order['customer_phone'];
    $customerEmail = trim((string) ($order['customer_email'] ?? ($_SESSION['user_email'] ?? '')));
    
    // Use session timestamp as temporary order ID for Razorpay
    $tempOrderRef = 'TEMP_' . time() . '_' . rand(1000, 9999);
    
} else {
    // Old flow: Order exists in database (for backward compatibility or COD orders)
    $order_id = $_GET['order_id'] ?? 0;
    
    if (!$order_id || empty($_SESSION['pending_order_id']) || $_SESSION['pending_order_id'] != $order_id) {
        header('Location: index.php');
        exit;
    }

    // Get order details from database
    try {
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
        $stmt->execute([$order_id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$order) {
            header('Location: index.php');
            exit;
        }
        
        $amount = (float) $order['total_amount'];
        $deliveryFee = (float) ($order['delivery_charges'] ?? 0);
        $subtotal = (float) ($order['subtotal'] ?? 0);
        if ($subtotal <= 0) {
            $subtotal = max(0, $amount - $deliveryFee);
        }
        $customerName = $order['customer_name'];
        $customerPhone = $order['customer_phone'];
        $customerEmail = trim((string) ($order['customer_email'] ?? ($_SESSION['user_email'] ?? '')));
        
    } catch (Exception $e) {
        die('Error loading order');
    }
    
    $tempOrderRef = $order_id;
}

// Create Razorpay Order
require_once __DIR__ . '/includes/payment_config.php';
$razorpayOrder = createRazorpayOrder($amount, $tempOrderRef);

if (!$razorpayOrder) {
    die('Error: Could not create Razorpay order. Please check your API keys.');
}

$razorpayOrderId = $razorpayOrder['id'];

// Store razorpay_order_id in session for verification
$_SESSION['razorpay_order_id'] = $razorpayOrderId;

$paymentVerifyUrl = base_url('payment_verify.php');

require_once __DIR__ . '/includes/header.php';
?>

<style>
.payment-container {
    max-width: 600px;
    margin: 100px auto 80px;
    padding: 30px;
    background: white;
    border-radius: 16px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    text-align: center;
}

.payment-header {
    margin-bottom: 30px;
}

.payment-header h2 {
    font-size: 28px;
    color: #670a6e;
    margin-bottom: 10px;
}

.payment-header p {
    color: #666;
    font-size: 15px;
}

.payment-amount {
    background: linear-gradient(135deg, #670a6e 0%, #F7941D 100%);
    color: white;
    padding: 30px;
    border-radius: 12px;
    margin: 30px 0;
}

.payment-amount p {
    margin: 0 0 10px 0;
    font-size: 14px;
    opacity: 0.9;
}

.payment-amount h1 {
    margin: 0;
    font-size: 48px;
    font-weight: 700;
}

.payment-details {
    text-align: left;
    background: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    margin: 20px 0;
}

.payment-detail-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #dee2e6;
}

.payment-detail-row:last-child {
    border-bottom: none;
    font-weight: 600;
}

.payment-btn {
    width: 100%;
    padding: 18px;
    background: linear-gradient(135deg, #670a6e 0%, #F7941D 100%);
    color: white;
    border: none;
    border-radius: 12px;
    font-size: 18px;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.2s;
}

.payment-btn:hover {
    transform: translateY(-2px);
}

.payment-secure {
    margin-top: 20px;
    color: #666;
    font-size: 13px;
}

.payment-secure i {
    color: #28a745;
}
</style>

<div class="payment-container">
    <div class="payment-header">
        <h2>🔒 Secure Payment</h2>
        <p>Complete your payment to confirm your order</p>
    </div>
    
    <div class="payment-amount">
        <p>Total Amount</p>
        <h1>&#8377;<?= number_format($amount, 2) ?></h1>
    </div>
    
    <div class="payment-details">
        <div class="payment-detail-row">
            <span>Order ID</span>
            <strong><?= $order_id ? '#' . $order_id : 'Will be generated after payment' ?></strong>
        </div>
        <div class="payment-detail-row">
            <span>Customer</span>
            <strong><?= htmlspecialchars($customerName) ?></strong>
        </div>
        <div class="payment-detail-row">
            <span>Phone</span>
            <strong><?= htmlspecialchars($customerPhone) ?></strong>
        </div>
        <div class="payment-detail-row">
            <span>Items Total</span>
            <strong>&#8377;<?= number_format($subtotal, 2) ?></strong>
        </div>
        <div class="payment-detail-row">
            <span>Delivery Fee</span>
            <strong>&#8377;<?= number_format($deliveryFee, 2) ?></strong>
        </div>
        <div class="payment-detail-row">
            <span>Amount to Pay</span>
            <strong>&#8377;<?= number_format($amount, 2) ?></strong>
        </div>
    </div>
    
    <button id="razorpay-btn" class="payment-btn">
        Pay Now 
    </button>
    
    <div class="payment-secure">
        <i class="fa fa-lock"></i> Payments are 100% secure and encrypted
    </div>
    
    <div style="margin-top: 20px;">
        <a href="checkout.php" style="color: #666; font-size: 14px;">← Go Back to Checkout</a>
    </div>
</div>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
document.getElementById('razorpay-btn').onclick = function(e) {
    e.preventDefault();
    
    // Note: Replace 'rzp_test_YOUR_KEY_ID' with your actual Razorpay Key ID
    // from includes/payment_config.php
    
    var options = {
        "key": "<?= RAZORPAY_KEY_ID ?>", // Enter the Key ID generated from the Dashboard
        "amount": "<?= $amount * 100 ?>", // Amount in paise
        "currency": "INR",
        "name": "<?= RAZORPAY_MERCHANT_NAME ?>",
        "description": "<?= $order_id ? 'Order #' . $order_id : 'Mahinzo Order' ?>",
        "image": "<?= asset('images/logo.png') ?>",
        "order_id": "<?= $razorpayOrderId ?>", // Razorpay order ID from backend
        "callback_url": "<?= htmlspecialchars($paymentVerifyUrl, ENT_QUOTES) ?>",
        "prefill": {
            "name": "<?= htmlspecialchars($customerName) ?>",
            "contact": "<?= htmlspecialchars($customerPhone) ?>",
            "email": "<?= htmlspecialchars($customerEmail) ?>"
        },
        "method": {
            "card": true,          // Credit/Debit Cards - ENABLED for testing
            "upi": true,           // UPI (Google Pay, PhonePe, Paytm, BHIM, etc.)
            "netbanking": true,    // Net Banking
            "wallet": true,        // Wallets (Paytm, PhonePe, Freecharge, Mobikwik, etc.)
            "emi": false,          // EMI options - Disabled for test mode
            "cardless_emi": false, // Cardless EMI - Disabled for test mode
            "paylater": false      // Pay Later - Disabled for test mode
        },
        "config": {
            "display": {
                "blocks": {
                    "card": {
                        "name": "Pay using Card",
                        "instruments": [{
                            "method": "card"
                        }]
                    }
                },
                "sequence": ["block.card", "block.upi", "block.netbanking", "block.wallet"],
                "preferences": {
                    "show_default_blocks": true
                }
            }
        },
        "theme": {
            "color": "#670a6e"
        },
        "modal": {
            "ondismiss": function(){
                if (confirm('Payment cancelled. Do you want to go back to checkout?')) {
                    window.location.href = 'checkout.php';
                }
            }
        }
    };
    
    var rzp1 = new Razorpay(options);
    rzp1.on('payment.failed', function (response){
        alert('Payment failed: ' + response.error.description);
        window.location.href = 'payment_failed.php';
    });
    
    rzp1.open();
}

// Auto-open payment modal when page loads
window.addEventListener('load', function() {
    // Small delay to ensure page is fully loaded
    setTimeout(function() {
        document.getElementById('razorpay-btn').click();
    }, 500);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<style>
    @media (max-width: 600px){

    .payment-amount h1 {
    margin: 0;
    font-size: 32px;
    font-weight: 700;
}
.payment-amount {
    
    padding: 9px;
    
}
.payment-container {
    max-width: 600px;
    margin: 15px auto 80px;
}
.payment-btn {
    padding: 11px;
    font-size: 15px;
}
}
</style>
