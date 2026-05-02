<?php
/**
 * SMS Configuration
 * Choose your SMS provider and add credentials here
 */

// SMS Provider Selection
// Options: 'testing', 'msg91', 'fast2sms', 'twilio', 'textlocal'
define('SMS_PROVIDER', 'msg91'); // MSG91 with DLT Registration - Vodafone

// MSG91 Configuration (Most popular in India)
// DLT Registration: Vodafone Idea | Header: MAHIN | Brand: MAHINZO
define('MSG91_AUTH_KEY', '502100A8mX3hB4p569c3c212P1');
define('MSG91_SENDER_ID', 'MAHIN'); // DLT Approved Header
define('MSG91_ROUTE', '4'); // 4 = Transactional
define('MSG91_DLT_ENTITY_ID', '1105177381748372277'); // DLT Entity ID from Vodafone

// DLT Approved Template IDs
define('MSG91_TEMPLATE_LOGIN_OTP', '1107177400732818716'); // Mahinzo_Login_OTP
define('MSG91_TEMPLATE_ORDER_CONFIRMATION', '1107177408744569808'); // Mahinzo_Order_Confirmation_Service
define('MSG91_TEMPLATE_ORDER_ALERT_ADMIN', '1107177408761977923'); // Mahinzo_Order_Alert_Admin_Service
define('MSG91_TEMPLATE_ORDER_CANCEL_REFUND', '1107177408785317942'); // Mahinzo_Order_Cancel_Refund_Service
define('MSG91_TEMPLATE_ORDER_DELIVERED', '1107177408799693538'); // Mahinzo_Order_Delivered_Service
define('MSG91_TEMPLATE_DELIVERY_ASSIGNED', '1107177408846350352'); // Mahinzo_Delivery_Assigned_Service
define('MSG91_TEMPLATE_DELIVERY_FAILED', '1107177408863939731'); // Mahinzo_Delivery_Failed_Service
define('MSG91_TEMPLATE_DELIVERY_OTP', '1107177588624796468'); // Mahinzo_Delivery_OTP

// Fast2SMS Configuration (Free option available)
define('FAST2SMS_API_KEY', 'YOUR_FAST2SMS_API_KEY_HERE');

// Twilio Configuration (International)
define('TWILIO_SID', 'YOUR_TWILIO_SID');
define('TWILIO_TOKEN', 'YOUR_TWILIO_TOKEN');
define('TWILIO_NUMBER', '+1234567890');

// TextLocal Configuration (India)
define('TEXTLOCAL_API_KEY', 'YOUR_TEXTLOCAL_API_KEY');
define('TEXTLOCAL_SENDER', 'MHINZO');

/**
 * Write SMS debug logs to a project file to avoid server log configuration issues.
 */
function mhnz_sms_debug_log($tag, array $context = []) {
    $logDir = dirname(__DIR__) . '/logs';
    $logFile = $logDir . '/sms_debug.log';

    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }

    $line = date('Y-m-d H:i:s') . ' | ' . $tag;
    if (!empty($context)) {
        $encoded = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $line .= ' | ' . ($encoded !== false ? $encoded : 'json_encode_failed');
    }

    @file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND);
}

/**
 * Normalize Indian mobile numbers to 10 digits.
 * Accepts: 9876543210, +91XXXXXXXXXX, 91XXXXXXXXXX.
 */
function mhnz_normalize_indian_mobile($mobile) {
    $digits = preg_replace('/[^0-9]/', '', (string) $mobile);

    if (strlen($digits) === 12 && strpos($digits, '91') === 0) {
        $digits = substr($digits, 2);
    }

    if (strlen($digits) > 10) {
        $digits = substr($digits, -10);
    }

    if (strlen($digits) !== 10) {
        return [
            'success' => false,
            'mobile' => '',
            'message' => 'Invalid mobile number format'
        ];
    }

    return [
        'success' => true,
        'mobile' => $digits,
        'message' => 'ok'
    ];
}

function mhnz_format_sms_rupees($amount) {
    $numericAmount = is_numeric($amount) ? (float) $amount : 0;
    $formatted = number_format($numericAmount, 2, '.', '');
    $trimmed = rtrim(rtrim($formatted, '0'), '.');

    return $trimmed === '' ? '0' : $trimmed;
}

function mhnz_send_msg91_dlt_sms($mobile, $message, $templateId, $tag, array $extraContext = []) {
    $normalized = mhnz_normalize_indian_mobile($mobile);
    if (empty($normalized['success'])) {
        return [
            'success' => false,
            'message' => 'Invalid mobile number format',
            'provider' => 'msg91'
        ];
    }

    $url = "https://api.msg91.com/api/v2/sendsms";
    $params = [
        'sender' => MSG91_SENDER_ID,
        'route' => MSG91_ROUTE,
        'country' => '91',
        'sms' => [
            [
                'message' => $message,
                'to' => [$normalized['mobile']]
            ]
        ],
        'DLT_TE_ID' => $templateId
    ];

    mhnz_sms_debug_log($tag . '_request', array_merge([
        'mobile' => $normalized['mobile'],
        'template_id' => $templateId,
        'payload' => $params
    ], $extraContext));

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'authkey: ' . MSG91_AUTH_KEY
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    mhnz_sms_debug_log($tag . '_response', array_merge([
        'http_code' => $http_code,
        'curl_error' => $curl_error,
        'raw_response' => $response
    ], $extraContext));

    if ($curl_error) {
        return [
            'success' => false,
            'message' => 'Connection error: ' . $curl_error,
            'provider' => 'msg91'
        ];
    }

    $response_data = json_decode($response, true);

    if ($http_code == 200 && isset($response_data['type']) && $response_data['type'] === 'success') {
        return [
            'success' => true,
            'message' => 'SMS sent successfully',
            'provider' => 'msg91',
            'response' => $response_data
        ];
    }

    return [
        'success' => false,
        'message' => 'Failed to send SMS: ' . ($response_data['message'] ?? 'Unknown error'),
        'provider' => 'msg91',
        'http_code' => $http_code,
        'response' => $response_data
    ];
}

/**
 * Send SMS Function
 * This function handles sending SMS based on selected provider
 */
function send_otp_sms($mobile, $otp, $name = '') {
    $message = "Dear $name, Your Mahinzo OTP is: $otp. Valid for 2 minutes. Do not share with anyone. - MAHINZO";
    
    switch (SMS_PROVIDER) {
        case 'testing':
            // Testing mode - No SMS sent, just return success
            return [
                'success' => true,
                'message' => 'Testing mode - OTP: ' . $otp,
                'provider' => 'testing',
                'otp_display' => $otp // Show OTP in response for testing
            ];
            
        case 'msg91':
            return send_sms_msg91($mobile, $otp, $message);
            
        case 'fast2sms':
            return send_sms_fast2sms($mobile, $otp);
            
        case 'twilio':
            return send_sms_twilio($mobile, $message);
            
        case 'textlocal':
            return send_sms_textlocal($mobile, $message);
            
        default:
            return [
                'success' => false,
                'message' => 'Invalid SMS provider configured',
                'provider' => SMS_PROVIDER
            ];
    }
}

/**
 * MSG91 SMS Gateway (Recommended for India)
 * Using Transactional SMS API with DLT Template Support
 */
function send_sms_msg91($mobile, $otp, $message) {
    try {
        // Template Message: "Dear Customer, your Mahinzo login OTP is {#var#}. It is valid for {#var#} minutes..."
        // Build message matching the DLT template exactly
        $sms_message = "Dear Customer, your Mahinzo login OTP is " . $otp . ". It is valid for 2 minutes. Do not share this OTP with anyone. Team Mahinzo -MAHINZO";

        return mhnz_send_msg91_dlt_sms($mobile, $sms_message, MSG91_TEMPLATE_LOGIN_OTP, 'login_otp', [
            'otp' => $otp
        ]);
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'SMS Error: ' . $e->getMessage(),
            'provider' => 'msg91'
        ];
    }
}

/**
 * Fast2SMS Gateway (Free tier available)
 * Sign up: https://www.fast2sms.com/
 */
function send_sms_fast2sms($mobile, $otp) {
    try {
        $url = "https://www.fast2sms.com/dev/bulkV2";
        
        $data = [
            'authorization' => FAST2SMS_API_KEY,
            'route' => 'otp',
            'variables_values' => $otp,
            'flash' => '0',
            'numbers' => $mobile
        ];
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if (isset($result['return']) && $result['return']) {
            return [
                'success' => true,
                'message' => 'OTP sent successfully via Fast2SMS',
                'provider' => 'fast2sms'
            ];
        } else {
            return [
                'success' => false,
                'message' => 'Failed to send OTP via Fast2SMS',
                'provider' => 'fast2sms'
            ];
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Fast2SMS Error: ' . $e->getMessage(),
            'provider' => 'fast2sms'
        ];
    }
}

/**
 * Twilio SMS Gateway (International)
 * Sign up: https://www.twilio.com/
 * Note: Requires composer package: composer require twilio/sdk
 */
function send_sms_twilio($mobile, $message) {
    try {
        // Uncomment this if you have twilio SDK installed
        // require_once __DIR__ . '/../../vendor/autoload.php';
        // $client = new Twilio\Rest\Client(TWILIO_SID, TWILIO_TOKEN);
        // $msg = $client->messages->create('+91' . $mobile, [
        //     'from' => TWILIO_NUMBER,
        //     'body' => $message
        // ]);
        
        return [
            'success' => false,
            'message' => 'Twilio SDK not installed. Run: composer require twilio/sdk',
            'provider' => 'twilio'
        ];
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Twilio Error: ' . $e->getMessage(),
            'provider' => 'twilio'
        ];
    }
}

/**
 * TextLocal SMS Gateway (India)
 * Sign up: https://www.textlocal.in/
 */
function send_sms_textlocal($mobile, $message) {
    try {
        $url = "https://api.textlocal.in/send/";
        
        $data = [
            'apikey' => TEXTLOCAL_API_KEY,
            'numbers' => $mobile,
            'sender' => TEXTLOCAL_SENDER,
            'message' => urlencode($message)
        ];
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if (isset($result['status']) && $result['status'] == 'success') {
            return [
                'success' => true,
                'message' => 'OTP sent successfully via TextLocal',
                'provider' => 'textlocal'
            ];
        } else {
            return [
                'success' => false,
                'message' => 'Failed to send OTP via TextLocal',
                'provider' => 'textlocal'
            ];
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'TextLocal Error: ' . $e->getMessage(),
            'provider' => 'textlocal'
        ];
    }
}

/**
 * ========================================
 * Additional SMS Helper Functions for
 * Order & Delivery Notifications
 * ========================================
 */

/**
 * Send Order Confirmation SMS
 * Uses: Mahinzo_Order_Confirmation_Service template via Transactional API
 */
function send_order_confirmation_sms($mobile, $order_id, $customer_name, $total_amount = null) {
    if (SMS_PROVIDER !== 'msg91') {
        return ['success' => false, 'message' => 'Only MSG91 provider supported for order SMS'];
    }
    
    try {
        $formattedAmount = mhnz_format_sms_rupees($total_amount);
        $sms_message = "Dear $customer_name, your order $order_id has been placed successfully on Mahinzo. Total order amount is Rs $formattedAmount. Thank you for shopping with Mahinzo. - Team Mahinzo -MAHINZO";

        return mhnz_send_msg91_dlt_sms($mobile, $sms_message, MSG91_TEMPLATE_ORDER_CONFIRMATION, 'order_confirmation', [
            'order_id' => $order_id,
            'customer_name' => $customer_name,
            'total_amount' => $formattedAmount
        ]);
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'SMS Error: ' . $e->getMessage(),
            'provider' => 'msg91'
        ];
    }
}

/**
 * Send Order Delivered SMS
 * Uses: Mahinzo_Order_Delivered_Service template via Transactional API
 */
function send_order_delivered_sms($mobile, $order_id, $customer_name) {
    if (SMS_PROVIDER !== 'msg91') {
        return ['success' => false, 'message' => 'Only MSG91 provider supported'];
    }
    
    try {

        $sms_message = "Dear $customer_name, your order $order_id has been delivered successfully. Thank you for shopping with Mahinzo. We look forward to serving you again. - Team Mahinzo -MAHINZO";

        return mhnz_send_msg91_dlt_sms($mobile, $sms_message, MSG91_TEMPLATE_ORDER_DELIVERED, 'order_delivered', [
            'order_id' => $order_id,
            'customer_name' => $customer_name
        ]);
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'SMS Error: ' . $e->getMessage()];
    }
}

/**
 * Send Delivery Assigned SMS
 * Uses: Mahinzo_Delivery_Assigned_Service template via Transactional API
 */
function send_delivery_assigned_sms($mobile, $order_id, $customer_name, $delivery_person) {
    if (SMS_PROVIDER !== 'msg91') {
        return ['success' => false, 'message' => 'Only MSG91 provider supported'];
    }
    
    try {

        $sms_message = "New order assigned. Order ID $order_id. Please check your dashboard for address and customer details and update the status after delivery. - Team Mahinzo -MAHINZO";

        return mhnz_send_msg91_dlt_sms($mobile, $sms_message, MSG91_TEMPLATE_DELIVERY_ASSIGNED, 'delivery_assigned', [
            'order_id' => $order_id,
            'customer_name' => $customer_name,
            'delivery_person' => $delivery_person
        ]);
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'SMS Error: ' . $e->getMessage()];
    }
}

/**
 * Send Delivery Failed SMS
 * Uses: Mahinzo_Delivery_Failed_Service template via Transactional API
 */
function send_delivery_failed_sms($mobile, $order_id, $customer_name, $reason) {
    if (SMS_PROVIDER !== 'msg91') {
        return ['success' => false, 'message' => 'Only MSG91 provider supported'];
    }
    
    try {

        $sms_message = "Dear $customer_name, our delivery partner attempted to deliver your order $order_id but was unable to reach you. Please contact the Mahinzo support team for further assistance. - Team Mahinzo -MAHINZO";

        return mhnz_send_msg91_dlt_sms($mobile, $sms_message, MSG91_TEMPLATE_DELIVERY_FAILED, 'delivery_failed', [
            'order_id' => $order_id,
            'customer_name' => $customer_name,
            'reason' => $reason
        ]);
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'SMS Error: ' . $e->getMessage()];
    }
}

/**
 * Send Order Cancellation/Refund SMS
 * Uses: Mahinzo_Order_Cancel_Refund_Service template via Transactional API
 */
function send_order_cancel_sms($mobile, $order_id, $customer_name, $refund_amount) {
    if (SMS_PROVIDER !== 'msg91') {
        return ['success' => false, 'message' => 'Only MSG91 provider supported'];
    }
    
    try {

        $formattedAmount = mhnz_format_sms_rupees($refund_amount);
        $sms_message = "Dear $customer_name, your order $order_id on Mahinzo has been cancelled. If the payment has been completed, a refund of Rs $formattedAmount will be processed within 1 to 24 hours. For any assistance, please contact the Mahinzo support team. - Team Mahinzo -MAHINZO";

        return mhnz_send_msg91_dlt_sms($mobile, $sms_message, MSG91_TEMPLATE_ORDER_CANCEL_REFUND, 'order_cancel', [
            'order_id' => $order_id,
            'customer_name' => $customer_name,
            'refund_amount' => $formattedAmount
        ]);
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'SMS Error: ' . $e->getMessage()];
    }
}

/**
 * Send cancellation SMS with phase-based message (instant vs delayed)
 */
function send_order_cancel_status_sms($mobile, $order_id, $customer_name, $refund_amount, $refund_speed = 'delayed') {
    return send_order_cancel_sms($mobile, $order_id, $customer_name, $refund_amount);
}

/**
 * Send refund completion SMS (triggered from webhook)
 */
function send_order_refund_completed_sms($mobile, $order_id, $customer_name, $refund_amount) {
    return send_order_cancel_sms($mobile, $order_id, $customer_name, $refund_amount);
}

/**
 * Send Admin Alert SMS
 * Uses: Mahinzo_Order_Alert_Admin_Service template via Transactional API
 */
function send_admin_alert_sms($mobile, $customer_name, $order_id = '', $order_amount = null) {
    if (SMS_PROVIDER !== 'msg91') {
        return ['success' => false, 'message' => 'Only MSG91 provider supported'];
    }
    
    try {

        $formattedAmount = mhnz_format_sms_rupees($order_amount);
        $sms_message = "New order received on Mahinzo. Order ID $order_id placed by $customer_name. Order amount is Rs $formattedAmount. Please check your dashboard for order details. - Team Mahinzo -MAHINZO";

        return mhnz_send_msg91_dlt_sms($mobile, $sms_message, MSG91_TEMPLATE_ORDER_ALERT_ADMIN, 'admin_alert', [
            'order_id' => $order_id,
            'customer_name' => $customer_name,
            'order_amount' => $formattedAmount
        ]);
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'SMS Error: ' . $e->getMessage()];
    }
}

function send_delivery_otp_sms($mobile, $otp) {
    if (SMS_PROVIDER !== 'msg91') {
        return ['success' => false, 'message' => 'Only MSG91 provider supported'];
    }

    try {
        $sms_message = "Mahinzo: Your delivery OTP is $otp. Share this OTP with the delivery partner to receive your order. Do not share with anyone else. -MAHINZO";

        return mhnz_send_msg91_dlt_sms($mobile, $sms_message, MSG91_TEMPLATE_DELIVERY_OTP, 'delivery_otp', [
            'otp' => $otp
        ]);
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'SMS Error: ' . $e->getMessage()];
    }
}
