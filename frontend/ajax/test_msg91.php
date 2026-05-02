<?php
/**
 * Debug MSG91 OTP Send
 * This file shows detailed MSG91 response for testing
 */

require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../includes/sms_config.php';

header('Content-Type: application/json');

$mobile = '9384412743'; // Your mobile number
$otp = '123456'; // Test OTP

echo json_encode([
    'test_config' => [
        'SMS_PROVIDER' => SMS_PROVIDER,
        'MSG91_AUTH_KEY' => substr(MSG91_AUTH_KEY, 0, 10) . '...',
        'MSG91_SENDER_ID' => MSG91_SENDER_ID,
        'MSG91_TEMPLATE_LOGIN_OTP' => MSG91_TEMPLATE_LOGIN_OTP,
        'mobile' => $mobile,
        'otp' => $otp
    ]
], JSON_PRETTY_PRINT);

echo "\n\n";
echo "=== Sending OTP via MSG91 ===\n\n";

$result = send_otp_sms($mobile, $otp, 'Customer');

echo json_encode($result, JSON_PRETTY_PRINT);