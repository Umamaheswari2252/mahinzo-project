<?php
/* =========================================================
   MAHINZO â€” DATABASE CONNECTION (PDO)
   ========================================================= */
/* LOAD CONFIG (Auto-detects localhost vs production) */
require_once __DIR__ . '/config.php';
/* SET TIMEZONE */
date_default_timezone_set('Asia/Kolkata');

/* DB CONFIGURATION - Auto-detects environment */
if (is_production()) {
    /* ========== PRODUCTION DATABASE (HOSTINGER/NAMECHEAP) ========== */
    $host    = 'localhost';
    $db      = 'u649085475_mahin';
    $user    = 'u649085475_itmalar2026';
    $pass    = 'MalarGroups@2026';
    $charset = 'utf8mb4';
    $port    = '';
    
} else {
    /* ========== LOCALHOST DATABASE (XAMPP) ========== */
    $host    = '127.0.0.1';
    $db      = 'mahinzo';
    $user    = 'root';
    $pass    = '';        
    $charset = 'utf8mb4';
    $port    = '3306';    
}

/* DSN */
$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";

/* PDO OPTIONS */
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

/* CREATE CONNECTION */
try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    // Set MySQL timezone to match PHP
    $pdo->exec("SET time_zone = '+05:30'");
    $pdo->exec("SET NAMES utf8mb4");
    $pdo->exec("SET CHARACTER SET utf8mb4");
} catch (PDOException $e) {
    // Log error in production, show in development
    if (is_production()) {
        error_log("Database Connection Failed: " . $e->getMessage());
        die("Database connection failed. Please contact support.");
    } else {
        die("Database Connection Failed: " . $e->getMessage());
    }
}

/* =========================================================
   GLOBAL HELPER FUNCTIONS
   ========================================================= */

/**
 * Add notification for user/admin/staff
 */
function add_notification($pdo, $user_type, $user_id, $message)
{
    $stmt = $pdo->prepare("
        INSERT INTO notifications
        (user_type, user_id, message, created_at, is_read)
        VALUES (?, ?, ?, NOW(), 0)
    ");

    $stmt->execute([$user_type, $user_id, $message]);
}

// WhatsApp notification helper (Twilio API)
function send_whatsapp($to_number, $message) {
    // Twilio credentials (replace with your real credentials)
    $account_sid = 'YOUR_TWILIO_ACCOUNT_SID';
    $auth_token = 'YOUR_TWILIO_AUTH_TOKEN';
    $from_number = 'whatsapp:+14155238886'; // Twilio sandbox or your WhatsApp number

    $url = "https://api.twilio.com/2010-04-01/Accounts/$account_sid/Messages.json";
    $data = [
        'From' => $from_number,
        'To' => 'whatsapp:' . $to_number,
        'Body' => $message
    ];
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, "$account_sid:$auth_token");
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
}

// Mahin Retails WhatsApp number (official sender)
$WHATSAPP_SENDER = 'whatsapp:+919962820101';

// Send WhatsApp notification to staff (by phone number)
function notify_staff_whatsapp($to_number, $message) {
    global $WHATSAPP_SENDER;
    // Twilio credentials (replace with your real credentials)
    $account_sid = 'YOUR_TWILIO_ACCOUNT_SID';
    $auth_token = 'YOUR_TWILIO_AUTH_TOKEN';
    $from_number = $WHATSAPP_SENDER;
    $url = "https://api.twilio.com/2010-04-01/Accounts/$account_sid/Messages.json";
    $data = [
        'From' => $from_number,
        'To' => 'whatsapp:' . $to_number,
        'Body' => $message
    ];
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, "$account_sid:$auth_token");
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
}

// Email notification helper (simple PHP mail)
function send_email($to_email, $subject, $body) {
    $headers = "From: noreply@mahinzo.com\r\nContent-Type: text/plain; charset=UTF-8";
    return mail($to_email, $subject, $body, $headers);
}

// SMS notification helper (Twilio)
function send_sms($to_number, $message) {
    $account_sid = 'YOUR_TWILIO_ACCOUNT_SID';
    $auth_token = 'YOUR_TWILIO_AUTH_TOKEN';
    $from_number = 'YOUR_TWILIO_SMS_NUMBER';
    $url = "https://api.twilio.com/2010-04-01/Accounts/$account_sid/Messages.json";
    $data = [
        'From' => $from_number,
        'To' => $to_number,
        'Body' => $message
    ];
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, "$account_sid:$auth_token");
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
}

// Usage example (call this when assigning a delivery):
// notify_staff_whatsapp('919876543210', 'A new order has been assigned to you!');
// Usage:
// send_email($customer_email, 'Order Update', 'Your order status has changed.');
// send_sms('+919876543210', 'Your order status has changed.');

/**
 * Generate professional order number
 * Format: MHNZ-YYMMDD-00001
 * Example: MHNZ-260310-00123
 * 
 * @param int $order_id Order ID from database
 * @param string|null $created_at Order creation timestamp (optional, uses current date if null)
 * @return string Professional order number
 */
function generate_order_number($order_id, $created_at = null) {
    // Use order creation date if provided, otherwise use current date
    $date = $created_at ? date('ymd', strtotime($created_at)) : date('ymd');
    
    // Format: MHNZ-YYMMDD-00001
    return 'MHNZ-' . $date . '-' . str_pad($order_id, 5, '0', STR_PAD_LEFT);
}

function mhnz_resolve_order_number($order_id, $created_at = null, $stored_order_number = null) {
    $generated = generate_order_number($order_id, $created_at);
    $stored = strtoupper(trim((string) $stored_order_number));

    if ($stored === '') {
        return $generated;
    }

    if (preg_match('/^MHNZ-\d{6}-\d{5,}$/', $stored)) {
        return $stored;
    }

    return $generated;
}

function mhnz_sync_order_number(PDO $pdo, $order_id, $created_at = null) {
    $resolved = mhnz_resolve_order_number($order_id, $created_at, null);

    $stmt = $pdo->prepare('UPDATE orders SET order_number = ? WHERE id = ?');
    $stmt->execute([$resolved, $order_id]);

    return $resolved;
}