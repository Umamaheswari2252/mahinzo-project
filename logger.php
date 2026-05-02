<?php
/**
 * LOGGER HELPER - Simple Debug Style Logging (Like barcode_debug.log)
 */

/**
 * Log OTP Events - Simple Format
 */
function logOTP($phone, $otp, $status, $message = '') {
    $logFile = __DIR__ . '/otp_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "$timestamp | phone: $phone | otp: $otp | status: $status";
    if ($message) {
        $logEntry .= " | message: $message";
    }
    $logEntry .= "\n";
    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
}

/**
 * Log Payment Transactions - Simple Format
 */
function logTransaction($orderId, $amount, $method, $status, $txnId = '') {
    $logFile = __DIR__ . '/transaction_debug.log';
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "$timestamp | order: $orderId | amount: $amount | method: $method | status: $status";
    if ($txnId) {
        $logEntry .= " | txn_id: $txnId";
    }
    $logEntry .= "\n";
    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
}
?>
