<?php
require_once __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok' => false, 'error' => 'Not logged in']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$action = $_POST['action'] ?? '';
$productMasterId = (int)($_POST['product_master_id'] ?? 0);

if (!$productMasterId) {
    echo json_encode(['ok' => false, 'error' => 'Invalid product ID']);
    exit;
}

try {
    if ($action === 'add') {
       // Add to wishlist
        $stmt = $pdo->prepare("INSERT IGNORE INTO wishlist (user_id, product_master_id) VALUES (?, ?)");
        $stmt->execute([$userId, $productMasterId]);
        echo json_encode(['ok' => true, 'action' => 'added']);
    } 
    elseif ($action === 'remove') {
        // Remove from wishlist
        $stmt = $pdo->prepare("DELETE FROM wishlist WHERE user_id = ? AND product_master_id = ?");
        $stmt->execute([$userId, $productMasterId]);
        echo json_encode(['ok' => true, 'action' => 'removed']);
    } 
    elseif ($action === 'check') {
        // Check if in wishlist
        $stmt = $pdo->prepare("SELECT 1 FROM wishlist WHERE user_id = ? AND product_master_id = ? LIMIT 1");
        $stmt->execute([$userId, $productMasterId]);
        $inWishlist = (bool)$stmt->fetch();
        echo json_encode(['ok' => true, 'in_wishlist' => $inWishlist]);
    } 
    elseif ($action === 'get_all') {
        // Get all wishlist items for the user
        $stmt = $pdo->prepare("
            SELECT 
                w.id,
                w.product_master_id,
            
                pm.display_name AS product_name,
                pm.image_path,
                pm.tamil_name
            FROM wishlist w
            LEFT JOIN product_master pm ON pm.id = w.product_master_id
            WHERE w.user_id = ?
            ORDER BY w.created_at DESC
        ");
        $stmt->execute([$userId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'items' => $items]);
    }
    else {
        echo json_encode(['ok' => false, 'error' => 'Invalid action']);
    }
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
