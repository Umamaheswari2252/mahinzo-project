<?php
/**
 * Send OTP to Mobile Number
 * This file handles OTP generation and sending
 */

session_start();
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../includes/sms_config.php';

header('Content-Type: application/json');

$otp_expiry_minutes = 2;
$otp_expiry_seconds = $otp_expiry_minutes * 60;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$mobile = trim($_POST['mobile'] ?? '');

// Validate mobile number
if (empty($mobile)) {
    echo json_encode(['success' => false, 'message' => 'Mobile number is required']);
    exit;
}

if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
    echo json_encode(['success' => false, 'message' => 'Invalid mobile number format']);
    exit;
}

// Check if mobile exists in database
try {
    $stmt = $pdo->prepare("SELECT id, name, email FROM users WHERE phone = ?");
    $stmt->execute([$mobile]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Allow OTP for both new and existing users
    $is_new_user = !$user;
    
    // Generate 6-digit OTP
    $otp = sprintf("%06d", mt_rand(0, 999999));
    
    // Delete any existing OTPs for this mobile number
    $stmt = $pdo->prepare("DELETE FROM user_otps WHERE mobile = ?");
    $stmt->execute([$mobile]);
    
    // Insert new OTP (expires_at calculated by MySQL to ensure timezone consistency)
    $stmt = $pdo->prepare("
        INSERT INTO user_otps (mobile, otp, expires_at, created_at) 
        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL {$otp_expiry_minutes} MINUTE), NOW())
    ");
    $stmt->execute([$mobile, $otp]);
    
    // Store mobile in session for verification
    $_SESSION['otp_mobile'] = $mobile;
    $_SESSION['otp_sent_time'] = time();
    $_SESSION['is_new_user'] = $is_new_user;
    
    // Send OTP via SMS
    $customer_name = $user ? $user['name'] : 'Customer';
    $sms_result = send_otp_sms($mobile, $otp, $customer_name);
    
    if ($sms_result['success']) {
        $response = [
            'success' => true, 
            'message' => 'OTP sent successfully to your mobile number',
            'expires_in' => $otp_expiry_seconds
        ];
        
        // If testing mode, include OTP in response
        if (isset($sms_result['otp_display'])) {
            $response['otp'] = $sms_result['otp_display'];
            $response['message'] = 'Testing Mode - OTP: ' . $sms_result['otp_display'];
        }
        
        echo json_encode($response);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to send OTP: ' . $sms_result['message']
        ]);
    }
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
