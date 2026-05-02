<?php
/**
 * Submit Prebooking AJAX Handler
 * Receives prebooking request from frontend and saves to database
 */

session_start();
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../functions.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Please login to place a pre-booking']);
    exit;
}

try {
    // Get JSON input
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    
    // Log for debugging
    error_log("Prebooking raw input: " . $rawInput);
    error_log("Prebooking parsed input: " . print_r($input, true));
    
    if (!$input) {
        echo json_encode([
            'success' => false, 
            'message' => 'Invalid JSON data',
            'debug' => 'Failed to parse JSON: ' . json_last_error_msg()
        ]);
        exit;
    }
    
    // Validate required fields
    $required = ['product_master_id', 'product_name', 'quantity', 'unit_price', 'total_amount', 'delivery_date'];
    foreach ($required as $field) {
        if (!isset($input[$field]) || $input[$field] === '') {
            echo json_encode([
                'success' => false, 
                'message' => "Missing required field: $field",
                'debug' => 'Received fields: ' . implode(', ', array_keys($input))
            ]);
            exit;
        }
    }
    
    // Get user details
    $userId = (int)$_SESSION['user_id'];
    $stmt = $pdo->prepare("SELECT name, phone, email FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    
    // Get user's default address
    $address = 'No address added';
    try {
        // Check if user_addresses table exists and get column names
        $tableCheck = $pdo->query("SHOW TABLES LIKE 'user_addresses'")->fetchAll();
        
        if (!empty($tableCheck)) {
            // Get table structure to find correct column names
            $columns = $pdo->query("SHOW COLUMNS FROM user_addresses")->fetchAll(PDO::FETCH_COLUMN);
            
            // Build query based on available columns
            if (in_array('address', $columns)) {
                // Single address column
                $addressStmt = $pdo->prepare("
                    SELECT address AS full_address
                    FROM user_addresses
                    WHERE user_id = ? AND is_default = 1
                    LIMIT 1
                ");
            } elseif (in_array('full_address', $columns)) {
                // full_address column
                $addressStmt = $pdo->prepare("
                    SELECT full_address
                    FROM user_addresses
                    WHERE user_id = ? AND is_default = 1
                    LIMIT 1
                ");
            } elseif (in_array('address_line1', $columns)) {
                // Multiple address columns
                $addressStmt = $pdo->prepare("
                    SELECT CONCAT(
                        address_line1, ', ',
                        IFNULL(address_line2, ''), ', ',
                        city, ', ',
                        state, ' - ',
                        pincode
                    ) AS full_address
                    FROM user_addresses
                    WHERE user_id = ? AND is_default = 1
                    LIMIT 1
                ");
            } else {
                // Unknown structure, get all columns
                $addressStmt = $pdo->prepare("
                    SELECT *
                    FROM user_addresses
                    WHERE user_id = ? AND is_default = 1
                    LIMIT 1
                ");
            }
            
            $addressStmt->execute([$userId]);
            $addressResult = $addressStmt->fetch(PDO::FETCH_ASSOC);
            
            if ($addressResult) {
                if (isset($addressResult['full_address'])) {
                    $address = $addressResult['full_address'];
                } elseif (isset($addressResult['address'])) {
                    $address = $addressResult['address'];
                } else {
                    // Build proper address from common fields
                    $parts = [];
                    
                    // Flat/Building
                    if (!empty($addressResult['flat_number'])) $parts[] = $addressResult['flat_number'];
                    if (!empty($addressResult['building_name'])) $parts[] = $addressResult['building_name'];
                    
                    // Street
                    if (!empty($addressResult['street_address'])) $parts[] = $addressResult['street_address'];
                    elseif (!empty($addressResult['street'])) $parts[] = $addressResult['street'];
                    
                    // Landmark
                    if (!empty($addressResult['landmark'])) $parts[] = $addressResult['landmark'];
                    
                    // Area
                    if (!empty($addressResult['area'])) $parts[] = $addressResult['area'];
                    
                    // City
                    if (!empty($addressResult['city'])) $parts[] = $addressResult['city'];
                    
                    // State - Pincode
                    $statePincode = [];
                    if (!empty($addressResult['state'])) $statePincode[] = $addressResult['state'];
                    if (!empty($addressResult['pincode'])) $statePincode[] = $addressResult['pincode'];
                    if (!empty($statePincode)) $parts[] = implode(' - ', $statePincode);
                    
                    $address = implode(', ', array_filter($parts));
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Address fetch error: " . $e->getMessage());
        // Continue with default address
    }
    
    // Get user location from session
    $location = $_SESSION['user_location'] ?? 'Not specified';
    
    // Validate quantity (in kg)
    $quantity = (float)$input['quantity'];
    if ($quantity <= 0) {
        echo json_encode([
            'success' => false, 
            'message' => 'Invalid quantity',
            'debug' => 'Quantity must be greater than 0, received: ' . $quantity
        ]);
        exit;
    }
    
    if ($quantity > 2) {
        echo json_encode([
            'success' => false, 
            'message' => 'Maximum quantity is 2 kg',
            'debug' => 'Received quantity: ' . $quantity . ' kg'
        ]);
        exit;
    }
    
    // Validate delivery date (must be future date)
    $deliveryDate = $input['delivery_date'];
    $today = date('Y-m-d');
    if ($deliveryDate <= $today) {
        echo json_encode([
            'success' => false, 
            'message' => 'Delivery date must be a future date',
            'debug' => 'Today: ' . $today . ', Selected: ' . $deliveryDate
        ]);
        exit;
    }

    $productMasterId = (int)$input['product_master_id'];
    $productImage = trim((string)($input['product_image'] ?? ''));

    try {
        $imageStmt = $pdo->prepare("SELECT image_path FROM product_master WHERE id = ? LIMIT 1");
        $imageStmt->execute([$productMasterId]);
        $masterImagePath = trim((string)($imageStmt->fetchColumn() ?: ''));

        if ($masterImagePath !== '') {
            $productImage = $masterImagePath;
        }
    } catch (PDOException $e) {
        error_log("Prebooking product image fallback error: " . $e->getMessage());
    }
    
    // Insert prebooking
    $stmt = $pdo->prepare("
        INSERT INTO prebookings (
            customer_id,
            customer_name,
            customer_phone,
            customer_email,
            customer_address,
            product_master_id,
            product_name,
            product_image,
            shop_id,
            shop_name,
            location,
            quantity,
            unit_price,
            total_amount,
            delivery_date,
            special_instructions,
            status
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending'
        )
    ");
    
    $result = $stmt->execute([
        $userId,
        $user['name'],
        $user['phone'],
        $user['email'],
        $address,
        $productMasterId,
        $input['product_name'],
        $productImage !== '' ? $productImage : null,
        isset($input['shop_id']) ? (int)$input['shop_id'] : null,
        $input['shop_name'] ?? null,
        $location,
        $quantity,
        (float)$input['unit_price'],
        (float)$input['total_amount'],
        $deliveryDate,
        $input['special_instructions'] ?? null
    ]);
    
    if ($result) {
        $prebookingId = $pdo->lastInsertId();
        
        // Log the prebooking
        if (function_exists('logActivity')) {
            logActivity($userId, 'prebooking_created', "Pre-booking #{$prebookingId} created for {$input['product_name']}");
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Pre-booking submitted successfully',
            'prebooking_id' => $prebookingId
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to submit pre-booking']);
    }
    
} catch (Exception $e) {
    error_log("Prebooking submission error: " . $e->getMessage());
    error_log("Prebooking error trace: " . $e->getTraceAsString());
    echo json_encode([
        'success' => false, 
        'message' => 'An error occurred. Please try again.',
        'debug' => $e->getMessage()  // Temporary for debugging
    ]);
}
