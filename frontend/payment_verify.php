<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/order_access.php';
require_once __DIR__ . '/includes/order_bill_email_helper.php';
require_once __DIR__ . '/includes/sms_config.php';

$request = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;

$razorpay_payment_id = trim((string) ($request['razorpay_payment_id'] ?? $_GET['razorpay_payment_id'] ?? $_POST['razorpay_payment_id'] ?? ''));
$razorpay_order_id = trim((string) ($request['razorpay_order_id'] ?? $_GET['razorpay_order_id'] ?? $_POST['razorpay_order_id'] ?? ''));
$razorpay_signature = trim((string) ($request['razorpay_signature'] ?? $_GET['razorpay_signature'] ?? $_POST['razorpay_signature'] ?? ''));

if (!$razorpay_payment_id || !$razorpay_order_id || !$razorpay_signature) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/includes/payment_config.php';
mhnz_ensure_order_item_inventory_columns($pdo);

// Verify Razorpay payment signature for security BEFORE creating order
if (!verifyRazorpaySignature($razorpay_order_id, $razorpay_payment_id, $razorpay_signature)) {
    header('Location: payment_failed.php?reason=invalid_signature');
    exit;
}

// Check if this is a new order (pending_order_data in session) or existing order
$order_id = null;
$isNewOrder = false;

if (!empty($_SESSION['pending_prebooking_data'])) {
    // PREBOOKING FLOW: Create order from prebooking
    $isNewOrder = true;
    $prebookingData = $_SESSION['pending_prebooking_data'];
    $prebooking_id = (int)$prebookingData['prebooking_id'];
    $userId = (int)$_SESSION['user_id'];
    
    try {
        // Get prebooking details
        $stmt = $pdo->prepare("SELECT * FROM prebookings WHERE id = ? AND customer_id = ? AND status = 'confirmed'");
        $stmt->execute([$prebooking_id, $userId]);
        $prebooking = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$prebooking) {
            header('Location: payment_failed.php?reason=prebooking_not_found');
            exit;
        }
        
        $pdo->beginTransaction();
        
        // Insert order
        $orderStmt = $pdo->prepare("
            INSERT INTO orders (
                user_id, shop_id, customer_name, customer_phone, customer_email,
                address, subtotal, tax_amount, delivery_charges, discount_amount,
                total_amount, payment_method, payment_status, order_status, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ONLINE', 'paid', 'confirmed', NOW())
        ");
        
        $orderStmt->execute([
            $userId,
            $prebooking['shop_id'],
            $prebookingData['customer_name'],
            $prebookingData['customer_phone'],
            $prebookingData['customer_email'] ?: null,
            $prebookingData['address'],
            $prebookingData['subtotal'] ?? $prebookingData['amount'],
            $prebookingData['handling_fee'] ?? 0,
            $prebookingData['delivery_fee'] ?? 0,
            0,
            $prebookingData['amount']
        ]);
        
        $order_id = $pdo->lastInsertId();
        mhnz_sync_order_number($pdo, (int) $order_id, date('Y-m-d H:i:s'));
        mhnz_grant_order_access((int) $order_id);
        
        // Insert order item
        $itemStmt = $pdo->prepare("
            INSERT INTO order_items (
                order_id, shop_id, shop_name, table_name,
                product_name, variant_name, price, qty, total_amount, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        $itemStmt->execute([
            $order_id,
            $prebooking['shop_id'],
            $prebooking['shop_name'] ?? '',
            'product_master',
            $prebooking['product_name'],
            number_format($prebooking['quantity'], 2) . ' kg',
            $prebooking['unit_price'],
            1,
            $prebookingData['subtotal'] ?? $prebookingData['amount']
        ]);
        
        // Update prebooking status
        $updateStmt = $pdo->prepare("UPDATE prebookings SET status = 'completed', updated_at = NOW() WHERE id = ?");
        $updateStmt->execute([$prebooking_id]);
        
        $pdo->commit();
        
        unset($_SESSION['pending_prebooking_data']);
        unset($_SESSION['checkout_prebooking_id']);
        unset($_SESSION['prebooking_display_cart']);
        unset($_SESSION['pending_order_amount']);
        
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Prebooking payment verification failed: " . $e->getMessage());
        header('Location: payment_failed.php?reason=order_creation_failed');
        exit;
    }
    
} elseif (!empty($_SESSION['pending_order_data'])) {
    // NEW FLOW: Create order now that payment is verified
    $isNewOrder = true;
    $orderData = $_SESSION['pending_order_data'];
    
    try {
        $pdo->beginTransaction();
        
        // Insert order
        $stmt = $pdo->prepare("
            INSERT INTO orders
                (user_id, customer_name, customer_phone, customer_email, address, subtotal, tax_amount, delivery_charges, discount_amount, total_amount, payment_method, payment_status, order_status, created_at)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'paid', 'confirmed', NOW())
        ");
        
        $stmt->execute([
            $orderData['user_id'],
            $orderData['customer_name'],
            $orderData['customer_phone'],
            $orderData['customer_email'],
            $orderData['address'],
            $orderData['subtotal'],
            $orderData['tax_amount'],
            $orderData['delivery_charges'],
            $orderData['discount_amount'],
            $orderData['total_amount'],
            $orderData['payment_method']
        ]);
        
        $order_id = $pdo->lastInsertId();
        mhnz_sync_order_number($pdo, (int) $order_id, date('Y-m-d H:i:s'));
        mhnz_grant_order_access((int) $order_id);
        
        // Insert order items
        $stmtItem = $pdo->prepare("
            INSERT INTO order_items
                (order_id, variant_id, shop_id, shop_name, table_name, product_name, variant_name, price, purchase_price, mrp, total_amount, qty)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        foreach ($orderData['order_items'] as $item) {
            $stmtItem->execute([
                $order_id,
                $item['variant_id'],
                $item['shop_id'],
                $item['shop_name'],
                $item['table_name'],
                $item['product_name'],
                $item['variant_name'],
                $item['price'],
                $item['purchase_price'],
                $item['mrp'],
                $item['total_amount'],
                $item['qty'],
            ]);
        }
        
        // Deduct inventory
        mhnz_deduct_order_inventory($pdo, (int) $order_id);
        
        $pdo->commit();
        
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errorMsg = 'Order creation failed in payment_verify: ' . $e->getMessage() . ' | File: ' . $e->getFile() . ' | Line: ' . $e->getLine() . ' | Trace: ' . $e->getTraceAsString();
        error_log($errorMsg);
        header('Location: payment_failed.php?reason=order_creation_failed&debug=' . urlencode(substr($e->getMessage(), 0, 100)));
        exit;
    }
    
} else {
    // OLD FLOW: Order already exists in database
    $order_id = (int) ($_GET['order_id'] ?? $_POST['order_id'] ?? 0);
    
    if (!$order_id) {
        header('Location: index.php');
        exit;
    }
}

try {
    $pdo->beginTransaction();

    // Get order details for transaction log
    $stmt = $pdo->prepare("SELECT total_amount, payment_method, customer_name, customer_phone, payment_status, user_id FROM orders WHERE id = ? FOR UPDATE");
    $stmt->execute([$order_id]);
    $orderData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$orderData) {
        throw new Exception('Order not found');
    }

    // For new orders, payment is already marked as paid
    // For old orders, we need to update status and deduct inventory
    $alreadyPaid = strtolower((string) ($orderData['payment_status'] ?? '')) === 'paid';
    
    if (!$alreadyPaid) {
        // OLD FLOW: Deduct inventory and update status
        mhnz_deduct_order_inventory($pdo, (int) $order_id);
    }
    
    // Generate unique transaction number
    $transactionNumber = 'TXN' . date('YmdHis') . rand(1000, 9999);
    
    // Get user info
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
    
    // Prepare gateway response JSON
    $gatewayResponse = json_encode([
        'razorpay_payment_id' => $razorpay_payment_id,
        'razorpay_order_id' => $razorpay_order_id,
        'razorpay_signature' => $razorpay_signature,
        'verified_at' => date('Y-m-d H:i:s')
    ]);
    
    // Insert into payment_transactions table
    $stmt = $pdo->prepare("
        INSERT INTO payment_transactions (
            transaction_number,
            order_id,
            transaction_type,
            payment_method,
            payment_gateway,
            amount,
            currency,
            status,
            gateway_transaction_id,
            gateway_payment_id,
            gateway_order_id,
            gateway_response,
            transaction_date,
            ip_address,
            user_agent
        ) VALUES (?, ?, 'Payment', ?, 'Razorpay', ?, 'INR', 'success', ?, ?, ?, ?, NOW(), ?, ?)
    ");
    $stmt->execute([
        $transactionNumber,
        $order_id,
        $orderData['payment_method'],
        $orderData['total_amount'],
        $razorpay_payment_id,
        $razorpay_payment_id,
        $razorpay_order_id,
        $gatewayResponse,
        $ipAddress,
        $userAgent
    ]);
    
    // Update order with payment details (works for both new and old flows)
    $stmt = $pdo->prepare("
        UPDATE orders 
        SET payment_status = 'paid',
            order_status = 'confirmed',
            razorpay_payment_id = ?,
            razorpay_order_id = ?,
            razorpay_signature = ?,
            transaction_id = ?,
            payment_date = NOW()
        WHERE id = ?
    ");
    $stmt->execute([
        $razorpay_payment_id,
        $razorpay_order_id,
        $razorpay_signature,
        $transactionNumber,
        $order_id
    ]);

    // Optional phase-2 fields for refund/void intelligence.
    try {
        $pdo->prepare(
            "UPDATE orders
             SET payment_capture_status = 'captured',
                 payment_captured_at = COALESCE(payment_captured_at, NOW()),
                 payment_authorized_at = COALESCE(payment_authorized_at, NOW()),
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        )->execute([$order_id]);
    } catch (Throwable $phase2MetaError) {
        // Ignore if columns are not available yet.
    }

    $pdo->commit();

    $orderUserId = (int)($orderData['user_id'] ?? 0);
    if ($orderUserId > 0) {
        mhnz_clear_user_cart($pdo, $orderUserId);
    }

    mhnz_grant_order_access((int) $order_id);

    // Send order confirmation SMS to customer
    if (!empty($orderData['customer_phone']) && !empty($orderData['customer_name'])) {
        // Remove any non-digit characters from phone number
        $clean_phone = preg_replace('/[^0-9]/', '', $orderData['customer_phone']);
        // Ensure phone number is 10 digits (Indian format)
        if (strlen($clean_phone) >= 10) {
            error_log("=== ORDER CONFIRMATION SMS DEBUG ===");
            error_log("Order ID: $order_id");
            error_log("Original Phone: " . $orderData['customer_phone']);
            error_log("Cleaned Phone: $clean_phone");
            error_log("Customer Name: " . $orderData['customer_name']);
            error_log("SMS Provider: " . SMS_PROVIDER);
            error_log("Template ID: " . MSG91_TEMPLATE_ORDER_CONFIRMATION);

            if (function_exists('mhnz_sms_debug_log')) {
                mhnz_sms_debug_log('payment_verify_order_confirmation_attempt', [
                    'order_id' => $order_id,
                    'original_phone' => (string) $orderData['customer_phone'],
                    'clean_phone' => $clean_phone,
                    'customer_name' => (string) $orderData['customer_name'],
                    'total_amount' => $orderData['total_amount'] ?? null,
                    'provider' => SMS_PROVIDER,
                    'template_id' => MSG91_TEMPLATE_ORDER_CONFIRMATION
                ]);
            }

            $displayOrderNumber = function_exists('mhnz_resolve_order_number')
                ? mhnz_resolve_order_number((int) $order_id, null, null)
                : (string) $order_id;
            $sms_result = send_order_confirmation_sms($clean_phone, $displayOrderNumber, $orderData['customer_name'], $orderData['total_amount'] ?? 0);
            
            error_log("SMS Result: " . json_encode($sms_result));
            error_log("=== END SMS DEBUG ===");

            if (function_exists('mhnz_sms_debug_log')) {
                mhnz_sms_debug_log('payment_verify_order_confirmation_result', [
                    'order_id' => $order_id,
                    'sms_result' => $sms_result
                ]);
            }
        } else {
            error_log("SMS NOT SENT for Order #$order_id - Invalid phone format. Phone: " . $orderData['customer_phone'] . ", Cleaned: $clean_phone");
            if (function_exists('mhnz_sms_debug_log')) {
                mhnz_sms_debug_log('payment_verify_order_confirmation_skipped', [
                    'reason' => 'invalid_phone_format',
                    'order_id' => $order_id,
                    'original_phone' => (string) $orderData['customer_phone'],
                    'clean_phone' => $clean_phone
                ]);
            }
        }
    } else {
        error_log("SMS NOT SENT for Order #$order_id - Missing customer_phone or customer_name. Phone: " . ($orderData['customer_phone'] ?? 'EMPTY') . ", Name: " . ($orderData['customer_name'] ?? 'EMPTY'));
        if (function_exists('mhnz_sms_debug_log')) {
            mhnz_sms_debug_log('payment_verify_order_confirmation_skipped', [
                'reason' => 'missing_phone_or_name',
                'order_id' => $order_id,
                'phone' => (string) ($orderData['customer_phone'] ?? ''),
                'name' => (string) ($orderData['customer_name'] ?? '')
            ]);
        }
    }
    try {
        mhnz_send_order_bill_email($pdo, (int) $order_id);
    } catch (Throwable $mailException) {
        error_log('Online payment bill email dispatch failed: ' . $mailException->getMessage());
    }

    // Clear cart and pending order
    unset($_SESSION['cart']);
    unset($_SESSION['pending_order_id']);
    unset($_SESSION['pending_order_amount']);
    unset($_SESSION['pending_order_data']);
    unset($_SESSION['razorpay_order_id']);

    // Redirect to success page
    header('Location: order_success.php?order_id=' . $order_id . '&payment=success');
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Log failed transaction
    try {
        $stmt = $pdo->prepare("SELECT total_amount, payment_method FROM orders WHERE id = ?");
        $stmt->execute([$order_id]);
        $orderData = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($orderData) {
            $transactionNumber = 'TXN' . date('YmdHis') . rand(1000, 9999);
            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
            
            $gatewayResponse = json_encode([
                'error' => $e->getMessage(),
                'failed_at' => date('Y-m-d H:i:s')
            ]);
            
            $stmt = $pdo->prepare("
                INSERT INTO payment_transactions (
                    transaction_number, order_id, transaction_type, payment_method,
                    payment_gateway, amount, currency, status, gateway_response,
                    error_message, transaction_date, ip_address, user_agent
                ) VALUES (?, ?, 'Payment', ?, 'Razorpay', ?, 'INR', 'failed', ?, ?, NOW(), ?, ?)
            ");
            $stmt->execute([
                $transactionNumber, $order_id, $orderData['payment_method'],
                $orderData['total_amount'], $gatewayResponse, $e->getMessage(),
                $ipAddress, $userAgent
            ]);
        }
    } catch (Exception $logError) {
        // Silent fail for logging
    }
    
    header('Location: payment_failed.php?order_id=' . $order_id);
    exit;
}
