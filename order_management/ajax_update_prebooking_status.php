<?php
/**
 * Update Prebooking Status (Confirm/Cancel)
 * AJAX handler for admin actions
 */

session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

header('Content-Type: application/json');

// Check if user is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['id']) || !isset($input['status'])) {
        echo json_encode(['success' => false, 'message' => 'Missing required fields']);
        exit;
    }
    
    $id = (int)$input['id'];
    $status = $input['status'];
    $reason = $input['reason'] ?? null;
    
    // Validate status
    if (!in_array($status, ['confirmed', 'cancelled', 'completed'], true)) {
        echo json_encode(['success' => false, 'message' => 'Invalid status']);
        exit;
    }
    
    // Get current prebooking
    $stmt = $pdo->prepare("SELECT * FROM prebookings WHERE id = ?");
    $stmt->execute([$id]);
    $prebooking = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$prebooking) {
        echo json_encode(['success' => false, 'message' => 'Pre-booking not found']);
        exit;
    }
    
    // Update status
    $updateStmt = $pdo->prepare("
        UPDATE prebookings
        SET 
            status = ?,
            confirmed_by = ?,
            confirmed_at = NOW(),
            updated_at = NOW()
        WHERE id = ?
    ");
    
    $result = $updateStmt->execute([
        $status,
        $_SESSION['user_id'],
        $id
    ]);
    
    if ($result) {
        // Log activity
        if (function_exists('logActivity')) {
            logActivity(
                $_SESSION['user_id'],
                'prebooking_' . $status,
                "Pre-booking #{$id} marked as {$status}"
            );
        }
        
        // TODO: Send notification to customer (SMS/Email)
        // You can implement notification logic here
        
        echo json_encode([
            'success' => true,
            'message' => 'Pre-booking status updated successfully'
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update status']);
    }
    
} catch (Exception $e) {
    error_log("Prebooking status update error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred']);
}
