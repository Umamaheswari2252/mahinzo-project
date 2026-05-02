<?php
require_once __DIR__ . '/../includes/config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

$user_id = $_SESSION['user_id'];
$data = json_decode(file_get_contents('php://input'), true);
$address_id = (int) ($data['address_id'] ?? 0);

if (!$address_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid address ID']);
    exit;
}

try {
    // Check if address belongs to user
    $stmt = $pdo->prepare("SELECT is_default FROM user_addresses WHERE id = ? AND user_id = ?");
    $stmt->execute([$address_id, $user_id]);
    $address = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$address) {
        echo json_encode(['success' => false, 'message' => 'Address not found']);
        exit;
    }
    
    // Don't allow deleting default address
    if ($address['is_default']) {
        echo json_encode(['success' => false, 'message' => 'Cannot delete default address. Please set another address as default first.']);
        exit;
    }
    
    // Delete address
    $stmt = $pdo->prepare("DELETE FROM user_addresses WHERE id = ? AND user_id = ?");
    $stmt->execute([$address_id, $user_id]);
    
    echo json_encode(['success' => true, 'message' => 'Address deleted successfully']);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
