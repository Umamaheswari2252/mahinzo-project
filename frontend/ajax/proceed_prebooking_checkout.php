<?php
/**
 * Proceed Prebooking to Checkout
 * Converts confirmed prebooking to regular order and proceeds to payment
 */

session_start();
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Please log in']);
        exit;
    }
    header('Location: ../login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Handle both GET and POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $prebookingId = isset($_POST['prebooking_id']) ? (int)$_POST['prebooking_id'] : 0;
    $addressId = isset($_POST['address_id']) ? (int)$_POST['address_id'] : 0;
} else {
    $prebookingId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $addressId = 0;
}

$isAjax = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($isAjax) {
    header('Content-Type: application/json');
}

if ($prebookingId <= 0) {
    if ($isAjax) {
        echo json_encode(['success' => false, 'message' => 'Invalid prebooking ID']);
        exit;
    }
    $_SESSION['error_message'] = 'Invalid prebooking ID';
    header('Location: ../prebooking.php');
    exit;
}

try {
    // Get prebooking details
    $stmt = $pdo->prepare("
        SELECT * FROM prebookings 
        WHERE id = ? AND customer_id = ? AND status = 'confirmed'
    ");
    $stmt->execute([$prebookingId, $userId]);
    $prebooking = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$prebooking) {
        if ($isAjax) {
            echo json_encode(['success' => false, 'message' => 'Prebooking not found or not yet confirmed by shop']);
            exit;
        }
        $_SESSION['error_message'] = 'Prebooking not found or not yet confirmed by shop';
        header('Location: ../prebooking.php');
        exit;
    }
    
    // Get user's address (from POST or default)
    if ($addressId > 0) {
        $addressStmt = $pdo->prepare("
            SELECT * FROM user_addresses 
            WHERE id = ? AND user_id = ?
            LIMIT 1
        ");
        $addressStmt->execute([$addressId, $userId]);
    } else {
        $addressStmt = $pdo->prepare("
            SELECT * FROM user_addresses 
            WHERE user_id = ? AND is_default = 1 
            LIMIT 1
        ");
        $addressStmt->execute([$userId]);
    }
    
    $address = $addressStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$address) {
        if ($isAjax) {
            echo json_encode(['success' => false, 'message' => 'Please add a delivery address first']);
            exit;
        }
        $_SESSION['error_message'] = 'Please add a delivery address first';
        header('Location: ../addresses.php?redirect=' . urlencode('prebooking.php'));
        exit;
    }
    
    // Create order
    $pdo->beginTransaction();
    
    $orderStmt = $pdo->prepare("
        INSERT INTO orders (
            user_id,
            shop_id,
            total_amount,
            delivery_address_id,
            delivery_address,
            payment_method,
            payment_status,
            order_status,
            delivery_date,
            special_instructions,
            created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $fullAddress = $prebooking['customer_address'];
    
    if (!$fullAddress || $fullAddress === 'No address added') {
        // Build address from user_addresses table
        if (isset($address['full_address'])) {
            $fullAddress = $address['full_address'];
        } elseif (isset($address['address'])) {
            $fullAddress = $address['address'];
        } elseif (isset($address['street_address'])) {
            // Build from individual fields
            $parts = [];
            if (!empty($address['flat_number'])) $parts[] = $address['flat_number'];
            if (!empty($address['building_name'])) $parts[] = $address['building_name'];
            if (!empty($address['street_address'])) $parts[] = $address['street_address'];
            if (!empty($address['landmark'])) $parts[] = $address['landmark'];
            if (!empty($address['area'])) $parts[] = $address['area'];
            if (!empty($address['city'])) $parts[] = $address['city'];
            
            $statePincode = [];
            if (!empty($address['state'])) $statePincode[] = $address['state'];
            if (!empty($address['pincode'])) $statePincode[] = $address['pincode'];
            if (!empty($statePincode)) $parts[] = implode(' - ', $statePincode);
            
            $fullAddress = implode(', ', array_filter($parts));
        } elseif (isset($address['address_line1'])) {
            $fullAddress = sprintf(
                "%s, %s, %s, %s - %s",
                $address['address_line1'],
                $address['address_line2'] ?: '',
                $address['city'],
                $address['state'],
                $address['pincode']
            );
        } else {
            // Fallback: combine all non-system fields
            $addressParts = array_filter($address, function($key) {
                return !in_array(strtolower($key), ['id', 'user_id', 'is_default', 'created_at', 'updated_at', 'latitude', 'longitude', 'address_type', 'place_name', 'name', 'phone']);
            }, ARRAY_FILTER_USE_KEY);
            $fullAddress = implode(', ', array_filter($addressParts));
        }
    }
    
    $orderStmt->execute([
        $userId,
        $prebooking['shop_id'],
        $prebooking['total_amount'],
        $address['id'],
        $fullAddress,
        'online', // Assuming online payment for prebookings
        'pending',
        'pending',
        $prebooking['delivery_date'],
        $prebooking['special_instructions']
    ]);
    
    $orderId = $pdo->lastInsertId();
    
    // Get product/variant details
    // Since prebooking only has product_master_id, we need to find the variant
    // For now, we'll create a single order_item with product_master info
    
    $itemStmt = $pdo->prepare("
        INSERT INTO order_items (
            order_id,
            product_master_id,
            product_name,
            variant_name,
            price,
            qty,
            total_amount,
            created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $itemStmt->execute([
        $orderId,
        $prebooking['product_master_id'],
        $prebooking['product_name'],
        number_format($prebooking['quantity'], 2) . ' kg',
        $prebooking['unit_price'],
        1, // Quantity count = 1 (weight is in variant_name)
        $prebooking['total_amount']
    ]);
    
    // Update prebooking status to completed
    $updateStmt = $pdo->prepare("
        UPDATE prebookings 
        SET status = 'completed',
            updated_at = NOW()
        WHERE id = ?
    ");
    $updateStmt->execute([$prebookingId]);
    
    // Commit transaction
    $pdo->commit();
    
    // Log activity
    if (function_exists('logActivity')) {
        logActivity($userId, 'prebooking_checkout', "Pre-booking #{$prebookingId} converted to Order #{$orderId}");
    }
    
    // Return response
    if ($isAjax) {
        echo json_encode([
            'success' => true,
            'message' => 'Order created successfully',
            'order_id' => $orderId
        ]);
        exit;
    } else {
        // Old flow: Redirect to payment page
        $_SESSION['success_message'] = 'Pre-booking order created! Please complete payment.';
        header('Location: ../payment.php?order_id=' . $orderId);
        exit;
    }
    
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    error_log("Prebooking checkout error: " . $e->getMessage());
    
    if ($isAjax) {
        echo json_encode(['success' => false, 'message' => 'Failed to process checkout. Please try again.']);
        exit;
    } else {
        $_SESSION['error_message'] = 'Failed to process checkout. Please try again.';
        header('Location: ../prebooking.php');
        exit;
    }
}
