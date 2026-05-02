<?php
/**
 * Cancel Prebooking
 * Allows user to cancel their pending prebooking
 */

session_start();
require_once __DIR__ . '/../../db.php';
require_once __DIR__ . '/../../functions.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$prebookingId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($prebookingId <= 0) {
    $_SESSION['error_message'] = 'Invalid prebooking ID';
    header('Location: ../prebooking.php');
    exit;
}

try {
    // Verify ownership and status
    $stmt = $pdo->prepare("
        SELECT * FROM prebookings 
        WHERE id = ? AND customer_id = ? AND status = 'pending'
    ");
    $stmt->execute([$prebookingId, $userId]);
    $prebooking = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$prebooking) {
        $_SESSION['error_message'] = 'Prebooking not found or cannot be cancelled';
        header('Location: ../prebooking.php');
        exit;
    }
    
    // Update status to cancelled
    $updateStmt = $pdo->prepare("
        UPDATE prebookings 
        SET status = 'cancelled',
            updated_at = NOW()
        WHERE id = ?
    ");
    $updateStmt->execute([$prebookingId]);
    
    // Log activity
    if (function_exists('logActivity')) {
        logActivity($userId, 'prebooking_cancelled', "Pre-booking #{$prebookingId} cancelled by customer");
    }
    
    $_SESSION['success_message'] = 'Pre-booking cancelled successfully';
    
} catch (PDOException $e) {
    error_log("Cancel prebooking error: " . $e->getMessage());
    $_SESSION['error_message'] = 'Failed to cancel pre-booking. Please try again.';
}

header('Location: ../prebooking.php');
exit;
