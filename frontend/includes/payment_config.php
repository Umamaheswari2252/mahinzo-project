<?php
/**
 * Razorpay Payment Gateway Configuration
 * 
 * To get your keys:
 * 1. Sign up at https://razorpay.com/
 * 2. Go to Settings > API Keys
 * 3. Copy Key ID and Key Secret
 */

// Test Mode (for development - use test keys)
define('RAZORPAY_KEY_ID', 'rzp_test_SVq7LfYNMnu6vz');        // Razorpay Test Key ID
define('RAZORPAY_KEY_SECRET', 'KRqHORo3nwZoGyiMCMA7oAd8');          // Razorpay Test Secret

// Live Mode (for production - uncomment and use live keys when going live)
// define('RAZORPAY_KEY_ID', 'rzp_live_YOUR_LIVE_KEY_ID_HERE');
// define('RAZORPAY_KEY_SECRET', 'YOUR_LIVE_SECRET_KEY_HERE');

// Payment Settings
define('RAZORPAY_CURRENCY', 'INR');
define('RAZORPAY_RECEIPT_PREFIX', 'MAHINZO_');
define('RAZORPAY_WEBHOOK_SECRET', ''); // Set in production dashboard + here

// Merchant Details (shown on payment page)
define('RAZORPAY_MERCHANT_NAME', 'Mahinzo');
define('RAZORPAY_MERCHANT_LOGO', 'https://yourdomain.com/logo.png'); // Optional: Your logo URL

// Payment Options
define('ENABLE_COD', true);  // Enable Cash on Delivery option
define('ENABLE_ONLINE', true); // Enable Online Payment option

/**
 * Initialize Razorpay API
 */
function getRazorpayInstance() {
    require_once __DIR__ . '/../../vendor/autoload.php'; // If using Composer
    
    // Note: You need to install Razorpay PHP SDK first
    // Run: composer require razorpay/razorpay
    
    try {
        $api = new Razorpay\Api\Api(RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET);
        return $api;
    } catch (Exception $e) {
        error_log('Razorpay initialization failed: ' . $e->getMessage());
        return null;
    }
}

/**
 * Create Razorpay Order
 */
function createRazorpayOrder($amount, $orderId) {
    $api = getRazorpayInstance();
    if (!$api) return null;
    
    try {
        $orderData = [
            'receipt'         => RAZORPAY_RECEIPT_PREFIX . $orderId,
            'amount'          => $amount * 100, // Amount in paise (₹1 = 100 paise)
            'currency'        => RAZORPAY_CURRENCY,
            'payment_capture' => 1 // Auto capture payment
        ];
        
        $razorpayOrder = $api->order->create($orderData);
        return $razorpayOrder;
    } catch (Exception $e) {
        error_log('Razorpay order creation failed: ' . $e->getMessage());
        return null;
    }
}

/**
 * Verify Razorpay Payment Signature
 */
function verifyRazorpaySignature($razorpayOrderId, $razorpayPaymentId, $razorpaySignature) {
    $api = getRazorpayInstance();
    if (!$api) return false;
    
    try {
        $attributes = [
            'razorpay_order_id'   => $razorpayOrderId,
            'razorpay_payment_id' => $razorpayPaymentId,
            'razorpay_signature'  => $razorpaySignature
        ];
        
        $api->utility->verifyPaymentSignature($attributes);
        return true;
    } catch (Exception $e) {
        error_log('Razorpay signature verification failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Verify Razorpay Webhook Signature
 */
function verifyRazorpayWebhookSignature(string $payload, string $signature): bool {
    $secret = (string) (RAZORPAY_WEBHOOK_SECRET ?? '');
    if ($secret === '') {
        // For local development only; production must configure webhook secret.
        return function_exists('is_localhost') ? is_localhost() : false;
    }

    if ($signature === '') {
        return false;
    }

    $expected = hash_hmac('sha256', $payload, $secret);
    return hash_equals($expected, $signature);
}