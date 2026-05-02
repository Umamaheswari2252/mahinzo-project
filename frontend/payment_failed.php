<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/header.php';

$order_id = $_GET['order_id'] ?? 0;
?>

<style>
.payment-failed-container {
    max-width: 600px;
    margin: 150px auto 80px;
    padding: 40px;
    background: white;
    border-radius: 16px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    text-align: center;
}

.payment-failed-icon {
    font-size: 80px;
    margin-bottom: 20px;
}

.payment-failed-container h2 {
    font-size: 28px;
    color: #dc3545;
    margin-bottom: 15px;
}

.payment-failed-container p {
    color: #666;
    font-size: 16px;
    margin-bottom: 30px;
}

.payment-retry-btn {
    display: inline-block;
    padding: 15px 40px;
    background: linear-gradient(135deg, #670a6e 0%, #F7941D 100%);
    color: white;
    text-decoration: none;
    border-radius: 10px;
    font-weight: 600;
    margin: 10px;
}

.payment-home-btn {
    display: inline-block;
    padding: 15px 40px;
    background: #6c757d;
    color: white;
    text-decoration: none;
    border-radius: 10px;
    font-weight: 600;
    margin: 10px;
}
</style>

<div class="payment-failed-container">
    <div class="payment-failed-icon">❌</div>
    <h2>Payment Failed</h2>
    <p>Unfortunately, your payment could not be processed. Please try again or choose Cash on Delivery.</p>
    
    <div>
        <a href="checkout.php" class="payment-retry-btn">
            Try Again
        </a>
        <a href="index.php" class="payment-home-btn">
            Go to Home
        </a>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
